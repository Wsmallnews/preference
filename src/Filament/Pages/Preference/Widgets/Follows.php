<?php

namespace Wsmallnews\Preference\Filament\Pages\Preference\Widgets;

use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Wsmallnews\Support\Filament\Concerns\AuthorizesPanelWidget;
use Wsmallnews\Support\Filament\Widgets\Base;
use Wsmallnews\Support\Livewire\Concerns\CanBeContained;

class Follows extends Base
{
    use AuthorizesPanelWidget;
    use CanBeContained;

    public static function getPermissionGroup(): string
    {
        return 'preference';
    }

    #[Reactive]
    public ?Model $record = null;

    /** Actor view or subject view. */
    #[Locked]
    public string $widgetType = 'preferenceable';

    /** Model class of the subjects; required when the widget shows an actor's records. */
    #[Locked]
    public ?string $subjectType = null;

    /** Host-declared partition: narrows an actor's list, a subject keeps its own data space. */
    #[Locked]
    public ?string $partition = null;

    /** Heading of the empty state; null shows the translation. */
    #[Locked]
    public ?string $emptyLabel = null;

    /** Second line of the empty state; null shows the translation. */
    #[Locked]
    public ?string $emptyTipLabel = null;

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
