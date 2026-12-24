<?php

namespace Wsmallnews\Preference\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Wsmallnews\Preference\Exceptions\PreferenceException;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;
use Wsmallnews\Support\Contracts\HasSnSubject;

/** Builds morph-to-many relations over preference rows for any contract-implementing model. */
trait InteractsWithActorModels
{
    /** Actors of an arbitrary identifiable model that interacted with this subject. */
    public function actorsFor(string $actorModel, string $type): MorphToMany
    {
        $this->assertModelContract($actorModel, HasSnIdentifiable::class, 'Actor');

        return $this->subjectActors($actorModel, $type);
    }

    /** Subjects of an arbitrary subject model that this actor interacted with. */
    public function subjectsFor(string $subjectModel, string $type): MorphToMany
    {
        $this->assertModelContract($subjectModel, HasSnSubject::class, 'Subject');

        return $this->actorSubjects($subjectModel, $type);
    }

    protected function subjectActors(string $actorModel, string $type): MorphToMany
    {
        return $this->forCurrentTenant($this->morphToMany(
            $actorModel,
            'preferenceable',
            app(Utils::getPreferenceModel())->getTable(),
            'preferenceable_id',
            'preferencer_id'
        ))
            ->wherePivot('preferencer_type', '=', (new $actorModel)->getMorphClass())
            ->wherePivot('type', '=', $type)
            ->withPivot('preferencer_type', 'options')
            ->withTimestamps();
    }

    protected function actorSubjects(string $subjectModel, string $type): MorphToMany
    {
        return $this->forCurrentTenant($this->morphToMany(
            $subjectModel,
            'preferencer',
            app(Utils::getPreferenceModel())->getTable(),
            'preferencer_id',
            'preferenceable_id'
        ))
            ->wherePivot('preferenceable_type', '=', (new $subjectModel)->getMorphClass())
            ->wherePivot('type', '=', $type)
            ->withPivot('preferenceable_type', 'options')
            ->withTimestamps();
    }

    /**
     * Tenant axis of the joined records: the pivot is filtered by the same rule the
     * model scope applies (site mode / panel tenancy / fail closed), so a shared
     * actor never pulls another tenant's rows into a list.
     */
    private function forCurrentTenant(MorphToMany $relation): MorphToMany
    {
        $model = Utils::getPreferenceModel();
        $table = (new $model)->getTable();

        return $relation->whereIn("{$table}.id", $model::query()->tenant()->select("{$table}.id"));
    }

    protected function assertModelContract(string $model, string $contract, string $role): void
    {
        if (! is_a($model, Model::class, true) || ! is_a($model, $contract, true)) {
            throw new PreferenceException("{$role} model [{$model}] must be an Eloquent model implementing {$contract}.");
        }
    }
}
