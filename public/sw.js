/*
 * Service worker del punto de venta.
 *
 * Guarda los archivos estáticos (CSS, JS, fuentes e íconos) para que la app abra rápido y muestra una página
 * informativa cuando no hay internet. NO guarda respuestas de Livewire ni ventas: la operación de caja contra el
 * servidor siempre requiere conexión para no vender con datos desactualizados.
 *
 * Única excepción (venta sin internet, decisión 95): la pantalla de Venta. Se guarda la última copia que el servidor
 * entregó para poder recargar o abrir la caja cuando se cae el internet y seguir vendiendo con el catálogo y las
 * ventas que la propia pantalla guarda en el equipo. Con internet siempre manda la del servidor, y esa copia se
 * borra al cerrar sesión (otra persona en el mismo equipo no debe encontrar la pantalla de la anterior).
 */
const VERSION = 'pdv-v2';
const CACHE_ESTATICOS = `${VERSION}-estaticos`;
const CACHE_VENTA = `${VERSION}-venta`;
const PAGINA_OFFLINE = '/offline.html';
const PAGINA_VENTA = '/venta';

const PRECACHE = [
    PAGINA_OFFLINE,
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/icons/icono.svg',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_ESTATICOS)
            .then((cache) => cache.addAll(PRECACHE))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((claves) => Promise.all(
                claves.filter((clave) => clave !== CACHE_ESTATICOS && clave !== CACHE_VENTA).map((clave) => caches.delete(clave)),
            ))
            .then(() => self.clients.claim()),
    );
});

// El script de Livewire no está en /build: su dirección lleva la versión (?id=…), así que cada versión es otra copia.
const esEstatico = (url) => url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || /^\/livewire\/livewire(\.min)?\.js$/.test(url.pathname);

/** Guarda la copia de la pantalla de Venta solo si de verdad es la caja (no el aviso de «abre tu turno» ni otra pantalla). */
async function guardarSiEsCaja(respuesta) {
    const texto = await respuesta.text();
    if (!texto.includes('x-data="pos(')) return;

    const cache = await caches.open(CACHE_VENTA);
    await cache.put(PAGINA_VENTA, new Response(texto, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }));
}

/** Con internet, la del servidor (y se guarda copia); sin internet, la última copia guardada. */
async function pantallaDeVenta(event) {
    try {
        const respuesta = await fetch(event.request);

        if (respuesta.ok && !respuesta.redirected && (respuesta.headers.get('content-type') || '').includes('text/html')) {
            event.waitUntil(guardarSiEsCaja(respuesta.clone()).catch(() => {}));
        }

        return respuesta;
    } catch {
        return (await caches.match(PAGINA_VENTA, { cacheName: CACHE_VENTA })) || caches.match(PAGINA_OFFLINE);
    }
}

/**
 * La pantalla de Venta pide guardar lo que necesita para abrir sin internet: la propia pantalla y los archivos que ya
 * cargó (la primera vez que se abre la app, el service worker aún no los vio pasar).
 */
async function calentarVenta(recursos) {
    const estaticos = await caches.open(CACHE_ESTATICOS);

    await Promise.all(recursos.map(async (direccion) => {
        const url = new URL(direccion, self.location.origin);
        if (url.origin !== self.location.origin || !esEstatico(url) || await estaticos.match(url)) return;

        try {
            const respuesta = await fetch(url);
            if (respuesta.ok) await estaticos.put(url, respuesta);
        } catch { /* sin internet: se intentará en la próxima apertura */ }
    }));

    try {
        const respuesta = await fetch(PAGINA_VENTA, { credentials: 'same-origin', cache: 'no-store' });
        if (respuesta.ok && !respuesta.redirected) await guardarSiEsCaja(respuesta);
    } catch { /* igual */ }
}

self.addEventListener('message', (event) => {
    if (event.data === 'olvidar-venta') event.waitUntil(caches.delete(CACHE_VENTA));
    else if (event.data?.tipo === 'calentar-venta') event.waitUntil(calentarVenta(event.data.recursos ?? []));
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate') {
        if (url.pathname === PAGINA_VENTA) { event.respondWith(pantallaDeVenta(event)); return; }

        // Al llegar al acceso (se cerró la sesión o se cambia de usuario) se olvida la pantalla de Venta guardada.
        if (url.pathname === '/login') event.waitUntil(caches.delete(CACHE_VENTA));

        // Navegación: siempre a la red; sin internet, página informativa.
        event.respondWith(fetch(request).catch(() => caches.match(PAGINA_OFFLINE)));
        return;
    }

    // Archivos compilados (nombre con hash) e íconos: primero caché. Los íconos no llevan hash: si cambian, sube VERSION.
    if (esEstatico(url)) {
        event.respondWith(
            caches.match(request).then((guardado) => {
                if (guardado) return guardado;

                return fetch(request).then((respuesta) => {
                    if (respuesta.ok) {
                        const copia = respuesta.clone();
                        caches.open(CACHE_ESTATICOS).then((cache) => cache.put(request, copia));
                    }
                    return respuesta;
                });
            }),
        );
    }
});
