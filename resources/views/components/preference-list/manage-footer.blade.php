@props([
    'list',
])

@php
    $iconEnum = \Filament\Support\Icons\Heroicon::OutlinedListBullet;

    $selectAllLabel = count($list->selected) === count($list->loadedIds) && count($list->loadedIds) > 0
        ? __('sn-preference::preference.action.deselect_all')
        : __('sn-preference::preference.action.select_all');
@endphp

<div class="sn-list-footer sticky bottom-0 justify-between rounded-b-(--sn-radius-card)">
    <button wire:click="toggleSelectAll"
        class="sn-tip-text sn-hover flex items-center gap-1 sn-transition-colors">
        <x-filament::icon :icon="$iconEnum" class="size-4" />
        {{ $selectAllLabel }}
    </button>

    <span class="sn-tip-text">
        {{ __('sn-preference::preference.action.selected_count', ['count' => $list->getSelectedCount()]) }}
    </span>

    {{ $batch }}
</div>