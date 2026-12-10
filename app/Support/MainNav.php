<?php

namespace App\Support;

use App\Models\User;

/**
 * The app's main sections, per role: the phone tab bar and the desktop sidebar both draw from this list.
 * A new section is one more entry: label, icon (an x-icon name), route, and the route names that mark it active.
 */
final class MainNav
{
    /**
     * @return list<array{label: string, icon: string, href: string, active: bool, badge?: int, aria?: ?string}>
     */
    public static function items(User $user): array
    {
        $sections = $user->isOwner()
            ? [
                ['Home', 'home', 'owner.home', ['owner.home', 'owner.apartments.*', 'owner.expenses.*', 'owner.announcements.*']],
                ['Notifications', 'bell', 'owner.notifications.index', ['owner.notifications.*'], 'unread'],
                ['Settings', 'settings', 'profile.edit', ['profile.edit', 'security.edit', 'appearance.edit']],
            ]
            : [
                ['Buildings', 'buildings', 'admin.home', ['admin.home', 'admin.buildings.*', 'admin.apartments.*', 'admin.expenses.*', 'admin.payments.*', 'admin.announcements.*']],
                ['Owners', 'users', 'admin.owners.index', ['admin.owners.*']],
                ['Settings', 'settings', 'profile.edit', ['profile.edit', 'security.edit', 'appearance.edit', 'admin.admins.*']],
            ];

        return array_map(function (array $section) use ($user): array {
            [$label, $icon, $route, $patterns] = $section;

            $item = [
                'label' => __($label),
                'icon' => $icon,
                'href' => route($route),
                'active' => request()->routeIs(...$patterns),
            ];

            // Owners' Notifications carry the unread count (gold badge).
            if (($section[4] ?? null) === 'unread') {
                $unread = $user->unreadNotifications()->count();
                $item['badge'] = $unread;
                $item['aria'] = $unread > 0 ? trans_choice(':count unread notification|:count unread notifications', $unread) : null;
            }

            return $item;
        }, $sections);
    }
}
