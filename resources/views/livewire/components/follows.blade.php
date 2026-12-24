@php
    use Filament\Support\Icons\Heroicon;

    $heading = $this->snHeading();
    $icon = Heroicon::OutlinedUserGroup;
    $manageMode = $this->manageMode;
    $contained = $this->contained ?? true;
    $href = $this->routeName('detail') ? fn ($record) => $this->routeUrl('detail', $record) : null;
    $emptyHeading = $this->getEmptyLabel();
    $emptyDescription = $this->getEmptyTipLabel();
@endphp

<div class="sn-preference-list w-full @container">
    <div @class(['w-full', 'sn-container overflow-hidden' => $contained])>
        <x-sn-preference::preference-list.header
            :list="$this"
            :heading="$heading"
            :icon="$icon"
            :manage-mode="$manageMode"
        />

        <x-sn-support::pagination :pagination="$pagination" class="w-full">
            @foreach ($records as $preference)
                @php
                    $followedAt = $preference->options['followed_at'] ?? null;
                @endphp

                <x-sn-preference::preference-list.row
                    :list="$this"
                    :preference="$preference"
                    :href="$href"
                    :manage-mode="$manageMode"
                    :action="$manageMode && $this->isManageable() ? ($this->unfollowAction())(['key' => $preference->id]) : null"
                >
                    @if (filled($followedAt))
                        <x-slot:extra>
                            <div class="flex items-center gap-2">
                                <span class="sn-badge sn-badge-warning text-[10px]">{{ __('sn-preference::preference.widget.mutual_follow') }}</span>
                                <span class="sn-tip-text">{{ \Illuminate\Support\Carbon::parse($followedAt)->diffForHumans() }}</span>
                            </div>
                        </x-slot:extra>
                    @endif
                </x-sn-preference::preference-list.row>
            @endforeach

            <x-slot:empty>
                <x-sn-support::empty
                    :contained="false"
                    :icon="$icon"
                    icon-color="gray"
                    :heading="$emptyHeading"
                    :description="$emptyDescription"
                />
            </x-slot:empty>
        </x-sn-support::pagination>

        @if ($manageMode && $records->isNotEmpty())
            <x-sn-preference::preference-list.manage-footer :list="$this">
                <x-slot:batch>
                    {{ $this->batchUnfollowAction() }}
                </x-slot:batch>
            </x-sn-preference::preference-list.manage-footer>
        @endif
    </div>

    <x-filament-actions::modals />
</div>