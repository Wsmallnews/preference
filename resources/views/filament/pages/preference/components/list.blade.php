@php
    // Resolved here: inside the slots below $component is the slot's own component.
    $anchor = $component->anchor();
@endphp

<div class="w-full">
    <div @class([
        'sn-container sn-padded' => $contained,
        'w-full flex flex-col sn-gap',
    ])}>
        <div class="flex items-center justify-between">
            <h3 class="sn-h3-text">
                @if ($anchor === 'preferencer')
                    {{ __("sn-preference::preference.components.{$labelKey}_title_user") }}
                @elseif ($anchor === 'preferenceable')
                    {{ __("sn-preference::preference.components.{$labelKey}_title_subject") }}
                @else
                    {{ __("sn-preference::preference.components.{$labelKey}_title") }}
                @endif
            </h3>
            <div class="flex items-center gap-2 sn-tip-text">
                <x-filament::icon :icon="$icon" class="size-4" />
                <span>{{ $records->count() }}</span>
            </div>
        </div>

        @if ($records->isNotEmpty())
            <x-sn-support::paginators.container
                class="w-full flex flex-col sn-gap"
                :page-type="$pageType"
                :page-info="$pageInfo"
                :paginator-link="$paginatorLink"
                :page-name="$pageName"
            >
                @foreach ($records as $preference)
                    @if ($anchor === 'preferenceable')
                        <x-sn-preference::preferencer :preference="$preference" :preferencer="$preference->preferencer" :has-link="true" contained />
                    @elseif ($anchor === 'preferencer')
                        <x-sn-preference::preferenceable :preference="$preference" :preferenceable="$preference->preferenceable" :has-link="true" contained />
                    @else
                        <x-sn-preference::preference :preference="$preference" :has-link="true" contained />
                    @endif
                @endforeach
            </x-sn-support::paginators.container>
        @else
            {{-- Resolve before the tag: inside the slots $component is the empty state itself --}}
            @php
                $emptyLabel = $component->getEmptyLabel();
                $emptyTipLabel = $component->getEmptyTipLabel();
            @endphp

            <x-filament::empty-state
                :contained="false"
                :icon="$icon"
                icon-color="gray"
            >
                <x-slot name="heading">
                    {{ $emptyLabel }}
                </x-slot>

                <x-slot name="description">
                    {{ $emptyTipLabel }}
                </x-slot>
            </x-filament::empty-state>
        @endif
    </div>
</div>
