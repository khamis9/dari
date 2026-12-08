/*
 * Service worker for phone notifications only: it shows pushes and opens their page when tapped.
 * No fetch handler and no caching: the app never works offline.
 * Payload (App\Notifications\OwnerNotification::toWebPush): { title, body, icon, badge, lang, dir, tag, data: { url } }.
 */

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
    let payload = {};

    try {
        payload = event.data ? event.data.json() : {};
    } catch {
        payload = { body: event.data ? event.data.text() : '' };
    }

    const { title = '', ...options } = payload;

    event.waitUntil(self.registration.showNotification(title, options));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // A relative URL: it marks the notification read, then opens the announcement, expense share or apartment.
    const url = new URL(event.notification.data?.url || '/', self.location.origin).href;

    event.waitUntil(
        (async () => {
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });

            for (const client of windows) {
                if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                    try {
                        await client.focus();
                        await client.navigate(url);

                        return;
                    } catch {
                        break; // not controlled by this worker: open a new window instead
                    }
                }
            }

            await self.clients.openWindow(url);
        })(),
    );
});
