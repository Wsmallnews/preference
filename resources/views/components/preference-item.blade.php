@props([
    'list',
    'preference',
    'contained' => false,
    'hasLink' => false,
    'embedded' => false,
    'href' => null,
])

@if ($list->anchor() === 'preferenceable')
    <x-sn-preference::preferencer
        :preferencer="$preference->preferencer"
        :contained="$contained"
        :has-link="$hasLink"
        :embedded="$embedded"
        :href="$href"
        click-event="sn-preference-preferencer-click"
        :click-payload="['preference' => $preference->id]"
    >
        <x-slot:meta>
            <x-sn-preference::preference-meta :preference="$preference" />
        </x-slot:meta>
    </x-sn-preference::preferencer>
@else
    <x-sn-preference::preferenceable
        :preferenceable="$preference->preferenceable"
        :contained="$contained"
        :has-link="$hasLink"
        :embedded="$embedded"
        :href="$href"
        click-event="sn-preference-preferenceable-click"
        :click-payload="['preference' => $preference->id]"
    >
        <x-slot:meta>
            <x-sn-preference::preference-meta :preference="$preference" />
        </x-slot:meta>
    </x-sn-preference::preferenceable>
@endif