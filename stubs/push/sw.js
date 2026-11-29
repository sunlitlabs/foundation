// Shows push notifications and opens the right page when one is tapped.

self.addEventListener('push', (event) => {
    const payload = event.data ? event.data.json() : {};

    event.waitUntil(
        self.registration.showNotification(payload.title || '{{name}}', {
            body: payload.body,
            icon: payload.icon || '/icon.svg',
            tag: payload.tag,
            data: payload.data,
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const url = (event.notification.data && event.notification.data.url) || '/dashboard';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            for (const client of windows) {
                if ('focus' in client) {
                    if ('navigate' in client) {
                        client.navigate(url);
                    }

                    return client.focus();
                }
            }

            return self.clients.openWindow(url);
        }),
    );
});
