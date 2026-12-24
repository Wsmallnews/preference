<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Preference\Models\Concerns\PurgesPreferencesOnDelete;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Follower
{
    use AttachesInteractionStatus;
    use InteractsWithActorModels;
    use PurgesPreferencesOnDelete;

    public function follow(Model $preferenceable): Preference
    {
        $this->assertFollowable($preferenceable);

        if ($preferenceable->is($this)) {
            throw new InvalidArgumentException('Cannot follow yourself.');
        }

        $write = function () use ($preferenceable): Preference {
            $record = app(InteractionRecorder::class)->record($preferenceable, $this, InteractionRecorder::FOLLOW);

            if ($this->isFollowedBackBy($preferenceable)) {
                $now = now()->toDateTimeString();
                $this->updateFollowedAt($record, $now);

                $other = $this->findMutualRecord($preferenceable);
                $other && $this->updateFollowedAt($other, $now);
            }

            return $record;
        };

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    public function unfollow(Model $preferenceable): bool
    {
        $this->assertFollowable($preferenceable);

        $write = function () use ($preferenceable): bool {
            $other = $this->findMutualRecord($preferenceable);
            $other && $this->updateFollowedAt($other, null);

            $own = $this->findFollowRecord($this, $preferenceable);
            $own && $this->updateFollowedAt($own, null);

            return app(InteractionRecorder::class)->remove($preferenceable, $this, InteractionRecorder::FOLLOW);
        };

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    /** Returns whether the follow is active after toggling. */
    public function toggleFollow(Model $preferenceable): bool
    {
        if ($this->isFollowing($preferenceable)) {
            $this->unfollow($preferenceable);

            return false;
        }

        $this->follow($preferenceable);

        return true;
    }

    public function isFollowing(Model $preferenceable): bool
    {
        return $this->follows()
            ->withPreferenceable($preferenceable)
            ->exists();
    }

    public function isMutualFollowed(Model $preferenceable): bool
    {
        return $this->isFollowing($preferenceable) && $this->isFollowedBackBy($preferenceable);
    }

    public function attachFollowStatus(&$preferenceables, ?callable $resolver = null): mixed
    {
        return $this->attachStatus(InteractionRecorder::FOLLOW, $preferenceables, $resolver);
    }

    /** @param class-string<Model> $subjectModel */
    public function followedFor(string $subjectModel): MorphToMany
    {
        return $this->subjectsFor($subjectModel, InteractionRecorder::FOLLOW);
    }

    /** An identity has no data space of its own: reads keep the tenant rule only. */
    public function follows(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferencer')
            ->withAttributes(['type' => InteractionRecorder::FOLLOW])
            ->tenant();
    }

    /** Timestamp the mutual-follow state on the record that carries it. */
    protected function updateFollowedAt(Model $record, ?string $followedAt): void
    {
        $options = $record->options ?? [];

        if ($followedAt === null) {
            unset($options['followed_at']);
        } else {
            $options['followed_at'] = $followedAt;
        }

        $record->options = $options;
        $record->save();
    }

    /** The follow record from one identity to another, if it exists. */
    protected function findFollowRecord(Model $actor, Model $target): ?Preference
    {
        return $actor->follows()
            ->withPreferenceable($target)
            ->first();
    }

    /** Only a target that acts itself can hold the reverse follow record. */
    protected function findMutualRecord(Model $target): ?Preference
    {
        return method_exists($target, 'follows') ? $this->findFollowRecord($target, $this) : null;
    }

    /** Only a target that acts itself can follow back; a post never does. */
    private function isFollowedBackBy(Model $preferenceable): bool
    {
        return method_exists($preferenceable, 'isFollowing') && $preferenceable->isFollowing($this);
    }

    private function assertFollowable(Model $preferenceable): void
    {
        if (! in_array(Followable::class, class_uses_recursive($preferenceable))) {
            throw new InvalidArgumentException('The preferenceable model must use the Followable trait.');
        }
    }
}
