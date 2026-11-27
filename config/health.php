<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Health endpoint token
    |--------------------------------------------------------------------------
    |
    | /health returns subsystem details, so it is only reachable with this
    | token in the X-Health-Token header. Leave it empty to disable the
    | endpoint entirely. The container healthcheck uses /up and is unaffected.
    |
    */

    'token' => env('HEALTH_TOKEN'),

];
