<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Voice languages
    |--------------------------------------------------------------------------
    | Languages people record in the admin and hear in the app. Phones have no
    | voice for these, so real people read every sentence. Set "enabled" to true
    | to start recording a language; the app offers it once something is live.
    | "unit_first" is the order in an amount: "dalasi 100" (true) or "100 dalasi".
    */
    'languages' => [
        'mandinka' => ['name' => 'Mandinka', 'enabled' => true, 'unit_first' => true],
        'wolof' => ['name' => 'Wolof', 'enabled' => true, 'unit_first' => false],
        'fula' => ['name' => 'Fula', 'enabled' => true, 'unit_first' => true],
        'jola' => ['name' => 'Jola', 'enabled' => false, 'unit_first' => true],
    ],
];
