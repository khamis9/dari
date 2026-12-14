<?php

namespace App\Http\Controllers;

use App\Models\MaintenancePhoto;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance photos are private files: each request checks that the person may see the maintenance
 * request (a 404 otherwise).
 */
class MaintenancePhotoController extends Controller
{
    public function __invoke(MaintenancePhoto $photo): Response
    {
        Gate::authorize('view', $photo->maintenanceRequest);

        $disk = Storage::disk(MaintenancePhoto::DISK);

        abort_unless($disk->exists($photo->path), 404);

        // "private": only the person's own browser may keep a copy, never a proxy or CDN.
        return $disk->response($photo->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
