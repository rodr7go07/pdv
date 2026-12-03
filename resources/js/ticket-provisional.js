/*
 * Ticket provisional de una venta cobrada sin internet (decisión 95).
 *
 * El servidor no está al alcance, así que el ticket se arma aquí con lo que la caja ya sabe y se imprime con el
 * navegador (mismo camino que el ticket normal: 58/80 mm). Lleva el folio provisional y una leyenda que avisa que
 * el folio definitivo se asigna cuando la venta llega al sistema. El ticket oficial (PDF, WhatsApp, reimpresión)
 * existe hasta que la venta se envía.
 */

const escapar = (texto) => String(texto ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const moneda = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
const dinero = (centavos) => moneda.format(centavos / 100);

/**
 * @param {object} t Datos guardados con la venta: tienda, caja, cajero, fecha (ISO), folio, ancho (mm), lineas
 *                   [{descripcion, cantidad, unidad, precio, importe}], descuento, total, pagos [{etiqueta, monto}],
 *                   cambio (todo el dinero en centavos).
 */
export function htmlTicketProvisional(t) {
    const fecha = new Date(t.fecha).toLocaleString('es-MX', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    const par = (izquierda, derecha, clase = '') => `<div class="par ${clase}"><span>${escapar(izquierda)}</span><span>${escapar(derecha)}</span></div>`;

    const lineas = t.lineas.map((l) => `
        <div class="linea">${escapar(l.descripcion)}</div>
        ${par(`  ${l.cantidad} ${l.unidad ?? ''} x ${dinero(l.precio)}`, dinero(l.importe))}`).join('');

    const pagos = t.pagos.map((p) => par(p.etiqueta, dinero(p.monto))).join('');

    return `<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Ticket provisional ${escapar(t.folio)}</title>
<style>
@page { size: ${Number(t.ancho) || 58}mm auto; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; padding: 3mm; width: ${Number(t.ancho) || 58}mm; font: 11px/1.35 "Courier New", monospace; color: #000; background: #fff; }
h1 { margin: 0; font-size: 14px; text-align: center; }
.centro { text-align: center; }
.par { display: flex; justify-content: space-between; gap: 6px; }
.par span:last-child { white-space: nowrap; }
.linea { margin-top: 3px; word-break: break-word; }
.total { font-size: 14px; font-weight: bold; }
.sep { border-top: 1px dashed #000; margin: 5px 0; }
.leyenda { margin-top: 6px; font-weight: bold; text-align: center; }
</style></head>
<body>
<h1>${escapar(t.tienda)}</h1>
<div class="centro">TICKET PROVISIONAL</div>
<div class="sep"></div>
${par('Folio', t.folio)}
${par('Fecha', fecha)}
${par('Caja', t.caja)}
${par('Atendió', t.cajero)}
<div class="sep"></div>
${lineas}
<div class="sep"></div>
${t.descuento > 0 ? par('Descuentos', `-${dinero(t.descuento)}`) : ''}
${par('TOTAL', dinero(t.total), 'total')}
${pagos}
${t.cambio > 0 ? par('Cambio', dinero(t.cambio)) : ''}
<div class="sep"></div>
<div class="leyenda">Venta cobrada sin conexión.<br>Este ticket es provisional: el folio definitivo se asigna al registrar la venta en el sistema.</div>
<div class="centro" style="margin-top:6px">¡Gracias por su compra!</div>
</body></html>`;
}

/** Lo imprime con el navegador en un marco oculto. Devuelve true si se mandó a imprimir. */
export function imprimirTicketProvisional(ticket) {
    return new Promise((resolver) => {
        const marco = document.createElement('iframe');
        marco.style.cssText = 'position:fixed;width:0;height:0;border:0;visibility:hidden';
        marco.addEventListener('load', () => {
            try {
                marco.contentWindow.focus();
                marco.contentWindow.print();
                resolver(true);
            } catch {
                resolver(false);
            }
            setTimeout(() => marco.remove(), 60000);
        });
        marco.srcdoc = htmlTicketProvisional(ticket);
        document.body.appendChild(marco);
        setTimeout(() => resolver(false), 20000);
    });
}
