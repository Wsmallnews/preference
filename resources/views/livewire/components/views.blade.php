@php
    use Filament\Support\Icons\Heroicon;

    $heading = $this->snHeading();
    $icon = Heroicon::OutlinedEye;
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
                <x-sn-preference::preference-list.row
                    :list="$this"
                    :preference="$preference"
                    :href="$href"
                    :manage-mode="$manageMode"
                    :action="$manageMode && $this->isManageable() ? ($this->deleteViewAction())(['key' => $preference->id]) : null"
                />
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
                    {{ $this->batchDeleteAction() }}
                </x-slot:batch>
            </x-sn-preference::preference-list.manage-footer>
        @endif
    </div>

    <x-filament-actions::modals />
</div>