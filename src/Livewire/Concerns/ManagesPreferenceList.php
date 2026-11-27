<?php

namespace Wsmallnews\Preference\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * Frontend list: a subject anchors its own data space, an actor's list lives in
 * the page partition unless the page says it is about people.
 */
trait ManagesPreferenceList
{
    use ShowsPreferenceRecords;

    /** Span every partition of the tenant instead of the page partition. */
    #[Locked]
    public bool $allPartitions = false;

    public function render()
    {
        $this->records = $this->withPagination(
            $this->getQuery()->latest('last_occurred_at'),
            $this->getFingerprint()
        );

        return view($this->listView(), [
            'paginatorLink' => $this->links,
        ]);
    }

    /**
     * @return array{scope_type: string, scope_id: int}|null
     */
    protected function partitionScopeable(): ?array
    {
        // A subject anchors its own data space; an actor has none, so the page says which one to show.
        return $this->anchor() === 'preferenceable' || $this->allPartitions ? null : $this->getScopeable();
    }
}
