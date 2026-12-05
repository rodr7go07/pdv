@php
    /*
     * Guía de uso en palabras de todos los días. Cada sección es un arreglo:
     *   id, titulo, icono, para (quién la usa), intro, bloques[]
     * y cada bloque es uno de:
     *   ['p' => texto]   ['pasos' => [...]]   ['lista' => [...]]   ['consejo' => texto]   ['cuidado' => texto]
     *   ['tabla' => [[izquierda, derecha], ...]]   ['enlaces' => [[etiqueta, ruta, permiso|null], ...]]
     */
    $secciones = [
        [
            'id' => 'empezar', 'titulo' => 'Antes de empezar', 'icono' => 'compass', 'para' => 'Todos',
            'intro' => 'Este sistema es como una caja registradora que vive en tu computadora o tu teléfono. Además de cobrar, se acuerda de todo: qué tienes en la tienda, qué vendiste y cuánto ganaste.',
            'bloques' => [
                ['pasos' => [
                    'Abre la dirección de tu tienda en el navegador (Chrome, Edge o Safari).',
                    'Escribe tu **usuario** (o tu correo) y tu **contraseña**. Si no estás seguro de cómo la escribiste, toca el **ojito** a la derecha del campo para verla (tócalo otra vez para ocultarla). Toca **Entrar**.',
                    'Para salir, toca la flechita de salida (arriba a la derecha en el teléfono, abajo del menú en la computadora).',
                ]],
                ['p' => '**Cómo moverte.** En la computadora, el menú está a la izquierda. En el teléfono, está abajo: toca **Más** para ver todo lo demás. Solo ves lo que tu trabajo necesita.'],
                ['tabla' => [
                    ['Administrador', 'El dueño. Puede hacer todo.'],
                    ['Encargado', 'Persona de confianza. Supervisa, pero no cambia usuarios ni la configuración.'],
                    ['Vendedor', 'Quien cobra. Abre su caja, vende y cierra su caja.'],
                ]],
                ['p' => 'El dueño puede crear más roles (por ejemplo «Almacenista») y cambiar lo que puede hacer cada uno en **Roles**.'],
                ['p' => '**Modo oscuro.** Si trabajas con poca luz o te cansa la vista, toca **Modo oscuro** (en la computadora, abajo en el menú de la izquierda; en el teléfono y en la caja, el sol o la luna arriba a la derecha). Para volver, toca **Modo claro**. Se acuerda de tu elección en cada aparato: la tablet de la caja y tu computadora pueden tener la suya. La primera vez usa el tema que tenga tu aparato. Los tickets siempre se imprimen y se mandan en blanco.'],
                ['p' => '**Instálalo como una app.** Así abre con su propio ícono, sin la barra del navegador, como cualquier otra aplicación del teléfono o de la computadora.'],
                ['lista' => [
                    '**En Android o en la computadora:** toca el botón **Instalar** (arriba en el teléfono; en la computadora, abajo del menú) y confirma. Cuando ya está instalada, el botón desaparece.',
                    '**En iPhone o iPad:** toca **Instalar** y sigue los pasos que te muestra: abre el sistema en Safari, toca **Compartir** y luego **Agregar a pantalla de inicio**.',
                    '**Si no ves el botón:** abre el menú del navegador (los tres puntitos) y busca **Instalar app** o **Agregar a pantalla de inicio**.',
                    '**En Android,** si dejas presionado el ícono de la app, salen accesos directos a **Venta** y a **Mi caja**.',
                ]],
                ['cuidado' => 'Para instalarla, la dirección del sistema debe empezar con **https://**.'],
                ['cuidado' => 'Si se va el internet aparece arriba una franja amarilla. En **Venta** puedes seguir cobrando (efectivo, tarjeta o transferencia; mira *Si se va el internet mientras vendes*); en las demás pantallas hay que esperar a que regrese la señal.'],
            ],
        ],
        [
            'id' => 'dueno', 'titulo' => 'Primeros pasos del dueño: dejar la tienda lista', 'icono' => 'rocket-launch', 'para' => 'Dueño',
            'intro' => 'Haz esto una sola vez, en orden. Cada paso tiene su pantalla en el menú.',
            'bloques' => [
                ['pasos' => [
                    'Cambia tu contraseña por una que solo tú sepas. (**Mi cuenta**)',
                    'Escribe los datos de tu tienda: nombre, dirección, teléfono y el mensaje que sale al final del ticket. Puedes subir tu logotipo: sale en el ticket de pantalla, en el PDF y también en la impresora de tickets (en blanco y negro). Usa una imagen PNG o JPG con fondo blanco o transparente. (**Configuración**)',
                    'Revisa los **departamentos** (grupos de productos, como lácteos o bebidas), las **unidades** (pieza, kilo, litro) y los **impuestos**. Las unidades y los impuestos más comunes ya vienen listos. De departamentos solo viene uno, «General»: crea aquí los tuyos (lácteos, bebidas, botanas…). (**Catálogos**)',
                    'Revisa tu caja y elige si tu impresora usa papel angosto (58) o normal (80). Con el botón de la impresora imprimes una hoja de prueba. Si dos personas van a cobrar **al mismo tiempo** en la misma caja, activa **Turno compartido** y elige quiénes venden en ella; si se turnan (uno sale y entra otro), déjalo apagado. (**Cajas**)',
                    'Da de alta a tus vendedores: les pones un usuario y una contraseña, y les entregas los datos. (**Usuarios**)',
                    'Anota a quienes te surten. (**Compras → Proveedores**)',
                    'Da de alta tus productos, uno por uno o todos juntos desde un Excel. (**Artículos**)',
                    'Dile al sistema qué tienes hoy en la tienda: al crear cada producto escribe su **Existencia inicial**, o después registra una compra o haz un conteo. (**Artículos**, **Compras** o **Inventario**)',
                ]],
                ['enlaces' => [
                    ['Mi cuenta', 'profile', null], ['Configuración', 'configuracion', 'configuracion.editar'], ['Catálogos', 'catalogos', 'catalogos.administrar'],
                    ['Cajas', 'cajas', 'cajas.administrar'], ['Usuarios', 'usuarios', 'usuarios.administrar'], ['Roles', 'roles', 'roles.administrar'], ['Artículos', 'articulos.index', 'articulos.ver'],
                ]],
                ['consejo' => 'Antes de pedirle a alguien que cobre, haz una venta de prueba tú mismo con un producto barato y mira cómo sale el ticket.'],
            ],
        ],
        [
            'id' => 'articulos', 'titulo' => 'Tus productos (artículos)', 'icono' => 'package', 'para' => 'Dueño · Encargado',
            'intro' => 'Cada producto que vendes es un artículo. Aquí le dices cómo se llama, cuánto te cuesta y en cuánto lo vendes.',
            'bloques' => [
                ['pasos' => [
                    'Entra a **Artículos** y toca **Nuevo**.',
                    'En **Clave principal**, escanea el código de barras del producto (o escríbelo). En el teléfono, toca el botón de la cámara y apunta al código: se escribe solo. No puede haber dos productos con la misma clave.',
                    'En **Descripción** escribe el nombre del producto. Elige su **departamento** y su **unidad de medida** (pieza, kilogramo…).',
                    'Elige el **IVA** que lleva. Viene marcado IVA 16 %; los alimentos básicos suelen ser IVA 0 %, confírmalo con tu contador. Es el IVA que lleva el producto, y ya viene incluido en el precio que paga el cliente.',
                    'Escribe cuánto te **cuesta** a ti, **con IVA incluido** (lo que pagas al proveedor). Luego escribe el **Precio 1** (el que paga el cliente, también con IVA incluido) o, si prefieres, cuánto quieres ganar en **Margen sobre la venta (%)** y el sistema calcula el precio.',
                    'En **Existencia inicial (cuánto hay hoy)** escribe cuántas piezas, kilos o litros tienes ahora en la tienda. Solo aparece al crear el producto y solo si tienes permiso para mover inventario; si lo dejas vacío, empieza en cero.',
                    'Escribe la **existencia mínima** que quieres tener. Cuando baje de ahí, el sistema te avisa.',
                    'Toca **Crear artículo**.',
                ]],
                ['p' => '**Ejemplo del precio.** Si una leche te cuesta $20 (con IVA) y quieres que el 35 % del precio sea ganancia, el sistema pone $30.77 como precio ($20 ÷ 0.65). También puedes hacerlo al revés: escribes el precio y él te dice cuánto ganas. Ese «margen» es la parte del precio que es ganancia: si algo te cuesta $28 y lo vendes en $32, ganas $4, que es 12.5 % de $32 (4 ÷ 32). El costo y el precio llevan el IVA incluido, así que se comparan tal cual, sin quitarle nada. Es el mismo margen que ves en Reportes. Si el margen sale negativo, estás vendiendo por debajo del costo. Un margen de 100 % o más no es posible.'],
                ['p' => '**Claves alternas.** Si un producto tiene dos códigos de barras (por ejemplo una presentación nueva), agrega el segundo como clave alterna (también puedes escanearlo con la cámara). Cualquiera de los dos lo encuentra.'],
                ['p' => '**Producto a granel.** Si lo vendes por peso (frutas, queso), marca **Se vende a granel** y elige kilo como unidad. Al venderlo, el sistema te pregunta cuánto pesa.'],
                ['p' => '**Subir muchos productos de golpe.** Entra a **Artículos → Importar**, descarga la plantilla de Excel, llénala y súbela. Si algo está mal en una fila, el sistema te dice cuál y no guarda nada, para que lo corrijas y lo vuelvas a subir sin que se repita nada. La plantilla trae las columnas **existencia** (lo que ya tienes) y **proveedor**: si el proveedor no existe, se crea solo.'],
                ['p' => '**Pasar tus productos a otro sistema** (por ejemplo, de la computadora de pruebas al sistema de internet). En **Artículos → Importar** toca **Exportar catálogo**: baja un Excel con todos tus productos en el formato de la plantilla. En el otro sistema entra a la misma pantalla y súbelo. **Exportar sin existencias** deja vacía la cantidad, para que cuentes la tienda el día que arranques. Las fotos no van en el Excel.'],
                ['p' => '**Foto del producto.** En la pantalla del artículo, en la tarjeta **Imagen**, toca **Tomar foto** (en el teléfono abre la cámara) o **Elegir de la galería** para usar una foto que ya tienes. Las fotos grandes se reducen solas antes de subirse, así que no tienes que preocuparte por su tamaño. Para cambiarla, vuelve a elegir otra; para quitarla, marca **Quitar imagen**.'],
                ['p' => '**Etiquetas de precio.** En **Artículos → Etiquetas** eliges productos y cuántas copias, y las imprimes con su código de barras.'],
                ['p' => '**Cambiar un producto o su precio.** En **Artículos** busca el producto, tócalo, cambia lo que necesites (descripción, costo, precio, mínimo…) y toca **Guardar cambios**. Lo vendido antes no cambia: cada venta guarda el precio con el que se cobró.'],
                ['consejo' => 'Cada vez que cambias un costo o un precio, el sistema lo anota (quién y cuándo). Lo ves al final de la pantalla del artículo.'],
            ],
        ],
        [
            'id' => 'compras', 'titulo' => 'Meter mercancía a la tienda (compras)', 'icono' => 'truck', 'para' => 'Dueño · Encargado',
            'intro' => 'Cuando llega mercancía, la registras para que el sistema sepa que tienes más y cuánto te costó. En esta misma sección también ves qué te conviene pedir.',
            'bloques' => [
                ['pasos' => [
                    'Entra a **Compras** y toca **Nueva compra**.',
                    'Elige el **proveedor**, escribe el número de factura (si tienes) y revisa la fecha.',
                    'Escanea cada producto que llegó (en el teléfono puedes usar el botón de la cámara). Si lo escaneas otra vez, suma una pieza.',
                    'Revisa la **cantidad** y el **costo** de cada uno (con IVA incluido).',
                    'Toca **Registrar compra**.',
                ]],
                ['p' => '**¿Qué cambia solo?** Sube lo que tienes de cada producto y se actualiza cuánto te cuesta. Si te equivocaste, abre la compra y toca **Cancelar compra**: lo que entró vuelve a salir.'],
                ['consejo' => '¿Llegó mercancía y no quieres capturar proveedor, factura ni costos? Usa **Inventario → Entrada de mercancía**: escaneas lo que llegó y guardas. Queda aquí en **Compras** como «Entrada rápida» con el costo que ya tenía cada producto.'],
                ['p' => '**¿Qué conviene comprar?** Entra a **Compras → Sugerencia de compra**. El sistema revisa lo que vendiste en los últimos días y te dice qué productos pedir y cuántas piezas de cada uno, para que te alcancen unos **15 días** sin que ninguno baje de su mínimo.'],
                ['lista' => [
                    'Arriba puedes cambiar cuántos **días de venta** revisar (30 por defecto), cuántos **días quieres cubrir** (15 por defecto), el **proveedor** y el **departamento**. Si algún proveedor te surte varias veces por semana, ponle sus **días de visita** en **Compras → Proveedores**: al elegirlo, el sistema calcula solo cuántos días cubrir hasta su siguiente visita. También hay un botón de **Una semana**.',
                    'En cada producto ves cuánto tienes, cuánto vendiste, **cuántos días te alcanza** y cuánto **comprar**. Los que ya se acabaron salen primero, luego los que están bajo el mínimo.',
                    '**Puedes cambiar la sugerencia.** Escribe otra cantidad en cualquier producto, toca el bote de basura (o **Quitar de la compra** en el teléfono) para sacar el que no vas a comprar, o busca otro producto en **Agregar otro artículo a la compra**. Si te arrepientes, toca **Volver a la sugerencia original**. Si cambias los días o el departamento, tus cambios se borran.',
                    'Toca **Crear compra** para abrir una compra nueva con esos productos y cantidades ya puestos; puedes corregirlos antes de registrarla. O toca **Exportar a Excel** (el archivo se llama *sugerencia-de-compra* con la fecha de hoy) para llevarle la lista a tu proveedor. Una compra admite hasta 500 productos: si la sugerencia trae más, se cargan los 500 más urgentes y te avisa.',
                ]],
                ['consejo' => 'Un producto que apenas empezaste a vender puede salir con menos cantidad de la que necesitas, porque el sistema reparte lo vendido entre todos los días revisados. Corrige la cantidad si lo conoces mejor que él.'],
                ['p' => '**Costo promedio o último costo.** Imagina que compraste 10 piezas a $10 y luego 10 a $20. El **último costo** dice $20. El **costo promedio** dice $15 (la mezcla). Tú eliges cuál usar en **Configuración**; el sistema guarda los dos siempre.'],
            ],
        ],
        [
            'id' => 'inventario', 'titulo' => 'Saber cuánto tienes (inventario)', 'icono' => 'stack', 'para' => 'Dueño · Encargado',
            'intro' => 'Aquí ves cuánto hay de cada producto y qué se está acabando.',
            'bloques' => [
                ['p' => 'Entra a **Inventario**. Arriba ves cuántos productos están **bajo el mínimo** (se están acabando, pero todavía hay) y cuáles están **agotados** (ya no hay): cada producto cuenta en una sola de las dos. Para que el sistema te avise, ponle a cada producto su **existencia mínima**; en Inicio te dice cuántos agotados no la tienen. Toca cualquiera de esas tarjetas para ver solo esos. Para encontrar un producto, escribe su nombre o clave en el buscador, o toca el botón de la cámara en el teléfono y escanea su código. Para saber cuánto pedir de cada uno, usa **Compras → Sugerencia de compra**.'],
                ['p' => '**El cuaderno de cada producto.** Al tocar un producto ves su historial: cuándo entró, cuándo se vendió, quién lo movió. A esto el sistema le llama *kardex*.'],
                ['p' => '**¿Qué se ha escaneado?** En **Escaneos** (menú → Mercancía; solo la ven el dueño y el encargado) ves todos los códigos de barras que se han escaneado: cuándo, en qué pantalla, quién y con qué (lector o cámara). Los que salen como **Sin artículo** son productos que todavía no tienes dados de alta: toca **Dar de alta** y el formulario se abre con ese código ya escrito. Si das de alta el producto después de escanearlo, el escaneo antiguo muestra su nombre con la etiqueta **Ya dado de alta** y deja de contar como pendiente. Puedes filtrar por código, pantalla, persona y fechas. El registro se limpia solo después de 6 meses.'],
                ['p' => '**Llegó mercancía.** En **Inventario** toca **Entrada de mercancía** y escanea cada producto: cada lectura suma 1 (o usa − y + o escribe la cantidad si llegó una caja completa). Ves cuánto había y cuánto quedará. Al final toca **Guardar entrada**; el proveedor y la nota son opcionales. Queda en **Compras** como «Entrada rápida».'],
                ['p' => '**Meter unos cuantos de un solo producto.** En la lista de **Inventario** toca el botón **+** del producto, escribe cuántos entran y **Guardar**.'],
                ['p' => '**Filtrar con las tarjetas.** Toca **Bajo el mínimo** o **Agotados** para ver solo esos; la tarjeta elegida queda con orilla roja y la marca **Filtrando**. Toca **Artículos con inventario** para ver todos otra vez.'],
                ['p' => '**Imprimir existencias en la térmica.** Marca la casilla de los productos que quieres (o **Marcar todos los de este filtro**) y toca **Imprimir existencias**. Sale una tira con cada producto, su clave, cuánto dice el sistema y una raya «Contado:» para anotar a mano, más espacio para notas. Sale por la misma impresora que el ticket en ese aparato: Bluetooth directo o RawBT si los activaste en **Atajos** de Venta; si no, la ventana de impresión.'],
                ['p' => '**Ajustes.** Si algo se rompe, caduca o se pierde, entra a **Inventario → Ajustes**, elige el producto (escaneándolo o buscándolo por nombre), el motivo y la cantidad. Siempre queda anotado. Para meter mercancía que llegó no uses Ajustes: usa **Entrada de mercancía** o el botón **+**, que es más rápido y queda como compra.'],
                ['p' => '**Contar la tienda (conteo).** Para revisar que el sistema y los estantes digan lo mismo:'],
                ['pasos' => [
                    'Entra a **Inventario → Conteo físico** y toca **Empezar a contar**.',
                    'Escanea un producto (o toca el botón de la cámara en el teléfono) y escribe **cuántos hay en el estante**. Guarda y sigue con el siguiente.',
                    'Al terminar, mira la tabla: te muestra la diferencia de cada uno.',
                    'Si todo está bien, toca **Aplicar al inventario**. No se puede deshacer.',
                ]],
                ['p' => '**Si te equivocaste en un conteo**, antes de aplicarlo toca **Cancelar conteo**: no cambia nada del inventario y puedes empezar otro.'],
                ['p' => '**Existencia en negativo.** Si en **Configuración** está activado *Permitir vender aunque no haya existencia*, el sistema deja vender un producto que según él ya se acabó, y la existencia queda en negativo. Casi siempre significa que falta registrar una compra: regístrala y se corrige sola. Si prefieres que no se pueda vender sin existencia, desactiva esa opción.'],
                ['consejo' => 'No tienes que contar toda la tienda de una vez. Puedes contar un pasillo hoy y otro mañana.'],
            ],
        ],
        [
            'id' => 'abrir', 'titulo' => 'Abrir tu caja para empezar a vender (turno)', 'icono' => 'wallet', 'para' => 'Vendedor',
            'intro' => 'Tu **turno** es tu jornada en la caja: desde que la abres hasta que la cierras. Todo lo que cobres queda a tu nombre.',
            'bloques' => [
                ['pasos' => [
                    'Entra a **Mi caja**.',
                    'Elige tu caja.',
                    'Cuenta el dinero que hay en el cajón para dar cambio y escríbelo en **Fondo inicial**.',
                    'Toca **Abrir turno**.',
                ]],
                ['p' => '**Cambio de turno.** Si se turnan la misma caja, quien sale hace su **corte final (Z)** y cierra su turno (mira *Cerrar tu caja al final*); quien entra abre el suyo con el dinero que quedó en el cajón como **fondo inicial**. Así cada quien responde por su propio turno.'],
                ['p' => '**Caja compartida.** Si el dueño marcó tu caja como **compartida** y te asignó a ella, el primero que llega abre el turno y los demás solo entran a **Venta** y cobran: no hay que abrir nada más. Cada venta guarda quién la hizo y el corte se hace una sola vez para todos, con lo que vendió cada uno.'],
                ['cuidado' => 'Sin turno abierto el sistema no deja cobrar. Y no puede haber dos turnos abiertos en la misma caja.'],
            ],
        ],
        [
            'id' => 'vender', 'titulo' => 'Cobrar a un cliente (venta)', 'icono' => 'cash-register', 'para' => 'Vendedor',
            'intro' => 'La pantalla de **Venta** está hecha para ir rápido, con un lector de código de barras o con la cámara del teléfono. El cursor siempre está listo para escanear.',
            'bloques' => [
                ['pasos' => [
                    'Toca **Venta** en el menú.',
                    '**Escanea** cada producto del cliente (o escribe su clave y presiona Enter). Aparece en la lista con su precio.',
                    'Cuando termines, toca **Cobrar** (o la tecla **F8**).',
                    'Elige cómo paga el cliente (abajo lo explicamos) y toca **Confirmar cobro**.',
                    'Si te dio efectivo, la pantalla te dice grande **cuánto cambio entregar**. Toca **Imprimir ticket** si lo quiere.',
                    'Toca **Nueva venta** (o Enter) y sigue con el siguiente cliente.',
                ]],
                ['p' => '**Con un lector de código de barras** (USB o Bluetooth) solo escanea el producto: el código llega al cuadro de captura y se agrega solo. No importa si tocaste otra parte de la pantalla; lo único es que el lector debe enviar **Enter** al final de cada lectura (es lo normal de fábrica). Esto funciona solo en la pantalla de **Venta**.'],
                ['p' => '**Productos a granel (queso, jamón, fruta).** Al agregarlo se abre una ventana con el **precio por kilo** (el de la ficha del producto, no se cambia ahí) y dos casillas: **Peso** y **Paga el cliente**. Llena **solo una**: si escribes el peso (o tocas *Leer de la báscula*) se calcula cuánto paga; si el cliente pide «**dame $50**», escribe 50 y se calcula el peso. Abajo ves cuánto se cobra antes de agregarlo. Si escribiste lo que paga, **se cobra exactamente eso** ($20 de queso son $20.00, aunque el peso se guarde en gramos); si escribiste o corriges el peso, se cobra lo que da el peso. Para corregirlo después, toca la cantidad del renglón y se abre la misma ventana. Si quieres dejarlo más barato, usa el botón **%** del renglón (descuento).'],
                ['p' => '**¿Sin lector? Usa la cámara del teléfono.** En el celular o la tableta, junto al cuadro de captura, aparece un botón con una cámara. Tócalo, permite el uso de la cámara y apunta al código: el producto se agrega solo, abajo te dice cuál agregó y cuántas piezas lleva, y la ventana sigue abierta para que escanees los siguientes. Mantén el código a la vista un instante para que no se lea a medias. Debajo del video siempre ves **«Código leído»** con el último número que leyó la cámara (aunque el artículo no exista), para saber que sí está leyendo. Si necesitas dos piezas del mismo producto, aparta el código de la cámara y vuelve a mostrarlo. Toca **Listo** para regresar a la venta.'],
                ['p' => '**Si la cámara lee un código que no existe,** no se abre sola la ventana de alta: te muestra **Dar de alta** por si de verdad es un producto nuevo. Si solo se leyó mal, vuelve a escanearlo.'],
                ['cuidado' => 'La cámara solo funciona cuando la dirección del sistema empieza con **https://**. Si te avisa que no puede abrirla, pídele a quien instaló el sistema que lo configure así.'],
                ['p' => '**Atajos para ir más rápido:**'],
                ['tabla' => [
                    ['5* y luego el código', 'Cinco piezas del mismo producto (también puedes escribir 5*código)'],
                    ['F2', 'Buscar un producto por su nombre, cuando no tiene código'],
                    ['F3', 'Dejar esta venta en espera'],
                    ['F4', 'Recuperar una venta que dejaste en espera'],
                    ['F6', 'Dar un descuento a toda la venta (solo con permiso)'],
                    ['F7', 'Elegir a un cliente'],
                    ['F8', 'Cobrar'],
                    ['Flechas ↑ ↓', 'Moverte por la lista de productos'],
                    ['+  y  −', 'Subir o bajar la cantidad del producto marcado'],
                    ['Supr', 'Quitar el producto marcado'],
                    ['Esc', 'Cerrar una ventana'],
                ]],
                ['p' => '**Productos que se pesan.** Si escaneas fruta o queso, el sistema te pregunta **cuánto pesa**. Escribe el peso (por ejemplo 0.375) y Enter.'],
                ['p' => '**Mientras escribes** el nombre o el código en el cuadro de captura, debajo van apareciendo los productos que coinciden: toca el que quieres (o usa las flechas ↑ ↓ y **Enter**) y se agrega. Si prefieres, sigue como siempre: escribe el código completo y **Enter**. Con un lector de códigos no notarás nada, porque escanea y agrega de inmediato. Para varias piezas escribe, por ejemplo, **3\*coca** y elige el producto: agrega 3. **Esc** cierra la lista.'],
                ['p' => '**Botones de productos (PC y tablet acostada).** A la izquierda salen los **más vendidos** del último mes y una pestaña por departamento; toca un producto para agregarlo (si es a granel te pide el peso). La venta, el total y **Cobrar** quedan en la barra de la derecha. En el teléfono la pantalla sigue igual.'],
                ['p' => '**Un producto sin código.** Toca **Buscar** (F2) y escribe parte del nombre. Toca el producto que buscas. Si prefieres escanear, en el teléfono la ventana de búsqueda también tiene el botón de la cámara: lee el código y agrega el producto.'],
                ['p' => '**Un producto que no existe.** El sistema te avisa. Si tienes permiso para crear artículos y poner precios, te deja darlo de alta ahí mismo; si no, avisa al encargado.'],
                ['p' => '**Se acerca otro cliente con prisa.** Toca **Espera** (F3) para guardar esta venta, atiende al otro y luego **Recuperar** (F4). Para recuperar una venta la pantalla debe estar vacía (termina o guarda la que tengas). Las ventas en espera son de la caja, no de una persona, y caben hasta 30. Al guardarlas se guardan los productos y el descuento, pero **no** el cliente: vuelve a elegirlo con F7.'],
                ['p' => '**Descuentos.** Con permiso, toca el símbolo de porcentaje junto al producto, o **Descuento** (F6) para toda la venta. Puedes dar un porcentaje o una cantidad en pesos.'],
                ['p' => '**Imprimir en la caja desde el teléfono.** En la ventana de venta cobrada (en el teléfono) toca **Imprimir en la caja**, o en **Ventas** abre la venta y toca **Imprimir en la caja**. El ticket se manda a la impresora de la caja que hizo la venta: la pantalla de **Venta** de esa computadora lo imprime **sola** en unos segundos, o muestra un aviso amarillo «Llegó un ticket para imprimir» para que toques **Imprimir** (el dueño elige cuál de las dos en **Cajas**). En el detalle de la venta ves si ya se imprimió y puedes cancelarlo. Para que funcione, la pantalla de Venta debe estar abierta en la computadora de la caja; si nadie lo atiende en 10 minutos, el pedido caduca. En esa computadora, abre **Atajos** (el teclado de arriba) y revisa que esté activado «Imprimir los tickets que pidan desde otros equipos»: en la PC ya viene activado y en el teléfono no.'],
                ['p' => '**Imprimir de un toque por Bluetooth, sin apps (recomendado en Android).** En el teléfono o la tablet ya viene activado: la primera vez que toques **Imprimir ticket** (o la impresora de arriba), Chrome te muestra las impresoras cercanas: elige la tuya (por ejemplo «Printer001»). Se apaga o se prende en **Atajos** (el teclado de arriba), «Imprimir por Bluetooth directo»; en la computadora viene apagado. Arriba aparece una impresora con un punto **verde** (conectada) o **rojo** (tócala para conectarla). Desde entonces **Imprimir ticket** sale directo, sin ninguna ventana. Si cierras Chrome, al volver puede pedirte tocar la impresora otra vez. Antes, cierra RawBT y SicarX: la impresora atiende a uno a la vez.'],
                ['p' => '**Imprimir de un toque con la app RawBT (Android).** Instala la app **RawBT**, vincula ahí la impresora de tickets y haz su prueba. Luego, en la pantalla de **Venta**, abre **Atajos** (el teclado de arriba) y activa «Imprimir directo con RawBT». Desde entonces **Imprimir ticket** sale directo en la impresora, sin la ventana para elegirla (y también al cobrar, si la caja imprime sola). Se activa en cada aparato. Si la tienda tiene otra caja abierta con la misma impresora (por ejemplo SicarX), ciérrala: la impresora atiende a uno a la vez.'],
                ['p' => '**Mandar el ticket por WhatsApp.** En la ventana de venta cobrada, o al abrir una venta en **Ventas**, toca **Compartir ticket**. En el teléfono se abre el menú para elegir WhatsApp, correo o mensajes; en la computadora el ticket se copia para que lo pegues donde quieras. Sirve cuando no hay impresora a la mano o el cliente prefiere recibirlo en su celular.'],
                ['p' => '**Mandar el ticket en PDF.** Junto a **Compartir ticket** está **Compartir PDF**. El PDF tiene el mismo ancho que el papel de la caja (58 u 80 mm), con tu logotipo, folio y todos los datos. En el teléfono se abre el menú para mandarlo por WhatsApp o correo con el archivo adjunto; en la computadora se descarga.'],
                ['p' => '**Si se va el internet mientras vendes.** No pares: sigue escaneando y cobrando como siempre. Arriba aparece una franja amarilla que dice *Puedes seguir vendiendo*. La caja usa la lista de productos y precios que guardó en el aparato, y las ventas se guardan ahí mismo; cuando regresa el internet **se envían solas**, de una en una, sin que hagas nada. Un numerito con una nube arriba te dice cuántas ventas esperan; tócalo para verlas.'],
                ['lista' => [
                    '**Qué sí puedes hacer sin internet:** escanear o buscar productos, cobrar en efectivo, tarjeta o transferencia, y dar el descuento por pagar en efectivo si tienes ese permiso.',
                    '**Qué necesita internet:** vender a crédito, descuentos que piden autorización de un supervisor, cancelar, devoluciones, dar de alta un producto, dejar ventas en espera y el corte.',
                    '**El ticket:** se imprime un **ticket provisional**, con un folio que empieza con **P-** (por ejemplo P-A-000001). El folio definitivo se asigna cuando la venta llega al sistema; el ticket oficial, el PDF y compartirlo por WhatsApp se pueden usar desde ese momento.',
                    '**Si falta mercancía en el sistema:** la venta se acepta de todos modos (la mercancía ya salió), el inventario puede quedar en negativo y el supervisor recibe un aviso para revisarlo.',
                    '**Si una venta no se pudo enviar:** en la lista aparece en rojo con el motivo. Toca **Reintentar**. Si dice que no hay turno abierto, abre tu turno en **Mi caja**, vuelve a **Venta** y se envía sola. Una venta con más de 7 días sin enviarse la registra un supervisor. Antes de **Descartar**, busca en **Ventas** el folio provisional (P-…): si el servidor ya la registró, no hace falta. Si no está y el supervisor decide que no se puede registrar, **Descartar** la quita del aparato y se registra a mano.',
                ]],
                ['cuidado' => 'No cierres tu turno mientras haya ventas guardadas sin enviar: el botón **Cerrar turno** se apaga y te avisa. Abre **Venta** con internet, espera a que se envíen y vuelve a cerrar. Tampoco cierres la sesión ni borres los datos del navegador con ventas por enviar.'],
                ['p' => '**Descuento por pagar en efectivo.** Si el cliente paga **todo en efectivo**, en la ventana de cobro aparece el interruptor **Descuento por pago en efectivo** (solo para quien tiene permiso de descuentos). Empieza en **5 %**, pero puedes cambiar el porcentaje en esa misma ventana para esa venta. Al activarlo el total baja al instante y, debajo, en chiquito, ves cuánto sería **sin descuento** (lo mismo pasa con cualquier descuento). Si agregas tarjeta, transferencia o crédito, ya no se puede cobrar con ese descuento: quítalo o deja todo en efectivo. Si cierras la ventana sin cobrar, el descuento se quita solo. No se puede usar junto con otro descuento a toda la venta. El dueño cambia el 5 % (o lo apaga con 0) en **Configuración → Cobro**.'],
                ['p' => '**Cómo paga el cliente:**'],
                ['lista' => [
                    '**Efectivo.** Escribe cuánto te dio (o toca el billete). Verás el cambio.',
                    '**Tarjeta o transferencia.** Elige la forma y listo. Puedes anotar el número de autorización.',
                    '**Mezclado.** Por ejemplo, $100 con tarjeta y el resto en efectivo. Toca **+ Tarjeta** (o **+ Transferencia**), escribe cuánto paga con ella y el efectivo se acomoda solo con lo que falta. Si el cliente da un billete, toca el billete o escribe el efectivo y verás el cambio.',
                    '**A crédito (fiado).** Primero elige al cliente con F7. Mira más abajo, en *Clientes que te deben*.',
                ]],
                ['cuidado' => 'La pantalla te enseña un total, pero **el sistema lo vuelve a calcular con los precios de verdad** antes de cobrar. Si algo cambió, te lo avisa.'],
            ],
        ],
        [
            'id' => 'problemas-venta', 'titulo' => 'Cuando una venta salió mal (cancelar y devolver)', 'icono' => 'arrow-u-up-left', 'para' => 'Vendedor · Encargado · Dueño',
            'intro' => 'Nada se borra: todo queda anotado con tu nombre y el motivo.',
            'bloques' => [
                ['p' => '**Cancelar una venta completa.** Úsalo si te equivocaste al cobrar, y solo si esa venta **no tiene devoluciones**. El **encargado y el dueño** cancelan directo. El **vendedor** puede cancelar **su propia venta mientras su turno siga abierto**, pero necesita que un supervisor la **autorice**: toca **Pedir autorización para cancelar**, escribe el motivo y pídele al encargado o al dueño que escriba **su usuario y su contraseña** en esa misma ventana (no tiene que cerrar tu sesión). Queda anotado quién la autorizó. Si falla 5 veces seguidas, hay que esperar unos minutos.'],
                ['p' => '**¿Ya se cerró el turno de esa venta?** El corte cerrado no se cambia. El dueño o el encargado pueden cancelarla igual: el sistema hace una **devolución total** y la venta queda marcada como *Cancelada con devolución total*. El dinero que se regresa al cliente sale de **su caja abierta**, así que primero tiene que abrir su turno. El vendedor no puede cancelar ventas de un turno cerrado.'],
                ['pasos' => [
                    'Entra a **Ventas** y abre la venta.',
                    'Toca **Cancelar venta** (o **Pedir autorización para cancelar**, si eres vendedor) y escribe el motivo.',
                    'Los productos regresan al inventario.',
                    'Si el cliente había pagado en efectivo, el vendedor debe regresarle ese dinero: el sistema ya no cuenta esa venta en el corte.',
                ]],
                ['p' => '**Devolución.** Úsala cuando el cliente regresa algo después (o ya se cerró el turno).'],
                ['pasos' => [
                    'Entra a **Ventas** y abre la venta.',
                    'Toca **Devolución**.',
                    'Escribe cuántas piezas regresan y el motivo.',
                    'Entrégale al cliente el dinero que muestra el sistema. Sale del cajón de tu turno, así que necesitas tener tu turno abierto.',
                ]],
                ['p' => '**Encontrar una venta de otro día.** En **Ventas** escribe el **folio** (por ejemplo A-000123) en el buscador, o elige las fechas **Desde** y **Hasta**.'],
                ['p' => '**Imprimir otra vez un ticket.** Abre la venta y toca **Ver / reimprimir ticket**. Un vendedor solo ve sus propias ventas.'],
            ],
        ],
        [
            'id' => 'dinero-caja', 'titulo' => 'Dinero que entra o sale de la caja', 'icono' => 'hand-coins', 'para' => 'Encargado · Dueño',
            'intro' => 'Si agregas o sacas efectivo del cajón por algo que no es una venta, anótalo para que la cuenta salga bien.',
            'bloques' => [
                ['pasos' => [
                    'Entra a **Mi caja**.',
                    'Toca **Entrada de efectivo** (si metes dinero) o **Retiro de efectivo** (si sacas dinero).',
                    'Escribe cuánto y **por qué** (por ejemplo: «pago al de los refrescos» o «depósito al banco»).',
                ]],
                ['cuidado' => 'No puedes retirar más dinero del que hay en el cajón.'],
            ],
        ],
        [
            'id' => 'cerrar', 'titulo' => 'Cerrar tu caja al final (corte)', 'icono' => 'lock-key', 'para' => 'Vendedor',
            'intro' => 'Al terminar, cuentas el dinero y el sistema te dice si **cuadra**, si **sobra** o si **falta**.',
            'bloques' => [
                ['p' => '**Corte parcial (X).** Es una foto de cómo va el día. No cierra nada. Úsalo cuando quieras ver cuánto llevas. El vendedor ve sus ventas y movimientos, pero **no** cuánto efectivo debería haber: eso lo ve el encargado, para que el conteo al cerrar sea honesto.'],
                ['p' => '**Imprimir un corte otra vez.** En **Mi caja**, en la tarjeta **Cortes de este turno**, abre el corte que quieras y vuelve a imprimirlo. Los turnos ya cerrados los ve el encargado en **Turnos y cortes** (menú → Administración).'],
                ['p' => '**Corte final (Z).** Cierra tu turno.'],
                ['pasos' => [
                    'Entra a **Mi caja** y toca **Cerrar turno**.',
                    'Saca **todo el efectivo** del cajón y cuéntalo (billetes y monedas).',
                    'Escribe el total que contaste.',
                    'Confirma. El sistema te muestra si cuadra y te deja imprimir el corte.',
                    'Firma el papel y entrégaselo al encargado junto con el dinero.',
                ]],
                ['p' => '**En una caja compartida** el corte se hace una sola vez para todos: lo puede hacer cualquiera de los asignados que tenga permiso de corte. El corte trae **Ventas por vendedor** con lo que cobró cada quien. Si falta dinero, no se sabe quién fue: por eso, si se turnan, conviene la caja normal.'],
                ['consejo' => 'Es normal que de vez en cuando falten o sobren unos pesos. Si siempre falta, avísale al dueño. Por tu seguridad, el sistema no te dice cuánto debería haber hasta que tú cuentas.'],
            ],
        ],
        [
            'id' => 'clientes', 'titulo' => 'Clientes que te deben (crédito)', 'icono' => 'users', 'para' => 'Vendedor · Encargado · Dueño',
            'intro' => 'Algunos clientes te compran «fiado». El sistema apunta cuánto te debe cada uno y no deja que se pase de su límite.',
            'bloques' => [
                ['pasos' => [
                    '**Dar de alta al cliente:** el encargado o el dueño, en **Clientes**, toca **Nuevo cliente** (nombre y teléfono). El vendedor puede elegir clientes y cobrarles, pero no crearlos.',
                    '**Darle crédito:** el dueño le pone un **límite de crédito** (lo máximo que puede deber). Con 0 no se le fía.',
                    '**Venderle:** en la pantalla de venta toca **Cliente** (F7) y búscalo. Al cobrar elige **+ A crédito**.',
                    '**Cuando te paga:** abre al cliente en **Clientes** y toca **Registrar abono**. Escribe cuánto te dio y cómo.',
                ]],
                ['p' => '**Precios de mayoreo.** Si el dueño le asigna «Precio 2» o «Precio 3» a un cliente, al elegirlo en la venta, todo se cobra con esos precios.'],
                ['p' => '**Estado de cuenta.** Dentro de cada cliente ves todo lo que ha comprado a crédito y lo que ha abonado. Puedes imprimirlo.'],
                ['cuidado' => 'Si recibes un abono en **efectivo**, el dinero entra a tu cajón: necesitas tener tu turno abierto, y aparecerá en tu corte.'],
            ],
        ],
        [
            'id' => 'reportes', 'titulo' => 'Saber cuánto vendiste y cuánto ganaste (reportes)', 'icono' => 'chart-bar', 'para' => 'Dueño · Encargado',
            'intro' => 'La pantalla de **Inicio** te muestra lo más importante de hoy. En **Reportes** puedes ver más detalle y bajarlo a Excel.',
            'bloques' => [
                ['p' => '**En Inicio verás:** lo que vendiste hoy y cómo va contra ayer, cuántas ventas, el ticket promedio (lo que gasta cada cliente en promedio), cuánto ganaste, las ventas de los últimos 7 días, lo más vendido, lo que hay que reabastecer, qué cajas están abiertas y cuánto te deben.'],
                ['p' => '**En Reportes** eliges fechas (hoy, ayer, este mes…) y ves las ventas por día, por departamento, por producto, por vendedor y por forma de pago. Arriba a la derecha tocas **Exportar a Excel**. En cada reporte, a un costado de la tabla (debajo, en el teléfono), verás una tablita con **qué significa cada columna** (Neto, Costo, Utilidad, Margen…), y el archivo de Excel trae la misma explicación al lado de sus datos, para que no tengas que adivinar. El archivo lleva en su nombre el reporte y las fechas (por ejemplo *reporte-por-articulo-2026-10-01-a-2026-10-25*), y los códigos de barras largos se ven completos, sin convertirse en números como 7.5E+12.'],
                ['p' => '**¿Qué es la utilidad?** Es lo que ganas en los productos, **antes de pagar** renta, luz y sueldos. Ejemplo: un refresco que te costó $10 y vendiste en $14.50 te deja $4.50 de utilidad (costo y venta con IVA incluido).'],
                ['consejo' => 'La utilidad usa lo que **te costaba** el producto el día que lo vendiste. Si después sube el costo, las ventas viejas no cambian.'],
            ],
        ],
        [
            'id' => 'administrar', 'titulo' => 'Para el dueño: usuarios, roles, cajas y ajustes', 'icono' => 'gear', 'para' => 'Dueño',
            'intro' => 'Aquí decides quién puede hacer qué y cómo funciona tu tienda.',
            'bloques' => [
                ['p' => '**Roles.** Un rol es un conjunto de cosas que alguien puede hacer. Además del Administrador, el Encargado y el Vendedor, puedes crear los tuyos (por ejemplo «Almacenista»): toca **Nuevo rol**, ponle nombre y marca las casillas de lo que puede hacer. También puedes cambiar los permisos del Encargado y del Vendedor. Los cambios valen de inmediato para quienes tienen ese rol. El Administrador siempre puede todo, y un rol solo se borra si nadie lo tiene.'],
                ['p' => '**Usuarios.** Da de alta a cada persona con su usuario, contraseña y rol. En la misma pantalla ves qué puede hacer cada rol. Si alguien deja de trabajar contigo, **desactívalo** (no se borra su historial). Siempre debe haber al menos un administrador.'],
                ['p' => '**Cajas.** Cada caja tiene una letra de serie que abre los folios de sus tickets (por ejemplo A-000123), el ancho del papel y si el ticket se imprime solo. Si una caja tiene turno abierto, ahí mismo dice **de quién y desde qué hora**. Con **Turno compartido** varias personas cobran a la vez en la misma caja (eliges quiénes); se puede quitar solo cuando no tiene turno abierto.'],
                ['p' => '**¿Quién tiene cada caja?** En **Inicio** ves los turnos abiertos con su caja, quién la tiene y lo que lleva vendido. En **Turnos y cortes** elige *Abiertos* para ver solo esos.'],
                ['p' => '**Turnos y cortes.** Ahí ves los turnos de todos los vendedores, si cuadraron, y puedes cerrar un turno que alguien olvidó cerrar.'],
                ['p' => '**Imprimir sin que pregunte.** El navegador siempre pregunta antes de imprimir. Pídele a la persona que instala el sistema que configure la computadora de la caja para que imprima directo (hay instrucciones en el manual técnico).'],
            ],
        ],
        [
            'id' => 'problemas', 'titulo' => 'Si algo no funciona', 'icono' => 'lifebuoy', 'para' => 'Todos',
            'intro' => 'Lo que más pasa y cómo resolverlo.',
            'bloques' => [
                ['tabla' => [
                    ['Dice «Abre tu turno de caja antes de vender»', 'Entra a **Mi caja** y abre tu turno. Si la caja es compartida, pide que te asignen a ella en **Cajas**.'],
                    ['Dice «Esa caja ya tiene un turno abierto con otro vendedor»', 'Quien la tiene debe hacer su corte final antes. En **Cajas** o en **Inicio** ves quién es.'],
                    ['Dice «No estás asignado a esta caja»', 'Es una caja compartida y no estás en su lista. El dueño te agrega en **Cajas**.'],
                    ['No veo los botones de productos en **Venta**', 'Solo salen en la computadora y en la tablet acostada (pantallas anchas). En el teléfono se cobra escaneando o con **Buscar** (F2).'],
                    ['Dice «Esa clave ya está en uso»', 'Otro producto ya tiene ese código. Búscalo en **Artículos**.'],
                    ['No puedo cancelar una venta', 'Ya se cerró el turno de esa venta o ya tiene una devolución. Haz una devolución.'],
                    ['No veo una opción del menú', 'Tu rol no tiene ese permiso. Pídeselo al dueño.'],
                    ['Olvidé mi contraseña', 'El dueño te la cambia en **Usuarios**.'],
                    ['Se fue el internet', 'En **Venta** sigue cobrando: las ventas se guardan en el aparato y se envían solas al volver la señal (mira *Si se va el internet mientras vendes*). En las demás pantallas, espera a que regrese.'],
                    ['Dice «Hay ventas cobradas sin internet» y no me deja cerrar el turno', 'Quedan ventas guardadas sin enviar. Abre **Venta** con internet y espera a que el numerito de la nube desaparezca; luego cierra el turno.'],
                    ['La caja no cuadra', 'Pide al encargado que revise tu corte en **Turnos y cortes**: ahí están las entradas, los retiros y las devoluciones.'],
                    ['El ticket sale cortado', 'En **Cajas** toca la impresora para imprimir una prueba y revisa el ancho del papel. En la ventana de impresión pon los márgenes en «Ninguno».'],
                    ['Escaneo y no pasa nada', 'En **Venta** el código llega solo al cuadro de captura, aunque hayas tocado otra parte (si tienes el cursor en otra casilla, como la cantidad de un producto, se escribe ahí). En las demás pantallas el lector escribe donde esté el cursor: toca primero el cuadro de búsqueda o de código; en el Inicio no hay dónde escribirlo. Comprueba también que el lector envíe **Enter** al final de cada lectura (es lo normal de fábrica).'],
                    ['La cámara «no encuentra» un producto que sí existe', 'Se leyó a medias: acerca o aleja un poco el teléfono, busca buena luz y mantén el código a la vista un instante. Si el código sale en el aviso, compáralo con el del producto. La cámara solo lee códigos EAN, UPC, Code 128 y QR; un código de otro tipo hay que escribirlo o escanearlo con lector.'],
                    ['La cámara no abre', 'La dirección del sistema debe empezar con **https://**. Cuando el navegador pregunte, permite el uso de la cámara; si la negaste antes, actívala en los permisos del sitio.'],
                ]],
            ],
        ],
        [
            'id' => 'glosario', 'titulo' => 'Palabras que verás', 'icono' => 'book-open-text', 'para' => 'Todos',
            'intro' => 'Cada palabra, explicada fácil.',
            'bloques' => [
                ['tabla' => [
                    ['Turno', 'Tu jornada en la caja, desde que la abres hasta que la cierras.'],
                    ['Fondo inicial', 'El dinero con el que empiezas el día, para dar cambio.'],
                    ['Arqueo', 'Contar el dinero del cajón.'],
                    ['Corte X', 'Una foto de cómo va el día. No cierra nada.'],
                    ['Corte Z', 'La cuenta final. Cierra el turno.'],
                    ['Clave', 'El código con el que el sistema reconoce un producto: normalmente su código de barras.'],
                    ['Existencia', 'Cuántas piezas hay de un producto.'],
                    ['Mínimo', 'La cantidad mínima que quieres tener de un producto. Si baja de ahí, el sistema te avisa que hay que reabastecer.'],
                    ['Cobertura', 'Cuántos días te dura lo que tienes al ritmo al que lo vendes.'],
                    ['Kardex', 'El cuaderno de un producto: todo lo que le ha pasado.'],
                    ['Merma', 'Producto que se echó a perder, se rompió o se perdió.'],
                    ['Costo', 'Lo que te cuesta a ti el producto.'],
                    ['Margen', 'Qué parte del precio de venta es ganancia, en porcentaje: (precio − costo) ÷ precio.'],
                    ['Utilidad', 'Lo que te queda en los productos antes de pagar renta, luz y sueldos.'],
                    ['Granel', 'Producto que se vende por peso o medida.'],
                    ['Ticket', 'El papelito que recibe el cliente.'],
                    ['Abono', 'Dinero que un cliente da para pagar lo que debe.'],
                    ['Folio', 'El número de cada ticket (por ejemplo A-000123).'],
                    ['Entrada de mercancía', 'Meter a la tienda lo que llegó escaneándolo, sin capturar proveedor ni costos. Queda como compra.'],
                    ['Caja compartida', 'Caja en la que varias personas cobran al mismo tiempo en un solo turno; cada venta guarda quién la hizo.'],
                    ['Más vendidos', 'Los productos que más piezas vendieron en el último mes; salen como botones en la pantalla de Venta de la computadora.'],
                ]],
            ],
        ],
    ];

    // Texto plano de cada sección: sirve para el buscador de la guía.
    $texto = function (array $s): string {
        $partes = [$s['titulo'], $s['intro'], $s['para']];
        foreach ($s['bloques'] as $b) {
            foreach ($b as $tipo => $valor) {
                if (in_array($tipo, ['p', 'consejo', 'cuidado'], true)) { $partes[] = $valor; }
                elseif (in_array($tipo, ['pasos', 'lista'], true)) { $partes = array_merge($partes, $valor); }
                elseif ($tipo === 'tabla') { foreach ($valor as $fila) { $partes[] = implode(' ', $fila); } }
            }
        }
        // Sin acentos y en minúsculas: el buscador compara contra este texto igual de simplificado.
        return mb_strtolower(\Illuminate\Support\Str::ascii(strip_tags(str_replace('**', '', implode(' ', $partes)))));
    };

    // **negritas** y *cursivas* sencillas, con el texto escapado.
    $fmt = function (string $t): \Illuminate\Support\HtmlString {
        $t = e($t);
        $t = preg_replace('/\*\*(.+?)\*\*/u', '<strong class="font-semibold text-anil-900">$1</strong>', $t);
        $t = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/u', '<em>$1</em>', $t);

        return new \Illuminate\Support\HtmlString($t);
    };
@endphp

<x-app-layout>
    <x-slot name="titulo">Guía de uso</x-slot>

    <div x-data="{ q: '', get qn() { return this.q.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); }, vistas: 1, filtrar() { let n = 0; this.$refs.secciones.querySelectorAll('[data-seccion]').forEach((e) => { const ok = this.qn === '' || e.dataset.texto.includes(this.qn); e.style.display = ok ? '' : 'none'; if (ok) n++; }); this.vistas = n; } }" x-effect="filtrar()" class="grid items-start gap-8 lg:grid-cols-[15rem_minmax(0,1fr)]">

        {{-- Índice --}}
        <aside class="lg:sticky lg:top-8">
            <label for="buscar-guia" class="rotulo mb-1.5 block">Buscar en la guía</label>
            <div class="relative">
                <x-phosphor-magnifying-glass-bold class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-anil-400" />
                <input id="buscar-guia" x-model="q" type="search" placeholder="Por ejemplo: corte, devolución…" autocomplete="off"
                       class="block w-full rounded-lg border border-anil-200 bg-white py-2.5 pl-10 pr-3 text-base placeholder:text-anil-300 focus:border-anil-500 focus:ring-4 focus:ring-anil-500/15 focus:outline-none">
            </div>

            <nav class="mt-5 hidden lg:block" aria-label="Índice de la guía">
                <p class="rotulo mb-2">Índice</p>
                <ol class="space-y-0.5 text-sm">
                    @foreach ($secciones as $s)
                        <li><a href="#{{ $s['id'] }}" class="flex min-h-9 items-center gap-2 rounded-md px-2 py-1.5 text-anil-800 hover:bg-white hover:text-anil-900">
                            {{ svg('phosphor-'.$s['icono'].'-bold', 'size-4 shrink-0 text-anil-500') }} <span class="truncate">{{ $s['titulo'] }}</span></a></li>
                    @endforeach
                </ol>
            </nav>
        </aside>

        <div>
            <p class="mb-6 max-w-2xl text-lg text-anil-800">
                Aquí te explicamos, paso a paso, cómo usar el sistema de tu tienda. No necesitas saber de computación.
                Lee solo la parte que te toca, o escribe en el buscador lo que quieres hacer.
            </p>

            <div x-ref="secciones" class="space-y-6">
                @foreach ($secciones as $s)
                    <section id="{{ $s['id'] }}" data-seccion data-texto="{{ $texto($s) }}"                             class="scroll-mt-6 rounded-2xl border border-anil-100 bg-white p-5 sm:p-7">
                        <header class="mb-4 flex items-start gap-4">
                            <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-fuerte text-rosa-400">{{ svg('phosphor-'.$s['icono'].'-fill', 'size-6') }}</span>
                            <div class="min-w-0">
                                <h2 class="text-xl font-extrabold leading-tight text-anil-900 sm:text-2xl">{{ $s['titulo'] }}</h2>
                                <p class="mt-1"><x-badge tono="rosa">Para: {{ $s['para'] }}</x-badge></p>
                            </div>
                        </header>

                        <p class="mb-5 text-[1.0625rem] leading-relaxed text-anil-800">{{ $fmt($s['intro']) }}</p>

                        <div class="space-y-5">
                            @foreach ($s['bloques'] as $b)
                                @if (isset($b['p']))
                                    <p class="leading-relaxed text-anil-900">{{ $fmt($b['p']) }}</p>

                                @elseif (isset($b['pasos']))
                                    <ol class="space-y-3">
                                        @foreach ($b['pasos'] as $paso)
                                            <li class="flex items-start gap-3">
                                                <span class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-full bg-rosa-500 active:bg-rosa-700 font-display text-sm font-extrabold text-white">{{ $loop->iteration }}</span>
                                                <span class="leading-relaxed text-anil-900">{{ $fmt($paso) }}</span>
                                            </li>
                                        @endforeach
                                    </ol>

                                @elseif (isset($b['lista']))
                                    <ul class="space-y-2">
                                        @foreach ($b['lista'] as $item)
                                            <li class="flex items-start gap-2.5 leading-relaxed text-anil-900"><x-phosphor-caret-right-bold class="mt-1.5 size-3.5 shrink-0 text-rosa-500" /> <span>{{ $fmt($item) }}</span></li>
                                        @endforeach
                                    </ul>

                                @elseif (isset($b['consejo']))
                                    <div class="flex items-start gap-3 rounded-xl bg-emerald-50 px-4 py-3 text-emerald-950 ring-1 ring-emerald-200">
                                        <x-phosphor-lightbulb-bold class="mt-0.5 size-5 shrink-0 text-emerald-700" />
                                        <p class="leading-relaxed"><strong class="font-extrabold">Consejo. </strong>{{ $fmt($b['consejo']) }}</p>
                                    </div>

                                @elseif (isset($b['cuidado']))
                                    <div class="flex items-start gap-3 rounded-xl bg-etiqueta/30 px-4 py-3 text-amber-950 ring-1 ring-etiqueta/70">
                                        <x-phosphor-warning-bold class="mt-0.5 size-5 shrink-0 text-amber-800" />
                                        <p class="leading-relaxed"><strong class="font-extrabold">Ojo. </strong>{{ $fmt($b['cuidado']) }}</p>
                                    </div>

                                @elseif (isset($b['tabla']))
                                    <dl class="divide-y divide-anil-50 overflow-hidden rounded-xl border border-anil-100">
                                        @foreach ($b['tabla'] as [$izq, $der])
                                            <div class="grid gap-x-4 gap-y-1 px-4 py-3 sm:grid-cols-[13rem_minmax(0,1fr)]">
                                                <dt class="font-semibold text-anil-900">{{ $fmt($izq) }}</dt>
                                                <dd class="leading-relaxed text-anil-800">{{ $fmt($der) }}</dd>
                                            </div>
                                        @endforeach
                                    </dl>

                                @elseif (isset($b['enlaces']))
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($b['enlaces'] as [$etiqueta, $ruta, $permiso])
                                            @if ($permiso === null || auth()->user()->can($permiso))
                                                <a href="{{ route($ruta) }}" wire:navigate class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-anil-200 bg-white px-3.5 text-sm font-semibold text-anil-800 hover:bg-anil-50">
                                                    {{ $etiqueta }} <x-phosphor-arrow-right-bold class="size-3.5" />
                                                </a>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>

            <div x-show="qn !== '' && vistas === 0" x-cloak class="mt-4">
                <x-empty icono="magnifying-glass" titulo="No encontramos nada con esa palabra" texto="Prueba con otra palabra más sencilla, como «cobrar», «cerrar», «cliente» o «precio»." />
            </div>

            <p class="mt-8 text-sm text-anil-600">¿Sigues con dudas? Pregúntale al dueño o al encargado de la tienda.</p>
        </div>
    </div>
</x-app-layout>
