<?php

declare(strict_types=1);

namespace Wsmallnews\Preference\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Support\Utils;

/**
 * Rebuilds only the counters derived from state rows (like_num, follow_num,
 * followed_num). view_num is a cumulative event count including anonymous
 * views and is deliberately left untouched.
 */
class RebuildCountersCommand extends Command
{
    protected $signature = 'sn-preference:rebuild-counters';

    protected $description = 'Rebuild derived like/follow counters from active preference rows';

    public function handle(): int
    {
        $rows = Utils::getPreferenceModel()::query()
            ->whereIn('type', [InteractionRecorder::LIKE, InteractionRecorder::FOLLOW])
            ->get([
                'preferencer_type', 'preferencer_id',
                'preferenceable_type', 'preferenceable_id', 'type',
            ]);

        /** @var array<string, array<int, array<string, int>>> $updates */
        $updates = [];

        foreach ($rows as $row) {
            $this->add(
                $updates,
                $row->preferenceable_type,
                $row->preferenceable_id,
                $row->type === InteractionRecorder::LIKE ? 'like_num' : 'followed_num'
            );

            if ($row->type === InteractionRecorder::FOLLOW) {
                $this->add($updates, $row->preferencer_type, $row->preferencer_id, 'follow_num');
            }
        }

        $touched = 0;

        foreach ($updates as $morphClass => $records) {
            $class = Relation::getMorphedModel($morphClass) ?? $morphClass;

            if (! class_exists($class)) {
                $this->warn("Skipping unknown model [{$morphClass}].");

                continue;
            }

            $model = new $class;
            $fields = array_unique(array_merge(...array_values(array_map('array_keys', $records))));
            $ids = DB::table($model->getTable())->pluck($model->getKeyName());

            foreach ($ids as $id) {
                $raw = DB::table($model->getTable())
                    ->where($model->getKeyName(), $id)
                    ->value('counter');
                $current = json_decode($raw ?? '{}', true) ?: [];

                foreach ($fields as $field) {
                    $expected = $records[(int) $id][$field] ?? 0;
                    $delta = $expected - (int) ($current[$field] ?? 0);

                    if ($delta !== 0) {
                        $class::query()->whereKey($id)->incrementJson("counter->{$field}", $delta);
                    }
                }

                $touched++;
            }
        }

        $this->info("Rebuilt counters for {$touched} records from {$rows->count()} interactions.");

        return self::SUCCESS;
    }

    /** @param array<string, array<int, array<string, int>>> $updates */
    private function add(array &$updates, string $morphClass, int $id, string $field): void
    {
        if (! isset($updates[$morphClass][$id][$field])) {
            $updates[$morphClass][$id][$field] = 0;
        }

        $updates[$morphClass][$id][$field]++;
    }
}
