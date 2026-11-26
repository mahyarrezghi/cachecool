<?php

return [
    'currency' => env('BILLING_CURRENCY', 'EUR'),
    'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),
    'reminder_days' => (int) env('BILLING_REMINDER_DAYS', 3),
    'renewal_lead_days' => (int) env('BILLING_RENEWAL_LEAD_DAYS', 14),
];
