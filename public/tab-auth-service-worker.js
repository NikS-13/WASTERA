const tabAuthContexts = new Map();
const tabAuthContextPattern = /^[aw][0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

self.addEventListener('install', (event) => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('message', (event) => {
    if (event.data?.type !== 'set-tab-auth-context' || !event.source?.id) {
        return;
    }

    const context = event.data.context;

    if (typeof context === 'string' && tabAuthContextPattern.test(context)) {
        tabAuthContexts.set(event.source.id, context);
    } else {
        tabAuthContexts.delete(event.source.id);
    }

    event.ports[0]?.postMessage({ registered: true });
});

self.addEventListener('fetch', (event) => {
    const requestUrl = new URL(event.request.url);

    if (requestUrl.origin !== self.location.origin || !event.clientId) {
        return;
    }

    event.respondWith((async () => {
        let context = tabAuthContexts.get(event.clientId);

        if (!context) {
            const client = await self.clients.get(event.clientId);

            if (client) {
                context = await new Promise((resolve) => {
                    const channel = new MessageChannel();
                    const timeout = self.setTimeout(() => resolve(null), 2500);

                    channel.port1.onmessage = (messageEvent) => {
                        self.clearTimeout(timeout);
                        resolve(messageEvent.data?.context ?? null);
                    };
                    client.postMessage({ type: 'get-tab-auth-context' }, [channel.port2]);
                });
            }
        }

        if (typeof context !== 'string' || !tabAuthContextPattern.test(context)) {
            return fetch(event.request);
        }

        tabAuthContexts.set(event.clientId, context);
        const headers = new Headers(event.request.headers);
        headers.set('X-Tab-Auth-Context', context);

        return fetch(new Request(event.request, {
            headers,
            referrer: event.request.referrer,
        }));
    })());
});
