<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OpenNotificationController extends Controller
{
    /**
     * Open one of the user's own notifications (from the list or a phone notification):
     * mark it read, then go to the announcement, expense share or apartment it is about.
     */
    public function __invoke(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->whereKey($notification)->firstOrFail();

        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        // Only paths inside the app: "/my/...", never "//host" or "/\host" (browsers read both as another site).
        if (! is_string($url) || preg_match('#^/(?![/\\\\])#', $url) !== 1) {
            $url = route($request->user()->notificationRoute('index'), [], false);
        }

        return redirect()->to($url);
    }
}
