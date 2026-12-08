<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin account
    |--------------------------------------------------------------------------
    |
    | Read by DatabaseSeeder to create the one admin (the manager).
    | Set these in .env, then run `php artisan db:seed`.
    |
    */

    'admin' => [
        'name' => env('ADMIN_NAME', 'Admin'),
        'username' => env('ADMIN_USERNAME'),
        'phone' => env('ADMIN_PHONE'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Monthly balance reminder
    |--------------------------------------------------------------------------
    |
    | Owners who owe are notified on the last day of every month at this time,
    | Beirut time (24-hour "HH:MM"). See routes/console.php.
    |
    */

    'monthly_reminder_at' => env('MONTHLY_REMINDER_AT', '10:00'),

];
