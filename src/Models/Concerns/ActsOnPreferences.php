<?php

namespace Wsmallnews\Preference\Models\Concerns;

use Wsmallnews\Preference\Models\Concerns\Preferencer\Follower;
use Wsmallnews\Preference\Models\Concerns\Preferencer\Liker;
use Wsmallnews\Preference\Models\Concerns\Preferencer\Viewer;

/** One-line entry for an identity that likes, follows and views subjects. */
trait ActsOnPreferences
{
    use Follower;
    use Liker;
    use Viewer;
}
