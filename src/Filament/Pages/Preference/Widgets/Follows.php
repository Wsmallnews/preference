<?php

namespace Wsmallnews\Preference\Filament\Pages\Preference\Widgets;

use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Wsmallnews\Support\Filament\Concerns\HasPanelScopeable;
use Wsmallnews\Support\Filament\Widgets\Base;
use Wsmallnews\Support\Livewire\Concerns\CanBeContained;
use Wsmallnews\Support\Livewire\Concerns\HasProperties;

class Follows extends Base
{
    use CanBeContained;
    use HasPanelScopeable;
    use HasProperties;

    #[Reactive]
    public ?Model $record = null;

    /** Actor view or subject view. */
    public string $widgetType = 'preferenceable';

    /** Model class of the subjects; required when the widget shows an actor's records. */
    #[Locked]
    public ?string $subjectType = null;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'sn-preference::filament.pages.preference.widgets.follows';

    public function getViewData(): array
    {
        return [
            'preferenceable' => $this->widgetType == 'preferenceable' ? $this->record : null,
            'preferencer' => $this->widgetType == 'preferencer' ? $this->record : null,
        ];
    }
}
