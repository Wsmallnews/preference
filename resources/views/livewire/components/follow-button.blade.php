<span class="contents">
    @if (! $isSelf)
        <x-sn-support::button
            type="button"
            size="sm"
            :variant="$following ? 'primary' : 'ghost-primary'"
            :icon="\Filament\Support\Icons\Heroicon::OutlinedUserPlus"
            wire:click="snToggle"
            wire:loading.attr="disabled"
        >
            <span>{{ $following ? __('sn-preference::preference.button.following') : __('sn-preference::preference.button.follow') }}</span>
            @if ($showCount)
                <span class="sn-tip-text">{{ $count }}</span>
            @endif
        </x-sn-support::button>
    @endif
</span>