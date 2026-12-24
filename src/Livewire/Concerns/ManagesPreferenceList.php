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

    /** Span every partition of the site instead of the page partition. */
    #[Locked]
    public bool $allPartitions = false;

    public function render()
    {
        $pagination = $this->snPaginate($this->getQuery()->latest('last_occurred_at')->latest('id'));

        $this->loadedIds = $pagination->items->pluck('id')->all();

        return view($this->listView(), [
            'records' => $pagination->items,
            'pagination' => $pagination,
        ]);
    }

    /**
     * A subject anchors its own data space; an actor has none, so the page says
     * which partition to show.
     */
    protected function partitionFilter(): ?string
    {
        return $this->anchor() === 'preferenceable' || $this->allPartitions ? null : $this->partition();
    }
}
