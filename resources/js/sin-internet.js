/*
 * Venta sin internet (decisión 95).
 *
 * Todo lo que la caja necesita para seguir vendiendo cuando se cae la red vive en IndexedDB:
 *   - `articulos`: el catálogo (se baja completo la primera vez y después solo lo que cambió).
 *   - `cola`: las ventas cobradas sin internet, cada una con su UUID, esperando a enviarse.
 *   - `meta`: la fecha de la última descarga del catálogo y el contador de folios provisionales.
 *
 * El servidor es la autoridad: al recibir una venta la valida y la registra una sola vez (el UUID es único, así un
 * reintento nunca duplica). Aquí solo se guarda, se busca y se envía.
 */

const NOMBRE_BD = 'pdv-sin-internet';
const VERSION_BD = 1;

let abierta = null;

function abrir() {
    if (abierta) return abierta;

    abierta = new Promise((resolver, rechazar) => {
        if (typeof indexedDB === 'undefined') { rechazar(new Error('Este navegador no puede guardar ventas sin internet.')); return; }

        const peticion = indexedDB.open(NOMBRE_BD, VERSION_BD);
        peticion.onupgradeneeded = () => {
            const bd = peticion.result;
            bd.createObjectStore('articulos', { keyPath: 'id' });
            bd.createObjectStore('meta', { keyPath: 'clave' });
            bd.createObjectStore('cola', { keyPath: 'uuid' });
        };
        peticion.onsuccess = () => {
            peticion.result.onversionchange = () => { peticion.result.close(); abierta = null; };
            resolver(peticion.result);
        };
        peticion.onerror = () => { abierta = null; rechazar(peticion.error); };
        peticion.onblocked = () => { abierta = null; rechazar(new Error('Cierra las otras pestañas de la caja y vuelve a intentar.')); };
    });

    return abierta;
}

/** Corre `fn(almacenes)` en una transacción y espera a que se confirme; lo que devuelva `fn` es el resultado. */
async function transaccion(nombres, modo, fn) {
    const bd = await abrir();

    return new Promise((resolver, rechazar) => {
        const t = bd.transaction(nombres, modo);
        const almacenes = Object.fromEntries([].concat(nombres).map((n) => [n, t.objectStore(n)]));
        let resultado;

        t.oncomplete = () => resolver(resultado);
        t.onerror = () => rechazar(t.error);
        t.onabort = () => rechazar(t.error ?? new Error('No se pudo guardar en este equipo.'));

        try { resultado = fn(almacenes, t); } catch (e) { try { t.abort(); } catch { /* ya estaba cerrada */ } rechazar(e); }
    });
}

const pedir = (peticion) => new Promise((resolver, rechazar) => {
    peticion.onsuccess = () => resolver(peticion.result);
    peticion.onerror = () => rechazar(peticion.error);
});

const leerTodo = async (nombre) => {
    const bd = await abrir();
    return pedir(bd.transaction(nombre, 'readonly').objectStore(nombre).getAll());
};

const leerUno = async (nombre, clave) => {
    const bd = await abrir();
    return pedir(bd.transaction(nombre, 'readonly').objectStore(nombre).get(clave));
};

/** Identificador único de la venta. `crypto.randomUUID` solo existe con https; getRandomValues sirve también en http. */
export function nuevoUuid() {
    if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();

    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');

    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

// ─── Catálogo ───────────────────────────────────────────────────────────────────

/** Sin acentos y en minúsculas: «Jabón» y «jabon» son lo mismo (la base de datos también los junta). */
const normalizar = (texto) => String(texto ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const catalogo = {
    porId: new Map(),
    porClave: new Map(),
    cargado: false,
};

function indexar(a) {
    a._texto = normalizar(`${a.clave} ${a.descripcion} ${(a.claves ?? []).join(' ')}`);
    catalogo.porId.set(a.id, a);
    for (const c of [a.clave, ...(a.claves ?? [])]) catalogo.porClave.set(normalizar(c), a);
}

function desindexar(id) {
    const a = catalogo.porId.get(id);
    if (!a) return;
    catalogo.porId.delete(id);
    for (const c of [a.clave, ...(a.claves ?? [])]) {
        if (catalogo.porClave.get(normalizar(c)) === a) catalogo.porClave.delete(normalizar(c));
    }
}

/** Solo lo que la caja necesita para vender; se guarda tal cual lo manda el servidor (`PosController::catalogo`). */
const guardable = (a) => ({
    id: a.id, clave: a.clave, descripcion: a.descripcion, unidad: a.unidad, decimales: a.decimales, granel: a.granel,
    inventariable: a.inventariable, existencia: a.existencia, precios: a.precios, claves: a.claves ?? [],
});

/** Carga el catálogo guardado en el equipo a la memoria (una sola vez). Devuelve cuántos artículos hay. */
export async function cargarCatalogo() {
    if (!catalogo.cargado) {
        for (const a of await leerTodo('articulos')) indexar(a);
        catalogo.cargado = true;
    }

    return catalogo.porId.size;
}

export const infoCatalogo = async () => {
    const meta = await leerUno('meta', 'catalogo');
    return { cantidad: catalogo.porId.size, descargadoEn: meta?.descargadoEn ?? null, completo: !!meta?.desde };
};

/**
 * Baja el catálogo. La primera vez (o con `completo`) lo baja entero y quita lo que ya no existe; después solo trae lo
 * que cambió desde la última descarga (incluidos los desactivados y eliminados, para quitarlos).
 */
export async function actualizarCatalogo(url, { completo = false } = {}) {
    await cargarCatalogo();
    const meta = await leerUno('meta', 'catalogo');
    // Las claves alternas, impuestos y unidades no siempre marcan el artículo como cambiado: una vez al día se baja todo.
    const completoYa = completo || !meta?.completaEn || Date.now() - meta.completaEn > 24 * 3600 * 1000;
    const desde = completoYa ? null : (meta?.desde ?? null);
    const vistos = new Set();
    let despues = null;
    let ahora = null;

    do {
        const consulta = new URLSearchParams();
        if (desde) consulta.set('desde', desde);
        if (despues) consulta.set('despues', despues);
        const texto = consulta.toString();

        const r = await fetch(`${url}${texto ? `?${texto}` : ''}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store',
            signal: AbortSignal.timeout(30000),
        });
        if (!r.ok) throw new Error(`catálogo ${r.status}`);

        const pagina = await r.json();
        ahora ??= pagina.ahora;
        await aplicarPagina(pagina.articulos, vistos);
        despues = pagina.siguiente;
    } while (despues);

    // Descarga completa: lo que el servidor ya no entregó ya no se vende.
    if (!desde) {
        const sobrantes = [...catalogo.porId.keys()].filter((id) => !vistos.has(id));
        if (sobrantes.length) await quitarArticulos(sobrantes);
    }

    // Un respiro de 5 s hacia atrás: lo que cambió mientras bajaba la última página no se pierde.
    await transaccion('meta', 'readwrite', ({ meta: m }) => m.put({
        clave: 'catalogo',
        desde: new Date(Date.parse(ahora) - 5000).toISOString(),
        descargadoEn: Date.now(),
        completaEn: desde ? meta.completaEn : Date.now(),
    }));

    return catalogo.porId.size;
}

async function aplicarPagina(articulos, vistos) {
    const guardar = articulos.filter((a) => a.activo && !a.eliminado).map(guardable);
    const quitar = articulos.filter((a) => !a.activo || a.eliminado).map((a) => a.id);
    guardar.forEach((a) => vistos.add(a.id));

    await transaccion('articulos', 'readwrite', ({ articulos: s }) => {
        guardar.forEach((a) => s.put(a));
        quitar.forEach((id) => s.delete(id));
    });

    quitar.forEach(desindexar);
    guardar.forEach((a) => { desindexar(a.id); indexar({ ...a }); });
}

async function quitarArticulos(ids) {
    await transaccion('articulos', 'readwrite', ({ articulos: s }) => ids.forEach((id) => s.delete(id)));
    ids.forEach(desindexar);
}

/** Un UPC-A de 12 dígitos es el EAN-13 con un 0 al frente: según el lector llega de una forma o de la otra. */
function variantesUpc(clave) {
    if (!/^\d{12,13}$/.test(clave)) return [];
    if (clave.length === 12) return [`0${clave}`];
    return clave[0] === '0' ? [clave.slice(1)] : [];
}

/** Lo mismo que `PosController::buscar`: coincidencia exacta con la clave (o una alterna) o, si no, por nombre. */
export function buscarLocal(texto) {
    const buscado = normalizar(texto.trim());
    if (!buscado) return { exacto: false, articulos: [] };

    const exacto = [buscado, ...variantesUpc(buscado)].map((c) => catalogo.porClave.get(c)).find(Boolean);
    if (exacto) return { exacto: true, articulos: [{ ...exacto, _texto: undefined }] };

    const articulos = [...catalogo.porId.values()]
        .filter((a) => a._texto.includes(buscado))
        .sort((x, y) => x.descripcion.localeCompare(y.descripcion, 'es'))
        .slice(0, 15)
        .map((a) => ({ ...a, _texto: undefined }));

    return { exacto: false, articulos };
}

// ─── Ventas guardadas ───────────────────────────────────────────────────────────

/** Folio provisional del ticket (P-A-000001): consecutivo por caja en este equipo; el definitivo lo da el servidor al enviar. */
export function siguienteFolioProvisional(cajaId, serie) {
    return transaccion('meta', 'readwrite', ({ meta }) => new Promise((resolver, rechazar) => {
        const clave = `folio-${cajaId}`;
        const lectura = meta.get(clave);
        lectura.onerror = () => rechazar(lectura.error);
        lectura.onsuccess = () => {
            const numero = (lectura.result?.ultimo ?? 0) + 1;
            meta.put({ clave, ultimo: numero });
            resolver(`P-${serie || 'X'}-${String(numero).padStart(6, '0')}`);
        };
    }));
}

/** Avisa a las demás pestañas y pantallas (por ejemplo, la de cerrar turno) que la lista de ventas guardadas cambió. */
const canal = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('pdv-ventas-guardadas');
const avisarCambio = () => {
    canal?.postMessage('cambio');
    window.dispatchEvent(new CustomEvent('pdv-ventas-guardadas'));
};

export const guardarVenta = (venta) => transaccion('cola', 'readwrite', ({ cola }) => { cola.put(venta); }).then(avisarCambio);

export const quitarVenta = (uuid) => transaccion('cola', 'readwrite', ({ cola }) => { cola.delete(uuid); }).then(avisarCambio);

/** Cambia una venta guardada leyéndola y escribiéndola en la misma transacción (otra pestaña no se la pisa). */
export const actualizarVenta = (uuid, cambios) => transaccion('cola', 'readwrite', ({ cola }) => {
    const lectura = cola.get(uuid);
    lectura.onsuccess = () => { if (lectura.result) cola.put({ ...lectura.result, ...cambios }); };
}).then(avisarCambio);

/** Las ventas pendientes de un usuario, de la más vieja a la más nueva. */
export async function ventasGuardadas(usuarioId) {
    return (await leerTodo('cola')).filter((v) => v.usuarioId === usuarioId).sort((a, b) => a.creada - b.creada);
}

// ─── Envío ──────────────────────────────────────────────────────────────────────

/**
 * Envía las ventas pendientes, de una en una y en el orden en que se cobraron.
 *   200 → registrada (o ya lo estaba): sale de la cola.
 *   422 → el servidor la rechazó y reintentar no ayuda: se queda marcada con el motivo, para que la revise un encargado.
 *   401/419 → la sesión caducó: se detiene y se conserva todo.
 *   sin red, 429 o 5xx → se detiene y se reintenta más tarde (la quinta falla de una misma venta la marca como error).
 * Devuelve `{ enviadas, avisos, detenido }`; `avisos` lista lo que el servidor anotó (precios distintos, existencia…).
 */
export async function enviarVentas({ usuarioId, url, csrf }) {
    const correr = async () => {
        const resultado = { enviadas: 0, avisos: [], detenido: null, ocupado: false };

        for (const venta of await ventasGuardadas(usuarioId)) {
            if (venta.estado === 'error') continue;

            let r;
            try {
                r = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf() },
                    credentials: 'same-origin',
                    body: JSON.stringify(venta.datos),
                    signal: AbortSignal.timeout(25000),
                });
            } catch {
                resultado.detenido = 'red';
                break;
            }

            if (r.status === 401 || r.status === 419) { resultado.detenido = 'sesion'; break; }

            if (r.status === 429) { resultado.detenido = 'servidor'; break; }

            // El servidor falló al registrar esta venta: se reintenta más tarde, pero una venta que falla una y otra vez no
            // debe frenar para siempre a las demás: a la quinta se marca para que la revise un encargado.
            if (r.status >= 500) {
                const intentos = (venta.intentos ?? 0) + 1;
                await actualizarVenta(venta.uuid, { intentos, ...(intentos >= 5 ? { estado: 'error', error: `El servidor falló al registrar la venta (${r.status}).` } : {}) });
                resultado.detenido = 'servidor';
                break;
            }

            const cuerpo = await r.json().catch(() => ({}));

            // Sin turno abierto en esa caja (por ejemplo, se cerró desde otro aparato): la venta ya está cobrada, así que
            // se queda guardada, sin marcarla como error, hasta que se abra el turno; se envía sola al volver a Venta.
            if (r.status === 422 && cuerpo.errores?.turno) { resultado.detenido = 'turno'; break; }

            if (r.ok && cuerpo.ok) {
                await quitarVenta(venta.uuid);
                resultado.enviadas++;

                const distinto = Math.round(parseFloat(cuerpo.total) * 100) !== venta.resumen?.totalCentavos;
                const notas = [...(cuerpo.diferencias ?? []), ...(distinto ? [`El total del servidor ($${cuerpo.total}) no coincide con el que se cobró en la caja.`] : [])];
                if (notas.length) resultado.avisos.push({ folio: cuerpo.folio, folioProvisional: venta.datos.folio_provisional, notas });
                continue;
            }

            await actualizarVenta(venta.uuid, {
                estado: 'error',
                error: cuerpo.mensaje || (r.status === 403 ? 'No tienes permiso para cobrar ventas.' : `El servidor no pudo registrar la venta (${r.status}).`),
                intentos: (venta.intentos ?? 0) + 1,
            });
        }

        return resultado;
    };

    // Dos pestañas de la caja no envían a la vez (aunque el UUID evita duplicados, así no se estorban).
    if (navigator.locks) {
        return navigator.locks.request('pdv-enviar-ventas', { ifAvailable: true }, (candado) => (candado ? correr() : { enviadas: 0, avisos: [], detenido: null, ocupado: true }));
    }

    return correr();
}

// ─── Aviso para otras pantallas ─────────────────────────────────────────────────

/**
 * `$store.sinInternet.pendientes`: cuántas ventas guardadas sin enviar hay en este equipo para quien tiene la sesión
 * abierta (con error o por enviar). La pantalla de cerrar turno lo usa: el corte debe incluirlas, así que no se cierra
 * hasta que se envíen.
 */
export function registrarSinInternet(Alpine) {
    Alpine.store('sinInternet', {
        pendientes: 0,

        init() {
            const recontar = () => this.contar();
            canal?.addEventListener('message', recontar);
            window.addEventListener('pdv-ventas-guardadas', recontar);
            document.addEventListener('livewire:navigated', recontar);
            recontar();
        },

        async contar() {
            const usuario = Number(document.querySelector('meta[name="usuario-id"]')?.content);
            if (!usuario) { this.pendientes = 0; return; }

            try {
                this.pendientes = (await ventasGuardadas(usuario)).length;
            } catch {
                this.pendientes = 0; // sin almacenamiento en el equipo: no hay ventas guardadas
            }
        },
    });
}
