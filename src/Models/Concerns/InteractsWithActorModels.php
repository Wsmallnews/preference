<?php

namespace Wsmallnews\Preference\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Support\ActorRegistry;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;

/** Builds morph-to-many convenience relations without depending on identity packages. */
trait InteractsWithActorModels
{
    /** Actors of an arbitrary identifiable model that interacted with this subject. */
    public function actorsFor(string $actorModel, string $type): MorphToMany
    {
        return $this->subjectActors($this->assertActorModel($actorModel), $type);
    }

    /** Subjects of an arbitrary identifiable model that this actor interacted with. */
    public function subjectsFor(string $actorModel, string $type): MorphToMany
    {
        return $this->actorSubjects($this->assertActorModel($actorModel), $type);
    }

    protected function subjectActors(string $actorModel, string $type): MorphToMany
    {
        return $this->morphToMany(
            $actorModel,
            'preferenceable',
            app(Utils::getPreferenceModel())->getTable(),
            'preferenceable_id',
            'preferencer_id'
        )
            ->wherePivot('preferencer_type', (new $actorModel)->getMorphClass())
            ->wherePivot('type', $type)
            ->withPivot('preferencer_type', 'options')
            ->withTimestamps();
    }

    protected function actorSubjects(string $actorModel, string $type): MorphToMany
    {
        return $this->morphToMany(
            $actorModel,
            'preferenceable',
            app(Utils::getPreferenceModel())->getTable(),
            'preferencer_id',
            'preferenceable_id'
        )
            ->wherePivot('preferenceable_type', (new $actorModel)->getMorphClass())
            ->wherePivot('type', $type)
            ->withPivot('preferenceable_type', 'options')
            ->withTimestamps();
    }

    protected function actorModel(string $key): string
    {
        return ActorRegistry::resolve($key);
    }

    /** @return class-string<Model> */
    protected function assertActorModel(string $model): string
    {
        if (! is_a($model, Model::class, true) || ! is_a($model, HasSnIdentifiable::class, true)) {
            throw new PreferenceException("Actor model [{$model}] must be an Eloquent model implementing HasSnIdentifiable.");
        }

        return $model;
    }
}
