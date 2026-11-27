@php
    $href = $component->routeName('detail') ? fn ($record) => $component->routeUrl('detail', $record) : null;

    // Resolved here: inside the slots below $component is the slot's own component.
    $anchor = $component->anchor();

    $heading = match ($anchor) {
        'preferencer' => $component->getProperty('heading', __("sn-preference::preference.components.{$labelKey}_title_user")),
        'preferenceable' => $component->getProperty('heading', __("sn-preference::preference.components.{$labelKey}_title_subject")),
        default => $component->getProperty('heading', __("sn-preference::preference.components.{$labelKey}_title")),
    };

    $selectAllLabel = count($selected) === $records->count() && $records->count() > 0
        ? __('sn-preference::preference.action.deselect_all')
        : __('sn-preference::preference.action.select_all');

    $showMutualBadge = $showMutualBadge ?? false;
@endphp

<div class="sn-preference-list w-full @container">
    <div @class(['w-full', 'sn-container overflow-hidden' => $contained])>
        @if ($component->isManageable() && $manageMode)
            <div class="sn-list-header sn-list-header-muted">
                <button wire:click="toggleSelectAll"
                    class="sn-tip-text flex items-center gap-1 hover:text-gray-700 dark:hover:text-gray-300 sn-transition-colors">
                    <x-filament::icon icon="heroicon-m-list-bullet" class="size-4" />
                    {{ $selectAllLabel }}
                </button>
                <h3 class="sn-h3-text">{{ $heading }}</h3>
                <button wire:click="toggleManageMode"
                    class="sn-btn sn-btn-sm sn-btn-ghost-primary">
                    {{ __('sn-preference::preference.action.done') }}
                </button>
            </div>
        @else
            <div class="sn-list-header">
                <h3 class="sn-h3-text">{{ $heading }}</h3>
                <div class="flex items-center gap-3">
                    <span class="sn-tip-text flex items-center gap-1">
                        <x-filament::icon :icon="$icon" class="size-4" />
                        <span>{{ $component->getCount() }}</span>
                    </span>
                    @if ($component->isManageable())
                        <button wire:click="toggleManageMode"
                            class="sn-btn sn-btn-sm sn-btn-ghost-primary">
                            {{ __('sn-preference::preference.action.manage') }}
                        </button>
                    @endif
                </div>
            </div>
        @endif

        @if ($records->isNotEmpty())
            <x-sn-support::paginators.container
                class="w-full"
                :page-type="$pageType"
                :page-info="$pageInfo"
                :paginator-link="$paginatorLink"
                :page-name="$pageName"
            >
                @foreach ($records as $preference)
                    @php
                        $followedAt = $preference->options['followed_at'] ?? null;
                    @endphp

                    <div @class([
                        'sn-hover sn-link sn-list-row flex items-center gap-3 sn-transition-colors',
                        'sn-active' => $manageMode && $component->isSelected($preference->id),
                    ])
                        @if ($manageMode)
                            wire:click="toggleItem({{ $preference->id }})"
                        @endif
                    >
                        @if ($manageMode)
                            <input type="checkbox"
                                wire:click="toggleItem({{ $preference->id }})"
                                @checked($component->isSelected($preference->id))
                                class="w-5 h-5 rounded border-gray-300 text-primary-600 accent-primary-600 focus:ring-primary-500 shrink-0 cursor-pointer">
                        @endif

                        <div class="flex-1 min-w-0">
                            @if ($anchor === 'preferenceable')
                                <x-sn-preference::preferencer
                                    :preference="$preference"
                                    :preferencer="$preference->preferencer"
                                    :has-link="$manageMode ? false : true"
                                    :href="$href"
                                    :embedded="true"
                                />
                            @elseif ($anchor === 'preferencer')
                                <x-sn-preference::preferenceable
                                    :preference="$preference"
                                    :preferenceable="$preference->preferenceable"
                                    :has-link="$manageMode ? false : true"
                                    :href="$href"
                                    :embedded="true"
                                />
                            @else
                                <x-sn-preference::preference
                                    :preference="$preference"
                                    :has-link="$manageMode ? false : true"
                                    :href="$href"
                                    :embedded="true"
                                />
                            @endif

                            @if ($showMutualBadge && filled($followedAt))
                                <span class="sn-badge sn-badge-warning text-[10px]">{{ __('sn-preference::preference.widget.mutual_follow') }}</span>
                                <span class="sn-tip-text">{{ $followedAt }} {{ __('sn-preference::preference.widget.mutual_follow') }}</span>
                            @endif
                        </div>

                        @if ($manageMode && $component->isManageable())
                            <div class="shrink-0" @click.stop>
                                {{ ($component->{$itemAction}())(['key' => $preference->id]) }}
                            </div>
                        @endif
                    </div>
                @endforeach
            </x-sn-support::paginators.container>

            @if ($manageMode)
                <div class="sn-list-footer sticky bottom-0 justify-between rounded-b-(--sn-radius-card)">
                    <button wire:click="toggleSelectAll"
                        class="sn-tip-text flex items-center gap-1 hover:text-gray-700 dark:hover:text-gray-300 sn-transition-colors">
                        <x-filament::icon icon="heroicon-m-list-bullet" class="size-4" />
                        {{ $selectAllLabel }}
                    </button>
                    <span class="sn-tip-text">
                        {{ __('sn-preference::preference.action.selected_count', ['count' => $component->getSelectedCount()]) }}
                    </span>
                    {{ $component->{$batchAction}() }}
                </div>
            @endif
        @else
            {{-- Resolve before the tag: inside its attribute list $component is the empty state itself --}}
            @php
                $emptyLabel = $component->getEmptyLabel();
                $emptyTipLabel = $component->getEmptyTipLabel();
            @endphp

            <x-sn-support::empty
                :contained="false"
                :icon="$icon"
                icon-color="gray"
                :heading="$emptyLabel"
                :description="$emptyTipLabel"
            />
        @endif
    </div>

    <x-filament-actions::modals />
</div>
