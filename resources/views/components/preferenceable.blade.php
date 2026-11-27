@props([
    'preference',
    'preferenceable',
    'contained' => false,
    'hasLink' => false,
    'embedded' => false,
    'href' => null,
])

@php
    use Filament\Support\Icons\Heroicon;
    use Wsmallnews\Support\Contracts\HasSnSubject;
    use Wsmallnews\Support\Helpers\FilamentModelHelper;
    use Wsmallnews\Preference\Exceptions\PreferenceException;

    use function Filament\Support\generate_href_html;

    if (! $preferenceable instanceof HasSnSubject) {
        throw new PreferenceException(get_class($preferenceable) . ' model must implement `\Wsmallnews\Support\Contracts\HasSnSubject` interface.');
    }

    // The caller passes the href as a string or closure; without it no link is rendered.
    $rawHrefUrl = $href instanceof \Closure ? $href($preferenceable) : $href;

    // In a panel, fall back to the resource URL.
    if (blank($rawHrefUrl) && is_in_panel()) {
        $rawHrefUrl = FilamentModelHelper::getUrl($preferenceable);
    }

    $href = $rawHrefUrl ? (string) $rawHrefUrl : '';
    $tag = ($hasLink && $href !== '') ? 'a' : 'div';

    $timeLabel = match ($preference->type) {
        'follow' => __('sn-preference::preference.widget.followed_at', ['time' => $preference->created_at->diffForHumans()]),
        'like' => __('sn-preference::preference.widget.liked_at', ['time' => $preference->created_at->diffForHumans()]),
        default => __('sn-preference::preference.widget.viewed_at', ['time' => $preference->created_at->diffForHumans()]),
    };
@endphp

<{{ $tag }}
    {{
        $attributes->class([
            'sn-container p-4' => $contained,
            'sn-hover sn-link' => $hasLink && ! $embedded,
            'flex items-center gap-4 justify-between group',
        ])
    }}
    {{ ($tag === 'a') ? generate_href_html($href) : '' }}
    @if ($hasLink && $href === '')
        wire:click.stop="$dispatch('sn-preference-preferenceable-click', { preference: {{ $preference->id }} })"
    @endif
>
    <div class="w-12 h-12 shrink-0 overflow-hidden rounded-md bg-gray-100 dark:bg-gray-800">
        @if ($preferenceable->getSnSubjectCoverUrl())
            <img class="w-full h-full object-cover" src="{{ files_url($preferenceable->getSnSubjectCoverUrl()) }}" alt="{{ $preferenceable->getSnSubjectTitle() }}" />
        @else
            <div class="sn-image-placeholder rounded-md">
                <x-filament::icon :icon="Heroicon::Photo" class="size-5" aria-hidden="true" />
            </div>
        @endif
    </div>

    <div class="flex flex-col grow gap-1 min-w-0">
        <div class="flex items-center gap-2">
            @if ($preferenceable->getSnSubjectTitle())
                <span class="sn-content-text sn-truncate">
                    {{ $preferenceable->getSnSubjectTitle() }}
                </span>
            @endif

            @isset($badge)
                {{ $badge }}
            @endisset
        </div>

        @if ($preferenceable->getSnSubjectDescription())
            <span class="sn-descript-text sn-truncate-2">
                {{ $preferenceable->getSnSubjectDescription() }}
            </span>
        @endif

        @isset($extra)
            <div class="sn-tip-text">
                {{ $extra }}
            </div>
        @endisset
    </div>

    <div class="flex items-center gap-2 shrink-0">
        @isset($meta)
            {{ $meta }}
        @else
            <div class="sn-tip-text shrink-0">
                {{ $timeLabel }}
            </div>
            @if ($hasLink)
                <div class="sn-gray-text shrink-0 hidden group-hover:block">
                    <x-filament::icon :icon="Heroicon::ChevronRight" class="size-5" aria-hidden="true" />
                </div>
            @endif
        @endisset
    </div>
</{{ $tag }}>
