@include('sn-preference::livewire.components.list', [
    'component' => $this,
    'labelKey' => 'follows',
    'icon' => 'heroicon-m-user-group',
    'itemAction' => 'unfollowAction',
    'batchAction' => 'batchUnfollowAction',
    'showMutualBadge' => true,
])
