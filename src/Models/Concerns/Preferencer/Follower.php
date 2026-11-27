<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Follower
{
    use AttachesInteractionStatus;
    use InteractsWithActorModels;

    public function follow(Model $preferenceable): Preference
    {
        $this->assertFollowable($preferenceable);

        if ($preferenceable->is($this)) {
            throw new InvalidArgumentException('Cannot follow yourself.');
        }

        $record = app(InteractionRecorder::class)->record($preferenceable, $this, InteractionRecorder::FOLLOW);

        if ($this->isFollowedBackBy($preferenceable)) {
            $this->updateFollowedAt($preferenceable, now()->toDateTimeString());
        }

        return $record;
    }

    public function unfollow(Model $preferenceable): bool
    {
        $this->assertFollowable($preferenceable);

        $removed = app(InteractionRecorder::class)->remove($preferenceable, $this, InteractionRecorder::FOLLOW);

        if ($this->isFollowedBackBy($preferenceable)) {
            $this->updateFollowedAt($preferenceable, null);
        }

        return $removed;
    }

    public function toggleFollow(Model $preferenceable): Preference | bool
    {
        return $this->isFollowing($preferenceable)
            ? $this->unfollow($preferenceable)
            : $this->follow($preferenceable);
    }

    public function isFollowing(Model $preferenceable): bool
    {
        return $this->follows()
            ->scopeTenant()
            ->withPreferenceable($preferenceable)
            ->exists();
    }

    public function isMutualFollowed(Model $preferenceable): bool
    {
        return $this->isFollowing($preferenceable) && $this->isFollowedBackBy($preferenceable);
    }

    /** Timestamp the mutual-follow state on the other side's follow record. */
    protected function updateFollowedAt(Model $target, ?string $followedAt): void
    {
        $record = $target->follows()
            ->scopeTenant()
            ->withPreferenceable($this)
            ->first();

        if ($record === null) {
            return;
        }

        $options = $record->options ?? [];

        if ($followedAt === null) {
            unset($options['followed_at']);
        } else {
            $options['followed_at'] = $followedAt;
        }

        $record->options = $options;
        $record->save();
    }

    public function attachFollowStatus(&$preferenceables, ?callable $resolver = null): mixed
    {
        return $this->attachStatus(InteractionRecorder::FOLLOW, $preferenceables, $resolver);
    }

    /** @param class-string<Model> $actorModel */
    public function followedFor(string $actorModel): MorphToMany
    {
        return $this->subjectsFor($actorModel, InteractionRecorder::FOLLOW);
    }

    public function followingUsers(): MorphToMany
    {
        return $this->actorSubjects($this->actorModel('user'), InteractionRecorder::FOLLOW);
    }

    public function followingMembers(): MorphToMany
    {
        return $this->actorSubjects($this->actorModel('member'), InteractionRecorder::FOLLOW);
    }

    public function followingUserCount(): int
    {
        return $this->followingUsers()->count();
    }

    public function followingMemberCount(): int
    {
        return $this->followingMembers()->count();
    }

    public function follows(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferencer')
            ->withAttributes(['type' => InteractionRecorder::FOLLOW]);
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
