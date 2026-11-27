<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferenceable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Support\Utils;

trait Followable
{
    use InteractsWithActorModels;

    public function isFollowedBy(Model $preferencer): bool
    {
        return $this->followRecords()
            ->scopeTenant()
            ->withPreferencer($preferencer)
            ->exists();
    }

    public function isMutualFollowedWith(Model $preferencer): bool
    {
        return $this->isFollowedBy($preferencer) && $preferencer->isFollowedBy($this);
    }

    /** @param class-string<Model> $actorModel */
    public function followersFor(string $actorModel): MorphToMany
    {
        return $this->actorsFor($actorModel, InteractionRecorder::FOLLOW);
    }

    public function userFollowers(): MorphToMany
    {
        return $this->subjectActors($this->actorModel('user'), InteractionRecorder::FOLLOW);
    }

    public function memberFollowers(): MorphToMany
    {
        return $this->subjectActors($this->actorModel('member'), InteractionRecorder::FOLLOW);
    }

    public function userFollowerCount(): int
    {
        return $this->userFollowers()->count();
    }

    public function memberFollowerCount(): int
    {
        return $this->memberFollowers()->count();
    }

    public function followRecords(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferenceable')
            ->withType(InteractionRecorder::FOLLOW);
    }
}
