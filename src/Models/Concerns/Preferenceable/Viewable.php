<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferenceable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Viewable
{
    use InteractsWithActorModels;

    /** Anonymous views only increment view_num; no state row is written. */
    public function markViewed(?Model $preferencer = null): ?Preference
    {
        $recorder = app(InteractionRecorder::class);

        if ($preferencer === null) {
            $recorder->recordAnonymousView($this);

            return null;
        }

        return $recorder->record($this, $preferencer, InteractionRecorder::VIEW);
    }

    public function isViewedBy(Model $preferencer): bool
    {
        return $this->viewRecords()
            ->scopeTenant()
            ->withPreferencer($preferencer)
            ->exists();
    }

    /** @param class-string<Model> $actorModel */
    public function viewersFor(string $actorModel): MorphToMany
    {
        return $this->actorsFor($actorModel, InteractionRecorder::VIEW);
    }

    public function userViewers(): MorphToMany
    {
        return $this->subjectActors($this->actorModel('user'), InteractionRecorder::VIEW);
    }

    public function memberViewers(): MorphToMany
    {
        return $this->subjectActors($this->actorModel('member'), InteractionRecorder::VIEW);
    }

    public function viewRecords(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferenceable')
            ->withType(InteractionRecorder::VIEW);
    }
}
