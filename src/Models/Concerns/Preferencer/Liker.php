<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferencer;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Preference\Models\Concerns\PurgesPreferencesOnDelete;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Liker
{
    use AttachesInteractionStatus;
    use InteractsWithActorModels;
    use PurgesPreferencesOnDelete;

    public function like(Model $preferenceable): Preference
    {
        $this->assertLikeable($preferenceable);

        $write = fn (): Preference => app(InteractionRecorder::class)->record($preferenceable, $this, InteractionRecorder::LIKE);

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    public function unlike(Model $preferenceable): bool
    {
        $this->assertLikeable($preferenceable);

        $write = fn (): bool => app(InteractionRecorder::class)->remove($preferenceable, $this, InteractionRecorder::LIKE);

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    /** Returns whether the like is active after toggling. */
    public function toggleLike(Model $preferenceable): bool
    {
        if ($this->hasLiked($preferenceable)) {
            $this->unlike($preferenceable);

            return false;
        }

        $this->like($preferenceable);

        return true;
    }

    public function hasLiked(Model $preferenceable): bool
    {
        return $this->likes()
            ->withPreferenceable($preferenceable)
            ->exists();
    }

    public function attachLikeStatus(&$preferenceables, ?callable $resolver = null): mixed
    {
        return $this->attachStatus(InteractionRecorder::LIKE, $preferenceables, $resolver);
    }

    /** @param class-string<Model> $subjectModel */
    public function likedFor(string $subjectModel): MorphToMany
    {
        return $this->subjectsFor($subjectModel, InteractionRecorder::LIKE);
    }

    /** An identity has no data space of its own: reads keep the tenant rule only. */
    public function likes(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferencer')
            ->withAttributes(['type' => InteractionRecorder::LIKE])
            ->tenant();
    }

    private function assertLikeable(Model $preferenceable): void
    {
        if (! in_array(Likeable::class, class_uses_recursive($preferenceable))) {
            throw new InvalidArgumentException('The preferenceable model must use the Likeable trait.');
        }
    }
}
