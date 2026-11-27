<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Viewable;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Viewer
{
    use AttachesInteractionStatus;
    use InteractsWithActorModels;

    public function view(Model $preferenceable): Preference
    {
        $this->assertViewable($preferenceable);

        return app(InteractionRecorder::class)->record($preferenceable, $this, InteractionRecorder::VIEW);
    }

    public function hasViewed(Model $preferenceable): bool
    {
        return $this->views()
            ->scopeTenant()
            ->withPreferenceable($preferenceable)
            ->exists();
    }

    public function deleteView(Model $preferenceable): bool
    {
        $this->assertViewable($preferenceable);

        return app(InteractionRecorder::class)->remove($preferenceable, $this, InteractionRecorder::VIEW);
    }

    /**
     * Browsing footprint, newest interaction first. view_num is never decremented.
     * A scopeable narrows it to one partition; the pair is the caller's to pass.
     *
     * @param  array{scope_type: string, scope_id: int}|null  $scopeable
     */
    public function footprints(?string $subjectType = null, ?array $scopeable = null): Builder
    {
        // Start from the builder: a relation forwards chained calls but returns itself.
        return $this->views()->getQuery()
            ->scopeTenant()
            ->when(filled($scopeable), fn (Builder $query) => $query->forScopeable($scopeable))
            ->when(filled($subjectType), fn (Builder $query) => $query->withPreferenceType($subjectType))
            ->with(['preferenceable'])
            ->latestOccurred();
    }

    /** Clears the footprint of every partition the actor browsed in this tenant. */
    public function clearAllViews(string $preferenceType): int
    {
        return $this->views()
            ->scopeTenant()
            ->withPreferenceType($preferenceType)
            ->delete();
    }

    public function clearScopeableViews(array $scopeable, string $preferenceType): int
    {
        return $this->views()
            ->withPreferenceType($preferenceType)
            ->forScopeable($scopeable)
            ->delete();
    }

    public function attachViewStatus(&$preferenceables, ?callable $resolver = null): mixed
    {
        return $this->attachStatus(InteractionRecorder::VIEW, $preferenceables, $resolver);
    }

    /** @param class-string<Model> $actorModel */
    public function viewedFor(string $actorModel): MorphToMany
    {
        return $this->subjectsFor($actorModel, InteractionRecorder::VIEW);
    }

    public function viewedUsers(): MorphToMany
    {
        return $this->actorSubjects($this->actorModel('user'), InteractionRecorder::VIEW);
    }

    public function viewedMembers(): MorphToMany
    {
        return $this->actorSubjects($this->actorModel('member'), InteractionRecorder::VIEW);
    }

    public function views(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferencer')
            ->withAttributes(['type' => InteractionRecorder::VIEW]);
    }

    private function assertViewable(Model $preferenceable): void
    {
        if (! in_array(Viewable::class, class_uses_recursive($preferenceable))) {
            throw new InvalidArgumentException('The preferenceable model must use the Viewable trait.');
        }
    }
}
