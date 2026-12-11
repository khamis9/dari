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
    | Demo data (local only)
    |--------------------------------------------------------------------------
    |
    | Read by `php artisan demo:seed`, which refuses to run in production: the password of every
    | demo owner, and the real phone number of "Demo Owner" so WhatsApp buttons reach you.
    |
    */

    'demo' => [
        'owner_phone' => env('DEMO_OWNER_PHONE'),
        'password' => env('DEMO_PASSWORD'),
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

    /*
    |--------------------------------------------------------------------------
    | Daily backup
    |--------------------------------------------------------------------------
    |
    | `php artisan backup:database` runs every day (routes/console.php): a gzipped
    | database dump and a zip of every uploaded file (everything under "files"),
    | both in storage/app/private/backups, kept this many days. Copy them off the
    | server too (docs/DEPLOY.md). BACKUP_MYSQLDUMP: the mysqldump binary, when it
    | is not on the PATH.
    |
    */

    'backup' => [
        'path' => storage_path('app/private/backups'),
        'files' => storage_path('app'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
        'at' => env('BACKUP_AT', '03:00'),
        'mysqldump' => env('BACKUP_MYSQLDUMP', 'mysqldump'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Documents (receipt vouchers and account statements)
    |--------------------------------------------------------------------------
    |
    | The PDF footer: the company's address (in English and Arabic) and phone.
    | A line left empty is left off. PDF links sent on WhatsApp work this many days.
    |
    */

    'documents' => [
        'address_en' => env('COMPANY_ADDRESS_EN', 'Beirut, Lebanon'),
        'address_ar' => env('COMPANY_ADDRESS_AR', 'بيروت، لبنان'),
        'phone' => env('COMPANY_PHONE'),
        'link_days' => (int) env('DOCUMENT_LINK_DAYS', 7),
    ],

];
