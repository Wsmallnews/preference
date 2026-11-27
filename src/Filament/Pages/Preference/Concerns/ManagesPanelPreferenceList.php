<?php

namespace Wsmallnews\Preference\Filament\Pages\Preference\Concerns;

use Wsmallnews\Preference\Livewire\Concerns\ShowsPreferenceRecords;

/** Panel list, used together with HasPanelScopeable: the pair the host passed only narrows an actor's records. */
trait ManagesPanelPreferenceList
{
    use ShowsPreferenceRecords;

    public function getViewData(): array
    {
        $this->records = $this->withPagination(
            $this->getQuery()->latest('last_occurred_at'),
            $this->getFingerprint()
        );

        return [
            'paginatorLink' => $this->links,
        ];
    }

    /**
     * The pair the host page passed. It narrows an actor's own records; a subject
     * anchors its own data space and ignores it.
     *
     * @return array{scope_type: string, scope_id: int}|null
     */
    protected function partitionScopeable(): ?array
    {
        return $this->anchor() === 'preferencer' ? $this->scopeable : null;
    }
}
