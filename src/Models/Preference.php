<?php

namespace Wsmallnews\Preference\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Wsmallnews\Support\Models\SupportModel;
use Wsmallnews\Support\Support\Utils as SupportUtils;

class Preference extends SupportModel
{
    use SoftDeletes;

    protected $table = 'sn_preferences';

    protected $casts = [
        'options' => 'json',
        'last_occurred_at' => 'datetime',
    ];

    /** Every creation path gets a key, so the unique index always applies. */
    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            if (blank($record->dedupe_key)) {
                $record->dedupe_key = static::dedupeKeyFor(
                    $record->team_id,
                    $record->type,
                    $record->preferencer_type,
                    $record->preferencer_id,
                    $record->preferenceable_type,
                    $record->preferenceable_id,
                );
            }
        });
    }

    /**
     * The scope pair is left out on purpose: it is the subject's partition at
     * write time, not part of who interacted with what.
     */
    public static function dedupeKeyFor(
        mixed $tenantId,
        mixed $type,
        mixed $actorType,
        mixed $actorId,
        mixed $targetType,
        mixed $targetId,
    ): string {
        return hash('sha256', implode('|', [
            $tenantId ?? 0,
            $type ?? '',
            $actorType ?? '',
            $actorId ?? 0,
            $targetType ?? '',
            $targetId ?? 0,
        ]));
    }

    public function scopeWithType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeWithPreferencer($query, $preferencer)
    {
        return $query->where('preferencer_type', $preferencer->getMorphClass())
            ->where('preferencer_id', $preferencer->getKey());
    }

    public function scopeWithPreferenceable($query, $preferenceable)
    {
        return $query->where('preferenceable_type', $preferenceable->getMorphClass())
            ->where('preferenceable_id', $preferenceable->getKey());
    }

    public function scopeWithPreferenceType($query, $preferenceable)
    {
        $preferenceType = is_object($preferenceable)
            ? $preferenceable->getMorphClass()
            : app($preferenceable)->getMorphClass();

        return $query->where('preferenceable_type', $preferenceType);
    }

    public function scopeLatestOccurred($query)
    {
        return $query->orderByDesc('last_occurred_at');
    }

    public function preferencer(): MorphTo
    {
        return $this->morphTo();
    }

    public function preferenceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(SupportUtils::getTenantModel());
    }
}
