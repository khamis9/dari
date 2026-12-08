/*
 * Phone notifications (Web Push) for owners: the "Turn on notifications" card on the owner home
 * (resources/views/components/push-prompt.blade.php). Permission is asked only when the owner taps.
 *
 * States: hidden | enable | ios | error.
 */

const isIos = () =>
    /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

const isInstalled = () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

const pushSupported = () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

// The VAPID public key (base64url) as the bytes pushManager.subscribe() expects.
const keyBytes = (base64url) => {
    const base64 = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');

    return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0));
};

const contentEncoding = () =>
    (PushManager.supportedContentEncodings || []).includes('aes128gcm') ? 'aes128gcm' : 'aesgcm';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('pushPrompt', ({ key, url, csrf }) => ({
        state: 'hidden',
        busy: false,

        async init() {
            // Safari on iPhone only delivers push to a web app opened from the Home Screen.
            if (isIos() && !isInstalled()) {
                this.state = 'ios';

                return;
            }

            if (!pushSupported() || Notification.permission === 'denied') {
                return;
            }

            const registration = await navigator.serviceWorker.getRegistration('/');
            const subscription = await registration?.pushManager.getSubscription();

            if (subscription && Notification.permission === 'granted') {
                // Already on: keep the server in step (e.g. another owner used this phone before).
                this.save(subscription).catch(() => {});

                return;
            }

            this.state = 'enable';
        },

        async enable() {
            this.busy = true;

            try {
                // First, straight from the tap: browsers only show the permission prompt on a user gesture.
                const permission = await Notification.requestPermission();

                if (permission !== 'granted') {
                    this.state = 'hidden';

                    return;
                }

                await navigator.serviceWorker.register('/sw.js', { scope: '/' });
                const registration = await navigator.serviceWorker.ready;
                const subscription =
                    (await registration.pushManager.getSubscription()) ||
                    (await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) }));

                await this.save(subscription);
                this.state = 'hidden';
            } catch (error) {
                console.error(error);
                this.state = 'error';
            } finally {
                this.busy = false;
            }
        },

        async save(subscription) {
            const { endpoint, keys } = subscription.toJSON();

            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ endpoint, keys, content_encoding: contentEncoding() }),
            });

            if (!response.ok) {
                throw new Error(`Saving the push subscription failed: ${response.status}`);
            }
        },
    }));
});
