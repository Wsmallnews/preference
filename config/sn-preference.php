<?php

use Wsmallnews\Preference\Models;

return [
    /*
     * A replacement model must extend Models\Preference.
     */
    'models' => [
        'preference' => Models\Preference::class,
    ],

    /*
     * Identifiable actor classes backing the convenience relations
     * (userLikers(), memberFollowers(), ...). Null means "resolve at runtime"
     * via ActorRegistry::register() or the site auth user. A missing class
     * only throws when the matching convenience relation is actually used.
     */
    'actor_models' => [
        'user' => null,
        'member' => null,
    ],

    /*
     * Base file directory, will automatically append current date (used only for filament default upload component)
     */
    'file_directory' => 'sn/preference/',
];
