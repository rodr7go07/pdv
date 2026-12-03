/*
 * Aviso de falta de internet.
 * En la mayoría de las pantallas la caja necesita conexión (el service worker no guarda páginas), así que en lugar de
 * dejar que una pantalla falle en silencio se avisa con una franja arriba y se frena el cambio de pantalla
 * (wire:navigate). La pantalla de Venta sí sigue vendiendo sin internet (decisión 95): ahí la franja lo dice.
 *
 * `navigator.onLine` en falso es confiable; en verdadero solo dice que hay red (un Wi-Fi sin salida a internet también
 * da verdadero). Por eso, al volver la red se comprueba con una petición real al servidor (`/up`), y la pantalla de
 * Venta avisa con `fallo()` cuando una consulta no llega aunque el navegador crea que sí hay conexión.
 */
export function registrarConexion(Alpine) {
    Alpine.store('conexion', {
        enLinea: navigator.onLine,
        recuperada: false, // «ya volvió» se muestra unos segundos
        llamar: false, // hace parpadear la franja cuando intentan navegar sin conexión
        _t: null,
        _vigilancia: null,
        _alVolver: [],

        init() {
            window.addEventListener('offline', () => this.fallo());
            window.addEventListener('online', () => this.verificar());
            document.addEventListener('visibilitychange', () => { if (!document.hidden && !this.enLinea) this.verificar(); });

            // Sin internet, abrir otra pantalla solo mostraría el error del navegador: se queda donde está.
            document.addEventListener('alpine:navigate', (evento) => {
                if (this.enLinea) return;
                evento.preventDefault();
                this.llamar = true;
                setTimeout(() => (this.llamar = false), 600);
            });

            if (!this.enLinea) this.vigilar();
        },

        cambiar(enLinea) {
            const volvio = enLinea && !this.enLinea;
            this.enLinea = enLinea;
            clearTimeout(this._t);
            this.recuperada = volvio;
            if (volvio) {
                this._t = setTimeout(() => (this.recuperada = false), 4000);
                this._alVolver.forEach((fn) => { try { fn(); } catch { /* un aviso que falla no debe frenar a los demás */ } });
            }
        },

        /** Una consulta al servidor no llegó (o el navegador avisó que se fue la red): se da por caída hasta comprobar lo contrario. */
        fallo() {
            if (this.enLinea) this.cambiar(false);
            this.vigilar();
        },

        /** Pregunta al servidor si ya responde; si sí, avisa que volvió la conexión. */
        async verificar() {
            try {
                const r = await fetch(`/up?c=${Date.now()}`, { cache: 'no-store', credentials: 'omit', signal: AbortSignal.timeout(5000) });
                if (!r.ok) return false;
            } catch {
                return false;
            }

            clearInterval(this._vigilancia);
            this._vigilancia = null;
            this.cambiar(true);

            return true;
        },

        /** Mientras no hay conexión, cada pocos segundos se comprueba si ya volvió. */
        vigilar() {
            if (this._vigilancia) return;
            this._vigilancia = setInterval(() => this.verificar(), 8000);
        },

        /** Registra algo que hacer cuando vuelva la conexión (enviar las ventas guardadas). Devuelve cómo quitarlo. */
        alVolver(fn) {
            this._alVolver.push(fn);

            return () => { this._alVolver = this._alVolver.filter((f) => f !== fn); };
        },
    });
}
