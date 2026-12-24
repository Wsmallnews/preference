<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Viewable;
use Wsmallnews\Preference\Models\Concerns\PurgesPreferencesOnDelete;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Support\Utils as SupportUtils;

trait Viewer
{
    use AttachesInteractionStatus;
    use InteractsWithActorModels;
    use PurgesPreferencesOnDelete;

    public function view(Model $preferenceable): Preference
    {
        $this->assertViewable($preferenceable);

        $write = fn (): Preference => app(InteractionRecorder::class)->record($preferenceable, $this, InteractionRecorder::VIEW);

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    public function hasViewed(Model $preferenceable): bool
    {
        return $this->views()
            ->withPreferenceable($preferenceable)
            ->exists();
    }

    public function deleteView(Model $preferenceable): bool
    {
        $this->assertViewable($preferenceable);

        $write = fn (): bool => app(InteractionRecorder::class)->remove($preferenceable, $this, InteractionRecorder::VIEW);

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    /**
     * Browsing footprint, newest interaction first. view_num is never decremented.
     * A data space narrows it to one site + partition; both are the caller's to pass.
     *
     * @param  array{site: string, partition?: string}|null  $dataSpace
     */
    public function footprints(?string $subjectType = null, ?array $dataSpace = null): Builder
    {
        // Start from the builder: a relation forwards chained calls but returns itself.
        return $this->views()->getQuery()
            ->when(
                filled($dataSpace),
                fn (Builder $query) => $query->forSite($dataSpace['site'], $dataSpace['partition'] ?? null),
            )
            ->with(SupportUtils::withTrashedRelations(['preferenceable']))
            ->when(filled($subjectType), fn (Builder $query) => $query->withPreferenceType($subjectType))
            ->latestOccurred();
    }

    /** Clears the footprint of every partition the actor browsed in this tenant. */
    public function clearAllViews(string $preferenceType): int
    {
        return $this->views()
            ->withPreferenceType($preferenceType)
            ->delete();
    }

    /** @param  array{site: string, partition?: string}  $dataSpace */
    public function clearDataSpaceViews(array $dataSpace, string $preferenceType): int
    {
        return $this->views()
            ->forSite($dataSpace['site'], $dataSpace['partition'] ?? null)
            ->withPreferenceType($preferenceType)
            ->delete();
    }

    public function attachViewStatus(&$preferenceables, ?callable $resolver = null): mixed
    {
        return $this->attachStatus(InteractionRecorder::VIEW, $preferenceables, $resolver);
    }

    /** @param class-string<Model> $subjectModel */
    public function viewedFor(string $subjectModel): MorphToMany
    {
        return $this->subjectsFor($subjectModel, InteractionRecorder::VIEW);
    }

    /** An identity has no data space of its own: reads keep the tenant rule only. */
    public function views(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferencer')
            ->withAttributes(['type' => InteractionRecorder::VIEW])
            ->tenant();
    }

    private function assertViewable(Model $preferenceable): void
    {
        if (! in_array(Viewable::class, class_uses_recursive($preferenceable))) {
            throw new InvalidArgumentException('The preferenceable model must use the Viewable trait.');
        }
    }
}
