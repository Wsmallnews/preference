<x-filament-widgets::widget>
    <livewire:sn-preference-fi-preference-components::follows
        :empty-label="$emptyLabel" :empty-tip-label="$emptyTipLabel"
        :partition="$partition"
        :permission-partition="'main'"
        :preferenceable="$preferenceable"
        :preferencer="$preferencer"
        :subject-type="$subjectType"
        page-name="view-page"
        page-type="paginator"
        :contained="$contained"
        :key="'fi-components-sn-preference-follows:' . $widgetType . ':' . $record->id" />
</x-filament-widgets::widget>