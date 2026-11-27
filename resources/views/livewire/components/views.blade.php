@include('sn-preference::livewire.components.list', [
    'component' => $this,
    'labelKey' => 'views',
    'icon' => 'heroicon-m-eye',
    'itemAction' => 'deleteViewAction',
    'batchAction' => 'batchDeleteAction',
])
