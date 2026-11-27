<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Liker
{
    use AttachesInteractionStatus;
    use InteractsWithActorModels;

    public function like(Model $preferenceable): Preference
    {
        $this->assertLikeable($preferenceable);

        return app(InteractionRecorder::class)->record($preferenceable, $this, InteractionRecorder::LIKE);
    }

    public function unlike(Model $preferenceable): bool
    {
        $this->assertLikeable($preferenceable);

        return app(InteractionRecorder::class)->remove($preferenceable, $this, InteractionRecorder::LIKE);
    }

    public function toggleLike(Model $preferenceable): Preference | bool
    {
        return $this->hasLiked($preferenceable)
            ? $this->unlike($preferenceable)
            : $this->like($preferenceable);
    }

    public function hasLiked(Model $preferenceable): bool
    {
        return $this->likes()
            ->scopeTenant()
            ->withPreferenceable($preferenceable)
            ->exists();
    }

    public function attachLikeStatus(&$preferenceables, ?callable $resolver = null): mixed
    {
        return $this->attachStatus(InteractionRecorder::LIKE, $preferenceables, $resolver);
    }

    /** @param class-string<Model> $actorModel */
    public function likedFor(string $actorModel): MorphToMany
    {
        return $this->subjectsFor($actorModel, InteractionRecorder::LIKE);
    }

    public function likedUsers(): MorphToMany
    {
        return $this->actorSubjects($this->actorModel('user'), InteractionRecorder::LIKE);
    }

    public function likedMembers(): MorphToMany
    {
        return $this->actorSubjects($this->actorModel('member'), InteractionRecorder::LIKE);
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferencer')
            ->withAttributes(['type' => InteractionRecorder::LIKE]);
    }

    private function assertLikeable(Model $preferenceable): void
    {
        if (! in_array(Likeable::class, class_uses_recursive($preferenceable))) {
            throw new InvalidArgumentException('The preferenceable model must use the Likeable trait.');
        }
    }
}
