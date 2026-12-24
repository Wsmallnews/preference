<?php

declare(strict_types=1);

namespace Wsmallnews\Preference\Features\State;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Wsmallnews\Preference\Events\PreferenceRecorded;
use Wsmallnews\Preference\Events\PreferenceRemoved;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Features\Site\SiteContext;
use Wsmallnews\Support\Support\Utils as SupportUtils;

/** Sole write path for interaction state: one row per (tenant, type, actor, subject). */
final class InteractionRecorder
{
    public const LIKE = 'like';

    public const FOLLOW = 'follow';

    public const VIEW = 'view';

    /** @var array<string, bool> */
    private static array $counterColumns = [];

    public function record(Model $target, Model $actor, string $type): Preference
    {
        $this->assertInteractable($target, 'subject');
        $this->assertPersisted($actor, 'actor');
        $this->assertCounterColumn($target, 'subject');

        if ($type === self::FOLLOW) {
            $this->assertCounterColumn($actor, 'actor');
        }

        if ($type === self::VIEW) {
            $this->adjustCounter($target, 'view_num', 1);
        }

        $record = $this->writeRecord($target, $actor, $type);

        PreferenceRecorded::dispatch($record);

        return $record;
    }

    /** Anonymous browsing is a cumulative count, never a state row. */
    public function recordAnonymousView(Model $target): void
    {
        $this->assertInteractable($target, 'subject');
        $this->assertCounterColumn($target, 'subject');

        $this->adjustCounter($target, 'view_num', 1);
    }

    public function remove(Model $target, Model $actor, string $type): bool
    {
        $this->assertPersisted($target, 'subject');
        $this->assertPersisted($actor, 'actor');

        $record = $this->findRecord($target, $actor, $type);

        if ($record === null || $record->trashed()) {
            return true;
        }

        $record->delete();
        $this->adjustCounters($target, $actor, $type, -1);

        PreferenceRemoved::dispatch($record);

        return true;
    }

    /** Remove a set of already scoped records (panel actions). */
    public function removeRecords(iterable $records): int
    {
        $collection = $records instanceof Collection ? $records : collect($records);

        if ($collection->isEmpty()) {
            return 0;
        }

        EloquentCollection::make($collection->all())->loadMissing(SupportUtils::withTrashedRelations(['preferenceable', 'preferencer']));

        $removed = 0;

        foreach ($collection as $record) {
            if (! $record instanceof Preference || $record->trashed()) {
                continue;
            }

            $target = $record->preferenceable;
            $actor = $record->preferencer;

            $this->adjustRemovedCounters($target, $actor, $record->type);

            $record->delete();
            PreferenceRemoved::dispatch($record);
            $removed++;
        }

        return $removed;
    }

    /** Removes every record naming the subject and rolls back the surviving actors' counters. */
    public function purgeForSubject(Model $subject): int
    {
        return $this->purgeRecords(
            'preferenceable_type',
            $subject->getMorphClass(),
            'preferenceable_id',
            $subject->getKey(),
            'preferencer',
        );
    }

    /** Removes every record made by the actor and rolls back the surviving subjects' counters. */
    public function purgeForActor(Model $actor): int
    {
        return $this->purgeRecords(
            'preferencer_type',
            $actor->getMorphClass(),
            'preferencer_id',
            $actor->getKey(),
            'preferenceable',
        );
    }

    private function purgeRecords(
        string $typeColumn,
        string $morphClass,
        string $idColumn,
        mixed $id,
        string $survivorRelation,
    ): int {
        $model = Utils::getPreferenceModel();
        $removed = 0;

        $query = $model::query()->where($typeColumn, $morphClass)->where($idColumn, $id);

        foreach ($query->with(SupportUtils::withTrashedRelations([$survivorRelation]))->lazyById(200) as $record) {
            $survivor = $record->{$survivorRelation};

            if ($survivor instanceof Model) {
                $this->adjustSurvivingCounter($survivor, $record->type, $survivorRelation);
            }

            $record->forceDelete();
            PreferenceRemoved::dispatch($record);
            $removed++;
        }

        // Already-inactive rows have nothing left to roll back; drop them with the model.
        $model::onlyTrashed()->where($typeColumn, $morphClass)->where($idColumn, $id)->forceDelete();

        return $removed;
    }

    /** Roll back only the side that still exists: the deleted side's counters go away with it. */
    private function adjustSurvivingCounter(Model $survivor, string $type, string $survivorRelation): void
    {
        if ($type === self::VIEW) {
            return;
        }

        if ($type === self::LIKE) {
            if ($survivorRelation === 'preferenceable') {
                $this->adjustCounter($survivor, 'like_num', -1);
            }

            return;
        }

        if ($type === self::FOLLOW) {
            $column = $survivorRelation === 'preferencer' ? 'follow_num' : 'followed_num';

            $this->adjustCounter($survivor, $column, -1);
        }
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
        $dataSpace = $this->dataSpaceOf($target);

        $record = new $model;
        $record->dedupe_key = $key;
        $record->team_id = current_tenant()?->getKey();
        $record->site = $dataSpace['site'];
        $record->partition = $dataSpace['partition'];
        $record->type = $type;
        $record->last_occurred_at = now();
        $record->preferencer()->associate($actor);
        $record->preferenceable()->associate($target);
        $record->save();

        return $record;
    }

    /**
     * Data space of the interacted subject: its own site/partition when the row
     * carries them, otherwise the site of the current request.
     *
     * @return array{site: string, partition: string}
     */
    private function dataSpaceOf(Model $target): array
    {
        $site = $target->getAttribute('site');
        $partition = $target->getAttribute('partition');

        if (filled($site)) {
            return ['site' => (string) $site, 'partition' => (string) ($partition ?: 'main')];
        }

        return [
            'site' => (string) app(SiteContext::class)->requireSite()->key,
            'partition' => 'main',
        ];
    }

    /** Roll back only the sides that still exist; a physically deleted side has no counter left to update. */
    private function adjustRemovedCounters(?Model $target, ?Model $actor, string $type): void
    {
        if ($type === self::VIEW) {
            return;
        }

        if ($type === self::LIKE) {
            if ($target instanceof Model) {
                $this->adjustCounter($target, 'like_num', -1);
            }

            return;
        }

        if ($type === self::FOLLOW) {
            if ($actor instanceof Model) {
                $this->adjustCounter($actor, 'follow_num', -1);
            }

            if ($target instanceof Model) {
                $this->adjustCounter($target, 'followed_num', -1);
            }
        }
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
            $this->adjustCounter($target, 'like_num', $direction);

            return;
        }

        if ($type === self::FOLLOW) {
            $this->adjustCounter($actor, 'follow_num', $direction);
            $this->adjustCounter($target, 'followed_num', $direction);
        }
    }

    /** Counters on soft-deleted models are still live; never let the SoftDeletingScope hide the row. */
    private function adjustCounter(Model $model, string $field, int $direction): void
    {
        $model->newQuery()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->whereKey($model->getKey())
            ->incrementJson("counter->{$field}", $direction);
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

    private function assertPersisted(Model $model, string $role): void
    {
        if (! $model->exists || $model->getKey() === null) {
            throw new PreferenceException("The {$role} model must be persisted before an interaction is recorded.");
        }
    }

    /** New interactions require a live subject; soft-deleted subjects may only be cancelled. */
    private function assertInteractable(Model $model, string $role): void
    {
        $this->assertPersisted($model, $role);

        if (SupportUtils::isTrashed($model)) {
            throw new PreferenceException("The {$role} model no longer exists.");
        }
    }

    private function assertCounterColumn(Model $model, string $role): void
    {
        $connection = $model->getConnectionName();
        $table = $model->getTable();
        $cacheKey = ($connection ?? 'default') . '.' . $table;

        self::$counterColumns[$cacheKey] ??= Schema::connection($connection)->hasColumn($table, 'counter');

        if (! self::$counterColumns[$cacheKey]) {
            $modelClass = $model::class;

            throw new PreferenceException("The {$role} model [{$modelClass}] needs a JSON `counter` column.");
        }
    }

    private function isDuplicateError(QueryException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $sqlState = (string) ($e->errorInfo[0] ?? '');

        return $code === 1062
            || $sqlState === '23505'
            || str_contains($e->getMessage(), 'UNIQUE constraint failed');
    }
}
