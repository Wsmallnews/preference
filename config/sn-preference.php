<?php

use Wsmallnews\Preference\Models;

return [
    /*
     * A replacement model must extend Models\Preference.
     */
    'models' => [
        'preference' => Models\Preference::class,
    ],


    /**
     * Whether physically deleting a model on either side of an interaction also
     * purges its preference records. A site plugin may override it per model via
     * `cascade_delete.preference.{morphAlias}` in its frontend options.
     */
    'cascade_delete' => true,

];
