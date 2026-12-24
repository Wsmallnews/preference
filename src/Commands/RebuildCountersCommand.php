<?php

declare(strict_types=1);

namespace Wsmallnews\Preference\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Preference\Models\Concerns\Preferencer\Follower;
use Wsmallnews\Preference\Support\Utils;

/**
 * Rebuilds only the derived counters (like_num, follow_num, followed_num).
 * view_num is a cumulative event count including anonymous views and is left untouched.
 */
class RebuildCountersCommand extends Command
{
    protected $signature = 'sn-preference:rebuild-counters';

    protected $description = 'Rebuild derived like/follow counters from active preference rows';

    public function handle(): int
    {
        $model = Utils::getPreferenceModel();

        // Trashed rows still tell us which model classes take part in counters.
        $rows = $model::withTrashed()
            ->whereIn('type', [InteractionRecorder::LIKE, InteractionRecorder::FOLLOW])
            ->get([
                'preferencer_type', 'preferencer_id',
                'preferenceable_type', 'preferenceable_id', 'type', 'deleted_at',
            ]);

        /** @var array<class-string, array<int, array<string, int>>> $expected */
        $expected = [];
        $classes = [];

        foreach ($rows as $row) {
            $classes[$row->preferenceable_type] = true;

            if ($row->type === InteractionRecorder::FOLLOW) {
                $classes[$row->preferencer_type] = true;
            }

            if ($row->deleted_at !== null) {
                continue;
            }

            $this->add(
                $expected,
                $row->preferenceable_type,
                (int) $row->preferenceable_id,
                $row->type === InteractionRecorder::LIKE ? 'like_num' : 'followed_num',
            );

            if ($row->type === InteractionRecorder::FOLLOW) {
                $this->add($expected, $row->preferencer_type, (int) $row->preferencer_id, 'follow_num');
            }
        }

        $touched = 0;
        $interactions = 0;

        foreach (array_keys($classes) as $morphClass) {
            $class = Relation::getMorphedModel($morphClass) ?? $morphClass;

            if (! class_exists($class)) {
                $this->warn("Skipping unknown model [{$morphClass}].");

                continue;
            }

            $fields = $this->fieldsFor($class);

            if ($fields === []) {
                continue;
            }

            $instance = new $class;
            $keyName = $instance->getKeyName();
            $counts = $expected[$morphClass] ?? [];

            DB::table($instance->getTable())
                ->select([$keyName, 'counter'])
                ->orderBy($keyName)
                ->chunkById(500, function ($records) use ($class, $keyName, $fields, $counts, &$touched, &$interactions): void {
                    foreach ($records as $record) {
                        $id = (int) $record->{$keyName};
                        $current = json_decode($record->counter ?? '{}', true) ?: [];
                        $dirty = false;

                        foreach ($fields as $field) {
                            $expectedValue = $counts[$id][$field] ?? 0;
                            $delta = $expectedValue - (int) ($current[$field] ?? 0);

                            if ($delta !== 0) {
                                $class::query()
                                    ->withoutGlobalScope(SoftDeletingScope::class)
                                    ->whereKey($id)
                                    ->incrementJson("counter->{$field}", $delta);
                                $interactions += abs($delta);
                                $dirty = true;
                            }
                        }

                        if ($dirty) {
                            $touched++;
                        }
                    }
                }, $keyName);
        }

        $this->info("Rebuilt counters for {$touched} records ({$interactions} adjustments).");

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function fieldsFor(string $class): array
    {
        $traits = class_uses_recursive($class);
        $fields = [];

        if (in_array(Likeable::class, $traits)) {
            $fields[] = 'like_num';
        }

        if (in_array(Followable::class, $traits)) {
            $fields[] = 'followed_num';
        }

        if (in_array(Follower::class, $traits)) {
            $fields[] = 'follow_num';
        }

        return $fields;
    }

    /** @param array<string, array<int, array<string, int>>> $expected */
    private function add(array &$expected, string $morphClass, int $id, string $field): void
    {
        if (! isset($expected[$morphClass][$id][$field])) {
            $expected[$morphClass][$id][$field] = 0;
        }

        $expected[$morphClass][$id][$field]++;
    }
}
