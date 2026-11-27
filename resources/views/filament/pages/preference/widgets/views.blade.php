<x-filament-widgets::widget>
    <livewire:sn-preference-fi-preference-components::views
        :properties="$this->getProperties()"
        :scopeable="$scopeable"
        :preferenceable="$preferenceable"
        :preferencer="$preferencer"
        :subject-type="$subjectType"
        page-name="view-page"
        page-type="paginator"
        :contained="$contained"
        :key="'fi-components-sn-preference-views:' . $widgetType . ':' . $record->id" />
</x-filament-widgets::widget>