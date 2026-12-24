<?php

namespace Wsmallnews\Preference\Livewire\Concerns;

use Livewire\Attributes\Locked;

trait CanManage
{
    public bool $manageMode = false;

    public array $selected = [];

    /** Ids of the rows on screen, written by the list on every render: select-all covers what is loaded. */
    #[Locked]
    public array $loadedIds = [];

    public function toggleManageMode(): void
    {
        $this->manageMode = ! $this->manageMode;
        $this->selected = [];
    }

    public function toggleSelectAll(): void
    {
        if (count($this->selected) === count($this->loadedIds)) {
            $this->selected = [];
        } else {
            $this->selected = $this->loadedIds;
        }
    }

    public function toggleItem(int $id): void
    {
        if (in_array($id, $this->selected)) {
            $this->selected = array_values(array_diff($this->selected, [$id]));
        } else {
            $this->selected[] = $id;
        }
    }

    public function getSelectedCount(): int
    {
        return count($this->selected);
    }

    public function isSelected(int $id): bool
    {
        return in_array($id, $this->selected);
    }
}
