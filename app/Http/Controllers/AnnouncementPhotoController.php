<?php

namespace App\Http\Controllers;

use App\Models\AnnouncementPhoto;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Announcement photos are private files: each request checks that the person may read the
 * announcement.
 */
class AnnouncementPhotoController extends Controller
{
    /** For the logged-in user (another owner's photo is a 404). */
    public function show(AnnouncementPhoto $photo): Response
    {
        Gate::authorize('view', $photo->announcement);

        return $this->file($photo);
    }

    /**
     * For a phone notification, which may arrive when the session has expired: the signed link
     * names the owner it was sent to, who must still be allowed to read the announcement.
     */
    public function push(AnnouncementPhoto $photo, User $user): Response
    {
        abort_unless(! $user->isDeactivated() && Gate::forUser($user)->allows('view', $photo->announcement), 404);

        return $this->file($photo);
    }

    private function file(AnnouncementPhoto $photo): Response
    {
        $disk = Storage::disk(AnnouncementPhoto::DISK);

        abort_unless($disk->exists($photo->path), 404);

        // "private": only the person's own browser may keep a copy, never a proxy or CDN.
        return $disk->response($photo->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
