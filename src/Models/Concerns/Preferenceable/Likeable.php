<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferenceable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Support\Utils;

trait Likeable
{
    use InteractsWithActorModels;

    public function isLikedBy(Model $preferencer): bool
    {
        return $this->likeRecords()
            ->scopeTenant()
            ->withPreferencer($preferencer)
            ->exists();
    }

    /** @param class-string<Model> $actorModel */
    public function likersFor(string $actorModel): MorphToMany
    {
        return $this->actorsFor($actorModel, InteractionRecorder::LIKE);
    }

    public function userLikers(): MorphToMany
    {
        return $this->subjectActors($this->actorModel('user'), InteractionRecorder::LIKE);
    }

    public function memberLikers(): MorphToMany
    {
        return $this->subjectActors($this->actorModel('member'), InteractionRecorder::LIKE);
    }

    public function likeRecords(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferenceable')
            ->withType(InteractionRecorder::LIKE);
    }
}
