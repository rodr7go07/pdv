# Plan de trabajo — Punto de Venta (inspirado en SICAR)

Sistema de punto de venta web para **una tienda** (la tienda de un amigo; él es el usuario final y quien resuelve las dudas de negocio), usable desde PC de caja, tablet y teléfono.
Servidor en la nube (DigitalOcean). Internet de respaldo en la tienda (router con failover 4G/5G) para mitigar caídas.

## Stack

- **Backend:** Laravel (última versión estable), PHP 8.3+
- **UI:** Livewire (última versión estable) + Alpine.js + Tailwind CSS
- **Base de datos:** MySQL 8
- **Roles y permisos:** `spatie/laravel-permission`
- **Importación/exportación Excel:** `maatwebsite/excel` (o `openspout/openspout` si se busca algo más ligero)
- **Pruebas:** Pest
- **PWA:** manifest + service worker propio (instalable en teléfono/tablet; página offline informativa, sin operación offline)
- **Desarrollo local:** Windows + Laragon
- **Producción:** Droplet DigitalOcean + Nginx + Certbot

## Decisiones técnicas clave (aplican a todas las fases)

1. **Dinero:** columnas `DECIMAL(12,2)` para importes y `DECIMAL(12,4)` para costos unitarios. Nunca `float`. Cálculos con `brick/math` o bcmath, redondeo explícito.
2. **Cantidades:** `DECIMAL(12,3)` para soportar artículos a granel (kg, litros).
3. **La existencia no se edita directamente.** Todo cambio de inventario pasa por un **movimiento** (kardex): compra, venta, cancelación, ajuste, conteo físico, devolución. La existencia en `articulos` es un acumulado que se actualiza dentro de la misma transacción que crea el movimiento.
4. **Ventas con "foto" del momento:** cada partida de venta guarda descripción, precio, costo e impuestos tal como estaban al vender. Cambiar el precio de un artículo nunca altera ventas pasadas.
5. **Transacciones y bloqueos:** registrar una venta, compra o ajuste se hace en `DB::transaction()` con `lockForUpdate()` sobre los artículos afectados.
6. **Folios:** consecutivos por serie (ej. serie por caja), sin duplicados; ver decisión 21.
7. **Nada se borra:** ventas y movimientos se **cancelan** (con motivo, usuario y fecha), no se eliminan. Catálogos con soft deletes.
8. **Auditoría:** registrar quién y cuándo en operaciones sensibles (cancelaciones, cambios de precio, ajustes, retiros de caja).
9. **Lógica de negocio en servicios/acciones** (`app/Actions` o `app/Services`), no en componentes Livewire. Los componentes solo orquestan UI.
10. **Responsive primero:** toda pantalla debe funcionar en teléfono (360px) y en PC.
11. **Acceso:** login por usuario o correo (columna `usuario` única, correo opcional). Sin registro público ni recuperación por correo: el administrador da de alta a los usuarios y restablece contraseñas. Los usuarios tienen `activo`; uno desactivado pierde la sesión de inmediato.
12. **Permisos:** catálogo en el enum `App\Enums\Permiso` y asignación por rol en `App\Enums\Rol`. `RolesYPermisosSeeder` es idempotente y se ejecuta en cada despliegue. Cada fase nueva agrega sus permisos al enum. (Ampliada en la decisión 69: los roles viven en la base de datos y se editan desde la pantalla Roles.)
13. **Front-end:** Tailwind v4 (tokens en `resources/css/app.css`), fuentes autoalojadas con Fontsource, iconos Phosphor (`codeat3/blade-phosphor-icons`). Identidad visual: rótulo añil + acento rosa mexicano + motivo de ticket térmico.
14. **Caché:** Laravel 13 no deserializa objetos desde la caché; se guardan arreglos de atributos, no modelos.
15. **Precios e impuestos:** el costo se captura **sin** impuestos y los precios de venta (1, 2 y 3) **con** impuestos incluidos, como se maneja al público en México. El margen es la utilidad sobre el costo usando el precio sin impuestos; las tasas de IVA e IEPS se suman. Cálculos en `App\Services\CalculadoraPrecios` con `brick/math`, redondeo a centavos hacia arriba. *Por confirmar con el dueño.*
16. **Claves:** la clave principal y las alternas son únicas en todo el sistema, incluso contra artículos eliminados (la clave queda reservada). Un artículo lleva como máximo un IVA y puede llevar varios IEPS.
17. **Catálogos:** departamentos, unidades e impuestos no se eliminan, se desactivan. Un artículo ligado a un catálogo desactivado sigue siendo editable.
18. **Importación de Excel:** de todo o nada. Si alguna fila tiene error no se guarda ninguna y se reporta fila por fila. Si la clave ya existe se actualiza ese artículo y las celdas vacías conservan el valor actual. Los departamentos nuevos se crean; unidades e impuestos deben existir.
19. **Costeo (provisional):** cada compra guarda el **último costo** y el **costo promedio ponderado** del artículo (el promedio ignora existencia negativa o cero). En Configuración se elige cuál es el *costo vigente* (el de `articulos.costo`, usado para márgenes, utilidad y valor del inventario); por defecto, promedio. Cambiar el método aplica desde la siguiente compra. Cada cambio del costo vigente por compra queda en `historial_precios` con origen `compra`.
20. **Inventario:** `RegistrarMovimientoInventario` es la única vía que cambia `articulos.existencia`; la columna no es asignable en masa. Los artículos no inventariables no generan movimientos. Existencia negativa permitida por defecto (`configuracion.vender_sin_existencia`).
21. **Folios:** tabla `folios` por serie; cada folio sale de un `UPDATE ... increment` atómico dentro de la transacción del documento (`App\Services\Folios`, ver también 50). Compras usan la serie `C` (`C-000001`).
22. **Conteo físico:** al contar se guarda lo que decía el sistema; al aplicar se ajusta solo la *diferencia* (contado − sistema al contar), así las ventas hechas durante el conteo no se pierden. Se puede contar solo una parte del inventario.
23. **Cancelar una compra** regresa las existencias (movimiento `cancelacion_compra`) pero no revierte los costos; el siguiente movimiento de compra los recalcula.
24. **Caja (punto de venta):** el carrito vive en el navegador (Alpine) para que escanear sea instantáneo; al cobrar, el servidor vuelve a leer precios, impuestos y existencias de la base (con los artículos bloqueados) y recalcula todo. Nunca se confía en los precios que manda la pantalla. El dinero en el navegador se maneja en enteros (centavos) para coincidir con el servidor.
25. **Descuentos:** por partida y general, por porcentaje o monto, siempre con permiso `ventas.descuento` (verificado en el servidor). El descuento general se reparte entre las partidas en proporción a su importe, en centavos exactos (decisión 55). Una venta no puede quedar en $0.
26. **Pagos:** efectivo, tarjeta y transferencia, solos o mezclados. Tarjeta y transferencia se cobran exactos; solo el efectivo genera cambio. En `venta_pagos` el efectivo se guarda por lo aplicado a la venta; lo recibido y el cambio van en `ventas`.
27. **Cancelar una venta:** requiere `ventas.cancelar` y motivo; regresa el inventario; no se permite si la venta ya tiene devoluciones. La venta no se borra (queda con quién, cuándo y por qué).
28. **Devoluciones:** parciales por partida; reembolsan lo realmente cobrado (precio con su descuento); la última pieza absorbe el redondeo para que el total devuelto nunca pase de lo cobrado. El dinero se regresa en efectivo y las piezas vuelven al inventario.
29. **Ticket:** HTML con CSS de impresión para 58 u 80 mm según la caja (`window.print()`); lo reimprime su cajero o quien tenga `ventas.ver_todas`. Las ventas en espera se guardan en base de datos por caja (máximo 30).
30. **Turnos:** solo se vende con el turno propio abierto en la caja (`turnos`). La base de datos garantiza un turno abierto por caja y por usuario con dos columnas únicas (`caja_abierta_id`, `usuario_abierto_id`) que valen `NULL` al cerrar. La caja que usa el punto de venta sale del turno abierto del cajero.
31. **Efectivo esperado** = fondo inicial + efectivo cobrado en ventas + abonos en efectivo (decisión 39) + entradas − retiros − devoluciones. Tarjeta y transferencia no entran al cajón. Las ventas canceladas no cuentan. Los retiros no pueden exceder el efectivo esperado.
32. **Cancelación vs. devolución:** una venta solo se cancela mientras su turno sigue abierto (así ningún corte cerrado cambia); después se usa una devolución. Una devolución sale del cajón del turno de quien la procesa (o, si no tiene turno, del turno aún abierto de la venta); sin ningún turno abierto no se puede devolver dinero. (Ampliada en la decisión 68: con el turno cerrado, quien tiene `ventas.cancelar` cancela con una devolución total.)
33. **Cortes:** el corte X (parcial) guarda una foto de las cifras sin cerrar; el Z (final) pide el efectivo contado (arqueo), calcula sobrante o faltante, guarda la foto y cierra el turno. Los cortes guardados no cambian aunque después se registren más movimientos. El cajero no ve el efectivo esperado (corte "ciego"); solo quien tiene `caja.supervisar`.
34. **Cajas:** la serie de una caja con ventas no se puede cambiar y una caja con turno abierto no se desactiva. Cada caja define el ancho de papel (58 u 80 mm) y si imprime sola.
35. **Impresión:** tickets y cortes se imprimen con HTML y CSS de impresión del navegador (58 u 80 mm según la caja). Para imprimir sin diálogo se recomienda abrir la caja con Chrome `--kiosk-printing` y la impresora de tickets como predeterminada. QZ Tray (ESC/POS directo, necesario solo para abrir el cajón) quedó **evaluado, no integrado**; el análisis y la recomendación están en `docs/impresion.md`. Por eso no se guardan por caja el nombre de la impresora ni «abrir cajón»: hoy no se usarían.
36. **Hardware opcional:** las etiquetas de precio (EAN-13 o Code 128 con JsBarcode, rollo 50×30 mm o carta) están listas. La lectura de báscula por Web Serial es **experimental y no se probó con una báscula real**.
37. **Crédito:** el saldo del cliente (`clientes.saldo`) solo cambia mediante `RegistrarMovimientoCliente` (cargo, abono, cancelación, devolución), con el cliente bloqueado y el saldo resultante guardado en cada movimiento. El saldo nunca queda negativo. Una venta puede pagarse parcial o totalmente a crédito si el cliente está activo y tiene límite y disponible suficientes; lo fiado no entra al cajón ni al efectivo esperado.
38. **Lista de precios por cliente:** al elegir un cliente en la caja, sus precios (1, 2 o 3) mandan sobre los demás; si el artículo no tiene ese precio se usa el precio 1. Solo quien tiene `clientes.credito` fija el límite de crédito y la lista de precios.
39. **Abonos:** requieren `clientes.abonar`. Un abono en efectivo exige turno abierto de quien lo recibe y aparece en su corte (suma al efectivo esperado); un abono con tarjeta o transferencia no. No se puede abonar más de lo que se debe.
40. **Cancelar o devolver una venta a crédito:** la parte fiada baja la deuda en lugar de mover efectivo. En una devolución esa parte es proporcional a lo fiado y nunca pasa de lo que el cliente todavía debe ni de lo fiado pendiente de devolver; el resto sale en efectivo. Si el cliente ya había abonado, la cancelación solo baja lo que todavía debe.
41. **Pagos de una venta** se listan en el orden en que se guardaron (`venta_pagos.id`). Las ventas en espera no conservan el cliente: se vuelve a elegir al recuperarlas.
42. **Reportes:** `App\Services\ReporteVentas` concentra las cifras. Solo cuentan ventas completadas; la **utilidad bruta** es el precio de venta sin impuestos menos el costo guardado en cada partida (no el costo actual); las devoluciones se restan en el periodo de la venta original, con su costo e impuestos proporcionales. El departamento que se reporta es el actual del artículo. El «valor del inventario» usa el costo vigente y solo artículos con inventario y existencia mayor que cero.
43. **Tablero:** quien tiene `reportes.ver` ve ventas de hoy contra ayer, ticket promedio, utilidad, últimos 7 días, lo más vendido, artículos por reabastecer, cajas abiertas y cuentas por cobrar (se actualiza solo cada 60 s). El cajero ve solo su turno. Todas las pantallas de reportes se exportan a Excel con los mismos filtros.
44. **Índices revisados (Fase 7):** con 4,000 ventas y 12,000 partidas en MySQL, las consultas de reportes tardan entre 13 y 70 ms y `EXPLAIN` muestra `ventas_estado_created_at_index` y el índice de la llave foránea de `venta_partidas`. No hizo falta agregar índices; conviene repetir la medición si el volumen supera unas 100,000 ventas.
45. **Despliegue:** todo lo necesario está en `deploy/` (manual paso a paso, aprovisionamiento, despliegue, respaldo, restauración, salud, Nginx, Supervisor y cron). Ruta del servidor `/var/www/punto-de-venta`, usuario `deploy`, MySQL en el mismo droplet (una base gestionada se justifica al crecer a varias sucursales). **Lo preparado no se ha ejecutado en un servidor real**; los scripts de respaldo y restauración sí se probaron contra MySQL local.
46. **Hora:** la app usa `America/Mexico_City` y la conexión MySQL fija `DB_TIMEZONE=-06:00` (México no tiene horario de verano desde 2022). El droplet se pone en la misma zona.
47. **Respaldos:** diarios a las 2:30 a.m., comprimidos y verificados, subidos a DigitalOcean Spaces con retención de 30 días (7 en el servidor). `restaurar.sh --probar` restaura en una base temporal y compara cifras; se recomienda hacerlo al instalar y cada mes.
48. **Usuarios:** el administrador da de alta cajeros y encargados en la pantalla Usuarios (usuario en minúsculas, contraseña mínima de 8 caracteres, rol). Un usuario no se borra, se desactiva. Nadie puede desactivarse a sí mismo y la tienda nunca se queda sin un administrador activo. La pantalla explica en palabras sencillas qué puede hacer cada rol (`Permiso::etiqueta()`).
49. **Guía de uso:** vive dentro de la aplicación (menú → Ayuda) escrita en lenguaje sencillo, con buscador, índice y pasos numerados; la versión detallada está en `docs/GUIA_DETALLADA.md`. Cualquier cambio de flujo o de atajos debe actualizar ambas (hay pruebas que comparan los atajos con la pantalla de venta).
50. **Revisión final (correcciones):** sin cliente solo se vende con el precio 1 (las listas 2 y 3 son del cliente). Una devolución suma las partidas repetidas y valida una sola vez; el reembolso parcial usa redondeo acumulado para nunca pagar más de lo cobrado. Los folios se generan con `UPDATE ... increment` (sin bloqueos cruzados) y los artículos se bloquean siempre en orden de id (venta, devolución, cancelaciones, conteo). La recaptura de un conteo refresca la existencia del sistema.
51. **Seguridad de sesión:** las peticiones de Livewire repiten los middleware persistentes (usuario activo, permisos de la ruta). Desactivar a un usuario o cambiarle la contraseña cierra sus sesiones. Las exportaciones a Excel escapan textos que empiezan con `=`, `+`, `-`, `@`.
52. **Corte ciego:** quien no es supervisor no ve el efectivo esperado en el corte X ni en su turno abierto; lo ve en el corte final (Z) ya con lo contado.
53. **Fechas y reportes:** las fechas inválidas de la URL o de filtros se ignoran (reportes usa hoy) en `App\Support\Fecha`; los filtros por día usan rangos para aprovechar índices.
54. **Pruebas protegidas:** `tests/TestCase.php` se niega a correr si la conexión no es SQLite o si la configuración está en caché, para que `migrate:fresh` nunca toque MySQL.
55. **Descuento general:** se reparte en centavos exactos (mayor fracción), sin partidas con descuento negativo ni mayor que su importe.
56. **Cobro mixto:** el efectivo se calcula solo como lo que falta mientras no se escriba a mano.
57. **Sugerencia de compra:** `App\Services\SugerenciaCompra` calcula qué comprar con lo vendido (neto de devoluciones, solo ventas completadas) en los últimos N días y los días de cobertura elegidos (15 por defecto), respetando mínimo y máximo del artículo. La pantalla está en `compras/sugerencia` (permiso `compras.ver`); *Crear compra* pasa las cantidades por sesión a `compras/crear` y exige `compras.registrar`. Los artículos no tienen proveedor, por eso se filtra por departamento y no por proveedor.
58. **Escaneo con cámara (teléfono y tableta):** `resources/js/camara.js` abre la cámara trasera y lee con el `BarcodeDetector` del navegador o, si falta, con `@zxing/browser` (carga diferida). Solo se leen formatos con dígito verificador o suma de control (EAN, UPC, Code 128 y QR) y un código se acepta tras leerse varias veces seguidas, para no tomar lecturas a medias. En la venta el código entra por `enviarEntrada()`, como el de un lector físico, y la ventana queda abierta; un código que no existe no abre el alta sola, ofrece el botón. En los formularios y búsquedas se usa `<x-escaner-camara />`, que lee un solo código y avisa con el evento `codigo-escaneado`. Requiere HTTPS (el Nginx permite `camera=(self)`), y la cámara se apaga al salir de la pantalla.
59. **Foto del artículo desde el teléfono:** el formulario ofrece *Tomar foto* (`<input capture="environment">`, solo bajo 1024 px) y *Elegir de la galería*. `resources/js/foto.js` reduce la imagen en el navegador (máx. 1600 px, JPEG 85 %, solo si pesa más de 1.5 MB o es más grande) y la sube con `$wire.upload('imagen', …)`; la validación del servidor (2 MB, png/jpg/webp) no cambia.
60. **PWA instalable:** `manifest.webmanifest` (standalone, íconos 192/512 y *maskable*, accesos directos a Venta y Mi caja) + `sw.js` (solo estáticos y página sin conexión). El `<link rel="manifest">` lleva `crossorigin="use-credentials"` para poder leerse detrás de túneles con página de confirmación (ngrok). `resources/js/pwa.js` guarda `beforeinstallprompt` y expone `Alpine.store('pwa')`: el botón *Instalar app* sale en la barra lateral, la barra superior móvil y el acceso; en iOS abre `<x-ayuda-instalar>` con los pasos de Safari; se oculta si ya corre como app (`display-mode: standalone` o `navigator.standalone`). Sigue sin haber operación offline.
61. **Bitácora de escaneos:** tabla `escaneos` (código, pantalla, medio lector o cámara, persona, caja y artículo encontrado) escrita solo por `Actions\Escaneos\RegistrarEscaneo`, que nunca estorba al escanear (si algo falla, se reporta y se ignora) y anota solo lo que parece un código: sin espacios, de hasta 80 caracteres y, si no coincide con un artículo, con algún dígito. Se alimenta donde el código ya llega al servidor (`PosController@buscar`, selector de artículos y lista de artículos) y con `POST /escaneos` en las pantallas que no consultan. «Sin artículo» se evalúa contra los artículos de hoy (`Escaneo::sinArticulo()`): un código dado de alta después deja de ser pendiente. La vista exige `reportes.ver` y `escaneos:depurar` borra lo de más de 180 días. `POST /escaneos` solo pide sesión, con límite de 90 por minuto: se acepta porque el riesgo es ruido en una bitácora que solo ve quien tiene `reportes.ver`.
62. **Proxies de confianza (`TRUSTED_PROXIES`):** apagado por defecto y solo para desarrollo con un túnel HTTPS (ngrok), donde sin esto el CSS y el JS se piden por `http://` y el navegador los bloquea. En producción el valor `*` se ignora, porque cualquiera podría falsear `X-Forwarded-For` y saltarse el límite de intentos de acceso, que usa la IP; con Nginx directo no hace falta, y detrás de un proxy propio se indica la lista de sus IP.
63. **Lector físico en la caja:** un lector USB/Bluetooth en modo teclado escribe en el elemento con foco. En `pages.pos`, `capturarEnCampo()` (`resources/js/pos.js`) manda al campo de captura el primer carácter imprimible que llegue sin foco en un campo (sin Ctrl/Alt/Meta, sin espacio) y le da el foco; el resto de la lectura y el Enter caen ahí, y el Enter ya no activa un botón con foco. No actúa con una ventana abierta ni sobre otro `input`, y va después de los atajos (`+`/`−` con línea seleccionada). Solo en la venta: en las demás pantallas la captura depende del foco.
64. **Piezas de interfaz compartidas:** las tarjetas de indicador (`<x-kpi>`), los mensajes de éxito, error y aviso (`<x-alerta>`) y el enlace «Volver» (`<x-enlace-volver>`) viven en `resources/views/components/`. No se copia ese HTML en las pantallas; se agregan opciones al componente. Los paneles grandes de resultado (importación, venta cobrada) siguen con su propio diseño.
65. **Una sola fuente para formas de pago y cantidades:** las formas de pago y sus etiquetas viven en el enum `App\Enums\FormaPago` (`valores()`, `cobradas()` para abonos, `etiqueta()`, `etiquetaCorte()`, `etiquetaDe()`); no se escriben listas de texto en pantallas ni Actions. Las cantidades sin ceros sobrantes se muestran con `App\Support\Numero::cantidad()`, no con `rtrim`. Alta y edición de clientes y proveedores van en las Actions `GuardarCliente` y `GuardarProveedor`. Los cálculos de dinero usan `brick/math` (la app ya no necesita la extensión `bcmath`).
66. **Venta en teléfono y sin internet:** (a) con el teléfono acostado (variante CSS `apaisado`: horizontal, menos de 32 rem de alto y entre 40 y 64 rem de ancho) la venta pone la lista a la izquierda y el resumen a la derecha, y los renglones usan el diseño de dos líneas (variante `ancha`, que reemplaza a `sm:` dentro de la lista); (b) la ventana de la cámara de la venta confirma el último artículo agregado (`ultimoLeido`); (c) `resources/js/conexion.js` y `<x-sin-conexion>` muestran una franja cuando el navegador queda sin red y frenan el cambio de pantalla con `wire:navigate`; el service worker sigue sin guardar páginas ni ventas. La tabla `escaneos` ya no tiene índice por `codigo` (la búsqueda es `LIKE '%…%'`).
67. **Proveedor del artículo y sugerencia por proveedor:** `articulos.proveedor_id` (proveedor principal, opcional) y `proveedores.dias_visita` (JSON con 1 = lunes … 7 = domingo). La sugerencia se filtra por proveedor (o «sin proveedor») y `Proveedor::diasHastaSiguienteVisita()` propone cubrir hasta la visita siguiente a la próxima. La sugerencia es editable en pantalla (cantidad, quitar, agregar); lo editado se usa al crear la compra y al exportar. La importación acepta `proveedor` (se crea si no existe) y `existencia` (solo en artículos nuevos; negativos = 0) y los encabezados de otros sistemas (`clave1`…`clave6`, `precio1`, `inv_min`, `(s/n) …`). Agotado y bajo el mínimo no se traslapan en Inventario.
68. **Autorización para cancelar ventas:** permiso `ventas.autorizar_cancelacion` (Administrador y Encargado). Un cajero cancela solo su propia venta con el turno abierto y con la autorización de un supervisor que escribe usuario y contraseña (`App\Actions\Usuarios\VerificarAutorizacion`: sin cambiar de sesión, mismo mensaje ante cualquier error, 5 intentos por 5 minutos). `ventas.autorizada_por` guarda quién autorizó (quien cancela directo se autoriza a sí mismo). Quien tiene `ventas.cancelar` también puede cancelar una venta de un turno cerrado: `CancelarVenta` registra una devolución total (`devoluciones.es_cancelacion`) desde el turno abierto de quien cancela; la venta sigue `completada` para que los reportes no resten dos veces y el corte cerrado no cambia. Esto amplía la decisión 32.
69. **Roles y permisos editables:** los permisos siguen en el enum `App\Enums\Permiso` (con su módulo, para agruparlos en pantalla) pero los roles viven en la base de datos y se administran en la pantalla Roles (permiso `roles.administrar`, solo Administrador de fábrica; acciones `GuardarRol` y `EliminarRol`). El Administrador siempre recibe todos los permisos (lo vuelve a sincronizar el seeder en cada despliegue) y no se edita; Encargado y Cajero se crean con sus permisos de fábrica solo si no existían y después se editan, sin renombrarse ni borrarse; los roles propios se borran solo sin usuarios. Nadie puede dar permisos que no tiene. Un permiso nuevo para roles existentes debe darse en la migración que lo crea (como `2026_11_02_000001_autorizacion_de_cancelaciones`).
70. **Coincidencias en el campo de captura de la venta:** al escribir 2 o más caracteres (con una pausa de 200 ms) se consulta `/venta/buscar` sin marcar escaneo y se muestran hasta 8 coincidencias debajo del campo (`sugerir()` en `resources/js/pos.js`). Enter conserva su comportamiento (código exacto agrega, nombre parcial abre la búsqueda) salvo que se haya elegido una coincidencia con ↑ ↓. Un lector, que escribe sin pausas, no llega a consultar. Estas consultas no entran a la bitácora de escaneos.
71. **Descuento por pago en efectivo:** `configuracion.descuento_efectivo_pct` (5 de fábrica, 0 = apagado) es el porcentaje que ofrece la ventana de cobro, y quien tiene `ventas.descuento` lo puede cambiar para cada venta. Se manda como descuento general en porcentaje con `motivo: 'efectivo'`; `RegistrarVenta` exige que todos los pagos sean en efectivo, guarda `ventas.descuento_efectivo` y no admite otro descuento general a la vez (la pantalla lo impide). El descuento no se guarda en el carrito ni en la venta en espera y se quita al cerrar el cobro sin cobrar. La configuración se guarda en caché: una migración que agrega columnas a `configuracion` debe vaciar la llave `configuracion.tienda`.
72. **Compartir ticket:** `App\Services\TicketTexto` genera el ticket como texto plano (32 columnas) y `GET /ventas/{venta}/ticket-texto` lo entrega con el mismo permiso que el ticket impreso; `resources/js/compartir.js` usa `navigator.share` (teléfono) o el portapapeles. El desglose de impuestos del ticket vive en `Venta::desgloseImpuestos()`.
73. **Impresión pedida desde otro equipo:** tabla `impresiones` (venta, caja de la venta, estado, intentos) y `cajas.impresion_pedidos` (`sola` | `aviso`). `App\Services\ColaImpresion` maneja la cola (solicitar sin duplicar, reservar de a uno, confirmar, caducar a los 10 min, reintentar lo que quedó «imprimiendo» hasta 3 veces). Como el servidor no alcanza la impresora, la pantalla de Venta de la PC (`imprimeAqui`, por omisión pantallas ≥ 1024 px, editable en «Atajos» y guardado en `localStorage`) pregunta cada 5 s a `GET /venta/impresiones`, reserva el pedido, imprime el ticket en un marco oculto con una dirección firmada y confirma. Sin programas externos; el cajón de dinero sigue necesitando QZ Tray. El cron `impresiones:caducar` corre cada minuto.
74. **Ticket en PDF para compartir:** `App\Services\TicketPdf` (librería `dompdf/dompdf`) genera el PDF del ancho del papel de la caja (58 u 80 mm) y del alto justo del contenido (se renderiza una vez para medir con el evento `end_frame` y otra con el alto exacto), con el logotipo incrustado. Comparte con el ticket impreso el cuerpo `ventas/partials/ticket-cuerpo.blade.php` (una sola fuente). Ruta `ventas/{venta}/ticket-pdf` (`?descargar=1` lo baja como archivo). La regla de quién ve el ticket vive en `Venta::ticketVisiblePor()` y la usan el ticket impreso, el texto, el PDF y la cola de impresión. En el teléfono se comparte con `navigator.share({files})`; donde no se puede compartir archivos se descarga. Botón «Compartir PDF» en la venta cobrada y en el detalle de la venta.
75. **Modo oscuro:** clase `dark` en `<html>`, preferencia **por equipo** en `localStorage` (`tema`; la primera vez sigue `prefers-color-scheme`), interruptor en la barra lateral, la barra del teléfono y la cabecera de la caja (`<x-tema-interruptor>`, store `tema` en `resources/js/tema.js`). Los colores no se editan pantalla por pantalla: `resources/css/app.css` vuelve a definir bajo `.dark` la escala añil, papel, tinta, las alertas (rojo, verde, ámbar) y los tokens `superficie` (tarjetas, antes `bg-white`) y `fuerte` (botones y tarjetas añil oscuro, antes `bg-anil-900`). `.zona-fija` (barra lateral, cabeceras, cámara, fondo del login) recupera la escala original porque es oscura también en claro; `.zona-clara` es papel que siempre es claro (vista previa del ticket); `.zona-tema` vuelve a aplicar el modo oscuro dentro de una zona fija. La decisión se toma con un script en `<head>` y otro al inicio de `<body>` (Livewire reemplaza los atributos de `<html>` al navegar y solo vuelve a ejecutar los scripts del body). Paleta: fondo `#0e1124`, tarjetas `#171b3a`, texto `#e8eafc`, rosa del botón sin cambio. El ticket impreso y el PDF no cambian.
76. **Flujo automático de GitHub:** `.github/workflows/pruebas.yml` corre en cada push dos trabajos: Pint más la suite de Pest, y la prueba de humo de la caja (`tests/humo/venta.cjs`) en Chromium real contra un servidor `php artisan serve` con SQLite sembrada por `HumoSeeder` (usuario `encargado`/`password`, catálogo demo y turno abierto). Atrapa lo que Pest no ejecuta (el JavaScript de la caja). No sustituye la prueba local; si cambian la clave del artículo demo, el usuario o el turno, se actualizan el flujo y el seeder.
77. ~~**Colores planos (sin neón):**~~ *(sustituida por la 78)* el rosa mexicano pasa a un tono mate (`rosa-500` = `#c2386f`, escala completa en `app.css`) y el amarillo de avisos (`etiqueta`) a mostaza suave (`#e3b34c`). Los botones son planos: sin la sombra de «tecla» ni el desplazamiento al presionar; responden oscureciéndose (`hover:bg-rosa-600`, `active:bg-rosa-700`). Las tarjetas tampoco llevan la orilla inferior de color. Sin resplandores (`box-shadow` de color) en indicadores. Pantallas nuevas: no agregar sombras de tecla ni brillos.
78. **Identidad «rosa sobre blanco» y esquinas más rectas:** se vuelve al rosa mexicano original (`#e4007c`) y se quita lo que lo hacía ver neón: ya no hay zonas oscuras de fondo (barra lateral, cabeceras, barra inferior, cabecera de la caja y login son blancos o `bg-papel` con borde `anil-100`), ni cuadrícula de puntos, ni sombras de tecla o brillos. La escala `anil-*` conserva su nombre pero ahora es un gris neutro con un toque violeta y la tinta es casi negra (`#1d1a1f`); el aviso sigue en mostaza (`etiqueta` `#e3b34c`). En modo oscuro el rosa es el mismo que en claro (`#e4007c`, también en el texto). Los radios bajan un escalón desde los tokens de `app.css` (`rounded-lg` 6 px, `xl` 8 px, `2xl` 10 px; `rounded-full` no cambia). El `.rotulo` ya no es mayúsculas en letra de máquina; la letra mono queda para folios, claves, fechas y cifras de ticket. La opción activa del menú se marca con fondo `rosa-50` y texto `rosa-700`. Las zonas oscuras que quedan (`zona-fija`) son la cámara y las tarjetas `bg-fuerte`.
79. **Impresión de un toque con RawBT (Android):** en el teléfono o la tablet, *Atajos* → «Imprimir directo con RawBT» (por equipo, `localStorage` `pdv-imprime-rawbt`). *Imprimir ticket* pide `/ventas/{venta}/ticket-escpos` (ESC/POS en base64, mismo permiso que el ticket) y abre RawBT con `intent:base64,…`; sale sin cuadro. `TicketEscPos` toma el texto de `TicketTexto` (una sola fuente) al ancho de la caja (58 mm = 32 columnas, 80 mm = 48), en PC437, con nombre y TOTAL en negritas y corte al final; no lleva logo. No abre el cajón (el dueño dijo que no). Confirmado que RawBT imprime con la térmica SICAR de 58 mm de la tienda; pero imprimir sin su cuadro de «elegir impresora» es de paga, por eso se agregó la 80.
80. **Impresión por Bluetooth directo desde Chrome (sin apps):** Web Bluetooth (BLE) en `resources/js/impresora-bt.js`. *Atajos* → «Imprimir por Bluetooth directo» (por equipo, `pdv-imprime-bt`; excluye al de RawBT); sin elección guardada viene activo en Android y apagado en la PC. Chrome exige un toque para elegir la impresora; la conexión vive mientras la página esté abierta y se reconecta sola si se cae; al reabrir Chrome intenta `getDevices()` y si no, el botón de impresora de la cabecera (punto verde/rojo) la conecta. Manda el mismo ESC/POS de la 79 en paquetes de 100 bytes por la primera característica de escritura de los servicios conocidos de térmicas baratas. `/impresora-bluetooth` es la página de diagnóstico (no está en el menú). Probado: la Printer001 de la tienda imprime por BLE, también desde Venta con un toque.
94. **Paleta «tonos rojos» (reemplaza el rojo carmín de la 90):** elegida por el dueño entre dos propuestas. Acento rojo encendido `#d7192c` (hover `#b01224`; en oscuro `#e0263b`, texto rojo `#ff7a88`), grises con un toque rosado (fondo `#fbf6f5`, sutil `#f6e9e7`, bordes `#ecdcd9`, texto `#2a1416`/`#7a5f60`; en oscuro `#160e0f`, `#22171a`, `#2d1e21`, `#f7eeee`/`#c2a7a9`) y **vino** en el menú lateral, la barra superior del teléfono, la barra de la caja y la tarjeta fuerte (`--color-vino` `#7a0c1e`, en oscuro `#2a0d13`; `--color-fuerte` igual). La clase `zona-vino` (fuera de `@layer`) pinta el vino y redefine dentro `anil-*`, `rosa-*`, `tinta` y `superficie` como tonos claros, así las mismas clases se leen sobre el vino sin tocar cada elemento. La barra del navegador (`theme-color`), el manifest y los íconos de la app van en vino con la etiqueta blanca.
93. **El ticket no muestra el precio unitario:** a pedido del dueño, cada renglón del ticket (impreso, PDF, texto para WhatsApp y ESC/POS) dice solo qué se llevó, cuánto (cantidad y unidad) y cuánto pagó; ya no «x $precio». Los descuentos siguen apareciendo. El precio unitario sigue en la pantalla de la venta (*Ventas*), que es interna. Cambio en `ventas/partials/ticket-cuerpo.blade.php` y `TicketTexto` (de ahí salen también el PDF y el ESC/POS).
92. **Granel: se cobra el importe que pidió el cliente:** con el peso en gramos, «$20 de queso» de $172/kg daba 0.116 kg = $19.95. Ahora, si lo último escrito en la ventana de granel fue *Paga el cliente*, el renglón guarda `importeFijo` y cobra exactamente eso; el peso sigue en gramos para el inventario. El servidor (`RegistrarVenta::importePedido`, campo `lineas.*.importe`) lo acepta solo en artículos cuya unidad permite decimales y si no es menor que precio × peso ni mayor por más de lo que vale un gramo (precio × 0.001, hacia arriba, mínimo $0.01); por eso la pantalla calcula el peso **hacia abajo**. Así nunca se cobra menos de lo que vale el peso y no sirve para bajar precios (revisión: un margen simétrico permitía cobrar hasta medio gramo de menos sin permiso). `CalculadoraVenta` usa ese importe como bruto; ticket, reportes y devoluciones salen del total de la partida, así que cuadran. Escribir el peso, leer la báscula, usar − / + o cambiar de lista vuelve a cobrar por peso. (La 91 está en la rama `multi-negocio`.)
90. **Paleta roja (reemplaza el rosa de la 78):** a pedido del dueño el acento es **rojo carmín vivo `#e4002b`** (hover `#c00024`, presionado `#9c001d`), el mismo en claro y en oscuro con texto blanco (4.9:1); primero se probó el carmesí `#c81e32`, pero se veía quemado. Grises cálidos: fondo hueso `#faf8f6`, tarjetas blancas, sutil `#f3efea`, texto `#1f1a1a`/`#6e6565`, bordes `#e6e1dd`; en oscuro `#141212`, `#211d1d`, `#2b2525`, `#f5f2f0`/`#a39a9a`, `#362f2f`. Solo cambiaron los valores de los tokens en `app.css`: **los nombres `rosa-*` (acento) y `anil-*` (grises) se conservaron** para no tocar cada pantalla. En oscuro el rojo como texto no se lee sobre el fondo (3.4:1): `text-rosa-500/600/700` toman `rosa-400` (`#ff5a72`). Los fondos de acento toman `--color-sobre-acento` (hoy blanco en ambos modos). Errores y acciones destructivas usan `peligro` `#b42318` (oscuro `#ff8a7a`), siempre con contorno, texto o ícono, nunca con relleno. Íconos de la app (`public/icons`) en rojo sobre carbón. El logo de la tienda en `docs/marca/` sigue rosa: queda pendiente con el dueño.
89. **Granel con peso o importe:** al agregar un artículo a granel (y al tocar la cantidad de su renglón) la ventana de Venta muestra el **precio de la base, fijo** (decisión del dueño: no se edita ahí; para cobrar menos está el descuento del renglón) y dos casillas: **Peso** y **Paga el cliente**. Se llena una y la otra se calcula: el peso da el importe y el importe da el peso redondeado a gramos; **se cobra lo que dé el peso** (puede diferir unos centavos de lo escrito, se ve en *Se cobra* antes de agregar). Sin cambios en el servidor. (Primero se hizo con el precio editable como descuento; se quitó a pedido del dueño el 19/11/2026.)
88. **El rol Cajero se llama Vendedor y el equipo de la tienda:** la migración `2026_11_18_000001_cajero_se_llama_vendedor` renombra el mismo rol (quien lo tenía lo conserva con sus permisos; si ya existía un «Vendedor», le pasa los usuarios y borra el Cajero) y le quita `ventas.cancelar` y `ventas.autorizar_cancelacion` aunque se los hubieran dado en Roles. El vendedor sigue pudiendo **pedir** que un supervisor autorice la cancelación de su propia venta con el turno abierto (decisión del dueño). Pantallas, reportes («Por vendedor»), corte impreso y guías dicen Vendedor; los nombres internos (`porCajero`, relación `cajero`, sección `cajero`) no cambiaron. `EquipoTiendaSeeder` (se corre a mano: `php artisan db:seed --class=EquipoTiendaSeeder --force`) crea `cris` (Administrador), `david` y `lupita` (Vendedor) solo si no existen, con una contraseña al azar que se muestra una vez; en el código no hay contraseñas. Daniel ya existía.
87. **Producción detrás de Cloudflare y paso del catálogo:** al desplegar (`solucioneseinnovacion.com.mx`, detrás de Cloudflare) el servidor web no mandaba las cabeceras de seguridad de `deploy/nginx`: ahora las pone Laravel en cada respuesta (`App\Http\Middleware\CabecerasSeguridad`: X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy con cámara y micrófono propios, y HSTS por https), sin duplicar las que ya ponga el servidor. `TRUSTED_PROXIES=cloudflare` se expande a las direcciones de `config/cloudflare.php` (combinable con otras IP) para que el límite de intentos de acceso vea la IP real; `*` sigue ignorándose en producción. Para pasar el catálogo del equipo local a producción: `CatalogoArticulos` exporta todo con las columnas de la plantilla (Artículos → Importar → Exportar catálogo, o `articulos:exportar`) y se sube con Importar; una prueba de ida y vuelta comprueba que queda igual.
86. **Productos en la pantalla de Venta (PC y tablet):** de 1024 px en adelante, la venta pasa a la barra derecha (28rem) y el centro muestra una cuadrícula de productos: los **más vendidos** (24, por piezas vendidas en los últimos 30 días, ventas completadas) y una pestaña por departamento (60), con foto o iniciales (`PosController@rapidos`, `GET /venta/rapidos`). Se armó con CSS grid y `display: contents` en `section`/`aside`, solo con clases `lg:`; la variante `ancha` (renglones en una línea) quedó limitada a 640–1023 px porque en PC la lista vive en la barra estrecha. El teléfono no cambia: se comprobó midiendo cada parte antes y después (iguales al píxel). Sin favoritos manuales por decisión del dueño (solo los más vendidos).
85. **Caja compartida:** con 1 caja y varios empleados, el turno por persona obligaba a cortar para cambiar de cajero. Ahora cada caja puede ser **compartida** (`cajas.compartida` y `caja_usuario` con sus usuarios asignados, que deben poder cobrar). El turno sigue con quien lo abrió (`turnos.user_id`), pero los asignados trabajan en él: `Turno::disponiblesPara()` / `Turno::abiertoDe()` devuelven el turno propio o el de la caja compartida (el propio primero) y `Turno::esDe()` decide quién puede cobrar, retirar o cortar. Abrir una caja compartida ya abierta entra al mismo turno; quien no está asignado no la ve ni la abre. Cada venta guarda su vendedor (`ventas.user_id`, como antes) y el corte trae *Ventas por vendedor* (`ResumenTurno` `vendedores`, también en el corte impreso). El corte lo hace cualquier asignado con `caja.corte` (o `caja.supervisar`). Una caja no compartida funciona como siempre.
84. **Entrada rápida de mercancía:** meter existencia por *Ajustes* era lento (motivo, dirección y nota obligatoria) y registraba la mercancía como corrección. Ahora *Inventario → Entrada de mercancía* (escanear, cada lectura suma 1) y el botón **+** de cada artículo usan `RegistrarEntradaRapida`, que guarda una **compra de tipo `entrada`** (`compras.tipo`; `compras.proveedor_id` ahora admite nulo solo para entradas: la compra normal lo sigue exigiendo) con el costo vigente del artículo, para que el kardex, Compras y los reportes la traten como mercancía que llegó sin mover el costo promedio. Otro costo solo con `articulos.editar_precio`. Permiso: `compras.registrar`.
83. **Hoja de existencias e indicador de filtro en Inventario:** las tarjetas de Inventario que filtran se marcan al elegirse (`<x-kpi :activo>`: orilla rosa, «Filtrando», `aria-pressed`). Los artículos se marcan con casillas (`seleccion`, se conserva entre páginas y filtros; «Marcar todos los de este filtro», máximo 300) y **Imprimir existencias** saca una tira con clave, existencia, «Contado:____», mínimo/máximo, estado y espacio para notas (`ListaExistencias`, un solo texto para el navegador y para ESC/POS con `TicketEscPos::documento`). Usa el mismo camino que el ticket en ese aparato (Bluetooth directo, RawBT o el navegador; `resources/js/imprimir-lista.js`). La 82 está reservada para los pedidos por voz (rama `pedidos-por-voz`).
81. **Logotipo de la tienda y logo en la térmica:** la tienda es **Miscelánea Emmanuel**; su logo (tiendita con toldo de rayas rosa y blanco, el mismo motivo del login) vive en `docs/marca/` y se sube en *Configuración* como cualquier logo. El ticket ESC/POS imprime arriba el logo de *Configuración* convertido a blanco y negro (`GS v 0`, 192 puntos en 58 mm y 256 en 80 mm, umbral de luz 160: el rosa sale negro; sin las filas en blanco del margen; en caché por archivo y ancho). Un logo que GD no lee (SVG) se omite. Por Bluetooth agrega ~3.4 KB (cerca de 1 s más de envío). Probado: la Printer001 lo imprime bien.

## Pendientes por decidir

- [x] **Método de costeo (bloqueaba Fase 2) — resuelto de forma PROVISIONAL, por confirmar con el dueño:** definir si el costo de los artículos se maneja como **último costo** o como **costo promedio**. Afecta la recepción de compras, el valor del inventario y la utilidad en reportes. Claude Code debe recordarlo y preguntar antes de implementar la Fase 2.
  - Estado: el dueño aún no responde. Se implementó la opción propuesta abajo para no frenar el desarrollo; cambiar de método es solo un ajuste en Configuración y no pierde datos (ver decisión 19).
  - Opción a considerar: guardar ambos costos en cada compra (último y promedio) y definir cuál se usa para sugerir el precio de venta y cuál para utilidad y valor del inventario.
- [ ] **Precios con impuestos incluidos:** confirmar con el dueño que los precios de venta se capturan con impuestos incluidos (decisión 15).
- [x] **Cajón de dinero:** el dueño dijo que no hace falta que el sistema lo abra (al construir la decisión 79). Si cambia de idea: hoy la impresión es por el navegador y abrirlo exigiría QZ Tray (decisión 35).
- [x] **Impresión desde el teléfono:** resuelta con una cola de pedidos que atiende la pantalla de Venta de la caja (decisión 73). Pendiente probarla con la impresora térmica real.
- [x] **Visita a la tienda (lector y térmica de la tablet):** la térmica resultó ser una SICAR de 58 mm (Printer001) e imprime de un toque por Bluetooth directo con logo (decisiones 80 y 81). El lector Bluetooth (vinculado a la tablet, modo teclado con Enter) funcionó en Venta sin configurar nada: escanea, busca y agrega el artículo.
- [ ] **Qué hacer si se cae el internet en la caja:** hoy la caja avisa pero no vende sin conexión. Decidir entre un plan B operativo (datos del teléfono compartidos a la tablet, respaldo en el sistema anterior) y construir ventas sin conexión (Fase 9, trabajo grande y delicado con inventario y folios). Recomendación: empezar con el plan B y decidir con el uso real.
- [ ] **Piloto en paralelo antes de producción:** unos días vendiendo en el sistema anterior y en este a la vez, comparando cortes de caja (precios, IVA, existencias).
- [ ] **¿Los clientes piden factura (CFDI)?** Si sí, planearlo desde ya (Fase 9, módulo grande con requisitos legales); si no, queda fuera.

---

## Fase 0 — Fundamentos

- [x] Crear proyecto Laravel, configurar `.env` para Laragon, repositorio git
- [x] Instalar Livewire, Tailwind, Alpine, Pest
- [x] Autenticación (login por usuario/correo y contraseña)
- [x] Roles iniciales: **Administrador**, **Encargado**, **Cajero**, con permisos granulares (ej. `ventas.cancelar`, `articulos.editar_precio`, `caja.retiro`)
- [x] Layout base responsive: menú lateral en PC, menú inferior o hamburguesa en móvil
- [x] Configuración general de la tienda (nombre, RFC, dirección, leyenda de ticket, logo) en tabla `configuracion`
- [x] PWA: `manifest.webmanifest`, íconos, service worker que cachea assets estáticos y muestra página "Sin conexión"
- [x] Seeders: usuario admin, roles y permisos

**Entregable:** se puede iniciar sesión desde PC y teléfono, instalar la app en el teléfono y ver el menú según el rol.

## Fase 1 — Catálogo de artículos

- [x] Departamentos / categorías
- [x] Unidades de medida (pieza, kg, litro, caja…)
- [x] Impuestos (IVA 16%, IVA 0%, exento, IEPS) configurables por artículo
- [x] Artículos: clave principal, **claves alternas** (tabla aparte, varios códigos por artículo, únicos globalmente), descripción, departamento, unidad, costo, precio de venta (precio 1 y opcional precio 2/3 por mayoreo), margen de utilidad, inventariable sí/no, granel sí/no, existencia mínima y máxima, imagen opcional, activo/inactivo
- [x] Cálculo automático: al cambiar costo o margen se sugiere el precio (y viceversa)
- [x] Búsqueda rápida por clave, clave alterna o descripción
- [x] Captura de clave con escáner (el campo recibe el código + Enter)
- [x] Importación desde Excel con plantilla descargable y reporte de errores por fila
- [x] Historial de cambios de precio

**Entregable:** catálogo completo administrable, importable desde Excel.

## Fase 2 — Inventario y compras

- [x] Tabla `movimientos_inventario` (kardex): artículo, tipo, cantidad (+/−), costo, existencia resultante, referencia (venta, compra, ajuste…), usuario, fecha
- [x] Proveedores
- [x] Compras / recepción de mercancía: proveedor, folio de factura, partidas (escaneando), actualización de costo según el método definido en "Pendientes por decidir"
- [x] Ajustes de inventario con motivo (merma, caducidad, robo, corrección)
- [x] Conteo físico: capturar conteo (escáner o teclado, funcional desde teléfono), mostrar diferencias, aplicar ajuste
- [x] Kardex por artículo
- [x] Alerta de artículos bajo mínimo

**Entregable:** el inventario se mueve solo por movimientos trazables; se pueden registrar compras y conteos.

## Fase 3 — Punto de venta (pantalla de caja)

- [x] Pantalla de venta optimizada para teclado y escáner: campo de captura siempre con foco, Enter agrega el artículo
- [x] Multiplicador de cantidad (ej. `5*` + código) y captura de peso para granel
- [x] Búsqueda por descripción (F-key o botón) cuando no hay código
- [x] Editar cantidad, eliminar partida, descuento por partida y global (con permiso)
- [x] Artículo no encontrado: aviso claro y, con permiso, alta rápida
- [x] Cobro: efectivo, tarjeta, transferencia y pago mixto; cálculo de cambio
- [x] Generación de folio y registro atómico (venta + partidas + movimientos de inventario + pago)
- [x] Ventas en espera (dejar una venta pendiente y atender a otro cliente)
- [x] Cancelación de venta con permiso y motivo (regresa inventario)
- [x] Devoluciones parciales
- [x] Reimpresión de ticket
- [x] Atajos de teclado documentados en pantalla
- [x] Prueba de carga básica: agregar 50 partidas sin degradación perceptible

**Entregable:** se puede vender de punta a punta con escáner.

## Fase 4 — Caja y cortes

- [x] Cajas / terminales (ej. Caja 1, Caja 2) con su serie de folios
- [x] Apertura de turno con fondo inicial
- [x] Entradas y retiros de efectivo con motivo
- [x] Corte parcial (X) y corte final (Z) por turno: ventas por forma de pago, cancelaciones, devoluciones, retiros, efectivo esperado
- [x] Arqueo: captura de efectivo contado y diferencia (sobrante/faltante)
- [x] Impresión del corte
- [x] Una venta solo puede registrarse con turno abierto

**Entregable:** flujo diario completo: abrir caja, vender, retirar, cortar.

## Fase 5 — Impresión y hardware

- [x] Ticket de venta en formato 58mm y 80mm vía `window.print()` con CSS de impresión (primera versión)
- [x] Evaluar QZ Tray para impresión directa ESC/POS sin diálogo y apertura de cajón de dinero — evaluado en `docs/impresion.md` (no integrado)
- [x] Configuración por caja: ancho de papel, impresora, imprimir automáticamente sí/no
- [x] (Opcional) Lectura de báscula vía Web Serial en Chrome — **experimental, sin probar con una báscula real**
- [x] (Opcional) Etiquetas de precio / códigos de barras para artículos sin código

**Entregable:** tickets impresos de forma confiable en la impresora de la tienda.

## Fase 6 — Clientes y crédito (opcional)

- [x] Catálogo de clientes
- [x] Venta a crédito con límite
- [x] Abonos y estado de cuenta
- [x] Asignar lista de precios (precio 1/2/3) por cliente

## Fase 7 — Reportes y tablero

- [x] Tablero móvil: ventas del día, ticket promedio, top artículos, artículos bajo mínimo
- [x] Ventas por periodo, por departamento, por artículo, por cajero, por forma de pago
- [x] Utilidad bruta (precio de venta − costo guardado en la partida)
- [x] Valor del inventario
- [x] Exportación a Excel de todos los reportes
- [x] Índices en BD revisados para los reportes más usados

## Mejoras posteriores a la Fase 7

- [x] Existencia inicial al crear un artículo
- [x] Sugerencia de compra con 15 días de cobertura, exportación a Excel y creación de la compra (decisión 57)
- [x] Escaneo con cámara en venta, formularios y búsquedas, con lecturas confirmadas (decisión 58)
- [x] Foto del artículo desde el teléfono (decisión 59)
- [x] PWA instalable con botón *Instalar app* (decisión 60)
- [x] Bitácora de escaneos con vista y depuración automática (decisión 61)
- [x] Lector físico que llega al campo de captura de la venta (decisión 63)
- [x] Proxies de confianza para túneles en desarrollo (decisión 62)
- [x] Importación de artículos desde Excel, proveedor principal, sugerencia de compra editable y por proveedor (decisión 67)
- [x] Cancelación de ventas con autorización de un supervisor y módulo de Roles y permisos (decisiones 68 y 69)
- [x] Coincidencias mientras se escribe en la venta (decisión 70) y descuento por pago en efectivo (decisión 71)
- [x] Compartir ticket como texto (decisión 72) y como PDF (decisión 74)
- [x] Imprimir en la caja desde otro equipo, con cola de pedidos (decisión 73)
- [x] Glosario de columnas en cada reporte (pantalla y Excel)
- [x] Flujo automático de GitHub con Pint, suite y prueba de humo de la caja (decisión 76)
- [x] Ojito para ver la contraseña en el login (`<x-campo-clave>`)
- [x] Modo oscuro persistente por equipo (decisión 75)

---

## Fase 8 — Despliegue en DigitalOcean

- [ ] Droplet (Ubuntu LTS), usuario no root, firewall (UFW), SSH por llave — **preparado en `deploy/`, falta ejecutarlo en el servidor** (`provision.sh`)
- [ ] PHP-FPM, Nginx, MySQL (en el droplet o cluster gestionado — decidir por costo) — **preparado en `deploy/`, falta ejecutarlo en el servidor**. Decisión por costo: MySQL en el droplet
- [ ] Certbot SSL y dominio — **preparado en `deploy/`, falta ejecutarlo en el servidor** (`deploy/README.md`, sección 4)
- [ ] Supervisor para colas y cron para el scheduler — **preparado en `deploy/`, falta ejecutarlo en el servidor**
- [x] Script de despliegue (git pull, composer, migraciones, build de assets, cachés, reinicio de colas) — `deploy/scripts/desplegar.sh`
- [ ] Respaldos automáticos diarios de la base de datos a DigitalOcean Spaces (con retención) y prueba de restauración — scripts listos; **respaldo y restauración probados contra MySQL local, falta probar la subida a Spaces real**
- [ ] Monitoreo básico (uptime y errores en logs) — **preparado en `deploy/`, falta ejecutarlo en el servidor** (`salud.sh`, ruta `/up`)
- [x] Zona horaria `America/Mexico_City` en app y base de datos

## Fase 9 — Futuro

- [ ] Facturación CFDI 4.0 vía PAC (factura individual y global)
- [ ] Multi-sucursal
- [ ] Operación offline real en la caja (solo si las caídas de internet siguen siendo un problema; ver el pendiente «Qué hacer si se cae el internet en la caja»)
