/**
 * Service Worker Chamse — Stratégie cache-first pour assets, network-first pour pages.
 * Version incrémentée à chaque déploiement pour invalider l'ancien cache.
 */

const CACHE_VERSION = 'chamse-__BUILD__'; // remplacé par deploy.sh en prod
const STATIC_CACHE  = `${CACHE_VERSION}-static`;
const DYNAMIC_CACHE = `${CACHE_VERSION}-dynamic`;

// Ressources précachées au moment de l'install
const PRECACHE_URLS = [
    '/offline',
];

// ─── Install ───────────────────────────────────────────────────────────────
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE_URLS))
    );
    self.skipWaiting();
});

// ─── Activate ──────────────────────────────────────────────────────────────
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((k) => k !== STATIC_CACHE && k !== DYNAMIC_CACHE)
                    .map((k) => caches.delete(k))
            )
        )
    );
    self.clients.claim();
});

// ─── Fetch ─────────────────────────────────────────────────────────────────
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    // Ne pas intercepter les requêtes non-GET, d'autres origines, ou les requêtes admin
    if (
        request.method !== 'GET' ||
        url.origin !== self.location.origin ||
        url.pathname.startsWith('/admin') ||
        url.pathname.startsWith('/superadmin') ||
        url.pathname.startsWith('/api') ||
        url.pathname.startsWith('/webhook')
    ) {
        return;
    }

    // Assets statiques (build Vite, images publiques) → Cache First
    if (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/storage/') ||
        /\.(woff2?|ttf|eot|svg|png|jpe?g|gif|webp|ico)$/.test(url.pathname)
    ) {
        event.respondWith(cacheFirst(request));
        return;
    }

    // Pages HTML → Network First (affiche offline si réseau coupé)
    if (request.headers.get('accept')?.includes('text/html')) {
        event.respondWith(networkFirstWithOfflineFallback(request));
        return;
    }
});

// ─── Stratégies ────────────────────────────────────────────────────────────
async function cacheFirst(request) {
    const cached = await caches.match(request);
    if (cached) return cached;

    try {
        const response = await fetch(request);
        if (response.ok) {
            const cache = await caches.open(DYNAMIC_CACHE);
            cache.put(request, response.clone());
        }
        return response;
    } catch {
        return new Response('', { status: 503 });
    }
}

// Pages personnelles : jamais gardées en cache sur l'appareil
const PRIVATE_PATHS = ['/panier', '/commander', '/checkout', '/mon-compte', '/connexion', '/inscription', '/superadmin'];

async function networkFirstWithOfflineFallback(request) {
    const isPrivate = PRIVATE_PATHS.some((p) => new URL(request.url).pathname.startsWith(p));
    try {
        const response = await fetch(request);
        if (response.ok && !isPrivate) {
            const cache = await caches.open(DYNAMIC_CACHE);
            cache.put(request, response.clone());
        }
        return response;
    } catch {
        const cached = isPrivate ? null : await caches.match(request);
        if (cached) return cached;

        // Page « hors ligne » précachée
        return (await caches.match('/offline')) || new Response('Hors ligne', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
    }
}

// ─── Notifications push ────────────────────────────────────────────────────
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch { data = { body: event.data?.text() }; }

    event.waitUntil(self.registration.showNotification(data.title || 'Nouvelle notification', {
        body: data.body || '',
        icon: data.icon || '/pwa-icon/192',
        badge: data.badge || '/pwa-icon/96',
        data: { url: data.url || '/' },
        lang: 'fr',
    }));
});

// Toucher la notification : on rouvre l'application (ou l'onglet déjà ouvert) sur la bonne page
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/', self.location.origin).href;

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of windows) {
            if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                await client.focus();
                return client.navigate(target);
            }
        }
        return self.clients.openWindow(target);
    })());
});
