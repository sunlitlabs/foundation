const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

function toUint8Array(base64Url) {
    const padding = '='.repeat((4 - (base64Url.length % 4)) % 4);
    const raw = atob((base64Url + padding).replace(/-/g, '+').replace(/_/g, '/'));

    return Uint8Array.from(raw, (character) => character.charCodeAt(0));
}

async function send(method, body) {
    const response = await fetch('/push/subscriptions', {
        method,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(body),
    });

    if (!response.ok) {
        throw new Error('The server could not save this device.');
    }
}

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

/**
 * Alpine state for the "this device" push controls on the profile page.
 */
window.pushDevice = (publicKey) => ({
    supported: false,
    subscribed: false,
    // The browser has been told no (by the person, in its own prompt or settings). We cannot ask again.
    denied: false,
    busy: false,
    message: '',

    async init() {
        const isIos = /iphone|ipad/i.test(navigator.userAgent);
        const installed = navigator.standalone || window.matchMedia('(display-mode: standalone)').matches;

        if (!publicKey) {
            this.message = 'Push notifications are not set up on this server.';

            return;
        }

        if (isIos && !installed) {
            this.message = 'On iPhone or iPad, add this app to your Home Screen first, then open it from there to turn on push.';

            return;
        }

        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            this.message = 'This browser cannot receive push notifications.';

            return;
        }

        this.supported = true;
        await this.refresh();
    },

    async refresh() {
        const registration = await navigator.serviceWorker.ready;
        this.subscribed = Boolean(await registration.pushManager.getSubscription());

        this.denied = Notification.permission === 'denied';

        if (this.denied) {
            this.message = 'Notifications are blocked for this site in your browser settings.';
        } else {
            this.message = this.subscribed ? 'This device gets push notifications.' : 'This device does not get push notifications yet.';
        }
    },

    async enable() {
        this.busy = true;

        try {
            if ((await Notification.requestPermission()) !== 'granted') {
                this.denied = Notification.permission === 'denied';
                this.message = this.denied
                    ? 'Notifications are blocked for this site in your browser settings.'
                    : 'Permission was not given, so nothing was turned on.';

                return;
            }

            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: toUint8Array(publicKey),
            });
            const { endpoint, keys } = subscription.toJSON();

            await send('POST', {
                endpoint,
                keys,
                contentEncoding: (PushManager.supportedContentEncodings ?? ['aesgcm'])[0],
            });
            await this.refresh();
        } catch (error) {
            this.message = error.message;
        } finally {
            this.busy = false;
        }
    },

    async disable() {
        this.busy = true;

        try {
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription();

            if (subscription) {
                await send('DELETE', { endpoint: subscription.endpoint });
                await subscription.unsubscribe();
            }

            await this.refresh();
        } catch (error) {
            this.message = error.message;
        } finally {
            this.busy = false;
        }
    },
});
