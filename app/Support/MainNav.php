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
        $sections = match (true) {
            $user->isClient() => [
                ['Home', 'home', 'client.home', ['client.home', 'client.properties.*', 'client.expenses.*', 'client.announcements.*', 'contact.*']],
                ['Maintenance', 'wrench', 'maintenance.index', ['maintenance.*']],
                ['Notifications', 'bell', 'client.notifications.index', ['client.notifications.*'], 'unread'],
                ['Settings', 'settings', 'profile.edit', ['profile.edit', 'security.edit', 'appearance.edit']],
            ],
            $user->isTenant() => [
                ['Home', 'home', 'tenant.home', ['tenant.*']],
                ['Maintenance', 'wrench', 'maintenance.index', ['maintenance.*']],
                ['Notifications', 'bell', 'client.notifications.index', ['client.notifications.*'], 'unread'],
                ['Settings', 'settings', 'profile.edit', ['profile.edit', 'security.edit', 'appearance.edit']],
            ],
            $user->isConcierge() => [
                ['Home', 'home', 'contact.home', ['contact.*']],
                ['Maintenance', 'wrench', 'maintenance.index', ['maintenance.*']],
                ['Notifications', 'bell', 'client.notifications.index', ['client.notifications.*'], 'unread'],
                ['Settings', 'settings', 'profile.edit', ['profile.edit', 'security.edit', 'appearance.edit']],
            ],
            default => [
                ['Properties', 'buildings', 'admin.home', ['admin.home', 'admin.buildings.*', 'admin.units.*', 'admin.properties.*', 'admin.expenses.*', 'admin.payments.*', 'admin.receipts.*', 'admin.announcements.*']],
                ['Clients', 'users', 'admin.clients.index', ['admin.clients.*']],
                ['Rentals', 'key', 'admin.rentals.index', ['admin.rentals.*', 'admin.leases.*', 'admin.tenants.*', 'admin.rent-payments.*']],
                ['Maintenance', 'wrench', 'admin.maintenance.index', ['admin.maintenance.*']],
                ['Settings', 'settings', 'profile.edit', ['profile.edit', 'security.edit', 'appearance.edit', 'admin.admins.*', 'admin.notification-settings.*']],
            ],
        };

        return array_map(function (array $section) use ($user): array {
            [$label, $icon, $route, $patterns] = $section;

            $item = [
                'label' => __($label),
                'icon' => $icon,
                'href' => route($route),
                'active' => request()->routeIs(...$patterns),
            ];

            // Notifications (everyone but the admin, who has the bell) carry the unread count (gold badge).
            if (($section[4] ?? null) === 'unread') {
                $unread = $user->unreadNotifications()->count();
                $item['badge'] = $unread;
                $item['aria'] = $unread > 0 ? trans_choice(':count unread notification|:count unread notifications', $unread) : null;
            }

            return $item;
        }, $sections);
    }
}
