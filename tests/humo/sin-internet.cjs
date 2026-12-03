/*
 * Prueba de humo de la venta sin internet (decisión 95) en un navegador real (Playwright).
 * Las pruebas de Pest no ejecutan el JavaScript de la caja: aquí se corta la red a media venta, se cobra sin
 * internet y se comprueba que, al volver la señal, la venta se envía sola y una sola vez.
 *
 *   node tests/humo/sin-internet.cjs <url> <usuario> <contraseña> <clave-de-un-artículo> <clave-de-otro-artículo>
 *   ej.: node tests/humo/sin-internet.cjs http://localhost:8000 encargado password 7501055363057 7501031311309
 *
 * Mismas condiciones que `venta.cjs` (servidor levantado, usuario con turno abierto, artículos con esas claves).
 * Termina con código 1 si algo falla.
 */
const { chromium } = require('playwright');

const [url, usuario, clave, codigoA, codigoB] = process.argv.slice(2);
if (!url || !usuario || !clave || !codigoA || !codigoB) {
    console.error('Uso: node tests/humo/sin-internet.cjs <url> <usuario> <contraseña> <clave-de-un-artículo> <clave-de-otro-artículo>');
    process.exit(2);
}

const fallos = [];
const comprobar = (nombre, ok, detalle = '') => {
    console.log(`${ok ? 'OK   ' : 'FALLA'} ${nombre}${detalle ? ' — ' + detalle : ''}`);
    if (!ok) fallos.push(nombre);
};

(async () => {
    const navegador = await chromium.launch();
    const contexto = await navegador.newContext({ viewport: { width: 1280, height: 800 } });
    const p = await contexto.newPage();
    const errores = [];
    p.on('pageerror', (e) => errores.push(e.message));

    const datos = (fn, arg) => p.evaluate(fn, arg);
    const caja = () => datos(() => {
        const d = window.Alpine.$data(document.querySelector('[x-ref="lista"]'));
        return {
            lineas: d.lineas.length, modoLocal: d.modoLocal, catalogoListo: d.catalogoLocal.listo, catalogo: d.catalogoLocal.cantidad,
            guardadas: d.ventasLocales.lista.length, errores: d.ventasConError, aviso: d.aviso, modal: d.modal,
        };
    });
    // «Se ve» = aparece en unos segundos (Alpine pinta en el siguiente ciclo, no al instante del clic).
    const visible = (localizador, ms = 6000) => localizador.first().waitFor({ state: 'visible', timeout: ms }).then(() => true, () => false);
    const esperar = async (condicion, ms = 20000) => {
        const limite = Date.now() + ms;
        while (Date.now() < limite) {
            if (await condicion()) return true;
            await p.waitForTimeout(250);
        }
        return false;
    };

    await p.goto(`${url}/login`);
    await p.fill('input[type=text]', usuario);
    await p.fill('input[type=password]', clave);
    await p.click('button[type=submit]');
    await p.waitForTimeout(1800);
    await p.goto(`${url}/venta`);
    await p.waitForTimeout(1500);

    // Folios que ya existen en Ventas: la venta enviada debe aparecer con un folio que no estaba.
    const foliosEnVentas = async () => {
        await p.goto(`${url}/ventas`);
        await p.waitForLoadState('networkidle');
        return new Set((await p.locator('body').innerText()).match(/\bA-\d{6}\b/g) ?? []);
    };
    const foliosAntes = await foliosEnVentas();
    await p.goto(`${url}/venta`);
    await p.waitForTimeout(1500);

    const campo = p.locator('input[aria-label="Código del artículo"]');

    // 1) Con internet: la caja guarda el catálogo en el equipo.
    comprobar('el catálogo se guarda en el equipo al abrir la caja', await esperar(async () => (await caja()).catalogoListo, 40000), `artículos: ${(await caja()).catalogo}`);
    comprobar('con internet no está en modo local', (await caja()).modoLocal === false);

    // 2) Venta empezada con internet…
    await campo.fill(codigoA);
    await campo.press('Enter');
    comprobar('con internet el escaneo agrega el artículo', await esperar(async () => (await caja()).lineas === 1, 8000));

    // 3) …y se cae la red a media venta.
    await contexto.setOffline(true);
    comprobar('al irse la red la caja pasa a modo local', await esperar(async () => (await caja()).modoLocal === true, 8000));
    comprobar('la franja dice que se puede seguir vendiendo', await visible(p.locator('text=/Puedes seguir vendiendo/')));

    // 4) Sin internet se sigue escaneando: la búsqueda sale del catálogo guardado.
    await campo.fill(codigoB);
    await campo.press('Enter');
    comprobar('sin internet el escaneo agrega el artículo con el catálogo guardado', await esperar(async () => (await caja()).lineas === 2, 8000), `renglones: ${(await caja()).lineas}`);

    // 5) Cobro sin internet: sin llamar al servidor, con aviso y sin opciones de ticket.
    await p.getByRole('button', { name: /^COBRAR|Cobrar/ }).first().click();
    comprobar('el cobro abre sin internet con su total', await visible(p.locator('text=Total a cobrar')));
    comprobar('el cobro avisa que se guarda en el equipo', await visible(p.locator('text=/la venta se guarda en este equipo/')));
    await p.keyboard.press('Enter');
    comprobar('confirmar el cobro guarda la venta', await visible(p.locator('h2:has-text("Venta guardada")')));
    comprobar('la venta queda en la lista de guardadas', await esperar(async () => (await caja()).guardadas === 1, 5000));
    comprobar('sin internet se ofrece el ticket provisional', await visible(p.getByRole('button', { name: /Imprimir ticket provisional/ })));
    comprobar('sin internet no se ofrece el ticket del servidor', !(await p.getByRole('button', { name: /Compartir PDF/ }).isVisible()));
    await p.keyboard.press('Enter'); // Nueva venta
    await p.waitForTimeout(400);

    // 6) Vuelve la señal: la venta se envía sola y la lista queda vacía.
    await contexto.setOffline(false);
    comprobar('al volver la red la caja sale del modo local', await esperar(async () => (await caja()).modoLocal === false, 20000));
    comprobar('la venta guardada se envía sola', await esperar(async () => (await caja()).guardadas === 0, 20000), `pendientes: ${(await caja()).guardadas}`);
    const final = await caja();
    comprobar('no quedan ventas con error', final.errores === 0);
    comprobar('la caja avisa que se envió', /Se envió 1 venta/.test(final.aviso), final.aviso);

    // 7) Lo enviado quedó registrado en el servidor (aparece en Ventas con su folio definitivo).
    await p.goto(`${url}/ventas`);
    await p.waitForTimeout(1500);
    const foliosDespues = await foliosEnVentas();
    const nuevos = [...foliosDespues].filter((f) => !foliosAntes.has(f));
    comprobar('la venta enviada aparece en Ventas con un folio definitivo nuevo', nuevos.length === 1, `nuevos: ${nuevos.join(', ') || 'ninguno'}`);

    // 8) Recargar la caja sin red: el service worker entrega la última copia de la pantalla y todo sigue funcionando.
    await p.goto(`${url}/venta`);
    await p.waitForTimeout(1000);
    await campo.fill(codigoA);
    await campo.press('Enter');
    comprobar('con internet vuelve a agregarse el artículo antes de recargar', await esperar(async () => (await caja()).lineas === 1, 8000));
    const copiaLista = await esperar(() => datos(async () => {
        for (const nombre of await caches.keys()) {
            if (nombre.endsWith('-venta') && await (await caches.open(nombre)).match('/venta')) return true;
        }
        return false;
    }), 30000);
    comprobar('el service worker guardó la pantalla de Venta', copiaLista);

    await contexto.setOffline(true);
    await p.reload();
    await p.waitForTimeout(1500);
    const sinRed = await esperar(async () => { try { return (await caja()).modoLocal === true; } catch { return false; } }, 15000);
    comprobar('recargar la caja sin internet abre la pantalla de Venta', sinRed);
    if (sinRed) {
        const estado = await caja();
        comprobar('tras recargar sin internet el catálogo guardado sigue disponible', estado.catalogoListo && estado.catalogo > 0, `artículos: ${estado.catalogo}`);
        comprobar('tras recargar sin internet la venta empezada sigue en pantalla', estado.lineas === 1, `renglones: ${estado.lineas}`);
    }
    await contexto.setOffline(false);

    comprobar('sin errores de JavaScript en la página', errores.length === 0, errores.join(' | '));

    await navegador.close();
    console.log(fallos.length ? `\n${fallos.length} comprobación(es) fallaron.` : '\nTodo en orden.');
    process.exit(fallos.length ? 1 : 0);
})();
