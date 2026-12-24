@php
    use Filament\Support\Icons\Heroicon;

    $heading = $this->snHeading();
    $icon = Heroicon::OutlinedUserGroup;
    $contained = $this->contained ?? true;
    $emptyHeading = $this->getEmptyLabel();
    $emptyDescription = $this->getEmptyTipLabel();
@endphp

<div class="w-full">
    <div @class([
        'sn-container sn-padded' => $contained,
        'w-full flex flex-col sn-gap',
    ])>
        <div class="flex items-center justify-between">
            <h3 class="sn-h3-text">{{ $heading }}</h3>
            <div class="flex items-center gap-2 sn-tip-text">
                <x-filament::icon :icon="$icon" class="size-4" />
                <span>{{ $this->getCount }}</span>
            </div>
        </div>

        <x-sn-support::pagination :pagination="$pagination" class="w-full flex flex-col sn-gap">
            @foreach ($records as $preference)
                <x-sn-preference::preference-item
                    wire:key="sn-preference-{{ $preference->id }}"
                    :list="$this"
                    :preference="$preference"
                    :has-link="true"
                    contained
                />
            @endforeach

            <x-slot:empty>
                <x-filament::empty-state
                    :contained="false"
                    :icon="$icon"
                    icon-color="gray"
                >
                    <x-slot name="heading">
                        {{ $emptyHeading }}
                    </x-slot>

                    <x-slot name="description">
                        {{ $emptyDescription }}
                    </x-slot>
                </x-filament::empty-state>
            </x-slot:empty>
        </x-sn-support::pagination>
    </div>
</div>