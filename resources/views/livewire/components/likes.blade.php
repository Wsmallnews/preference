@include('sn-preference::livewire.components.list', [
    'component' => $this,
    'labelKey' => 'likes',
    'icon' => 'heroicon-m-heart',
    'itemAction' => 'unlikeAction',
    'batchAction' => 'batchUnlikeAction',
])
