<?php

namespace Wsmallnews\Preference\Filament\Pages\Preference\Components;

use Filament\Pages\BasePage;
use Livewire\WithoutUrlPagination;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Filament\Pages\Preference\Concerns\ManagesPanelPreferenceList;
use Wsmallnews\Support\Livewire\Concerns\CanBeContained;
use Wsmallnews\Support\Livewire\Concerns\CanPagination;
use Wsmallnews\Support\Livewire\Concerns\HasAuth;

class Follows extends BasePage
{
    use CanBeContained;
    use CanPagination;
    use HasAuth;
    use ManagesPanelPreferenceList;
    use WithoutUrlPagination;

    protected string $view = 'sn-preference::filament.pages.preference.components.follows';

    public function mount(): void
    {
        $this->initializeList();
    }

    protected function listType(): string
    {
        return InteractionRecorder::FOLLOW;
    }

    protected function listTypeKey(): string
    {
        return 'follows';
    }
}
