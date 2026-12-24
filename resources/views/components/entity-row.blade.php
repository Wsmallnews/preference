@props([
    'model' => null,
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
    use Wsmallnews\Support\Helpers\FilamentModelHelper;
    use Wsmallnews\Support\Support\Utils as SupportUtils;

    use function Filament\Support\generate_href_html;

    $missing = $model === null;
    $deleted = $missing || SupportUtils::isTrashed($model);

    $rawHrefUrl = $deleted ? null : ($href instanceof \Closure ? $href($model) : $href);

    if (blank($rawHrefUrl) && is_in_panel() && ! $deleted) {
        $rawHrefUrl = FilamentModelHelper::getUrl($model);
    }

    $url = $rawHrefUrl ? (string) $rawHrefUrl : '';
    $tag = ($hasLink && ! $deleted && $url !== '') ? 'a' : 'div';
    $dispatchClick = $hasLink && ! $deleted && $url === '' && filled($clickEvent);
@endphp

<{{ $tag }}
    {{
        $attributes->class([
            'sn-container p-4' => $contained,
            'sn-hover sn-link' => $hasLink && ! $embedded && ! $deleted,
            'flex items-center justify-between group',
            'gap-4' => ! $compact,
            'gap-2' => $compact,
        ])
    }}
    {{ ($tag === 'a') ? generate_href_html($url) : '' }}
    @if ($dispatchClick)
        wire:click.stop="$dispatch('{{ $clickEvent }}', {{ json_encode($clickPayload) }})"
    @endif
>
    {{ $media ?? '' }}

    <div @class([
        'flex flex-col grow min-w-0',
        'gap-1' => ! $compact,
        'gap-0.5' => $compact,
    ])>
        <div class="flex items-center gap-2">
            {{ $title ?? '' }}

            @if ($deleted)
                <span @class([
                    'sn-badge sn-badge-gray shrink-0',
                    'text-[10px]' => $compact,
                ])>
                    {{ __('sn-preference::preference.deleted') }}
                </span>
            @endif

            @isset($badge)
                {{ $badge }}
            @endisset
        </div>

        @isset($description)
            {{ $description }}
        @endisset

        @isset($extra)
            <div @class([
                'sn-tip-text',
                'text-[10px]' => $compact,
            ])>
                {{ $extra }}
            </div>
        @endisset
    </div>

    <div class="flex items-center gap-2 shrink-0">
        @isset($meta)
            {{ $meta }}
        @endisset

        @if ($hasLink && ! $deleted)
            <div class="sn-gray-text shrink-0 hidden group-hover:block">
                <x-filament::icon :icon="Heroicon::OutlinedChevronRight" class="size-5" aria-hidden="true" />
            </div>
        @endif
    </div>
</{{ $tag }}>