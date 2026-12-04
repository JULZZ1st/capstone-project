<?php

return [
    'barangay_name' => env('BARANGAY_NAME'),
    'treasurer_name' => env('BARANGAY_TREASURER_NAME', 'Barangay Treasurer'),
    'timezone' => env('CASHBOOK_TIMEZONE', 'Asia/Manila'),
    // Null means hide only in local/testing environments; explicitly set false
    // to include the retained development fixtures in a controlled environment.
    'hide_development_entries' => env('CASHBOOK_HIDE_DEVELOPMENT_ENTRIES'),
    'development_references' => ['AUDIT-STAFF-20261204-INT'],
    'supported_accounts' => ['local_treasury', 'bank'],
    'unsupported_sections' => ['cash_advance', 'petty_cash'],
];
