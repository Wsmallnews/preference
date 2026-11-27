<?php

namespace Wsmallnews\Preference\Models\Concerns;

/**
 * For a model that is both an actor and a subject (e.g. a user profile that
 * can be followed while the user follows others). The two sides share no
 * method names, so they combine without conflict resolution.
 */
trait HasFullPreferences
{
    use ActsOnPreferences;
    use HasPreferences;
}
