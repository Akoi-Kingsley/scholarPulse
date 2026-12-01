const STATIC_CACHE = 'scholarpulse-static-v4';
const PAGE_CACHE = 'scholarpulse-pages-v4';
const OFFLINE_URL = '/offline';

const CORE_ASSETS = [
    OFFLINE_URL,
    '/manifest.json',
    '/images/icons/icon.svg',
    '/images/icons/icon-192.png',
    '/images/icons/icon-512.png',
];

const CORE_ACADEMIC_ROUTES = [
    '/dashboard',
    '/academics',
    '/study-plans',
    '/timetable',
    '/resources',
    '/hub',
    '/ai-tutor',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE).then((cache) => cache.addAll(CORE_ASSETS)).then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key !== STATIC_CACHE && key !== PAGE_CACHE)
                    .map((key) => caches.delete(key))
            )
        ).then(() => self.clients.claim())
    );
});

function isStaticAsset(pathname) {
    return (
        pathname.startsWith('/build/') ||
        pathname.startsWith('/images/') ||
        pathname === '/manifest.json' ||
        pathname.endsWith('.css') ||
        pathname.endsWith('.js') ||
        pathname.endsWith('.png') ||
        pathname.endsWith('.svg') ||
        pathname.endsWith('.woff2')
    );
}

function isCacheablePage(pathname) {
    return CORE_ACADEMIC_ROUTES.some((route) => pathname === route || pathname.startsWith(route + '/'));
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    // 1. Cache-First for static assets (CSS, JS, icons, manifest)
    if (isStaticAsset(url.pathname)) {
        event.respondWith(
            caches.match(request).then((cached) => {
                if (cached) return cached;
                return fetch(request).then((response) => {
                    if (response && response.ok) {
                        const clone = response.clone();
                        caches.open(STATIC_CACHE).then((cache) => cache.put(request, clone));
                    }
                    return response;
                });
            })
        );
        return;
    }

    // 2. Network-First with Dynamic Cache Fallback for core academic pages
    if (request.mode === 'navigate' || isCacheablePage(url.pathname)) {
        event.respondWith(
            fetch(request)
                .then((response) => {
                    if (response && response.ok && isCacheablePage(url.pathname)) {
                        const clone = response.clone();
                        caches.open(PAGE_CACHE).then((cache) => cache.put(request, clone));
                    }
                    return response;
                })
                .catch(async () => {
                    const cached = await caches.match(request);
                    if (cached) return cached;
                    return caches.match(OFFLINE_URL);
                })
        );
    }
});
