const CACHE_NAME = 'ch-v22';
const ASSETS = [
    'index.php',
    'assets/css/style.css',
    'assets/js/app.js',
    'assets/js/api.js',
    'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap'
];

self.addEventListener('install', (event) => {
    self.skipWaiting();
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => {
            return cache.addAll(ASSETS);
        })
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((cacheNames) => {
            return Promise.all(
                cacheNames.map((cacheName) => {
                    if (cacheName !== CACHE_NAME) {
                        return caches.delete(cacheName);
                    }
                })
            );
        }).then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    // Solo interceptar peticiones GET
    if (event.request.method !== 'GET') {
        return;
    }
    event.respondWith(
        caches.match(event.request).then((response) => {
            return response || fetch(event.request);
        })
    );
});

// Manejo de clicks en notificaciones nativas PWA
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const actionPage = event.notification.data ? event.notification.data.action_page : 'home';
    
    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            // Si la aplicación ya está abierta, la enfocamos y mandamos navegación
            for (const client of clientList) {
                if ('focus' in client) {
                    client.focus();
                    if ('postMessage' in client) {
                        client.postMessage({ action: 'navigate', page: actionPage });
                    }
                    return;
                }
            }
            // Si la aplicación está cerrada, abrimos una nueva pestaña
            if (clients.openWindow) {
                return clients.openWindow('index.php').then(windowClient => {
                    setTimeout(() => {
                        if (windowClient && 'postMessage' in windowClient) {
                            windowClient.postMessage({ action: 'navigate', page: actionPage });
                        }
                    }, 1500);
                });
            }
        })
    );
});
