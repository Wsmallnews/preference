<?php

namespace Wsmallnews\Preference\Models\Concerns;

use Wsmallnews\Preference\Models\Concerns\Preferenceable\Followable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Likeable;
use Wsmallnews\Preference\Models\Concerns\Preferenceable\Viewable;

/** One-line entry for a subject that can be liked, followed and viewed. */
trait HasPreferences
{
    use Followable;
    use Likeable;
    use Viewable;
}
