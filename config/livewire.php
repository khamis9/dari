<?php

/*
| Only what differs from Livewire's defaults (vendor/livewire/livewire/config/livewire.php):
| Livewire merges this file over them key by key.
*/

return [

    // The app draws its own loading bar, for page changes and slow actions (resources/js/motion.js).
    'navigate' => [
        'show_progress_bar' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Temporary file uploads
    |--------------------------------------------------------------------------
    |
    | The only uploads are property and announcement photos (admin). Files wait in
    | storage/app/private/livewire-tmp, not in public storage, until the form checks them
    | (Property::photoRules(): real JPEG, PNG or WebP, 5 MB). No preview of anything but those image
    | types: an SVG can carry scripts.
    |
    */

    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        'rules' => ['required', 'file', 'max:12288'],
        'directory' => null,
        'middleware' => 'throttle:20,1',
        'preview_mimes' => ['png', 'jpg', 'jpeg', 'webp'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
