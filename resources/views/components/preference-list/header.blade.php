@props([
    'list',
    'heading',
    'icon',
    'manageMode' => false,
])

@php
    $iconEnum = \Filament\Support\Icons\Heroicon::OutlinedListBullet;

    $selectAllLabel = count($list->selected) === count($list->loadedIds) && count($list->loadedIds) > 0
        ? __('sn-preference::preference.action.deselect_all')
        : __('sn-preference::preference.action.select_all');
@endphp

@if ($list->isManageable() && $manageMode)
    <div class="sn-list-header sn-list-header-muted">
        <button wire:click="toggleSelectAll"
            class="sn-tip-text sn-hover flex items-center gap-1 sn-transition-colors">
            <x-filament::icon :icon="$iconEnum" class="size-4" />
            {{ $selectAllLabel }}
        </button>

        <h3 class="sn-h3-text">{{ $heading }}</h3>

        <x-sn-support::button variant="ghost-primary" size="sm" wire:click="toggleManageMode">
            {{ __('sn-preference::preference.action.done') }}
        </x-sn-support::button>
    </div>
@else
    <div class="sn-list-header">
        <h3 class="sn-h3-text">{{ $heading }}</h3>

        <div class="flex items-center gap-3">
            <span class="sn-tip-text flex items-center gap-1">
                <x-filament::icon :icon="$icon" class="size-4" />
                <span>{{ $list->getCount }}</span>
            </span>

            @if ($list->isManageable())
                <x-sn-support::button variant="ghost-primary" size="sm" wire:click="toggleManageMode">
                    {{ __('sn-preference::preference.action.manage') }}
                </x-sn-support::button>
            @endif
        </div>
    </div>
@endif