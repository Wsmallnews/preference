@props([
    'preference',
])

@php
    $time = ($preference->last_occurred_at ?? $preference->created_at)->diffForHumans();

    $timeLabel = match ($preference->type) {
        'follow' => __('sn-preference::preference.widget.followed_at', ['time' => $time]),
        'like' => __('sn-preference::preference.widget.liked_at', ['time' => $time]),
        default => __('sn-preference::preference.widget.viewed_at', ['time' => $time]),
    };
@endphp

<div class="sn-tip-text shrink-0">
    {{ $timeLabel }}
</div>