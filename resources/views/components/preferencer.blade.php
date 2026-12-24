@props([
    'preference' => null,
    'preferencer' => null,
    'contained' => false,
    'hasLink' => false,
    'embedded' => false,
    'href' => null,
    'clickEvent' => null,
    'clickPayload' => [],
    'compact' => false,
])

@php
    use Filament\Support\Icons\Heroicon;
    use Wsmallnews\Support\Contracts\HasSnIdentifiable;
    use Wsmallnews\Preference\Exceptions\PreferenceException;

    if ($preferencer !== null && ! $preferencer instanceof HasSnIdentifiable) {
        throw new PreferenceException(get_class($preferencer) . ' model must implement `\Wsmallnews\Support\Contracts\HasSnIdentifiable` interface.');
    }

    $missing = $preferencer === null;
    $resolvedClickEvent = $clickEvent ?? ($preference !== null ? 'sn-preference-preferencer-click' : null);
    $resolvedClickPayload = $clickPayload !== [] ? $clickPayload : ($preference !== null ? ['preference' => $preference->id] : []);
@endphp

<x-sn-preference::entity-row
    :model="$preferencer"
    :contained="$contained"
    :has-link="$hasLink"
    :embedded="$embedded"
    :href="$href"
    :click-event="$resolvedClickEvent"
    :click-payload="$resolvedClickPayload"
    :compact="$compact"
>
    <x-slot:media>
        <div @class([
            'rounded-full shrink-0 overflow-hidden bg-gray-100 dark:bg-gray-800',
            'w-12 h-12' => ! $compact,
            'w-8 h-8' => $compact,
        ])>
            @if (! $missing && $preferencer->getSnAvatarUrl())
                <img class="w-full h-full object-cover" src="{{ files_url($preferencer->getSnAvatarUrl()) }}" alt="{{ $preferencer->getSnName() }}" />
            @else
                <div class="sn-image-placeholder">
                    <x-filament::icon :icon="Heroicon::OutlinedUser" class="w-full h-full" aria-hidden="true" />
                </div>
            @endif
        </div>
    </x-slot:media>

    <x-slot:title>
        @if (! $missing)
            <span @class([
                'sn-content-text',
                'text-sm' => $compact,
            ])>
                {{ $preferencer->getSnName() }}
            </span>
        @endif
    </x-slot:title>

    @isset($badge)
        <x-slot:badge>{{ $badge }}</x-slot:badge>
    @endisset

    @isset($extra)
        <x-slot:extra>{{ $extra }}</x-slot:extra>
    @endisset

    @isset($meta)
        <x-slot:meta>{{ $meta }}</x-slot:meta>
    @endisset
</x-sn-preference::entity-row>