<?php

namespace Wsmallnews\Preference\Models\Concerns;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Viewable;
use Wsmallnews\Preference\Models\Concerns\Preferencer\Follower;
use Wsmallnews\Preference\Models\Concerns\Preferencer\Liker;
use Wsmallnews\Preference\Models\Concerns\Preferencer\Viewer;
use Wsmallnews\Preference\Support\Utils;
use Wsmallnews\Support\Features\Site\SiteContext;

/** Cleans up preference records once a model on either side of an interaction is physically deleted. */
trait PurgesPreferencesOnDelete
{
    public static function bootPurgesPreferencesOnDelete(): void
    {
        static::deleted(function (self $model): void {
            $traits = class_uses_recursive($model);

            // Soft-deleting a subject or an actor keeps its preferences: the rows
            // stay visible and cancellable until the model is force deleted.
            if (in_array(SoftDeletes::class, $traits, true) && ! $model->isForceDeleting()) {
                return;
            }

            $enabled = app(SiteContext::class)->preferredFrontend()?->getOption(
                'cascade_delete.preference.' . $model->getMorphClass(),
                (bool) Utils::getConfig('cascade_delete', true)
            ) ?? (bool) Utils::getConfig('cascade_delete', true);

            if (! $enabled) {
                return;
            }

            $purgeSubject = array_intersect([Likeable::class, Followable::class, Viewable::class], $traits) !== [];
            $purgeActor = array_intersect([Liker::class, Follower::class, Viewer::class], $traits) !== [];

            if (! $purgeSubject && ! $purgeActor) {
                return;
            }

            $write = function () use ($model, $purgeSubject, $purgeActor): void {
                $recorder = app(InteractionRecorder::class);

                if ($purgeSubject) {
                    $recorder->purgeForSubject($model);
                }

                if ($purgeActor) {
                    $recorder->purgeForActor($model);
                }
            };

            DB::transactionLevel() > 0 ? $write() : DB::transaction($write, 3);
        });
    }
}
