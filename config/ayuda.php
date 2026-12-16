<?php

/**
 * Ayuda de cada pantalla de Appmos (19-nov-2026, a petición de Alex): el icono del libro con «?» junto al título abre un modal con estas instrucciones.
 * Clave = nombre de la ruta; 'titulo' y 'html' (HTML propio, no viene de usuarios). Una pantalla nueva: añadir aquí su entrada (hay un test que lo exige para las del menú).
 * Mantenerlo corto: qué es, cómo se usa y qué hay que vigilar. El detalle vive en el PLAN.md / LEEME.md de cada proceso (carpeta Claude).
 */


return [
    'entidades' => ['titulo' => 'Entidades', 'html' => <<<'HTML'
<p>La lista de clientes y entidades del despacho. Cada uno ve solo las suyas (los permisos de «ver todas» las abren).</p>
<h4>Cómo se usa</h4>
<ul>
<li>Escribe en «Búsqueda» y filtra por <b>Clientes</b>, <b>Estado</b>, <b>Facturar</b> y <b>Responsable</b>; normalmente trabajas con las <b>activas</b>.</li>
<li>Abre una entidad para ver sus <b>contactos</b>, su <b>historial</b>, qué <b>impuestos</b> presenta (esa zona alimenta el seguimiento de Impuestos) y su plan de facturación.</li>
<li>Cada uno puede <b>modificar los datos de sus entidades</b>. Crear o borrar entidades y cambiar responsables o reparto es cosa de Admin y Suma.</li>
<li>🗂 <b>Fichas</b>: datos del cliente por temas. 📝 <b>Registro de cambios</b>: quién ha cambiado qué, con «Deshacer».</li>
<li><b>Reparto de la facturación</b>: en la ficha, botón «Reparto» (modal): añades o cambias las personas y su % de ese cliente; debajo del botón salen etiquetas con las iniciales y el %. Las personas a elegir son todo el equipo de Suma; en «Iniciales y retención» del modal se ajustan las iniciales de las etiquetas y la retención de IRPF de cada una. Lo que no suma 100 va «sin asignar» (con Alex). RUR, Dolors y Milimétrica no llevan reparto.</li>
<li>El botón <b>📂</b> de cada fila (y el de la cabecera de la ficha) sube los <b>ficheros base de SAGE</b> de esa entidad.</li>
<li><b>Responsable</b> se ve con iniciales; el nombre completo sale al pasar el ratón.</li>
<li>En la ficha, <b>cuenta contable y código</b> de cliente salen si es Cliente y los de proveedor si es Proveedor (los cuatro si es ambas cosas).</li>
</ul>
<h4>Ojo</h4>
<ul><li>Lo que pongas aquí (impuestos de cada cliente, cifras de cuenta de SAGE, estado) lo usan otras pantallas: Impuestos, Bancos, Facturas OCR…</li></ul>
HTML],

    'entidad.fichas' => ['titulo' => 'Fichas de la entidad', 'html' => <<<'HTML'
<p>Datos del cliente organizados por <b>temas</b> (inmuebles, contratos de alquiler, comunidad…). Cada ficha sigue una <b>plantilla</b> con subapartados. Ningún campo es obligatorio y los vacíos no se ven. Puede haber tantas fichas como haga falta.</p>
<h4>Consultar</h4>
<ul>
<li>Las fichas salen agrupadas por tipo. Clic en el título (▸) para abrirla.</li>
<li><b>Buscar en las fichas</b> mira todo el contenido (nombres, NIF, IBAN, notas…) y abre las que coinciden.</li>
<li><b>Enlazada con</b>: salta a las fichas relacionadas (un contrato y sus inmuebles). El enlace se ve desde las dos.</li>
<li>Los adjuntos (📎) se descargan con un clic.</li>
</ul>
<h4>Crear y modificar</h4>
<ul>
<li><b>+ Nueva ficha</b>: elige el tipo (después no se puede cambiar), ponle título, rellena lo que tengas y <b>Guardar ficha</b>.</li>
<li><b>✎ Editar</b> en una ficha para cambiarla. En los subapartados repetibles (contactos, pagos…): «+ Añadir otro» y «Quitar este».</li>
<li>Para algo que solo tiene esa ficha: <b>Campos sueltos</b>. Además hay notas, adjuntos (máx. 20 MB) y enlaces.</li>
<li>Los adjuntos nuevos se guardan al pulsar «Guardar ficha»; la ✕ de uno ya guardado lo quita al momento (pide confirmación).</li>
<li><b>Borrar ficha</b> está abajo, al editarla.</li>
<li><b>Plantillas</b>: para crear tipos nuevos o cambiar sus campos.</li>
</ul>
<h4>Ojo</h4>
<ul>
<li>Las ve y las modifica cualquiera que tenga acceso a la entidad.</li>
<li>Todo queda en el <b>registro de cambios</b>: quién y cuándo, con «Deshacer» y recuperación de lo borrado.</li>
</ul>
HTML],

    'entidad.cambios' => ['titulo' => 'Registro de cambios', 'html' => <<<'HTML'
<p>Quién ha cambiado qué y cuándo en la entidad: datos, contactos, PU, impuestos, reparto, historial, fichas y sus adjuntos. En <b>rojo</b> lo que había y en <b>verde</b> lo que quedó.</p>
<h4>Cómo se usa</h4>
<ul>
<li>Filtra por <b>usuario</b> o por <b>tipo</b> de dato. «N dato(s)» despliega el detalle; «Ver más», abajo, trae los anteriores.</li>
<li><b>↶ Deshacer</b> devuelve ese cambio: restaura el valor anterior, recupera lo borrado (una ficha o PU vuelve con sus adjuntos) o quita lo que se creó.</li>
<li>Si el mismo dato se volvió a modificar después, pregunta «¿Estás seguro?» y dice qué se perdería.</li>
<li>Deshacer también queda anotado, así que a su vez se puede deshacer.</li>
</ul>
<h4>Ojo</h4>
<ul>
<li>El alta o el borrado de una entidad entera no se deshace desde aquí. Responsables y reparto solo los deshace Admin o Suma.</li>
<li>«Automático» son cargas o procesos sin usuario.</li>
<li>El registro empieza el 4/12/2026; lo anterior no está.</li>
</ul>
HTML],

    'entidad.ficha-plantillas' => ['titulo' => 'Plantillas de ficha', 'html' => <<<'HTML'
<p>Los <b>tipos de ficha</b>, comunes a todas las entidades. Cada plantilla tiene subapartados y cada subapartado sus campos.</p>
<h4>Cómo se usa</h4>
<ul>
<li><b>+ Nueva plantilla</b> o <b>✎ Editar</b>. Con «+ Subapartado» y «+ Campo» se añaden; ▲▼ ordena los campos.</li>
<li><b>Repetible</b>: el subapartado se puede rellenar varias veces (varios contactos, varios pagos).</li>
<li>Tipos de campo: texto, texto largo, número, importe, porcentaje, fecha, IBAN, correo, teléfono, lista de opciones (separadas por comas) y Sí/No.</li>
<li>Termina siempre con <b>Guardar plantilla</b>.</li>
</ul>
<h4>Ojo</h4>
<ul>
<li>Un cambio aquí afecta a las fichas de <b>todos</b> los clientes.</li>
<li>Renombrar un campo conserva lo escrito. Quitarlo lo oculta; se recupera deshaciendo el cambio.</li>
<li>Una plantilla con fichas no se puede borrar.</li>
</ul>
HTML],

    'entidad.cambios-todos' => ['titulo' => 'Registro de cambios de todas las entidades', 'html' => <<<'HTML'
<p>Los cambios de <b>todas</b> las entidades y de las plantillas de ficha, con quién los hizo. Solo para quien ve todas las entidades.</p>
<ul>
<li>Filtra por usuario o tipo de dato; el nombre de la entidad lleva a su registro.</li>
<li><b>↶ Deshacer</b> funciona como en el de cada entidad: avisa si el dato se volvió a modificar y queda anotado.</li>
<li>El registro empieza el 4/12/2026.</li>
</ul>
HTML],

    'entidad.pu' => ['titulo' => 'PU de la entidad', 'html' => <<<'HTML'
<p>Accesos de la entidad (webs, usuarios, contraseñas y notas). Cada uno ve solo los de sus entidades.</p>
<h4>Cómo se usa</h4>
<ul>
<li><b>Nueva Pu</b> o el lápiz de una fila abren la ficha; <b>Save</b> guarda.</li>
<li><b>Imágenes y ficheros</b>: en la ficha, «📎 Añadir», arrástralos al recuadro o <b>haz clic en el recuadro y pega una captura con Ctrl+V</b> (solo pega ahí; en los demás campos Ctrl+V pega texto normal). Quedan pendientes (en ámbar) hasta pulsar <b>Save</b>; máx. 20 MB cada uno.</li>
<li>En la lista salen las miniaturas de las imágenes y el 📎 de los ficheros; clic para abrirlos. La ✕ de la ficha borra un adjunto (pide confirmación).</li>
</ul>
<h4>Ojo</h4>
<ul><li>Borrar una PU quita también sus adjuntos; todo se recupera desde el <b>registro de cambios</b> de la entidad (📝).</li></ul>
HTML],

    'todo' => ['titulo' => 'Tareas (TO-DO)', 'html' => <<<'HTML'
<p>Tu lista de tareas. También es el canal para pedirle cosas a <b>Claude</b>.</p>
<h4>Cómo se usa</h4>
<ul>
<li>Crea una tarea, ponle prioridad y fecha y <b>asígnala</b> a quien toque (puede ser a varias personas).</li>
<li>Si la asignas a <b>Claude</b>, la hace sola cada hora (o con «Ejecutar ya»). Si la crea otra persona que no sea Alex, Alex tiene que autorizarla.</li>
<li>Las respuestas y dudas de Claude salen en la tarea y en la <b>campana</b> de arriba.</li>
<li>«Pedir prioridad» avisa al responsable sin cambiarle el orden.</li>
<li><b>Borrar</b>: una tarea, con la 🗑 de su línea (o «Borrar tarea» dentro de ella); varias, marcando sus casillas de la izquierda (la de la cabecera marca todas) y «🗑 Borrar seleccionadas». Solo puedes borrar las que creaste tú (el Admin, todas).</li>
</ul>
<h4>Ojo</h4>
<ul><li>Cada uno solo ve sus tareas. Los errores automáticos se cierran solos si no se repiten en 24 horas.</li></ul>
HTML],

    'todo.mejoras' => ['titulo' => 'Pedir mejora', 'html' => <<<'HTML'
<p>Aquí cualquiera puede pedir una mejora o contar un fallo de Appmos.</p>
<ul>
<li>Escribe qué quieres y para qué pantalla; cuanto más concreto, mejor.</li>
<li>Alex ve todas las peticiones y las va atendiendo; las verás cambiar de estado.</li>
</ul>
HTML],

    'formacion' => ['titulo' => 'Formación', 'html' => <<<'HTML'
<p>Pantalla personal de Alex con los temas que quiere explicar a los compañeros.</p>
<ul>
<li>Añade un tema, adjunta lo que haga falta y ordénalos arrastrando.</li>
<li>Marca los temas ya explicados; puedes descargar los adjuntos de un tema en un zip.</li>
</ul>
HTML],

    'correo' => ['titulo' => 'Correo', 'html' => <<<'HTML'
<p>Tu Outlook dentro de Appmos, con Claude a mano. <b>Cada uno ve solo su buzón.</b></p>
<h4>Las columnas</h4>
<ul>
<li><b>Carpetas</b> (izquierda): con los no leídos y las subcarpetas (▸). Arrastra un correo a una carpeta para moverlo.</li>
<li><b>Capturas</b>: en una conversación <b>sin anonimizar</b>, pega una captura con <b>Ctrl+V</b> en el cuadro de mensaje y Claude la ve con el siguiente mensaje (como en VS Code). En las anonimizadas no se admiten.</li>
<li><b>Ordenar</b> (barra sobre la lista, como en Outlook): <b>Fecha, De, Para, Asunto</b>; pulsa otra vez para invertir (▲/▼). Vale en todas las carpetas (Entrada, Borradores, Enviados…) y ordena los correos ya cargados (con «Cargar más» entran más).</li>
<li><b>Lista</b>: buscador, «Cargar más» y el filtro <b>💬 Solo con conversación con Claude</b>: enseña esos correos estén donde estén y, a la izquierda, <b>solo las carpetas que tienen alguno</b> (púlsalas para acotar). La pantalla <b>recuerda</b> si lo dejaste puesto: la próxima vez entra igual (y más rápido).</li>
<li><b>El correo</b>: se ve en claro solo aquí. «🖼 Mostrar imágenes» es voluntario (las remotas pueden avisar al remitente). Pulsa una imagen (🖼) o un PDF (📄) adjunto para verlo aquí mismo. Botón <b>🗑 Eliminar</b> (va a Elementos eliminados; queda leído). También hay una <b>🗑</b> en cada línea de la lista, para eliminar sin abrir el correo.</li>
<li><b>Responder</b>: «↩ Responder» o «↩ Responder a todos» bajo el asunto. Revisa Para y CC, escribe (la firma y el correo original se añaden solos), adjunta ficheros si quieres y pulsa <b>Enviar…</b> y <b>Sí, enviar</b>. «Guardar en Borradores» lo deja en Outlook sin enviar. Lo que redacta Claude sigue sin enviarse nunca solo.</li>
<li><b>Conversaciones cerradas</b>: marca «Cerrada» (en la línea de la lista o a la derecha) y se oculta de «Pendientes». <b>Borradores</b> se ve siempre (entero) y en el aviso del borrador de Claude hay «Verlo aquí». En «💬 Solo con conversación» eliges <b>Pendientes, Cerradas o Todas</b>. Se desmarca igual, y si vuelves a pedirle algo a Claude vuelve a pendiente.</li>
<li><b>💡 Propuestas</b>: en la bandeja de entrada, si está claro, sale el botón que le toca a cada correo (por asunto o remitente, según lo que ya hay en las carpetas de tus botones). Pulsa para aplicarlo; «✕ no es esa» para que no lo repita. Nunca mueve ni envía solo.</li>
<li><b>✉ Nuevo correo</b> y <b>➜ Reenviar</b>. El texto admite negrita, listas, enlaces e <b>imágenes pegadas</b>. Al escribir en Para o CC salen <b>sugerencias</b>; la <b>✕</b> quita una para siempre.</li>
<li>Al abrir un correo queda <b>leído</b>; «● No leído» lo devuelve. <b>Varios a la vez</b>: casillas, Ctrl+clic o Mayús+clic; luego Eliminar, Mover, Leídos, un botón propio o arrastrar. La tecla <b>Supr</b> elimina.</li>
<li><b>Borradores</b>: «✏ Editar y enviar» deja cambiar texto, destinatarios, asunto y adjuntos; «Guardar cambios» o «Enviar…».</li>
<li>«<b>📁 Mover a…</b>» (en la fila de arriba, junto a tus botones) enseña arriba las <b>últimas 20 carpetas</b> a las que has movido (sirve también con varios marcados).</li>
<li><b>Buscar</b> mira en <b>todo el buzón</b> (cada resultado dice su carpeta); desmarca «En todo el buzón» para buscar solo en la carpeta abierta.</li>
<li><b>Adjuntos</b>: la <b>⬇</b> de cada uno lo descarga (los correos adjuntos, como .eml); con varios, «⬇ Descargar todos»: te pide la carpeta <b>una sola vez</b> (Chrome/Edge la recuerdan; si cambia la sesión, solo pide permiso) y guarda ahí todos los adjuntos, sin repetir nombres.</li>
<li>Al entrar se abre el <b>primer correo</b>; al cambiar de carpeta, filtro o búsqueda sigue abierto el que tenías si la vista nueva lo enseña y, si no, el primero; las <b>flechas ↑ ↓</b> pasan al anterior o siguiente (si no responden, pincha antes en la lista). Al mover o eliminar el abierto se pasa al siguiente.</li>
<li><b>Botones propios</b> (fila de arriba, como los pasos rápidos de Outlook): actúan sobre el correo abierto (marcar leído, mover, reenviar) o abren un correo nuevo. Los que mandan correo siempre piden confirmación. Con <b>⚙ Botones</b> los creas, cambias, ordenas o borras.</li>
<li><b>Qué hacer con este correo</b> (derecha): escribe o <b>dicta 🎤</b> lo que quieres y elige cómo.</li>
<li><b>📂 Archivar enviados</b> (en Elementos enviados): propone llevar cada uno a la carpeta donde está el resto de la conversación; no toca los que tienen algo en la entrada. Revisas y confirmas.</li>
</ul>
<h4>Pedirle cosas a Claude</h4>
<ul>
<li><b>🔒 Anonimizar y enviar a Claude</b>: el correo, sus adjuntos y tu texto pasan a etiquetas (Persona1, Empresa1…) y se envía solo; no ves la revisión. Un nombre que solo esté en tu texto puede quedar a la vista: añádelo en «Ocultar además estos nombres».</li>
<li><b>Solo anonimizar para revisarlo</b>: te deja revisar y dar por bueno antes de enviar.</li>
<li><b>Enviar SIN anonimizar</b>: sale todo en claro hacia Anthropic. Es decisión tuya y pide confirmación.</li>
<li>Claude suele tardar menos de un minuto. La conversación se queda con el correo aunque lo muevas.</li>
</ul>
<h4>Borradores en Outlook</h4>
<ul>
<li>Si pides redactar un correo, <b>se crea solo en tu carpeta Borradores</b> (con tu firma, logo y pie legal); nunca se envía. Si no lo ves, pulsa F9 en Outlook.</li>
<li>Puedes <b>adjuntar</b> (opcional) adjuntos del correo original o ficheros de tu equipo, antes o después de crearlo. Si lo que pides lo requiere, <b>Claude también los adjunta solo</b> al borrador (te lo dice debajo); revísalo en Outlook antes de enviar.</li>
</ul>
<h4>Ojo</h4>
<ul><li>Es seudonimización de mejor esfuerzo: revisa lo que mandas. Si ves «sin permiso» en rojo, tu buzón aún no está habilitado: manda el texto a Alex.</li></ul>
HTML],

    'confidencialidad' => ['titulo' => 'Confidencialidad', 'html' => <<<'HTML'
<p>Para trabajar con Claude un documento <b>sin que salgan datos personales</b>: se anonimiza antes y a Claude solo le llega la versión con etiquetas.</p>
<h4>Cómo se usa</h4>
<ul>
<li><b>Sube</b> el documento (PDF, imagen, Excel, Word, texto, correo .eml…) o <b>trae un correo</b> por asunto. Se anonimiza solo.</li>
<li>Mira el <b>original</b> y el <b>anonimizado</b> lado a lado y oculta lo que falte (sugerencias, recuadros manuales, «Revisión de Claude» sobre lo ya anonimizado).</li>
<li><b>Dar por bueno</b> borra el original. Después escribe qué quieres en el chat; la respuesta sale con los datos reales.</li>
</ul>
<h4>Ojo</h4>
<ul>
<li>Es seudonimización, no anonimato legal: <b>revisa siempre</b>. Si el almacén cifrado está cerrado la pantalla avisa y no guarda nada.</li>
<li>Para el correo del día a día usa la pantalla <b>Correo</b>.</li>
</ul>
HTML],

    'impuestos' => ['titulo' => 'Impuestos: seguimiento', 'html' => <<<'HTML'
<p>El checklist de presentación de impuestos por <b>cliente, impuesto y periodo</b>.</p>
<h4>Cómo se usa</h4>
<ul>
<li>🏖 <b>Días de cortesía</b> (junto a «Anuales»): marca tus clientes, elige rangos o días sueltos (las mismas fechas para todos) y «Ejecutar». El PC elegido entra en la AEAT con el certificado de cada cliente (tiene que estar encendido, desbloqueado y sin usarse), firma y guarda el recibo en OneDrive/_Clientes/&lt;año&gt;/Dias Cortesia &lt;año&gt;. En el primero pulsas tú «Firmar y Enviar». Solo <b>añade</b> días, no quita los ya pedidos.</li>
<li>Cada casilla cambia de color: <b>rojo</b> pendiente → <b>naranja</b> en revisión → <b>azul</b> revisado → <b>verde</b> presentado (con su PDF).</li>
<li>Cada uno ve lo suyo; Admin y Suma tienen «ver todos».</li>
<li><b>Pagos del 202</b>: 1P en abril, 2P en octubre y 3P en diciembre; el mes anterior (marzo, septiembre, noviembre) sale una <b>réplica difuminada</b> para que no se escape. Es la misma casilla: se marca en cualquiera de las dos y cambian las dos.</li>
<li><b>Varios periodos a la vez</b>: clic en un trimestre o mes = solo ese; <b>Ctrl+clic</b> en otros botones los añade (o los quita) para verlos juntos y comparar lo hecho (p. ej. T1 + T3, o 03 + 06); <b>Mayús+clic</b> elige el rango desde el último pulsado (clic en feb y Mayús+clic en may = feb a may; T1 y Mayús+clic en T3 = T1 a T3). «Año» vuelve al año completo. <b>Anuales</b>: clic = solo los impuestos anuales; Ctrl+clic los suma a los meses o trimestres elegidos. Los anuales solo salen con «Año» o con «Anuales» pulsado; los meses y trimestres no los muestran.</li>
<li>El icono del documento de cada periodo es la <b>petición de documentación</b> al cliente.</li>
<li>Qué impuestos presenta cada cliente se define en <b>Entidades</b> (zona Impuestos): si falta una casilla, mira allí.</li>
<li>Los PDF de presentación los sube solo un PC desde OneDrive.</li>
<li><b>🧾 Agrupar IVA y retenciones del Grupo</b> (con un solo mes elegido): deja en <b>Grupo/Impuestos/MM Mes</b> una versión reducida de los libros de IVA y las retenciones de cada empresa (sin control, avisos, facturas sin IVA ni notas de Appmos; lo que añadiste tú se queda). Lo que ya esté allí no se toca: si no coincide, avisa en la ⓘ.</li>
</ul>
<p>Las subpestañas (IVA M303 / Libros IVA, IRPF M111, IS M200, Pago a cuenta M202, M349, M216, Intrastat) son los procesos de cada modelo.</p>
HTML],

    'impuestos.libro-iva' => ['titulo' => 'Libros IVA (303)', 'html' => <<<'HTML'
<p>Monta el <b>libro de IVA del 303</b> de un cliente a partir de sus Excel de la carpeta IVA de OneDrive.</p>
<ul>
<li>Elige la carpeta del cliente en el explorador (se recuerda).</li>
<li>Se genera el Excel «IVA T3 …» con expedidas y recibidas por bloques, subtotales por tipo, el resultado, una pestaña <b>CONTROL</b> (roja si no cuadra) y <b>AVISOS</b>.</li>
<li>Queda registrado en la casilla 303 del seguimiento y se sincroniza solo al editarlo en OneDrive.</li>
<li><b>Resultado del periodo anterior:</b> sale del 303 presentado (subido en Impuestos); si no está, del mayor de SAGE. Nunca de otros Excel.</li>
<li><b>Acumulados:</b> si lo último presentado es un trimestre y pides un mes posterior (sin 303 mensuales ese año), el libro lleva todo lo posterior a ese 303 («IVA 10 11 …»).</li>
<li>Si pides un trimestre que aún no ha terminado (4T en diciembre), pregunta <b>¿Es acumulado?</b>: con «Sí» el fichero se nombra con los meses («IVA 10 11 …»).</li>
</ul>
<h4>Ojo</h4>
<ul><li>La carpeta tiene que estar en OneDrive. Mira siempre CONTROL y AVISOS antes de dar nada por bueno.</li></ul>
HTML],

    'impuestos.m111' => ['titulo' => 'IRPF Modelo 111', 'html' => <<<'HTML'
<p>Genera el fichero del <b>modelo 111</b> para la AEAT a partir del txt/PDF/mayor de nóminas y los profesionales de SAGE.</p>
<ul>
<li>Arriba está el recuadro «📂 Ficheros base de SAGE de esta empresa» (mayor, plan, proveedores…): se suben ahí y los usan todos los procesos.</li>
<li>Elige cliente y periodo, sube lo que pida la pantalla y lanza el proceso; lo ejecuta un PC trabajador.</li>
<li>Revisa el resultado antes de presentar.</li>
</ul>
HTML],

    'impuestos.m349' => ['titulo' => 'Modelo 349', 'html' => <<<'HTML'
<p>Declaración recapitulativa de <b>operaciones intracomunitarias</b>. De momento solo está operativo para <b>NAE Comunicacions</b>; otro cliente sale «en construcción».</p>
<ul>
<li>Elige cliente y mes, la carpeta de trabajo de OneDrive y el Excel anual (ventas → S, compras → I): se genera el fichero <b>.349</b> para la AEAT, que puedes descargar o guardar en OneDrive.</li>
<li><b>Marcar como revisado</b> (Alex o Marta) y, en el último paso, <b>Enviar justificante a Marta…</b>.</li>
<li>El <b>justificante</b> entra solo en Appmos al descargarlo en la ventana de la AEAT; se abre pulsándolo en el paso 6.</li>
<li>El borrador en la AEAT se abre con Edge <b>con ventana</b> en el PC de «Ejecutar en»; quien lo lanza elige el certificado.</li>
</ul>
<h4>Ojo</h4>
<ul><li>Faltan las rectificaciones de periodos anteriores. Contrasta el resultado con lo presentado otros meses.</li></ul>
HTML],

    'impuestos.m216' => ['titulo' => 'Modelo 216', 'html' => <<<'HTML'
<p>Retenciones a <b>no residentes</b>.</p>
<ul>
<li>Elige cliente y periodo; la pantalla prepara lo necesario (incluida la declaración negativa cuando no hay retenciones).</li>
<li>Revisa el resultado antes de presentar.</li>
</ul>
HTML],

    'impuestos.intrastat' => ['titulo' => 'Intrastat', 'html' => <<<'HTML'
<p>Prepara la declaración <b>Intrastat</b> (Fashion IQ) del Excel «Outbound Fashion IQ PPI &amp; PS - MM.2026».</p>
<ul>
<li>Elige cliente y periodo, sube el Excel y pulsa «▶ Procesar»: se hace en el servidor y sustituye lo que hubiera de ese mes.</li>
<li>Sale el <b>CSV para la Sede</b> (⬇ descargar), el número de partidas y los avisos. Desde Fashion IQ se puede lanzar igual y se marca el check del mes.</li>
</ul>
<h4>Ojo</h4>
<ul><li>Lee los avisos antes de presentarlo: unidades y códigos mal puestos dieron un requerimiento de Aduana.</li></ul>
HTML],

    'impuestos.pago-cuenta' => ['titulo' => 'Pago a cuenta (M202)', 'html' => <<<'HTML'
<p>Pagos fraccionados del Impuesto sobre Sociedades (<b>modelo 202</b>).</p>
<ul>
<li>Arriba, los ficheros base de SAGE de la empresa; después elige la empresa y el periodo.</li>
<li>La pantalla calcula el pago y genera el fichero .202; revisa la modalidad (40.2 o 40.3) antes de presentarlo.</li>
</ul>
HTML],

    'contabilidad.is' => ['titulo' => 'Impuesto sobre Sociedades (M200)', 'html' => <<<'HTML'
<p>Prepara el fichero del <b>modelo 200</b> a partir de los datos contables.</p>
<ul>
<li>El <b>sumas y saldos</b> (con mes 12 del ejercicio) y el <b>mayor</b> se suben solo en el recuadro «📂 Ficheros base de SAGE» de arriba: el apartado 1 los coge de ahí al momento. Datos fiscales y modelos 200 se suben en el apartado 1.</li>
<li>Los datos buenos están en el servidor (no en tu PC). Revisa los avisos antes de presentar.</li>
</ul>
HTML],

    'contabilidad.procesos' => ['titulo' => 'Fashion IQ', 'html' => <<<'HTML'
<p>Los procesos mensuales de <b>Fashion IQ</b>, lanzados desde la web. Es también el <b>checklist de cierre</b>: una fila por proceso y un check por mes.</p>
<h4>Cómo se usa</h4>
<ul>
<li>Elige el <b>año</b> y el <b>mes</b> (arriba); ese mes lo usan todos los procesos. Lanza cada proceso con su botón: lo ejecuta un PC trabajador (puedes elegirlo en «Ejecutar en») y siempre es «real».</li>
<li>A la derecha, el panel <b>Salida</b> enseña lo que va haciendo (con ⚠️ y «👉 Qué hacer» si algo falla); «Borrar salida» lo limpia. Al terminar bien, el check del mes se marca solo.</li>
<li>Los checks manuales se cambian con clic: ✓ → «no toca» → vacío. Los procesos con envío tienen 3 estados: vacío, <b>P</b> (preparado, sin enviar) y ✓ (enviado). Arrastrando ⠿ cambias el orden.</li>
<li>Los ficheros que pide cada proceso (settlement de Adyen, sumas y saldos, Excel de Intrastat…) se suben en su fila; el recuadro de arriba es el de los ficheros base de SAGE.</li>
<li>Con ⓘ ves el detalle de cada proceso. Los paneles de <b>Rentas variables</b>, <b>Pagos de fin de mes</b>, <b>Cash in store</b> y <b>Comunicar impuestos</b> se abren debajo de su fila («abrir ↓»).</li>
<li>Algunos van solos y solo los vigilas aquí: Fiscal Report diario («📅 Ver días») y UBS semanal.</li>
<li><b>Recordatorio factura Suma a Plein</b>: eliges el mes de la <b>factura</b> (puede ser distinto del mes del cierre: en noviembre, la de octubre) y prepara el correo en inglés a «Pagos FIQ» (CC Marta) con la factura de Suma a Fashion IQ adjunta, recordando que está pendiente de pago. «Vista previa y comprobar» busca la factura y enseña el correo con la firma (sin crear nada); el texto y el asunto se pueden modificar antes; «Borrador en Outlook» lo deja para revisar; «Enviar a Pagos FIQ…» pide una segunda confirmación.</li>
</ul>
<h4>Ojo</h4>
<ul>
<li>Si un proceso tarda, espera: no lo lances dos veces. En Anaplan, «🔄 Reiniciar» cancela y deja el navegador limpio.</li>
<li>Los botones «Split SyS Canal» y «Subir Web» de Anaplan empiezan <b>comprobando las nóminas</b>: compara, tienda a tienda, lo contabilizado en el mayor de SAGE (sueldos, ticket, pagas extras, finiquito, bonus, SS empresa) con la Imputación de costes del mes. Solo avisa en la Salida (⚠️ si algo no cuadra) y el proceso sigue.</li>
<li>El proceso <b>Open Sold Items</b> termina comprobando que el importe del PDF de cada factura/abono (carpetas de facturas recibidas y emitidas) coincide con el mayor, y lo repite al subir Anaplan. Solo avisa (⚠️ falta el PDF, sin contabilizar o importe distinto o cuenta/canal que no encaja con lo que dice el PDF).</li>
<li>Los envíos a terceros (pagos de fin de mes, Plein, arrendatarios) piden confirmación en dos pasos y tienen «enviar a prueba»: úsalo primero.</li>
<li>Los avisos rojos (alarma de ventas, gastos sin canal, devoluciones de Adyen) no son errores del programa: son datos que hay que mirar.</li>
</ul>
HTML],

    'contabilidad.facturacion-pdf' => ['titulo' => 'Acciones PDF', 'html' => <<<'HTML'
<p><b>Convierte los PDF (o fotos) de facturas recibidas de proveedores en un PDF por factura, con el proveedor y el número en el nombre</b>, listo para archivar o pasar a Facturas OCR. No envía nada a los proveedores.</p>
<ol>
<li><b>Cliente</b> (a quien van las facturas): elígelo de Entidades. Es opcional pero recomendado: así nunca se confunde al cliente con el proveedor.</li>
<li><b>Ficheros:</b> arrastra uno o muchos (PDF, jpg o png; también escaneados, se leen con OCR) o elige una carpeta. Si el PDF trae varias facturas, las separa; si una página está torcida, la gira.</li>
<li><b>Revisa la tabla:</b> una fila por página, con su proveedor, número y giro. Corrige lo que esté mal y agrupa las páginas de una misma factura.</li>
<li><b>Genera:</b> sale un PDF por factura con el nombre «proveedor + número».</li>
<li><b>Destino:</b> escribirlos en la carpeta de origen (Chrome/Edge piden permiso), descargar el .zip, enviarlo por correo o pasar las facturas a Facturas OCR.</li>
</ol>
HTML],

    'contabilidad.suma' => ['titulo' => 'Suma', 'html' => <<<'HTML'
<p>Facturas de <b>Suma Apoyo Empresarial</b>: separa el PDF-listado del mes, las renombra y las <b>envía por correo</b> a cada cliente.</p>
<ul>
<li>Sube el PDF maestro; revisa las páginas y los destinatarios (se pueden editar y se guardan).</li>
<li>Los destinatarios salen de <b>Entidades</b> («Envío de facturas por correo» en cada ficha): cada factura se casa por CIF o nombre; en rojo las que no son ninguna entidad. Quién no recibe correo se ve filtrando «Enviar = no».</li>
<li>El envío real va en <b>dos pasos</b> y hay un botón de <b>prueba</b> para mandártelo solo a ti primero.</li>
<li>Al terminar se guardan copias en las carpetas de cada cliente.</li>
<li>Tras el envío real, el <b>aviso al equipo de Suma</b> («las facturas ya se pueden recoger en el repositorio habitual») sale solo, una vez al mes, cuando todos los PDF están en la nube; si a las 3 horas no han subido, te llega un correo.</li>
<li>Más abajo, el <b>control de facturación</b>: «Generar» saca el control y el <b>reparto Marta/Susana</b> de las facturas del mes (sin exportar nada de SAGE), los deja en <i>_Suma\Facturas\año</i> y envía <b>los dos</b> a Susana. Si falta alguna factura no se envía y sale en rojo.</li>
</ul>
<h4>Ojo</h4>
<ul><li>Es correo real a terceros: usa siempre el fichero oficial y confirma antes del envío.</li></ul>
HTML],

    'contabilidad.balerga' => ['titulo' => 'Balerga', 'html' => <<<'HTML'
<p>Todo lo mensual de <b>Balerga Digital</b>: facturas de renta, remesa para el banco e informes.</p>
<ul>
<li><b>Ficheros base de SAGE</b> arriba del todo (mayor y sumas y saldos de la empresa), como en las demás pantallas.</li>
<li><b>Tratamiento de facturas:</b> sube el PDF-listado del mes, «Separar PDFs», revisa los destinatarios y «Enviar correos» (envío real en dos pasos, con botón de prueba).</li>
<li><b>Remesa para el banco:</b> al terminar el envío real se genera sola (fichero SEPA XML de adeudos, un recibo por inquilino domiciliado con el importe de su factura). Puedes cambiar la fecha de cobro, regenerarla y guardarla donde quieras.</li>
<li><b>Informes de Balerga:</b> resumen mensual para Albena; sube P&amp;G y balance si hacen falta y pulsa «Generar informe» (avisa si falta algún fichero).</li>
</ul>
<h4>Ojo</h4>
<ul><li>Es correo real a terceros y una remesa al banco: revisa antes de enviarla.</li></ul>
HTML],

    'contabilidad.bancos' => ['titulo' => 'Bancos → SAGE', 'html' => <<<'HTML'
<p><b>Conciliación bancaria</b>: de los extractos al plugin de SAGE.</p>
<ul>
<li>Elige la empresa (los ficheros base de SAGE están en el recuadro de arriba) y sube el extracto o los extractos; comprueba la cuenta de banco de cada uno.</li>
<li><b>Paso 1:</b> «Generar bancos» crea un fichero por banco con las contrapartidas que propone el programa.</li>
<li><b>Paso 2:</b> revisa las contrapartidas de cada banco en «Revisar contrapartidas de»; puedes cambiarlas (la pantalla te avisa si algo no cuadra, pero decides tú).</li>
<li><b>Paso 3:</b> en «Generar el plugin para SAGE», «Generar bancos &lt;cuenta&gt;» descarga el plugin de ese banco, que importas en SAGE; con «Unir bancos en un solo plugin» sale uno solo con todos.</li>
<li>Si ya hay plugins de una pasada anterior, puedes <b>archivarlos</b> (se guardan, no se borran) y verlos luego en «Ver pasadas anteriores».</li>
</ul>
<h4>Ojo</h4>
<ul><li>Los datos buenos están en el servidor. Si SAGE da error al importar, avisa: hay casos conocidos con el formato del Excel.</li></ul>
HTML],

    'contabilidad.facturas-ocr' => ['titulo' => 'Facturas OCR', 'html' => <<<'HTML'
<p>Facturas recibidas en PDF → <b>plugin de SAGE</b>, revisadas aquí.</p>
<ul>
<li>Las facturas se <b>suben siempre al servidor</b> (solo las que no conoce); las escaneadas pasan por OCR.</li>
<li><b>Otra moneda:</b> junto al total eliges la moneda; propone el importe en euros al cambio del BCE de la fecha de la factura y lo aplicas con «Convertir a €» (o escribes tú el importe del banco).</li>
<li>Revisa cada factura (proveedor, NIF, importes, periodo), corrige lo que haga falta y <b>valídala</b>.</li>
<li>Lo contabilizado se lleva a la carpeta de OneDrive con comprobación.</li>
<li>En las empresas con ADC/ISP aparte (Durcal): elige el <b>Tipo</b> (Nacional, ADC o ISP). Se propone solo; en ADC e ISP la clave de operación es <b>I</b> (cámbiala a P si toca). En «% IVA» sale el código <b>921</b> (ADC) o <b>821</b> (ISP), que puedes cambiar a 910 / 810; la cuota se calcula al 21 % / 10 % y el total es la base. Al guardar el Excel para SAGE salen <b>hasta tres plugins</b>: nacionales, _ADC y _ISP.</li>
</ul>
<h4>Ojo</h4>
<ul><li>El estado bueno es el del servidor: no trabajes Facturas OCR en tu PC.</li></ul>
HTML],

    'contabilidad.cambio' => ['titulo' => 'Cambio', 'html' => <<<'HTML'
<p>Convierte un importe de una moneda a otra con el tipo de cambio de la fecha que elijas. No hay botón: se recalcula solo.</p>
<ul>
<li>Elige <b>fecha</b>, <b>moneda origen</b>, <b>importe</b> y <b>moneda destino</b>. «⇅ Invertir» intercambia las monedas.</li>
<li>Los tipos son los de referencia del <b>Banco Central Europeo</b> (los que publica el Banco de España), desde 1999.</li>
<li>Si ese día no hubo publicación (fin de semana, festivo o el día de hoy antes de las 16 h aproximadamente) se usa el último anterior, y sale un aviso con su fecha.</li>
<li>El BCE solo cotiza unas 30 monedas. Para las demás (peso argentino, colombiano, dírham…) se usa Frankfurter, una media de varios bancos centrales: sirve de orientación, <b>no es un tipo oficial</b>.</li>
<li>Es el tipo de referencia: el banco puede haber aplicado otro, con su margen.</li>
</ul>
HTML],

    'contabilidad.activos' => ['titulo' => 'Activos y amortizaciones', 'html' => <<<'HTML'
<p>Control de los <b>activos</b> de cada cliente y su <b>amortización</b> mensual.</p>
<ul>
<li>Elige el cliente; arriba tienes los ficheros base de SAGE. El selector <b>Mes</b> manda en las cuotas, los acumulados y el asiento.</li>
<li><b>Activos</b>: «Nuevo activo» para una factura (proveedor, número, importe sin IVA, fecha de adquisición, fecha en que empieza a amortizar, cuenta y años). 📊 enseña su cuadro; ✏️ edita o da de baja. La descripción aparece al pasar el ratón por la factura. El empleado se elige en un desplegable (o se escribe uno nuevo).</li>
<li><b>En horizontal</b>: a la derecha van las cuotas por años; pulsando ▸ en un año salen sus trimestres, y en un trimestre sus meses (a la izquierda de su total) (o usa «Desplegar: Años / Trimestres / Meses»). Se abre con los meses del trimestre actual. <b>⇤ Contraer</b> (en el título de la columna del activo; la tabla se coloca en los periodos actuales) deja solo activo, cuenta, contrapartida, fecha de activación y control (✓ si el cuadro suma lo que hay que amortizar; en rojo la diferencia).</li>
<li><b>Importar Excel de amortización</b>: trae el histórico (modelo Durcal, hoja «Amortizacion») con sus cuotas tal cual. Volver a subirlo sustituye lo importado antes.</li>
<li><b>Activar nómina</b> (sustituye a la antigua pestaña Durcal): además de las activaciones, propone el <b>asiento contable de la nómina</b> (640000 y 642000 al debe; 465000, 465010, 475100 y 476000 al haber) con el criterio de los asientos del mayor, y dice si cuadra. Eliges el mes y subes el Excel de nóminas; sale lo que se activa de cada empleado (devengado + SS de empresa, por su % en cada cuenta). Al dar de alta, queda fechado el día 28 y empieza a amortizar el mes siguiente. El fichero no se guarda.</li>
<li><b>Desde el mayor</b>: cargos en cuentas 20x y 21x que aún no tienen activo; «Activar» rellena la ficha.</li>
<li><b>Asientos del mes</b>, tal como se meten en SAGE: 1) <b>activación</b> de lo adquirido en el mes (Debe: inmovilizado; Haber: 730… en nóminas, según «Cuentas y personal», o la contrapartida puesta en el activo; las facturas sin contrapartida no llevan asiento); 2) <b>amortización</b> (Debe: gasto 68x; Haber: 28x de cada inmovilizado). El botón <b>Excel</b> saca el cuadro del año y el resumen del mes.</li>
<li><b>Cuentas y personal</b>: años de cada cuenta, sus cuentas 68x y 28x, y quién se activa y en qué porcentaje (se puede importar «personal.xlsx»).</li>
</ul>
<h4>Cálculo</h4>
<ul><li>Lineal por meses. Si empieza un día que no es el 1, el primer mes se prorratea; el último mes recoge lo que falte.</li>
<li><b>Amortización inicial</b>: lo ya amortizado antes y que no sale en el cuadro. La cuota no cambia; «Comienza a amortizar» es desde cuándo sigue.</li>
<li><b>Factura que llega tarde</b>: pon el comienzo real y en <b>Se contabiliza desde</b> el mes en que la registras; ese mes junta los atrasados y el final no cambia.</li>
<li><b>Cuenta 28x</b>: la de amortización acumulada (Haber del asiento; el Debe es la 68x).</li></ul>
HTML],

    'contabilidad.saldos' => ['titulo' => 'Saldos', 'html' => <<<'HTML'
<p>Lo que queda <b>pendiente</b> en las cuentas <b>400</b> (proveedores), <b>410</b> (acreedores) y <b>430</b> (clientes) de un cliente.</p>
<ul>
<li>Elige el cliente, sube arriba el <b>mayor</b> de SAGE (en columnas) si no está al día y pulsa uno de los tres botones.</li>
<li><b>Todos los saldos</b>: 400, 410 y 430. <b>Facturas pendientes de pago</b>: facturas sin puntear de proveedores y acreedores. <b>Facturas pendientes de recibir</b>: sus pagos sin factura.</li>
<li>Si una factura y su pago están los dos sin puntear, salen uno en cada listado: se arregla punteándolos en SAGE.</li>
<li>Salen las cuentas con saldo y, al hacer clic, solo sus líneas <b>sin puntear</b>: pendiente de pagar o cobrar, y pagos o cobros sin factura.</li>
<li><b>Exportar a Excel</b> saca un fichero con <b>3 pestañas</b>, una por listado (respeta el grupo y la búsqueda): como las fichas de mayor, cada cuenta en su bloque con subtotal, total por grupo y total general. En «Todos los saldos» el saldo es Debe − Haber, como en SAGE (lo que se debe sale en negativo).</li>
</ul>
<h4>Ojo</h4>
<ul><li>«Punteo descuadrado»: el saldo contable de la cuenta no coincide con lo que suman las líneas sin puntear; hay algo mal punteado en SAGE.</li></ul>
HTML],

    'contabilidad.neteges' => ['titulo' => 'Neteges', 'html' => <<<'HTML'
<p><b>Conciliación bancaria de Neteges</b>, como Bancos pero con más ficheros (Ventas…).</p>
<ul>
<li>Sube los ficheros que pide la pantalla (arriba, los ficheros base de SAGE) y lanza el proceso; se ejecuta en un PC fijo.</li>
<li>Revisa el resultado y descarga lo generado.</li>
</ul>
HTML],

    'contabilidad.leoybra' => ['titulo' => 'LeoyBra', 'html' => <<<'HTML'
<p>Del <b>Excel trimestral de Grupo Leoybra</b> genera PluginFacturas, PluginBancos e IVA para validar.</p>
<ul>
<li>Sube el Excel del trimestre y los ficheros base; se ejecuta en el servidor.</li>
<li>Descarga los ficheros generados y revísalos antes de importarlos en SAGE.</li>
</ul>
HTML],

    'contabilidad.whatsapp' => ['titulo' => 'WhatsApp', 'html' => <<<'HTML'
<p><b>Conversaciones de WhatsApp de clientes, exportadas y guardadas en Appmos</b>, para consultarlas y buscar en ellas.</p>
<ul>
<li>Exporta el chat (.zip) y déjalo en la carpeta del cliente de OneDrive que indica la pantalla.</li>
<li>Elige el <b>cliente</b> y pulsa <b>«Importar ahora»</b>: sube solo lo nuevo.</li>
<li>Usa el buscador para encontrar algo en la conversación; «＋ Nuevo cliente» añade otro chat.</li>
</ul>
HTML],

    'contabilidad.procesos-mensuales' => ['titulo' => 'Procesos mensuales', 'html' => <<<'HTML'
<p><b>Checklist de los procesos que se repiten cada mes</b>: un check por proceso y mes (y por empresa en los que lo son), con acceso a la pantalla de cada uno.</p>
<ul>
<li><b>Clic en el nombre del proceso</b> para ver su detalle y trabajarlo (Revisión del mayor, Certificados, Vencimientos, Prefacturación mensual, Informes…).</li>
<li><b>Check de cada mes:</b> clic para pasar de ✓ hecho → – no toca → vacío. Los meses siguen hacia la derecha.</li>
<li>En los procesos <b>por empresa</b> la celda resume cuántas van (hechas/total); con ▸ se despliegan las empresas que gestionas.</li>
<li>💻 = se ejecuta en <b>local</b> (desde un PC); 🌐💻 = se puede lanzar en la web o en local. Aquí solo se anota.</li>
<li>Los datos son los del servidor (en tu PC redirige a la web).</li>
</ul>
HTML],

    'contabilidad.certificados' => ['titulo' => 'Certificados', 'html' => <<<'HTML'
<p>Vigilancia de los <b>certificados digitales por caducar</b>.</p>
<ul>
<li><b>Escanear</b> lee los certificados instalados y avisa de los que caducan pronto; cada usuario escanea el suyo.</li>
<li>Puedes instalar el escáner en tu PC, descargar tu lista y enviarla; renueva con tiempo.</li>
</ul>
HTML],

    'admin.usuarios' => ['titulo' => 'Usuarios', 'html' => <<<'HTML'
<p>Alta y gestión de los usuarios (solo Admin).</p>
<ul>
<li>«Nuevo» crea el usuario (entra con <b>nombre.apellido@sumaempresa.com</b>); asígnale rol y las entidades que verá (busca la entidad por nombre) y guarda.</li>
<li>Al poner una contraseña, el usuario tendrá que cambiarla al entrar.</li>
<li>Su correo es también su buzón en la pantalla <b>Correo</b>: si lo cambias, el buzón nuevo hay que habilitarlo en Exchange.</li>
</ul>
HTML],

    'admin.roles' => ['titulo' => 'Roles y permisos', 'html' => <<<'HTML'
<p>Qué puede hacer cada rol (solo Admin).</p>
<ul>
<li>Marca o quita permisos por rol: ver entidades, editar, cada proceso de Contabilidad, Impuestos, Correo…</li>
<li>Los cambios se aplican en cuanto el usuario recarga. Admin lo puede todo.</li>
</ul>
HTML],

    'password.cambiar.form' => ['titulo' => 'Cambiar contraseña', 'html' => <<<'HTML'
<p>Elige una contraseña nueva. Si te lo pide Appmos al entrar, es obligatorio antes de seguir.</p>
HTML],
];
