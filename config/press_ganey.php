<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Press Ganey credential (UAMS-Web/aether-clinical#134)
    |--------------------------------------------------------------------------
    |
    | The Application ID and Secret that Press Ganey exchanges for an access
    | token. They are supplied per environment and never committed; with either
    | empty, nothing calls Press Ganey.
    |
    */

    'app_id' => env('PRESS_GANEY_APP_ID'),

    'app_secret' => env('PRESS_GANEY_APP_SECRET'),

];
