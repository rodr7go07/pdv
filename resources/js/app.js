// Livewire 3 ya incluye Alpine.js; no se importa por separado.
import { registrarPos } from './pos';
import { registrarEtiquetas } from './etiquetas';
import { registrarEscaner } from './escaner';
import { registrarFoto } from './foto';
import { registrarPwa } from './pwa';
import { registrarConexion } from './conexion';
import { registrarSinInternet } from './sin-internet';
import { registrarTema } from './tema';
import { registrarImprimirLista } from './imprimir-lista';
import './compartir';

document.addEventListener('alpine:init', () => {
    registrarPos(window.Alpine);
    registrarEtiquetas(window.Alpine);
    registrarEscaner(window.Alpine);
    registrarFoto(window.Alpine);
    registrarPwa(window.Alpine);
    registrarConexion(window.Alpine);
    registrarSinInternet(window.Alpine);
    registrarTema(window.Alpine);
    registrarImprimirLista(window.Alpine);
});

// Al cerrar sesión se olvida la copia guardada de la pantalla de Venta (el service worker también lo hace al llegar al acceso).
document.addEventListener('submit', (evento) => {
    if (evento.target.matches?.('form[action$="/logout"]')) navigator.serviceWorker?.controller?.postMessage('olvidar-venta');
}, true);

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            // Sin service worker la app sigue funcionando; solo no es instalable.
        });
    });
}
