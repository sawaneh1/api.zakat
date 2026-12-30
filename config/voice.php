<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Voice languages
    |--------------------------------------------------------------------------
    | Languages people record in the admin and hear in the app. Phones have no
    | voice for these, so real people read every sentence. Set "enabled" to true
    | to start recording a language; the app offers it once something is live.
    */
    'languages' => [
        'mandinka' => ['name' => 'Mandinka', 'enabled' => true],
        'wolof' => ['name' => 'Wolof', 'enabled' => true],
        'fula' => ['name' => 'Fula', 'enabled' => false],
        'jola' => ['name' => 'Jola', 'enabled' => false],
    ],
];
