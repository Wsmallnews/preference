<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Viewable;
use Wsmallnews\Preference\Support\Utils;

/** Attaches current interaction flags to one page of subjects in a single query. */
trait AttachesInteractionStatus
{
    public function attachStatus(string $type, &$preferenceables, ?callable $resolver = null): mixed
    {
        [$attribute, $trait] = match ($type) {
            InteractionRecorder::LIKE => ['has_liked', Likeable::class],
            InteractionRecorder::FOLLOW => ['has_followed', Followable::class],
            InteractionRecorder::VIEW => ['has_viewed', Viewable::class],
            default => throw new InvalidArgumentException("Unknown interaction type [{$type}]."),
        };

        $models = $this->flattenStatusItems($preferenceables, $resolver);
        $ids = $models->map(fn (Model $model) => $model->getKey())->unique()->values();

        $records = $ids->isEmpty()
            ? collect()
            : Utils::getPreferenceModel()::query()
                ->withPreferencer($this)
                ->withType($type)
                ->scopeTenant()
                ->whereIn('preferenceable_id', $ids)
                ->get()
                ->keyBy(fn ($item) => $this->statusKey($item->preferenceable_type, $item->preferenceable_id));

        $attach = function ($item) use ($records, $attribute, $trait, $resolver) {
            $model = $resolver ? $resolver($item) : $item;

            if ($model instanceof Model && in_array($trait, class_uses_recursive($model))) {
                $key = $this->statusKey($model->getMorphClass(), $model->getKey());
                $model->setAttribute($attribute, $records->has($key));
            }

            return $model;
        };

        switch (true) {
            case $preferenceables instanceof Model:
                return $attach($preferenceables);
            case $preferenceables instanceof Collection:
                return $preferenceables->each($attach);
            case $preferenceables instanceof LazyCollection:
                return $preferenceables = $preferenceables->map($attach);
            case $preferenceables instanceof AbstractPaginator:
            case $preferenceables instanceof AbstractCursorPaginator:
                return $preferenceables->through($attach);
            case $preferenceables instanceof Paginator:
                return collect($preferenceables->items())->transform($attach);
            case is_array($preferenceables):
                return collect($preferenceables)->transform($attach);
            default:
                throw new InvalidArgumentException('Invalid argument type.');
        }
    }

    /** @return Collection<int, Model> */
    private function flattenStatusItems(mixed $items, ?callable $resolver): Collection
    {
        $collection = match (true) {
            $items instanceof Model => collect([$items]),
            $items instanceof Collection => $items,
            $items instanceof LazyCollection => collect($items->all()),
            $items instanceof AbstractPaginator,
            $items instanceof AbstractCursorPaginator,
            $items instanceof Paginator => collect($items->items()),
            is_array($items) => collect($items),
            default => collect(),
        };

        return $collection
            ->map(fn ($item) => $resolver ? $resolver($item) : $item)
            ->filter(fn ($item) => $item instanceof Model);
    }

    /** The subject alone identifies the record: its scope is a snapshot that may age. */
    private function statusKey(string $type, mixed $id): string
    {
        return "{$type}:{$id}";
    }
}
