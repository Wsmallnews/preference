@props([
    'list',
    'preference',
    'href' => null,
    'manageMode' => false,
    'action' => null,
])

@php
    $manageMode = $manageMode && $list->isManageable();
@endphp

<div wire:key="sn-preference-{{ $preference->id }}" @class([
    'sn-hover sn-link sn-list-row flex items-center gap-3 sn-transition-colors',
    'sn-active' => $manageMode && $list->isSelected($preference->id),
])
    @if ($manageMode)
        wire:click="toggleItem({{ $preference->id }})"
    @endif
>
    @if ($manageMode)
        <input type="checkbox"
            wire:click.stop="toggleItem({{ $preference->id }})"
            @checked($list->isSelected($preference->id))
            class="w-5 h-5 rounded border-gray-300 text-primary-600 accent-primary-600 focus:ring-primary-500 shrink-0 cursor-pointer">
    @endif

    <div class="flex-1 min-w-0">
        <x-sn-preference::preference-item
            :list="$list"
            :preference="$preference"
            :href="$href"
            :has-link="! $manageMode"
            :embedded="true"
        />

        @isset($extra)
            {{ $extra }}
        @endisset
    </div>

    @if ($manageMode && $action)
        <div class="shrink-0" @click.stop>
            {{ $action }}
        </div>
    @endif
</div>