<?php

namespace Wsmallnews\Preference\Models\Concerns\Preferenceable;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\DB;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\InteractsWithActorModels;
use Wsmallnews\Preference\Models\Concerns\PurgesPreferencesOnDelete;
use Wsmallnews\Preference\Models\Preference;
use Wsmallnews\Preference\Support\Utils;

trait Viewable
{
    use InteractsWithActorModels;
    use PurgesPreferencesOnDelete;

    /** Anonymous views only increment view_num; no state row is written. */
    public function markViewed(?Model $preferencer = null): ?Preference
    {
        $recorder = app(InteractionRecorder::class);

        if ($preferencer === null) {
            $write = fn () => $recorder->recordAnonymousView($this);

            DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);

            return null;
        }

        $write = fn (): Preference => $recorder->record($this, $preferencer, InteractionRecorder::VIEW);

        return DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
    }

    public function isViewedBy(Model $preferencer): bool
    {
        return $this->viewRecords()
            ->withPreferencer($preferencer)
            ->exists();
    }

    /** @param class-string<Model> $actorModel */
    public function viewersFor(string $actorModel): MorphToMany
    {
        return $this->actorsFor($actorModel, InteractionRecorder::VIEW);
    }

    /** The subject anchors its own records: only the tenant rule applies. */
    public function viewRecords(): MorphMany
    {
        return $this->morphMany(Utils::getPreferenceModel(), 'preferenceable')
            ->withType(InteractionRecorder::VIEW)
            ->tenant();
    }
}
