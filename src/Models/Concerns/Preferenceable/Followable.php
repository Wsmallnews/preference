<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferenceable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\PurgesPreferencesOnDelete;
use Wsmallnews\Preference\Support\Utils;

trait Followable
{
    use InteractsWithActorModels;
    use PurgesPreferencesOnDelete;

    public function isFollowedBy(Model $preferencer): bool
    {
        return $this->followRecords()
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

    /** The subject anchors its own records: only the tenant rule applies. */
    public function followRecords(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferenceable')
            ->withType(InteractionRecorder::FOLLOW)
            ->tenant();
    }
}
