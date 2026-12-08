<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OpenNotificationController extends Controller
{
    /**
     * Open one of the owner's own notifications (from the list or a phone notification):
     * mark it read, then go to the announcement, expense share or apartment it is about.
     */
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($notification)->firstOrFail();

        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        // Only paths inside the app.
        if (! is_string($url) || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            $url = route('owner.notifications.index', [], false);
        }

        return redirect()->to($url);
    }
}
