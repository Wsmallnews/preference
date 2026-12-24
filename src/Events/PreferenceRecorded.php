<?php

namespace Wsmallnews\Preference\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Wsmallnews\Preference\Models\Preference;

class PreferenceRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Preference $preference) {}
}
