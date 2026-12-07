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

];
