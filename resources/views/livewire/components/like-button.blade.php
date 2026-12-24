<x-sn-support::button
    type="button"
    size="sm"
    :variant="$liked ? 'primary' : 'ghost-primary'"
    :icon="\Filament\Support\Icons\Heroicon::OutlinedHeart"
    wire:click="snToggle"
    wire:loading.attr="disabled"
>
    <span>{{ $liked ? __('sn-preference::preference.button.liked') : __('sn-preference::preference.button.like') }}</span>
    @if ($showCount)
        <span class="sn-tip-text">{{ $count }}</span>
    @endif
</x-sn-support::button>