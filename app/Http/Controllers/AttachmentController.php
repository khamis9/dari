<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Documents are private files: only admins open them. Shown in the browser, with the name they were uploaded with. */
class AttachmentController extends Controller
{
    public function __invoke(Attachment $attachment): Response
    {
        Gate::authorize('view', $attachment);

        $disk = Storage::disk(Attachment::DISK);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->name, [
            'Content-Type' => $attachment->mime,
            // Company papers: never kept by a proxy or CDN, nor by a shared browser.
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
