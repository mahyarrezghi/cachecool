<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Data export limits
    |--------------------------------------------------------------------------
    |
    | Submissions are written to the archive one row at a time, so a large
    | inbox no longer has to fit in memory. Each site includes at most this
    | many submissions; the site record says when it was truncated.
    |
    */

    'export_max_submissions_per_site' => (int) env('EXPORT_MAX_SUBMISSIONS_PER_SITE', 5000),

];
