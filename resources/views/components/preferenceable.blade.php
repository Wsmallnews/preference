@props([
    'preference' => null,
    'preferenceable' => null,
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
    use Wsmallnews\Support\Contracts\HasSnSubject;
    use Wsmallnews\Preference\Exceptions\PreferenceException;

    if ($preferenceable !== null && ! $preferenceable instanceof HasSnSubject) {
        throw new PreferenceException(get_class($preferenceable) . ' model must implement `\Wsmallnews\Support\Contracts\HasSnSubject` interface.');
    }

    $missing = $preferenceable === null;
    $resolvedClickEvent = $clickEvent ?? ($preference !== null ? 'sn-preference-preferenceable-click' : null);
    $resolvedClickPayload = $clickPayload !== [] ? $clickPayload : ($preference !== null ? ['preference' => $preference->id] : []);
@endphp

<x-sn-preference::entity-row
    :model="$preferenceable"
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
            'shrink-0 overflow-hidden rounded-md bg-gray-100 dark:bg-gray-800',
            'w-12 h-12' => ! $compact,
            'w-8 h-8' => $compact,
        ])>
            @if (! $missing && $preferenceable->getSnSubjectCoverUrl())
                <img class="w-full h-full object-cover" src="{{ media_url($preferenceable->getSnSubjectCoverUrl()) }}" alt="{{ $preferenceable->getSnSubjectTitle() }}" />
            @else
                <div class="sn-image-placeholder rounded-md">
                    <x-filament::icon :icon="Heroicon::OutlinedPhoto" @class(['size-5' => ! $compact, 'size-4' => $compact]) aria-hidden="true" />
                </div>
            @endif
        </div>
    </x-slot:media>

    <x-slot:title>
        @if (! $missing && $preferenceable->getSnSubjectTitle())
            <span @class([
                'sn-content-text sn-truncate',
                'text-sm' => $compact,
            ])>
                {{ $preferenceable->getSnSubjectTitle() }}
            </span>
        @endif
    </x-slot:title>

    <x-slot:description>
        @if (! $missing && $preferenceable->getSnSubjectDescription())
            <span @class([
                'sn-descript-text sn-truncate-2',
                'text-xs' => $compact,
            ])>
                {{ $preferenceable->getSnSubjectDescription() }}
            </span>
        @endif
    </x-slot:description>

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