<?php

namespace Wsmallnews\Preference\Filament\Pages\Preference\Concerns;

use Livewire\Attributes\Locked;
use Wsmallnews\Preference\Livewire\Concerns\ShowsPreferenceRecords;

/** Panel list: the host page may pin a partition, which only narrows an actor's records. */
trait ManagesPanelPreferenceList
{
    use ShowsPreferenceRecords;

    public static function getPermissionGroup(): string
    {
        return 'preference';
    }

    /** Partition pinned by the host page; null means every partition of the site. */
    #[Locked]
    public ?string $partition = null;

    public function getViewData(): array
    {
        $pagination = $this->snPaginate($this->getQuery()->latest('last_occurred_at')->latest('id'));

        return [
            'records' => $pagination->items,
            'pagination' => $pagination,
        ];
    }

    /**
     * The partition pinned by the host page. It narrows an actor's own records; a
     * subject anchors its own data space and ignores it.
     */
    protected function partitionFilter(): ?string
    {
        if ($this->anchor() !== 'preferencer' || blank($this->partition)) {
            return null;
        }

        return $this->partition;
    }
}
