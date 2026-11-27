<?php

namespace Wsmallnews\Preference\Livewire\Components;

use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Livewire\WithoutUrlPagination;
use Wsmallnews\Preference\Features\State\InteractionRecorder;
use Wsmallnews\Preference\Livewire\Concerns\CanManage;
use Wsmallnews\Preference\Livewire\Concerns\ManagesPreferenceList;
use Wsmallnews\Support\Livewire\Concerns\CanBeContained;
use Wsmallnews\Support\Livewire\Concerns\CanPagination;
use Wsmallnews\Support\Livewire\Concerns\HasAuth;
use Wsmallnews\Support\Livewire\Concerns\HasCustomRoutes;
use Wsmallnews\Support\Livewire\Concerns\HasProperties;

class Likes extends Base implements HasActions, HasSchemas
{
    use CanBeContained;
    use CanManage;
    use CanPagination;
    use HasAuth;
    use HasCustomRoutes;
    use HasProperties;
    use InteractsWithActions;
    use InteractsWithSchemas;
    use ManagesPreferenceList;
    use WithoutUrlPagination;

    public function mount(): void
    {
        $this->initializeList();
    }

    public function unlikeAction(): Action
    {
        return Action::make('unlike')
            ->label(__('sn-preference::preference.action.unlike'))
            ->icon('heroicon-m-heart')
            ->color('danger')
            ->size('sm')
            ->link()
            ->requiresConfirmation()
            ->modalHeading(__('sn-preference::preference.action.unlike_heading'))
            ->visible(fn (): bool => $this->isManageable())
            ->action(function (array $arguments) {
                $record = $this->findManageableRecord($arguments['key']);

                // Null when the list is not manageable or the id sits outside its anchors.
                if ($record === null) {
                    return;
                }

                app(InteractionRecorder::class)->removeRecords([$record]);

                $this->records = $this->records->filter(fn ($item) => $item->id !== (int) $arguments['key']);

                Notification::make()
                    ->title(__('sn-preference::preference.action.unlike_success'))
                    ->success()
                    ->send();
            });
    }

    public function batchUnlikeAction(): Action
    {
        return Action::make('batchUnlike')
            ->label(__('sn-preference::preference.action.unlike_selected', ['count' => $this->getSelectedCount()]))
            ->icon('heroicon-m-heart')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('sn-preference::preference.action.batch_unlike_heading', ['count' => $this->getSelectedCount()]))
            ->visible(fn (): bool => $this->isManageable() && $this->getSelectedCount() > 0)
            ->action(function () {
                app(InteractionRecorder::class)->removeRecords($this->selectedRecords());

                $this->records = $this->records->filter(fn ($item) => ! in_array($item->id, $this->selected));

                $count = count($this->selected);
                $this->selected = [];

                Notification::make()
                    ->title(__('sn-preference::preference.action.batch_unlike_success', ['count' => $count]))
                    ->success()
                    ->send();
            });
    }

    protected function listType(): string
    {
        return InteractionRecorder::LIKE;
    }

    protected function listTypeKey(): string
    {
        return 'likes';
    }
}
