<?php

declare(strict_types=1);

namespace Wsmallnews\Preference\Features\State;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

/**
 * Sole write path for interaction state. One row per (tenant, type, actor,
 * target); a soft delete marks the relation inactive and a later interaction
 * restores the same row instead of inserting a duplicate. The row carries the
 * target's scopeable as a partition snapshot, taken from the target itself.
 */
final class InteractionRecorder
{
    public const LIKE = 'like';

    public const FOLLOW = 'follow';

    public const VIEW = 'view';

    public function record(Model $target, Model $actor, string $type): Preference
    {
        return DB::transaction(function () use ($target, $actor, $type): Preference {
            if ($type === self::VIEW) {
                $target->newQuery()->whereKey($target->getKey())->incrementJson('counter->view_num');
            }

            return $this->writeRecord($target, $actor, $type);
        }, 3);
    }

    /** Anonymous browsing is a cumulative count, never a state row. */
    public function recordAnonymousView(Model $target): void
    {
        DB::transaction(function () use ($target): void {
            $target->newQuery()->whereKey($target->getKey())->incrementJson('counter->view_num');
        }, 3);
    }

    public function remove(Model $target, Model $actor, string $type): bool
    {
        return DB::transaction(function () use ($target, $actor, $type): bool {
            $record = $this->findRecord($target, $actor, $type);

            if ($record === null || $record->trashed()) {
                return true;
            }

            $record->delete();
            $this->adjustCounters($target, $actor, $type, -1);

            return true;
        }, 3);
    }

    /** Remove a set of already scoped records (panel actions). */
    public function removeRecords(iterable $records): int
    {
        return DB::transaction(function () use ($records): int {
            $removed = 0;

            foreach ($records as $record) {
                if ($record->trashed()) {
                    continue;
                }

                $target = $record->preferenceable;
                $actor = $record->preferencer;

                if ($target instanceof Model && $actor instanceof Model) {
                    $this->adjustCounters($target, $actor, $record->type, -1);
                }

                $record->delete();
                $removed++;
            }

            return $removed;
        }, 3);
    }

    private function writeRecord(Model $target, Model $actor, string $type): Preference
    {
        $key = $this->dedupeKey($target, $actor, $type);
        $model = Utils::getPreferenceModel();

        $record = $this->findByKey($key);

        if ($record === null) {
            try {
                $record = $this->createRecord($model, $key, $target, $actor, $type);
                $this->adjustCounters($target, $actor, $type, 1);
            } catch (QueryException $e) {
                if (! $this->isDuplicateError($e)) {
                    throw $e;
                }

                $record = $this->findByKey($key);
            }

            if ($record === null) {
                throw new PreferenceException('Failed to resolve the concurrent interaction record.');
            }

            return $record;
        }

        if ($record->trashed()) {
            $record->restore();
            $record->last_occurred_at = now();
            $record->save();
            $this->adjustCounters($target, $actor, $type, 1);

            return $record;
        }

        // A repeated view refreshes the footprint order; repeated likes and
        // follows are idempotent and never touch the counters.
        if ($type === self::VIEW) {
            $record->last_occurred_at = now();
            $record->save();
        }

        return $record;
    }

    private function findRecord(Model $target, Model $actor, string $type): ?Preference
    {
        return $this->findByKey($this->dedupeKey($target, $actor, $type));
    }

    /** @param class-string<Preference> $model */
    private function findByKey(string $key): ?Preference
    {
        return Utils::getPreferenceModel()::withTrashed()
            ->where('dedupe_key', $key)
            ->lockForUpdate()
            ->first();
    }

    /**
     * @param  class-string<Preference>  $model
     */
    private function createRecord(string $model, string $key, Model $target, Model $actor, string $type): Preference
    {
        $scopeable = $target->getScopeable();

        $record = new $model;
        $record->dedupe_key = $key;
        $record->team_id = current_tenant()?->getKey();
        $record->scope_type = $scopeable['scope_type'];
        $record->scope_id = $scopeable['scope_id'];
        $record->type = $type;
        $record->last_occurred_at = now();
        $record->preferencer()->associate($actor);
        $record->preferenceable()->associate($target);
        $record->save();

        return $record;
    }

    private function adjustCounters(Model $target, Model $actor, string $type, int $direction): void
    {
        // view_num is a cumulative counter including anonymous views; it is
        // never derived from the state rows and never decremented.
        if ($type === self::VIEW) {
            return;
        }

        // incrementJson accepts a signed amount; decrementJson is MySQL-only
        // (GREATEST) and would break SQLite test environments.
        if ($type === self::LIKE) {
            $target->newQuery()->whereKey($target->getKey())->incrementJson('counter->like_num', $direction);

            return;
        }

        if ($type === self::FOLLOW) {
            $actor->newQuery()->whereKey($actor->getKey())->incrementJson('counter->follow_num', $direction);
            $target->newQuery()->whereKey($target->getKey())->incrementJson('counter->followed_num', $direction);
        }
    }

    /** Identity of the relation; the target's partition is not part of it. */
    private function dedupeKey(Model $target, Model $actor, string $type): string
    {
        return Utils::getPreferenceModel()::dedupeKeyFor(
            current_tenant()?->getKey(),
            $type,
            $actor->getMorphClass(),
            $actor->getKey(),
            $target->getMorphClass(),
            $target->getKey(),
        );
    }

    private function isDuplicateError(QueryException $e): bool
    {
        $code = $e->errorInfo[1] ?? null;
        $sqlState = $e->errorInfo[0] ?? null;

        return $code === 1062
            || $sqlState === '23000'
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }
}
