<?php

return [
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),
    'reminder_days' => (int) env('BILLING_REMINDER_DAYS', 3),
];
