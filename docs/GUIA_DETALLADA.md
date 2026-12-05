# Guía detallada del Punto de Venta

Manual completo de uso, con los términos del sistema. La versión en lenguaje sencillo es la que se ve dentro de la aplicación, en **Guía de uso** (menú lateral).

---

## 1. Conceptos básicos

**Usuario y rol.** Cada persona entra con su *usuario* (o su correo) y su contraseña. El *rol* define lo que puede hacer:

| Rol | Pensado para | Puede |
|---|---|---|
| Administrador | El dueño | Todo, incluidos usuarios y configuración |
| Encargado | La persona de confianza que supervisa | Todo menos administrar usuarios y la configuración de la tienda |
| Vendedor | Quien cobra | Abrir y cerrar su turno, cobrar, consultar artículos, ver sus ventas y recibir abonos |

Estos tres son los roles **de fábrica**. Desde *Roles* (menú → Administración, permiso `roles.administrar`, solo el Administrador al inicio) se pueden **crear roles nuevos** (por ejemplo «Almacenista») y **cambiar los permisos** de Encargado y Vendedor:
- Cada rol es un conjunto de casillas agrupadas por módulo; el cambio aplica de inmediato a quienes lo tienen.
- El **Administrador** siempre tiene todos los permisos y no se edita. Encargado y Vendedor se pueden editar (hay un botón *Permisos de fábrica* para volver a como venían) pero **no** se renombran ni se borran.
- Un rol propio solo se borra si **nadie lo tiene**.
- Nadie puede dar un permiso que él mismo no tiene, así que un rol no sirve para subirse de nivel.
- En *Usuarios* el rol se elige de esta misma lista. Al actualizar el sistema, los permisos que cambiaste **no** se reescriben.

**Turno.** Antes de vender, el vendedor *abre su turno* en una caja con un *fondo inicial* (el efectivo que deja en el cajón para dar cambio). Todo lo que cobre queda ligado a ese turno. Al terminar, *cierra el turno* contando el dinero (arqueo). Solo puede haber un turno abierto por caja y por persona.

**Existencia y movimientos.** La cantidad de cada artículo nunca se escribe a mano: cambia únicamente cuando ocurre algo (compra, venta, devolución, cancelación, ajuste o conteo físico). Cada cambio queda en el *kardex* del artículo con fecha, cantidad y responsable.

**Nada se borra.** Las ventas y las compras se *cancelan* (con motivo, usuario y fecha), los catálogos se *desactivan*. Así el historial siempre cuadra.

**Dinero.** Los precios de venta *ya incluyen impuestos* y el costo también se captura *con impuestos incluidos* (lo que se paga al proveedor): la tienda no factura y no recupera el IVA (decisión 97).

---

## 2. Primera vez: dejar la tienda lista (Administrador)

Haz estos pasos en orden:

1. **Cambia tu contraseña** en *Mi cuenta*.
2. **Configuración:** nombre de la tienda, razón social, RFC, dirección, teléfono, leyenda del ticket, logotipo y el porcentaje de descuento por pago en efectivo. A la derecha ves cómo queda el ticket.
   - *Costo que se usa para la utilidad*: **costo promedio** (mezcla lo que tenías con lo nuevo) o **último costo** (lo que pagaste la última vez). Se guardan siempre los dos; esta opción solo decide cuál se usa para márgenes y utilidad.
   - *Permitir vender aunque no haya existencia*: útil si a veces vendes antes de capturar la compra.
3. **Catálogos:** crea tus departamentos (solo viene «General») y revisa las unidades de medida y los impuestos que ya vienen (IVA 16 %, IVA 0 %, Exento, IEPS 8 %). Agrega los que falten.
4. **Cajas:** revisa la *Caja 1* (serie A). La lista muestra, en cada caja con turno abierto, quién lo abrió y desde cuándo (también en *Inicio* y en *Turnos y cortes* con el filtro *Abiertos*). Si los empleados se turnan la caja, cada uno hace su corte Z al salir y el siguiente abre con el efectivo que quedó como fondo. Si varios empleados usan la misma caja, activa **Turno compartido** y marca quiénes venden en ella (decisión 85): el turno es de la caja, lo abre el primero que llega con el fondo, los asignados venden en él sin abrir otro, cada venta guarda quién la hizo y el corte (lo hace cualquiera con permiso de corte que esté asignado, o un supervisor) es uno solo con la sección *Ventas por vendedor*. Un faltante es de todos. No se puede quitar lo compartido con el turno abierto. Elige el ancho del papel de tu impresora (58 u 80 mm) y si el ticket se imprime solo. El botón de impresora imprime una hoja de prueba.
5. **Usuarios:** da de alta a tus vendedores y encargados (usuario, nombre, contraseña y rol). Entrégales su usuario y contraseña.
6. **Proveedores:** registra a quienes te surten.
7. **Artículos:** crea tus artículos uno por uno o impórtalos de Excel (sección 3).
8. **Inventario inicial:** al crear cada artículo escribe su *Existencia inicial*; o registra una *compra* con lo que ya tienes en bodega, o haz un *conteo físico* (sección 6). Si no haces ninguna, la existencia empieza en cero.

---

## 3. Artículos

### Crear un artículo
*Artículos → Nuevo.* Campos importantes:

- **Clave principal:** el código de barras (puedes escanearlo en el campo o, en teléfono y tableta, con el botón de la **cámara**: lee un código, lo escribe y regresa al formulario). No se puede repetir.
- **Claves alternas:** otros códigos del mismo artículo (por ejemplo otra presentación). Escribe cada uno y presiona Enter, o usa el botón de la cámara. Tampoco se pueden repetir con ninguna otra clave del sistema.
- **Departamento y unidad de medida.**
- **Orden recomendado:** elige primero el IVA (viene en 16 %), después escribe costo y precio. Ejemplo: costo $20 (con IVA) con margen 35 % sobre la venta da un precio de $30.77 ($20 ÷ 0.65); el IVA elegido no cambia esa cuenta.
- **Costo, margen y precio.** Los tres están enlazados: si cambias el costo o el margen, el sistema sugiere el precio; si cambias el precio, calcula el margen. El margen es la utilidad **sobre la venta**: (precio − costo) ÷ precio, con costo y precio con impuestos incluidos y sin quitar ningún impuesto; es el mismo que usan los reportes (decisiones 96 y 97). Con costo $28 y precio $32 es (32 − 28) ÷ 32 = 12.5 %. Un margen de 100 % o más no tiene precio posible. Un costo capturado sin IVA daría un margen inflado: hay que capturar lo que de verdad se paga.
- **IVA e IEPS.** Un artículo lleva como máximo un IVA y puede llevar IEPS.
- **Precios 2 y 3 (mayoreo):** opcionales; se usan con clientes que tengan esa lista de precios.
- **Proveedor principal:** opcional. Sirve para armar la sugerencia de compra por proveedor. Si el proveedor ya se desactivó, sigue apareciendo en el artículo para no quitárselo sin querer.
- **Inventario:** si el artículo se cuenta o no, existencia mínima (para las alertas) y máxima.
- **Existencia inicial:** solo al crear (y con permiso de ajustar inventario): cuánto hay hoy. Se anota en el historial como «Existencia inicial»; después la existencia solo cambia con compras, ventas, ajustes y conteos.
- **Imagen:** opcional. En teléfono y tableta hay dos botones: **Tomar foto** (abre la cámara trasera) y **Elegir de la galería**; en computadora solo *Elegir archivo*. Antes de subirla, el navegador la reduce a máximo 1600 px por lado y la convierte a JPEG (calidad 85 %), porque el servidor acepta hasta 2 MB y una foto de celular pesa varios; las imágenes chicas se suben sin tocar. Formatos: PNG, JPG o WebP. *Quitar imagen* la elimina.
- **A granel:** se vende por peso o medida; la unidad debe permitir decimales (kg, litro, metro).

Cada cambio de costo o de precio queda en el **historial** al final de la pantalla.

### Importar desde Excel
*Artículos → Importar.* Descarga la plantilla, llénala y súbela. La plantilla trae instrucciones y la lista de departamentos, unidades e impuestos.
- Si una **clave ya existe**, se actualiza ese artículo (las celdas vacías no borran el dato actual).
- Los departamentos y los **proveedores** nuevos se crean solos (el proveedor se busca por nombre, sin importar mayúsculas ni acentos); las unidades y los impuestos deben existir.
- La columna **existencia** solo se usa en artículos nuevos (queda como «Existencia inicial» y pide permiso de ajustar inventario). En un artículo que ya existe se ignora, porque su existencia solo cambia con compras, ventas, ajustes y conteos. Una existencia negativa se carga como 0 y el sistema te avisa cuántas fueron.
- Además de las columnas de la plantilla se entienden las de otros sistemas: `clave1` a `clave6` (de la 2 a la 6 se guardan como claves alternas), `precio1`, `precio2`, `precio3`, `inv_min`, `inv_max`, `(s/n) inventariable`, `(s/n) granel`, `(s/n) imp IVA 16%` y `(s/n) imp IEPS 8%`. El resto de las columnas se ignoran.
- Es **todo o nada**: si una fila tiene un error no se guarda ninguna y el sistema te dice la fila exacta y qué corregir.
- **Exportar el catálogo** (decisión 87): *Artículos → Importar → Exportar catálogo* (o *Exportar sin existencias*) baja un `.xlsx` con todas las columnas de la plantilla (claves y claves alternas como texto, impuestos y claves alternas separados por coma, inactivos con `activo = NO`), listo para importarlo en otro equipo. Pide `articulos.importar` y `articulos.editar_precio` (lleva costos). Desde la terminal: `php artisan articulos:exportar ruta\catalogo.xlsx [--sin-existencias]`. Las fotos no viajan; las unidades e impuestos deben existir en el destino con el mismo nombre o abreviatura.
- Un catálogo grande (miles de filas) también se puede cargar desde la terminal, sin el límite de tiempo del navegador: `php artisan articulos:importar ruta\del\archivo.xlsx --usuario=admin`. Hace lo mismo (todo o nada, con las mismas columnas y avisos) y muestra la tabla de errores si hay alguno.
- Un artículo marcado **a granel** necesita una unidad que permita decimales (kilogramo, litro, metro). Si el archivo trae uno a granel con unidad de piezas, **se carga como no granel** y el sistema te lista esas filas para que, si se venden por peso, les cambies la unidad a kilogramo y las marques a granel en su ficha. La unidad no puede quedar vacía.
- Una **clave alterna** que ya es de otro artículo (por ejemplo una clave2 repetida en un producto que ya tenías) **no detiene la carga**: se omite y el aviso dice a qué artículo pertenece.

### Etiquetas de precio
*Artículos → Etiquetas.* Elige los artículos y las copias; imprime en rollo de 50×30 mm o en hoja carta.

---

## 4. Vender (Vendedor)

### Abrir el turno
*Mi caja → Abrir turno:* elige la caja, escribe el fondo inicial y abre. Hasta entonces la pantalla de venta te pide abrirlo.

### La pantalla de venta
Pantalla completa pensada para escáner y teclado. El cursor siempre está en el campo de captura. Un lector USB o Bluetooth en modo teclado escribe el código y manda Enter; si el foco se perdió (se tocó una zona vacía, la lista o un botón) el primer carácter que llegue pasa al campo de captura y le da el foco, así que no hay que volver a tocarlo. No interviene con una ventana abierta (el código va al campo de esa ventana) ni cuando se está escribiendo en otro campo, como la cantidad de una línea, y no cambia los atajos `+` y `−`. Solo existe en la pantalla de venta; en el resto de pantallas el lector escribe donde esté el foco.

| Quieres… | Haz esto |
|---|---|
| Agregar un artículo | Escanea el código (o escríbelo) y Enter. Si lo escaneas otra vez suma una pieza. |
| Buscar mientras escribes | Con 2 o más caracteres, debajo del campo aparecen hasta 8 coincidencias (nombre o clave, con precio y existencia). Toca una, o muévete con ↑ ↓ y Enter, para agregarla. Sin elegir nada con las flechas, **Enter funciona igual que siempre** (código exacto = agrega; nombre parcial = abre la búsqueda). `3*coca` + elegir agrega 3. Esc cierra la lista. Un lector de códigos escribe sin pausas y termina con Enter, por lo que no dispara la búsqueda. Estas consultas no se anotan en la bitácora de escaneos. |
| Escanear con la cámara | En teléfono y tableta (menos de 1024 px) hay un botón de cámara junto al campo de captura. Abre una ventana con la cámara trasera y agrega cada artículo sin cerrarse. Un código que sigue a la vista cuenta una sola vez; para sumar otra pieza hay que apartarlo ~2 s. Incluye linterna si el dispositivo la tiene. Detalles en *Escanear con la cámara*, más abajo. |
| Varias piezas | Escribe `5*` y escanea, o `5*7501055300075`. |
| Qué dice el ticket | Por cada producto: su nombre, cuánto se llevó (piezas o peso) y cuánto pagó, más los descuentos. No muestra el precio por pieza ni por kilo (decisión 93); ese dato está en *Ventas*, que solo ve el personal. |
| Vender a granel | Al agregarlo se abre la ventana con el precio por unidad de la ficha (fijo) y las casillas **Peso** y **Paga el cliente**: se llena una y la otra se calcula. El importe calcula el peso en gramos, hacia abajo (el cliente nunca se lleva más de lo que pagó), y **se cobra exactamente el importe escrito** (decisión 92: $20 de queso de $172 son 0.116 kg y se cobran $20.00, no $19.95). El servidor solo lo acepta si no es menos de lo que vale ese peso ni más de un gramo arriba; si el precio cambió mientras la pantalla estaba abierta, avisa con el precio actual para volver a escribirlo. Si después se escribe el peso, se lee la báscula o se usan − / +, vuelve a cobrarse por peso. Tocar la cantidad del renglón vuelve a abrir la ventana. Para cobrarlo más barato se usa el descuento del renglón (%). Si tu navegador lo permite, hay un botón para leer la báscula (experimental). |
| Buscar por nombre | **F2** o el botón *Buscar*. |
| Cambiar cantidad | Los botones **+ / −**, o escribe la cantidad en su casilla. |
| Quitar un artículo | El bote de basura, o **Supr** con el artículo seleccionado (↑ ↓ para moverte). |
| Descuento a un artículo o a toda la venta | El botón de porcentaje en cada renglón, o **F6** para toda la venta (solo con permiso). |
| Descuento por pagar en efectivo | En la ventana de cobro, el interruptor *Descuento por pago en efectivo* (permiso `ventas.descuento`). Porcentaje inicial: el de *Configuración → Cobro* (5 % de fábrica, 0 lo apaga), editable en esa ventana para cada venta. Es un descuento general en porcentaje que se reparte entre las partidas como cualquier otro; el servidor exige que **todos** los pagos sean en efectivo, así que con tarjeta, transferencia o crédito se rechaza. Solo se puede usar si la venta no tiene otro descuento general. Al cerrar el cobro sin cobrar, o al guardar la venta en espera, se quita. Con cualquier descuento, la ventana de cobro muestra debajo del total, pequeño y tachado, el total *sin descuento* como referencia. La venta queda marcada (`descuento_efectivo`) y el detalle y el ticket muestran «Descuentos (efectivo)». |
| Elegir un cliente | **F7** (usa su lista de precios y su crédito). |
| Dejar la venta en espera | **F3**; recupérala con **F4**. |
| Cobrar | **F8** o *Cobrar*. |

**Artículo que no existe:** si tienes permiso, la pantalla te ofrece darlo de alta en el momento.

### Escanear con la cámara en la venta
- **Formatos:** EAN-13, EAN-8, UPC-A, UPC-E, Code 128 y QR. Son los que se autocomprueban; Code 39, ITF y Codabar no se leen con la cámara (se escriben o se leen con lector).
- **Código leído:** la ventana muestra siempre el último código que leyó, aunque no se encuentre el artículo.
- **UPC-A y EAN-13:** si la cámara manda un código de 13 dígitos con un cero al frente y el artículo está guardado con 12 (o al revés), se encuentra igual: son el mismo código de barras.
- **Confirmación:** para evitar lecturas a medias al mover rápido la cámara, un código se acepta tras leerse **2 veces** dentro de 1.2 s (**3** si tiene 8 caracteres o menos). Hay que mantener el código a la vista un instante.
- **Confirmación en pantalla:** tras cada lectura, la ventana de la cámara muestra *Agregado: nombre · piezas en la venta*, para saber qué se agregó sin cerrarla.
- **Código que no existe** (o que solo coincide con el inicio de otra clave): no abre el alta ni la búsqueda; muestra «No se reconoció…» y el botón *Dar de alta «código»* durante 12 s. Con el lector o el teclado, en cambio, el alta se ofrece de inmediato.
- **Requisitos:** HTTPS (o `localhost`) y permiso de cámara para el sitio. Usa el `BarcodeDetector` del navegador (Chrome en Android) y, si no existe (iPhone), ZXing, que se descarga solo al abrir la cámara. La cámara se apaga al cerrar la ventana o salir de la pantalla.

### Cobrar
La ventana de cobro muestra el total exacto. Puedes cobrar con **efectivo, tarjeta, transferencia o a crédito**, solos o mezclados:
- *Efectivo:* escribe cuánto te dan (o usa los botones de billetes) y verás el cambio.
- *Tarjeta, transferencia y crédito* se cobran por el monto exacto; solo el efectivo genera cambio.
- Al confirmar aparece el folio y el cambio a entregar. Puedes imprimir el ticket.

### Vender sin internet (decisión 95)
Al quedarse sin conexión aparece arriba una franja amarilla *Sin internet* en todas las pantallas (un aviso verde confirma que volvió). **Solo la pantalla de Venta sigue funcionando**; en las demás hay que esperar a que regrese la señal.

- **Cómo funciona.** Con internet, la caja guarda en el aparato el catálogo completo (IndexedDB `pdv-sin-internet`; la primera vez baja todo y después solo lo que cambió) y el service worker guarda la última copia de la pantalla de Venta (se actualiza al abrirla con internet y se borra al cerrar sesión). Sin internet se puede **recargar o abrir la caja** y seguir vendiendo; el carrito empezado se conserva.
- **Qué se puede hacer sin internet:** escanear/buscar, cobrar de contado (efectivo, tarjeta, transferencia) y el descuento por pagar en efectivo con permiso. **No** se puede: crédito, descuentos que piden autorización de supervisor, cancelar, devolver, alta rápida, ventas en espera, impresión en otra caja ni corte.
- **Cobro.** Cada venta lleva un UUID generado en la caja y un **folio provisional** `P-<serie>-<número>`. Se guarda en el aparato y se envía sola (de una en una, en orden) al volver el internet; el servidor la registra con su folio definitivo y, si el envío ya había llegado, reconoce el UUID y no la duplica. También el cobro con internet manda UUID: si se pierde la respuesta, la caja lo guarda y el servidor devuelve la venta existente.
- **Precios y avisos.** El servidor respeta el precio que se le mostró al cliente y recalcula los impuestos. Si es menor al vigente solo lo acepta con el permiso de descuentos o si ese precio estuvo vigente en los 7 días previos; si la existencia no alcanzó (y la tienda no permite vender sin existencia) la venta se acepta, el inventario queda en negativo y se anota un aviso. Los avisos quedan en la venta (`ventas.diferencias`).
- **Bandeja de avisos (supervisor).** En **Ventas**, quien tiene `ventas.ver_todas` ve «N ventas cobradas sin internet llegaron con avisos por revisar» y el filtro *Con avisos por revisar*; en el detalle de la venta están el folio provisional, la hora real y los avisos, con el botón *Marcar avisos como revisados* (queda quién y cuándo).
- **Ticket provisional.** Se arma en el navegador (58/80 mm según la caja) con la leyenda de que el folio definitivo se asigna al registrar la venta; se imprime al cobrar o desde la lista de ventas guardadas. Compartir PDF/WhatsApp y la reimpresión del ticket oficial se pueden usar cuando la venta se envía.
- **Ventas guardadas.** Un numerito con nube en la cabecera de la caja cuenta las que esperan; al tocarlo se ve la lista (*Por enviar*, o en rojo con el motivo si el servidor la rechazó, con **Reintentar** y **Descartar**). Antes de descartar conviene buscar el folio provisional en *Ventas* (el buscador también lo acepta): una respuesta perdida puede haber dejado la venta ya registrada. Descartar la quita del aparato y, si no estaba registrada, **no** queda en el sistema. Si el envío dice que **no hay turno abierto** (por ejemplo, se cerró desde otro aparato), la venta no se marca como error: sigue guardada y se envía sola cuando se abre un turno en esa caja y se vuelve a Venta. Una venta con más de **7 días** sin enviarse se rechaza (`RegistrarVenta::DIAS_MAXIMOS_SIN_ENVIAR`): la registra un supervisor.
- **Cierre de turno.** Mientras haya ventas guardadas sin enviar en el aparato de quien cierra, el botón *Cerrar turno* (en **Mi caja** y en el detalle del turno) se apaga y avisa: el corte debe incluirlas. Hay que abrir Venta con internet, esperar a que se envíen y volver a cerrar. Las ventas enviadas entran en el turno abierto de esa caja; si el cobro fue antes de abrirlo, la venta lleva un aviso para el supervisor.
- **Cuidados.** No cerrar sesión ni borrar los datos del sitio con ventas por enviar; las ventas son de quien las cobró y solo esa sesión las envía. Si el servidor rechaza una venta, queda en la lista con el motivo hasta que se reintente o se descarte.

Si no hay internet **fuera de la pantalla de Venta**, la acción no se registra: espera a que regrese y vuelve a intentar.

Con el **teléfono acostado** (horizontal) la venta pone el resumen y los botones a la derecha y la lista a la izquierda, con cada renglón en dos líneas, para que la lista no se quede sin espacio.

### Durante el turno
- **Entrada de efectivo:** dinero que agregas al cajón (por ejemplo, cambio del banco).
- **Retiro de efectivo:** dinero que sacas (pago a proveedor, depósito). Siempre con motivo; no puedes retirar más de lo que hay.
- **Corte parcial (X):** una foto de cómo va el turno, sin cerrarlo. Se puede imprimir.

### Cerrar el turno
*Mi caja → Cerrar turno:* cuenta billetes y monedas y escribe el total. El sistema calcula si **cuadra, sobra o falta** y genera el **corte final (Z)** para imprimir y firmar. Después ya no se puede vender en ese turno.

> El efectivo esperado = fondo + efectivo de ventas + abonos en efectivo + entradas − retiros − devoluciones. Tarjeta y transferencia no entran al cajón. El vendedor no ve el efectivo esperado antes de contar (corte «ciego»).

---

## 5. Cancelar y devolver

- **Cancelar una venta** (permiso `ventas.cancelar`: Administrador y Encargado): *Ventas →* abre la venta → *Cancelar venta* con motivo. Regresa el inventario. Solo si todavía no tiene devoluciones.
  - **Turno abierto:** la venta queda `cancelada` y ya no cuenta en el corte.
  - **Turno cerrado:** el corte cerrado nunca cambia, así que se registra una **devolución total** marcada como cancelación (la venta sigue `completada` y se ve como *Cancelada con devolución total*, con quién y por qué). El dinero cobrado en efectivo sale del cajón **del turno abierto de quien cancela** (si no tiene turno abierto, no se puede). La parte a crédito baja la deuda del cliente.
- **Autorización para cancelar (vendedor):** un vendedor (sin `ventas.cancelar`) ve *Pedir autorización para cancelar* solo en **su propia venta con el turno abierto**. Escribe el motivo y un supervisor (permiso `ventas.autorizar_cancelacion`: Administrador y Encargado por defecto) escribe su **usuario y contraseña** en la misma ventana; el sistema no cambia de sesión. Se guarda en la venta quién la canceló y quién la autorizó (`ventas.autorizada_por`; quien cancela directo queda como su propio autorizador). Los errores de autorización siempre dicen lo mismo (no revelan si falló el usuario, la contraseña o el permiso) y tras 5 intentos fallidos se bloquea por 5 minutos al vendedor que pide. El vendedor **no** puede cancelar ventas de un turno cerrado.
- **Devolución** (parcial o total): *Ventas →* abre la venta → *Devolución*, indica cuántas piezas regresan. Se reembolsa lo que el cliente realmente pagó (con su descuento). El dinero sale del cajón del turno de quien procesa la devolución; si la venta fue a crédito, esa parte baja la deuda del cliente en lugar de sacar efectivo.
- **Compartir un ticket:** *Compartir ticket* en la ventana de venta cobrada y en el detalle de cada venta. Manda el ticket como **texto** (`/ventas/{id}/ticket-texto`, mismo permiso que el ticket impreso: el vendedor solo los suyos). En el teléfono usa el menú de compartir del sistema (WhatsApp, correo…); donde no existe, lo copia al portapapeles. Es independiente de la impresora.
- **Compartir el ticket en PDF:** *Compartir PDF* junto a *Compartir ticket* (ventana de venta cobrada y detalle de la venta). Genera el PDF en el servidor (`/ventas/{id}/ticket-pdf`, librería dompdf, clase `App\Services\TicketPdf`, mismo permiso que el ticket impreso; con `?descargar=1` se baja como archivo). El PDF mide el **ancho del papel de la caja** (58 u 80 mm) y el alto justo del contenido, e incrusta el logotipo. Usa el mismo cuerpo que el ticket impreso (`ventas/partials/ticket-cuerpo.blade.php`), así que ambos dicen lo mismo. En el teléfono abre el menú de compartir con el archivo adjunto; donde el navegador no puede compartir archivos (computadora) lo descarga.
- **Productos en la caja (PC y tablet, decisión 86):** de 1024 px en adelante, Venta es una cuadrícula de dos columnas: a la izquierda la captura y los productos (pestaña *Más vendidos*, los 24 con más piezas vendidas en ventas completadas de los últimos 30 días, y una pestaña por departamento activo con hasta 60, también de más a menos vendido y luego por nombre), con foto si el artículo la tiene o sus iniciales; a la derecha, en una barra de 28rem, los botones, los renglones de la venta (formato compacto), el total y *Cobrar*. Datos de `GET /venta/rapidos[?depto=]` (`ventas.cobrar`), en memoria por pestaña mientras la pantalla siga abierta. Tocar un producto lo agrega como si se escaneara. En el teléfono (vertical o acostado) y en la tablet vertical no cambia nada.
- **Imprimir en la caja (desde otro equipo):** *Imprimir en la caja* en la ventana de venta cobrada (solo en pantallas que no imprimen, como el teléfono) y en el detalle de la venta. Crea un pedido en `impresiones` para la **caja que hizo la venta**. La pantalla de Venta de esa caja (con turno abierto) pregunta cada 5 segundos y atiende los pedidos: según la caja (*Cajas → Tickets pedidos desde otro equipo*) los imprime **solos** o muestra el aviso *Llegó un ticket para imprimir* con **Imprimir** y **Descartar**.
  - **Estados:** esperando a la caja → imprimiendo → impreso. Si nadie lo atiende en **10 minutos** pasa a *caducado*; si la pantalla se cerró a la mitad se reintenta (hasta 3 veces) y después queda *falló*. Se puede *cancelar* mientras esté vigente. No se duplica: si ya hay un pedido vigente de esa venta, se reutiliza.
  - **Qué pantalla imprime:** por omisión las pantallas anchas (la PC de la caja, ≥ 1024 px); el teléfono y la tableta no. Se cambia por equipo en *Atajos* → «Imprimir los tickets que pidan desde otros equipos» (se guarda en ese navegador).
  - **Cómo imprime:** carga el ticket en un marco oculto con una dirección **firmada** de 3 minutos (así un vendedor puede imprimir un ticket de una venta que hizo otro turno) y lo manda imprimir; con Chrome en modo `--kiosk-printing` sale sin cuadro. El navegador no avisa si la impresora falló: el pedido queda *impreso* cuando el ticket se mandó.
  - **Requisitos:** la pantalla de Venta de la caja abierta en esa PC, con el turno de esa caja abierto. El cron del servidor (`impresiones:caducar`, cada minuto) limpia los pedidos viejos.
- **Imprimir por Bluetooth directo (Chrome, sin apps):** *Atajos* → «Imprimir por Bluetooth directo» (por equipo, clave `pdv-imprime-bt`; apaga el de RawBT y viceversa). Sin elección guardada viene **activo en Android** (si Chrome tiene Bluetooth web y no está activo RawBT) y apagado en la PC. Usa Web Bluetooth (BLE): Chrome muestra la lista de impresoras y la conexión dura mientras la página esté abierta; si se cae, se reconecta sola al imprimir. Al abrir Chrome otra vez intenta recuperar la última impresora con `getDevices()`; si el navegador no lo permite, se toca el botón de la impresora de la cabecera (punto verde = conectada, rojo = sin conectar). *Imprimir ticket* (y la impresión automática al cobrar) manda el mismo ESC/POS de `/ventas/{venta}/ticket-escpos` en paquetes de 100 bytes. Requiere https (ngrok o el dominio) y que ninguna otra app (RawBT, SicarX) tenga la impresora. Para diagnosticar una impresora nueva: `/impresora-bluetooth` (no está en el menú) conecta, lista sus servicios e imprime una prueba.
- **Imprimir de un toque con RawBT (Android):** *Atajos* → «Imprimir directo con RawBT» (se guarda por equipo en el navegador, clave `pdv-imprime-rawbt`). Con él activo, *Imprimir ticket* (y la impresión automática al cobrar) pide `/ventas/{venta}/ticket-escpos` —el ticket en comandos ESC/POS en base64, mismo permiso que el ticket— y abre la app con `intent:base64,…#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`, que lo imprime sin cuadro. El contenido es el del ticket en texto (`TicketTexto`) a 32 columnas en papel de 58 mm o 48 en 80 mm (según *Cajas*), en la página de códigos PC437 (acentos y ñ), con el nombre y el TOTAL en negritas y corte al final. Arriba va el **logotipo** de *Configuración* convertido a blanco y negro (imagen de puntos `GS v 0`, 192 puntos de ancho en 58 mm y 256 en 80 mm; los colores oscuros, incluidos el rosa y el rojo, salen en negro); si el logo es SVG o no se puede leer, sale sin él. Requisitos: la app RawBT instalada con la impresora vinculada y ninguna otra app (SicarX) conectada a la impresora al mismo tiempo.
- **Reimprimir un ticket:** *Ventas →* abre la venta → *Ver / reimprimir ticket*. El vendedor solo ve sus propias ventas.

---

## 6. Inventario y compras

### Entrada de mercancía
*Inventario → Entrada de mercancía* (`/inventario/entrada`, permiso `compras.registrar`): se escanea con el lector o la cámara (selector de artículos, solo inventariables); cada lectura suma 1 y sube el renglón al principio; − / + o cantidad escrita; muestra «Había → quedará». **Guardar entrada** llama a `RegistrarEntradaRapida`, que registra una compra `tipo = entrada` (proveedor y nota opcionales, fecha de hoy, nota por omisión «Entrada rápida») con el **costo vigente** de cada artículo, así que el costo promedio y el último no cambian. Quien tiene `articulos.editar_precio` puede escribir otro costo por renglón. En la lista de *Inventario* el botón **+** de cada artículo hace lo mismo para un solo artículo. En *Compras* aparece como «Entrada rápida»; se cancela como cualquier compra. *Ajustes* queda para mermas, caducidad, robo y correcciones.

### Filtros e impresión de existencias
Las tarjetas de *Inventario* filtran (todos, bajo el mínimo, agotados); la elegida se marca con orilla del color de acento, «Filtrando» y `aria-pressed`. Las casillas marcan artículos (se conservan al cambiar de página o filtro; *Marcar todos los de este filtro* agrega todas las páginas, máximo 300). **Imprimir existencias** usa `ListaExistencias` (decisión 83): descripción, clave, existencia con unidad, «Contado:____», mínimo/máximo y AGOTADO/BAJO MIN, total de artículos, «Revisó» y renglones para notas, al ancho del papel de la caja del turno (o de la primera caja activa; 58 mm si no hay). Sale por Bluetooth directo o RawBT si están activos en el aparato (`pdv-imprime-bt`, `pdv-imprime-rawbt`; ESC/POS de `/inventario/existencias/escpos?ids=`) o por el navegador (`/inventario/existencias/imprimir?ids=`). Requiere `inventario.ver`.

### Compras
*Compras → Nueva compra:* elige proveedor, factura y fecha; escanea la mercancía y captura cantidad y costo (con impuestos incluidos). Al registrar: sube la existencia, se guarda el último costo y el costo promedio, y se actualiza el costo vigente según el método elegido en Configuración. Si te equivocas, *Cancelar compra* (con motivo) regresa las existencias.

### Sugerencia de compra
*Compras → Sugerencia de compra* (requiere `compras.ver`; **Crear compra** requiere `compras.registrar`). Por cada artículo activo con inventario calcula:
- **Promedio diario** = (vendido − devuelto) de ventas completadas en los últimos N días (7, 15, 30, 60 o 90; por defecto 30) ÷ N. Las ventas canceladas no cuentan.
- **Objetivo** = promedio × días de cobertura (por defecto 15, de 1 a 90). Nunca es menor que el **mínimo** del artículo y, si el artículo tiene **máximo**, no lo pasa (salvo para llegar al mínimo).
- **Comprar** = objetivo − existencia, redondeado hacia arriba (enteros; con tres decimales en artículos a granel). Solo aparecen los que dan una cantidad mayor a cero.
- **Alcanza** = días que dura la existencia actual al ritmo de venta. Estados: *Agotado*, *Bajo el mínimo* y *Cobertura baja*, en ese orden de prioridad.
- **Costo estimado** con el último costo de compra (o el costo del artículo si nunca se compró).

**La sugerencia se puede editar** (requiere `compras.registrar`): cambia la cantidad de cualquier renglón (solo números mayores que cero; enteros, o hasta 3 decimales en artículos a granel o de unidad con decimales), **quita** con el bote de basura los que no vas a comprar y **agrega** otros artículos con el campo *Agregar otro artículo a la compra* (aparecen marcados como *Agregado por ti*). Debajo de la cantidad editada se ve lo que el sistema había sugerido; *Volver a la sugerencia original* deshace todo. Al cambiar los días vendidos, la cobertura o el departamento se descartan los cambios, porque los renglones ya no son los mismos. Con una cantidad inválida no se puede crear la compra ni exportar. Quien solo tiene `compras.ver` ve la sugerencia sin poder modificarla.

**Por proveedor y por semana:** el filtro *Proveedor* arma la sugerencia solo con los artículos de ese proveedor (o los que no tienen proveedor asignado). Debajo de los filtros, *Cubrir* pone la cobertura rápido: **Una semana (7 días)** o, si el proveedor tiene días de visita (*Compras → Proveedores*), **Hasta su siguiente visita**. Ese cálculo cubre lo que hay que vender hasta la visita siguiente a la próxima: con un proveedor que pasa lunes y jueves, el martes propone 6 días (jueves y luego lunes); el lunes, 3 días (hasta el jueves). Al elegir un proveedor con días de visita la cobertura se llena sola con ese número, y se puede cambiar. **Crear compra** desde la sugerencia de un proveedor abre la compra con ese proveedor ya elegido, y el Excel lleva una columna de proveedor.

Se puede filtrar por departamento, **exportar a Excel** (`sugerencia-de-compra-AAAA-MM-DD.xlsx`) (el archivo lleva lo que ves en pantalla, con tus cambios) o **Crear compra**, que abre *Nueva compra* con las partidas y cantidades que dejaste para revisarlas (máximo 500 partidas por compra: si hay más se cargan las más urgentes y se avisa; la sugerencia caduca a los 10 minutos si no se llega a la compra). Un artículo nuevo, con pocos días a la venta, puede parecer de baja rotación porque el promedio se divide entre todo el periodo.

### Escanear con la cámara fuera de la venta
En teléfono y tableta hay un botón de **cámara** junto a estos campos. Lee **un solo código**, lo busca como si lo hubieras escrito y cierra la ventana; para el siguiente se vuelve a tocar el botón.
- **Elegir un artículo** (*Nueva compra*, *Inventario → Ajustes*, *Conteo físico* y *Artículos → Etiquetas*).
- **Lista de Artículos:** si el código existe abre el artículo, como con un lector.
- **Lista de Inventario:** filtra por ese código.
- **Ventana *Buscar* de la venta:** agrega el artículo como si lo hubiera escaneado un lector; si no existe, ofrece darlo de alta.
- **Formulario de artículo:** *Clave principal* y *Claves alternas*.

### Existencias
*Inventario* muestra existencias, los artículos **bajo el mínimo** y **agotados**, y el valor de la mercancía. Las dos cifras no se traslapan: **agotado** es el que ya no tiene existencia (cero o negativa); **bajo el mínimo** es el que se está acabando pero todavía tiene. En Inicio, *Por reabastecer* cuenta los que están en o bajo su mínimo (incluye agotados que tienen mínimo) y avisa aparte cuántos agotados **no tienen mínimo** configurado, porque sin mínimo el sistema no sabe avisarte. Cada artículo tiene su **kardex** con todos sus movimientos.

### Escaneos (bitácora)
*Mercancía → Escaneos* (permiso `reportes.ver`): bitácora de cada código capturado.
- **Qué guarda:** fecha, pantalla (Venta, Compras, Ajuste, Conteo, Etiquetas, Lista de artículos, Alta o edición de artículo, Lista de inventario), medio, persona, caja del turno abierto y el artículo que encontró.
- **Qué se registra:** cada lectura de la **cámara** y todo lo que entra por el campo de captura con **Enter** (*lector o teclado*: el sistema no distingue un lector USB de alguien que teclea). En el formulario de artículo también cuenta *Enter* en **Clave principal** y **Claves alternas**; si la clave se llenó con la cámara y luego se da Enter, cuenta una sola vez.
- **Qué no:** lo que lleva espacios (un nombre escrito), un texto sin dígitos que no coincida con ningún artículo (una palabra como «leche») ni la búsqueda por nombre.
- **«Sin artículo»** se calcula con lo que existe **hoy**: un código escaneado antes de dar de alta el artículo muestra el artículo actual con la etiqueta *Ya dado de alta* y no cuenta como pendiente (se busca por clave principal o alterna, sin contar artículos eliminados). Los que siguen sin artículo llevan el enlace *Dar de alta*, que abre el formulario con la clave precargada (`/articulos/crear?clave=…`).
- **Filtros:** código, pantalla, medio, resultado, persona y fechas.
- **Depuración:** el comando `escaneos:depurar` borra lo de más de 180 días y corre solo a las 3:20 a.m.

### Ajustes
*Inventario → Ajustes:* para mermas, caducidades, robos o correcciones, siempre con motivo. Merma, caducidad y robo solo pueden ser salidas.

### Conteo físico
*Inventario → Conteo físico:* empieza un conteo, escanea cada artículo y escribe cuántos hay. Verás la diferencia contra el sistema. Al **aplicar**, se ajusta solo la diferencia (las ventas hechas mientras contabas no se pierden). Puedes contar solo una parte de la tienda.

---

## 7. Clientes y crédito

*Clientes:* alta de clientes con teléfono, lista de precios (1, 2 o 3) y **límite de crédito** (0 = no se le fía; solo quien tiene el permiso lo cambia).

- **Vender a crédito:** elige al cliente con **F7** y en el cobro agrega «A crédito». No puede pasar de su crédito disponible (límite − lo que ya debe).
- **Abonos:** en el estado de cuenta del cliente, *Registrar abono* (efectivo, tarjeta o transferencia). Un abono en efectivo entra al cajón de tu turno y aparece en tu corte.
- **Estado de cuenta:** todos los movimientos con el saldo; se puede imprimir.

---

## 8. Reportes

*Reportes* (Administrador y Encargado): resumen, por periodo (día, semana, mes), por departamento, por artículo, por vendedor, por forma de pago y valor del inventario. Todos se pueden **exportar a Excel**. **Qué significa cada columna:** en la pantalla de Reportes, cada reporte lleva a su costado (debajo en pantallas menores de 1280 px) una tabla pequeña *Columna / Significado* (`<x-glosario-columnas>`). En cada archivo de Excel, a la derecha de la tabla y separado por una columna vacía, va la misma explicación como tabla con bordes (en el resumen, de cada concepto); lo mismo en el Excel de la *Sugerencia de compra*. Los textos viven en `App\Exports\DescripcionesReporte` (`para()` y `sugerenciaCompra()` para Excel, `pantalla()` para la pantalla): si se agrega una columna a un reporte, hay que agregar su descripción ahí (las pruebas de Excel lo exigen). El archivo se llama `reporte-<nombre del reporte>-<desde>-a-<hasta>.xlsx` (por ejemplo `reporte-por-articulo-2026-10-01-a-2026-10-25.xlsx`). La columna de **clave** del reporte por artículo y de la sugerencia siempre va como **texto**, y en cualquier columna las cifras de 11 o más dígitos o con cero inicial también, para que Excel no las muestre como `7.5E+12`, `1E5` ni les quite los ceros; un texto que empiece con `=`, `+`, `-` o `@` queda como texto (no se ejecuta como fórmula). El reporte por artículo exporta todos los artículos del periodo.

- **Utilidad bruta** = lo vendido (con impuestos, ya sin devoluciones) − costo del artículo (con impuestos) *al momento de vender*. Si después cambia el costo, las ventas pasadas no se alteran.
- Las **devoluciones** se restan en el periodo de la venta original.
- El **tablero** (Inicio) muestra lo de hoy contra ayer, los últimos 7 días, lo más vendido, lo que hay que reabastecer, las cajas abiertas y lo que te deben.

---

## 9. Usar el sistema en el teléfono

**Modo oscuro:** interruptor *Modo oscuro / Modo claro* en la barra lateral (PC), arriba a la derecha (teléfono) y en la cabecera de la caja. La preferencia se guarda **por equipo** en el navegador (`localStorage`, clave `tema`); la primera vez sigue el tema del sistema operativo. Se aplica antes de pintar (sin parpadeo) y sobrevive a `wire:navigate`. Los tickets (pantalla, impresos y PDF) y los documentos para imprimir (corte, estado de cuenta) siguen en blanco.

Todas las pantallas funcionan en teléfono y en computadora. Para **instalarlo como aplicación** usa el botón **Instalar app** (en el teléfono, arriba junto a *Cerrar sesión*; en la computadora, en la barra lateral; también en la pantalla de acceso). En Chrome y Edge dispara la instalación; en iPhone/iPad muestra los pasos de Safari (*Compartir → Agregar a pantalla de inicio*), porque Safari no permite instalar desde un botón. Con la app ya instalada el botón no aparece. También sirve el menú del navegador (*Instalar app* o *Agregar a pantalla de inicio*). Requiere **HTTPS**. El ícono instalado trae accesos directos a *Venta* y *Mi caja* (mantener presionado en Android). Requiere internet para operar, salvo la pantalla de *Venta*, que sigue cobrando de contado sin conexión (mira *Vender sin internet*); en las demás sin conexión solo muestra un aviso. La **cámara** (escaneo en la pantalla de venta) exige abrir el sistema por **HTTPS**; en HTTP el navegador no da acceso a ella.

---

## 10. Problemas frecuentes

| Problema | Solución |
|---|---|
| «Abre tu turno de caja antes de vender» | *Mi caja → Abrir turno*. |
| «Esa clave ya está en uso» | Otro artículo (o una clave alterna) ya la tiene. Búscalo en *Artículos*. |
| No puedo cancelar una venta | Su turno ya se cerró o ya tiene devoluciones: usa una devolución. |
| La caja no cuadra | Revisa el corte del turno (entradas, retiros, devoluciones). Pide al encargado ver *Turnos y cortes*. |
| No me aparece una opción del menú | Tu rol no tiene ese permiso. Pídeselo al administrador. |
| Olvidé mi contraseña | El administrador la cambia en *Usuarios*. |
| La cámara no abre | La dirección debe empezar con `https://` y el navegador debe tener permiso de cámara para el sitio (revisa los permisos si la negaste antes). |
| Se fue el internet | Franja amarilla arriba. En *Venta* se sigue cobrando de contado: las ventas se guardan en el aparato y se envían solas al volver la señal. Las demás pantallas esperan. |
| No me deja cerrar el turno («ventas cobradas sin internet») | Hay ventas guardadas sin enviar en este aparato. Abre *Venta* con internet, espera a que se envíen (desaparece la nube de arriba) y vuelve a cerrar. |
| El ticket sale cortado | *Cajas →* imprime la prueba y revisa el ancho de papel; en el cuadro de impresión pon márgenes en «Ninguno». |

---

## 11. Glosario

- **Arqueo:** contar el dinero del cajón.
- **Corte X / Z:** X es parcial (no cierra); Z es el final del turno.
- **Fondo inicial:** efectivo con el que empieza el turno.
- **Kardex:** historial de movimientos de un artículo.
- **Existencia:** cuántas piezas hay.
- **Mínimo:** cantidad por debajo de la cual el artículo se considera por reabastecer.
- **Cobertura:** días que dura la existencia al ritmo de venta; la sugerencia de compra busca cubrir 15 por defecto.
- **Costo promedio / último costo:** dos formas de saber cuánto te cuesta un artículo.
- **Margen:** qué parte del precio de venta es ganancia, en porcentaje: (precio − costo) ÷ precio.
- **Utilidad bruta:** lo que ganas antes de gastos (renta, sueldos, luz).
- **Granel:** artículo que se vende por peso o medida.
- **Ticket:** comprobante de la venta.
