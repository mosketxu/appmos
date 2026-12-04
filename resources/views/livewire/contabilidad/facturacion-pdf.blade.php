<div class=""
    x-data="{ avisos: [] }"
    x-on:proceso-terminado.window="avisos.push({ id: Date.now() + '-' + Math.random(), mensaje: $event.detail.mensaje })"
>
    <div class="fixed top-4 right-4 z-50 flex w-96 max-w-[calc(100vw-2rem)] flex-col gap-2">
        <template x-for="aviso in avisos" :key="aviso.id">
            <div x-on:click="avisos = avisos.filter(a => a.id !== aviso.id)" title="Clic para cerrar" class="cursor-pointer flex items-start gap-2 rounded-lg border border-gray-300 bg-white p-3 shadow-lg">
                <pre class="flex-1 whitespace-pre-wrap font-sans text-sm text-gray-800" x-text="aviso.mensaje"></pre>
                <button
                    type="button"
                    class="shrink-0 text-lg leading-none text-gray-400 hover:text-gray-700"
                    x-on:click="avisos = avisos.filter(a => a.id !== aviso.id)"
                >&times;</button>
            </div>
        </template>
    </div>

    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => $solo !== '' ? 'contabilidad.'.strtolower($solo) : 'contabilidad.facturacion-pdf'])
    @include('livewire.contabilidad._subnav', ['activa' => $solo !== '' ? 'contabilidad.'.strtolower($solo) : 'contabilidad.facturacion-pdf'])

    <div class="p-4 space-y-4">

    {{-- 1-dic-2026: Suma y Balerga tienen pantalla propia ($solo); Acciones PDF queda solo con el Genérico --}}
    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
        <h1 class="text-2xl font-semibold text-gray-900">{{ $solo !== '' ? $solo : 'Acciones PDF' }}</h1>
        @if ($solo !== '')
            <label class="flex items-center gap-2 text-base font-normal text-gray-700">Mes de las facturas
                <input type="month" wire:model.live="mesSuma" class="py-1 text-base border-gray-300 rounded-md shadow-sm" title="{{ $solo === 'Suma' ? 'Las facturas, el control de facturación y el reparto tienen que ser de este mes' : 'Las facturas y la remesa tienen que ser de este mes' }}; si no, se avisa antes de seguir">
            </label>
        @endif
    </div>
    @include('livewire.contabilidad._pcs')
    @if ($alarmaMes)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" wire:key="alarma-mes-suma" x-data x-on:keydown.escape.window="$wire.cerrarAlarmaMes()">
            <div class="w-full max-w-lg p-5 bg-white border-2 rounded-lg shadow-xl" style="border-color:#dc2626">
                <h3 class="text-base font-semibold" style="color:#b91c1c">⛔ {{ $alarmaMes['titulo'] }}</h3>
                <ul class="mt-3 ml-4 space-y-1 text-sm text-gray-800 list-disc">
                    @foreach ($alarmaMes['lineas'] as $l)<li>{{ $l }}</li>@endforeach
                </ul>
                <div class="flex flex-wrap justify-end gap-2 mt-4">
                    <x-button.secondary wire:click="cerrarAlarmaMes">Cerrar</x-button.secondary>
                    <x-button.secondary wire:click="usarMesDelLote">Usar el mes {{ $this->etiquetaMes($alarmaMes['lote'] ?? '') }}</x-button.secondary>
                    <button type="button" wire:click="enviarMesIgualmente" class="px-4 py-2 text-sm font-semibold text-white rounded-md shadow" style="background:#d97706">Seguir igualmente</button>
                </div>
            </div>
        </div>
    @endif
    {{-- Ficheros base de SAGE de Balerga Digital: siempre justo debajo del título (regla de Appmos) --}}
    @if ($solo === 'Balerga')
        @include('livewire._ficheros_base', ['eid' => $balergaEid, 'clave' => 'balerga'])
    @endif

    {{-- Tarjeta "ancha" (2026-09-29): ocupa toda la fila, con lo suyo a la izquierda y a la derecha
         los destinatarios (Suma/Balerga) o la página seleccionada en grande (Genérico).
         Estilos propios porque el app.css de Tailwind 2 está compilado y purgado. --}}
    <style>
        [x-cloak] { display:none !important; }
        .tarjeta-ancha { grid-column: 1 / -1; }
        .fila-tarjeta { display:flex; flex-direction:column; gap:1.5rem; }
        .tarjeta-ancha .col-der .visor { height:80vh; }
        @media (min-width:1024px) {
            .tarjeta-ancha .fila-tarjeta { flex-direction:row; align-items:flex-start; }
            .tarjeta-ancha .col-izq { flex:0 0 var(--izq, 30rem); min-width:0; }
            .tarjeta-ancha .col-der { flex:1 1 0; min-width:0; position:sticky; top:1rem; }
            .tarjeta-ancha .col-der .visor { height:calc(100vh - 2rem); }
        }
        .visor { container-type:size; display:flex; align-items:center; justify-content:center; background:#f3f4f6; border-radius:.5rem; overflow:hidden; }
        .gen-pag { position:relative; background:#fff; box-shadow:0 4px 16px rgba(0,0,0,.2); }
        .gen-pag canvas { display:block; }
        .gen-pag .textLayer { position:absolute; inset:0; overflow:hidden; line-height:1; text-align:initial; }
        .gen-pag .textLayer span, .gen-pag .textLayer br { color:transparent; position:absolute; white-space:pre; cursor:text; transform-origin:0% 0%; }
        .gen-pag .textLayer ::selection { background:rgba(59,130,246,.35); }
    </style>

    <script>
        // Página del Genérico en grande con PDF.js: imagen al instante (miniatura) y encima el PDF con capa de texto seleccionable
        window.genPdfLib = function () {
            if (window.pdfjsLib) return Promise.resolve();
            if (window._genPdfLib) return window._genPdfLib;
            return window._genPdfLib = new Promise((ok, ko) => {
                const s = document.createElement('script');
                s.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
                s.onload = () => {
                    const w = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                    pdfjsLib.GlobalWorkerOptions.workerPort = new Worker(URL.createObjectURL(new Blob([`importScripts('${w}');`], { type: 'text/javascript' })));
                    ok();
                };
                s.onerror = ko;
                document.head.appendChild(s);
            });
        };
        window.genPdfDoc = function (url) {
            window._genPdfDocs = window._genPdfDocs || {};
            return window._genPdfDocs[url] = window._genPdfDocs[url]
                || genPdfLib().then(() => pdfjsLib.getDocument({ url, disableRange: true, disableStream: true }).promise);
        };
        window.paginaPdf = function (url, n) {
            return {
                hecho: false, clave: null,
                init() {
                    const el = this.$el;
                    new MutationObserver(() => { if (this.hecho) this.pintar(true); }).observe(el, { attributes: true, attributeFilter: ['data-giro'] });
                },
                async pintar(forzar) {
                    const el = this.$el, caja = el.parentElement, dest = this.$refs.destino;
                    const giro = (parseInt(el.dataset.giro || '0', 10) % 360 + 360) % 360, girado = giro % 180 !== 0;
                    const W = caja.clientWidth, H = caja.clientHeight;
                    if (! W || ! H) return;
                    const clave = giro + '/' + W + 'x' + H;
                    if (this.clave === clave && ! forzar) return;
                    this.clave = clave;
                    try {
                        const pdf = await genPdfDoc(url), pg = await pdf.getPage(n);
                        const v1 = pg.getViewport({ scale: 1 });
                        const aw = girado ? v1.height : v1.width, ah = girado ? v1.width : v1.height;
                        const esc = Math.min(W / aw, H / ah), dpr = window.devicePixelRatio || 1;
                        const vp = pg.getViewport({ scale: esc * dpr });
                        const c = document.createElement('canvas');
                        c.width = vp.width; c.height = vp.height;
                        c.style.width = (vp.width / dpr) + 'px'; c.style.height = (vp.height / dpr) + 'px';
                        const capa = document.createElement('div');
                        capa.className = 'textLayer';
                        capa.style.setProperty('--scale-factor', esc);
                        await pg.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
                        if (this.clave !== clave) return;
                        dest.style.width = (vp.width / dpr) + 'px'; dest.style.height = (vp.height / dpr) + 'px';
                        dest.style.transform = 'rotate(' + giro + 'deg)';
                        dest.innerHTML = '';
                        dest.appendChild(c); dest.appendChild(capa);
                        await pdfjsLib.renderTextLayer({ textContentSource: await pg.getTextContent(), container: capa,
                            viewport: pg.getViewport({ scale: esc }), textDivs: [] }).promise;
                        this.hecho = true;
                    } catch (e) { console.warn('Visor PDF.js', e); }
                },
            };
        };
    </script>

    {{-- Genérico con carpeta (2026-09-29): File System Access API (Chrome/Edge). El navegador guarda el
         permiso de la carpeta; se suben COPIAS de los ficheros marcados, Appmos analiza y genera, y al
         final el navegador escribe en la carpeta: renombra los PDF que salen enteros y sin girar, escribe
         los nuevos (partidos, girados, imágenes) y mueve esos originales a "originales".
         Con "Elegir ficheros" (showOpenFilePicker) se cogen uno o varios sueltos; al generar se pide la
         carpeta donde están (el diálogo ya se abre en ella) para poder escribir, y sigue igual. --}}
    <script>
        window.genericoCarpeta = function () {
            let dir = null;       // FileSystemDirectoryHandle: fuera de lo reactivo (un Proxy de Alpine rompe los handles)
            let handles = {};     // nombre -> FileSystemFileHandle
            const EXT = /\.(pdf|jpe?g|jfif|png|tiff?|bmp|gif|webp)$/i;
            const existe = async (d, n) => { try { await d.getFileHandle(n); return true; } catch (e) { return false; } };
            const libre = async (d, n) => {
                if (! await existe(d, n)) return n;
                const m = n.match(/^(.*?)(\.[^.]*)?$/);
                for (let k = 2; ; k++) { const c = m[1] + ' (' + k + ')' + (m[2] || ''); if (! await existe(d, c)) return c; }
            };
            const escribir = async (d, n, blob) => {
                const h = await d.getFileHandle(n, { create: true });
                const w = await h.createWritable(); await w.write(blob); await w.close();
            };
            const mover = async (h, desde, destino, n) => {
                try { await h.move(destino, n); }
                catch (e) { await escribir(destino, n, await h.getFile()); await desde.removeEntry(h.name); }
            };
            return {
                sel: 0, arrastrando: null, sobre: null, subidos: false, soportado: 'showDirectoryPicker' in window, carpeta: '', sueltos: false, ficheros: [], estado: '', ayuda: false, ocupado: false, ultimo: [],
                hayCarpeta() { return !! dir && this.carpeta !== ''; },
                get marcados() { return this.ficheros.filter(f => f.marcado); },
                marcar(v) { this.ficheros.forEach(f => f.marcado = v); },
                async elegirCarpeta() {
                    let d;
                    try { d = await window.showDirectoryPicker({ mode: 'readwrite' }); } catch (e) { return; }
                    dir = d; handles = {};
                    const lista = [];
                    for await (const [nombre, h] of d.entries()) {
                        if (h.kind === 'file' && EXT.test(nombre)) { handles[nombre] = h; lista.push({ nombre, marcado: true }); }
                    }
                    lista.sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { numeric: true }));
                    this.carpeta = d.name; this.sueltos = false; this.ficheros = lista; this.estado = '';
                    this.$wire.proponerClienteGenerico(d.name, lista.map(f => f.nombre));
                },
                async elegirFicheros() {
                    let hs;
                    try {
                        hs = await window.showOpenFilePicker({ id: 'generico', multiple: true, types: [{ description: 'PDF o imágenes',
                            accept: { 'application/pdf': ['.pdf'], 'image/*': ['.jpg', '.jpeg', '.jfif', '.png', '.tif', '.tiff', '.bmp', '.gif', '.webp'] } }] });
                    } catch (e) { return; }
                    dir = null; handles = {};
                    const lista = [];
                    for (const h of hs) if (EXT.test(h.name)) { handles[h.name] = h; lista.push({ nombre: h.name, marcado: true }); }
                    lista.sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { numeric: true }));
                    this.carpeta = ''; this.sueltos = true; this.ficheros = lista; this.estado = '';
                    this.$wire.proponerClienteGenerico('', lista.map(f => f.nombre));
                },
                // Ficheros sueltos: para renombrar hace falta permiso sobre su carpeta. Se pide al generar (necesita
                // el clic del usuario, por eso va antes de cualquier await), abriendo el diálogo ya en esa carpeta.
                async pedirCarpetaDeSueltos() {
                    const primero = Object.values(handles)[0];
                    if (! primero) return '';
                    let d;
                    try { d = await window.showDirectoryPicker({ id: 'generico', mode: 'readwrite', startIn: primero }); }
                    catch (e) { return 'Sin permiso sobre la carpeta: los PDF salen solo en el .zip.'; }
                    for (const [n, h] of Object.entries(handles)) {
                        let dentro = false;
                        try { const hd = await d.getFileHandle(n); dentro = await hd.isSameEntry(h); if (dentro) handles[n] = hd; } catch (e) {}
                        if (! dentro) return '⚠️ «' + n + '» no está en la carpeta ' + d.name + ': los PDF salen solo en el .zip.';
                    }
                    dir = d; this.carpeta = d.name;
                    return '';
                },
                async subirSueltos(files) {
                    dir = null; handles = {}; this.carpeta = ''; this.sueltos = false; this.ficheros = []; this.subidos = true;
                    this.ocupado = true;
                    const lista = Array.from(files).filter(f => EXT.test(f.name));
                    await this.$wire.proponerClienteGenerico('', lista.map(f => f.name));
                    for (let i = 0; i < lista.length; i++) {
                        this.estado = 'Subiendo ' + (i + 1) + ' de ' + lista.length + '…';
                        await new Promise(ok => this.$wire.upload('nuevoArchivoGenerico', lista[i], ok, ok));
                    }
                    this.estado = ''; this.ocupado = false;
                },
                async analizar() {
                    this.ocupado = true;
                    try {
                        if (this.soportado && this.ficheros.length) {
                            const lista = this.marcados;
                            if (! lista.length) { this.estado = 'Elige una carpeta o ficheros y marca al menos uno.'; return; }
                            await this.$wire.empezarLoteCarpeta();
                            const subir = async (nombre, i, n) => {
                                this.estado = 'Subiendo ' + i + ' de ' + n + ': ' + nombre;
                                const file = await handles[nombre].getFile();
                                await new Promise(ok => this.$wire.upload('nuevoArchivoGenerico', file, ok, ok));
                            };
                            for (let i = 0; i < lista.length; i++) await subir(lista[i].nombre, i + 1, lista.length);
                            // Comprobar qué ha llegado de verdad (los errores de subida no se ven): reintentar lo que falte
                            const faltan = () => { const hay = new Set((this.$wire.archivosGenerico || []).map(a => a.nombre)); return lista.map(f => f.nombre).filter(n => ! hay.has(n)); };
                            for (let ronda = 0; ronda < 3 && faltan().length; ronda++) {
                                await new Promise(r => setTimeout(r, 3000));
                                const f = faltan();
                                for (let i = 0; i < f.length; i++) await subir(f[i], i + 1, f.length);
                            }
                            const sin = faltan();
                            if (sin.length) {
                                this.estado = '⚠️ No se han podido subir ' + sin.length + ' fichero(s): ' + sin.join(', ') + '. Revisa que se abran bien y repite solo esos.';
                                if (! await preguntar('No se han subido ' + sin.length + ' fichero(s):\n' + sin.join('\n') + '\n\n¿Analizar igualmente los demás?')) return;
                            }
                        }
                        this.estado = 'Leyendo (OCR)…';
                        await this.$wire.analizarGenerico();
                        this.estado = ''; this.sel = 0;
                    } finally { this.ocupado = false; }
                },
                async generar() {
                    let aviso = this.sueltos && ! dir && this.ficheros.length ? await this.pedirCarpetaDeSueltos() : '';
                    // Ficheros subidos arrastrándolos: no hay permiso sobre su carpeta; se pide ahora (antes de cualquier await)
                    if (this.subidos && ! dir && this.soportado) {
                        try { dir = await window.showDirectoryPicker({ id: 'generico', mode: 'readwrite' }); this.carpeta = dir.name; }
                        catch (e) { aviso = 'Sin carpeta elegida: los PDF salen solo en el .zip.'; }
                    }
                    this.ocupado = true;
                    try {
                        this.estado = 'Generando…';
                        const res = await this.$wire.generarGenerico();
                        this.estado = aviso;
                        if (! res || ! res.length) { this.estado = '⚠️ No se han generado PDF: mira la Salida.'; return; }
                        this.ultimo = res;
                        if (! this.hayCarpeta()) {
                            if (! aviso) this.estado = '⚠️ No hay carpeta con permiso de escritura, así que los PDF solo están en el .zip. '
                                + (this.soportado ? 'Pulsa «Guardar todas en una carpeta…» para escribirlos donde quieras.' : '');
                            return;
                        }
                        const log = [];
                        // El original: el que se eligió, o (ficheros subidos) el que tenga ese nombre en la carpeta elegida
                        const manejador = async (n) => handles[n] || await dir.getFileHandle(n).catch(() => null);
                        for (const r of res) {
                            try {
                                if (r.intacto) {
                                    const h = await manejador(r.archivo);
                                    if (! h || r.fichero === r.archivo) continue;
                                    const n = await libre(dir, r.fichero);
                                    await mover(h, dir, dir, n);
                                    log.push(r.archivo + '  →  ' + n);
                                } else {
                                    const resp = await fetch(r.url);
                                    if (! resp.ok) throw new Error('no se pudo bajar (' + resp.status + ')');
                                    const n = await libre(dir, r.fichero);
                                    await escribir(dir, n, await resp.blob());
                                    log.push('+ ' + n + '   (de ' + r.archivo + ')');
                                }
                            } catch (e) { log.push('⚠️ ' + r.fichero + ': ' + e.message); }
                        }
                        const cambiados = this.$wire.genericoNoMover ? [] : [...new Set(res.filter(r => ! r.intacto).map(r => r.archivo))];
                        if (this.$wire.genericoNoMover) {
                            log.push('ℹ️ Originales sin mover: se quedan donde estaban.');
                            // Los que se han partido se marcan en el nombre para no volver a pasarlos ni confundirlos con una factura entera
                            for (const a of [...new Set(res.filter(r => ! r.intacto).map(r => r.archivo))]) {
                                try {
                                    const h = await manejador(a);
                                    if (! h || /SE HA PARTICIONADO/i.test(a)) continue;
                                    const n = await libre(dir, a.replace(/(\.[^.]+)?$/, ' - SE HA PARTICIONADO$1'));
                                    await mover(h, dir, dir, n);
                                    log.push(a + '  →  ' + n);
                                } catch (e) { log.push('⚠️ ' + a + ' (marcar como particionado): ' + e.message); }
                            }
                        }
                        if (cambiados.length) {
                            const orig = await dir.getDirectoryHandle('originales', { create: true });
                            for (const a of cambiados) {
                                const h = await manejador(a);
                                if (! h) { log.push('ℹ️ ' + a + ': no está en la carpeta elegida, no se mueve a originales'); continue; }
                                try { const n = await libre(orig, a); await mover(h, dir, orig, n); log.push(a + '  →  originales/' + n); }
                                catch (e) { log.push('⚠️ ' + a + ' (a originales): ' + e.message); }
                            }
                        }
                        await this.$wire.anotarCarpeta('Carpeta ' + this.carpeta + ':\n' + log.join('\n'));
                        this.estado = '✅ Hecho en la carpeta ' + this.carpeta + ' (detalle en la Salida). Para otra tanda, «Empezar de nuevo».';
                        dir = null;   // ya aplicado: no se repite sobre ficheros que ya no están
                    } finally { this.ocupado = false; }
                },
                // Escribe TODOS los PDF generados (con su nombre final, sin zip) en la carpeta que se elija ahora; los originales no se tocan
                async guardarTodas() {
                    let d;
                    try { d = await window.showDirectoryPicker({ id: 'generico-destino', mode: 'readwrite' }); } catch (e) { return; }
                    this.ocupado = true;
                    const log = []; let bien = 0, i = 0;
                    try {
                        for (const r of this.ultimo) {
                            i++; this.estado = 'Guardando ' + i + ' de ' + this.ultimo.length + '…';
                            try {
                                const resp = await fetch(r.url);
                                if (! resp.ok) throw new Error('no se pudo bajar (' + resp.status + ')');
                                const n = await libre(d, r.fichero);
                                await escribir(d, n, await resp.blob());
                                log.push('+ ' + n); bien++;
                            } catch (e) { log.push('⚠️ ' + r.fichero + ': ' + e.message); }
                        }
                        await this.$wire.anotarCarpeta('Guardadas en ' + d.name + ' (sin zip):\n' + log.join('\n'));
                        this.estado = bien === this.ultimo.length ? '✅ ' + bien + ' facturas guardadas en la carpeta «' + d.name + '».'
                            : '⚠️ ' + bien + ' de ' + this.ultimo.length + ' guardadas en «' + d.name + '»; mira la Salida.';
                    } finally { this.ocupado = false; }
                },
                limpiar() { this.ultimo = []; dir = null; handles = {}; this.carpeta = ''; this.sueltos = false; this.ficheros = []; this.estado = ''; this.sel = 0; this.subidos = false; },
            };
        };
    </script>

    <div>
        @foreach ($this->clientes as $id => $c)
            @continue($proceso !== $id)
            @php($e = $estado[$id] ?? ['fase' => 'vacio', 'nombreOriginal' => null])
            @php($d = $destinatarios[$id] ?? null)
            <div wire:key="cliente-{{ $id }}" class="p-4 bg-white border rounded-lg shadow tarjeta-ancha"@if ($id === 'Suma') style="--izq:clamp(34rem, 50%, 60rem)"@endif>
            <div class="fila-tarjeta">
            <div class="col-izq">
                @if ($solo !== '')
                    <h2 class="text-lg font-semibold text-gray-900">Tratamiento de facturas <span class="text-sm font-normal text-gray-500">{{ $this->mesLote($id) }}</span>
                        <x-neteges-info>@if ($solo === 'Balerga')Factura de renta de plaza: un PDF-listado y un correo por inquilino. @endif Dos fases separadas: primero <b>Separar PDFs</b> (parte el PDF-listado en facturas individuales, no toca el correo) y, ya con el resultado a la vista, <b>Enviar correos</b> (con confirmación).@if ($solo === 'Balerga') Al terminar el envío sale sola la remesa para el banco.@endif</x-neteges-info>
                    </h2>
                    <div class="mb-3"></div>
                @else
                <h2 class="text-lg font-semibold text-gray-900">{{ $c['label'] }}</h2>
                @if (($c['ayuda'] ?? '') !== '')<p class="mt-1 mb-3 text-xs text-gray-500">{{ $c['ayuda'] }}</p>@else<div class="mb-3"></div>@endif
                @endif
                @if ($e['fase'] === 'vacio')
                    {{-- Fase 0: elegir/subir el PDF --}}
                    <label class="block mb-2 text-xs font-medium text-gray-600">PDF-listado del mes</label>
                    <x-contabilidad.soltar-fichero model="archivo.{{ $id }}" accept="application/pdf,.pdf" :fichero="$archivo[$id] ?? null"
                        texto="Arrastra aquí el PDF o haz clic para elegirlo" />
                    @error("archivo.{$id}")
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                    <div wire:loading wire:target="archivo.{{ $id }}" class="mt-1 text-xs text-gray-400">Subiendo…</div>

                    <div class="mt-3">
                        <x-button.primary
                            wire:click="separarPdf('{{ $id }}')"
                            wire:loading.attr="disabled"
                            wire:target="separarPdf('{{ $id }}'), archivo.{{ $id }}"
                        >
                            <span wire:loading.remove wire:target="separarPdf('{{ $id }}')">Fase 1 · Separar PDFs</span>
                            <span wire:loading wire:target="separarPdf('{{ $id }}')">⏳ Separando…</span>
                        </x-button.primary>
                    </div>
                @else
                    {{-- Fase 1 hecha (o Fase 2 hecha): qué archivo se procesó, y las acciones que tocan --}}
                    <div class="p-2 mb-3 text-xs border rounded bg-gray-50 text-gray-700">
                        <div>📄 <span class="font-medium">{{ $e['nombreOriginal'] }}</span></div>
                        <div class="mt-1">
                            @if ($e['fase'] === 'separado')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-800">Separado, sin enviar</span>
                            @else
                                @if (! empty($e['errores']))
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full" style="background:#fef3c7;color:#92400e" title="Salieron correos pero alguno falló: mira la Salida / _envios.csv">Enviado con errores</span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-green-100 text-green-800">Enviado</span>
                                @endif
                            @endif
                        </div>
                        @if (! empty($resultados[$id]))
                            <div class="flex flex-col mt-2 gap-y-1">
                                @foreach ($resultados[$id] as $r)
                                    <x-contabilidad.resultado-fichero :r="$r" />
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @php($avisosPend = $e['fase'] === 'separado' ? $this->avisosPendientes($id) : [])
                    @if ($avisosPend)
                        <div class="p-3 mb-3 text-sm border-2 border-red-500 rounded-md bg-red-50">
                            <p class="mb-1 font-semibold text-red-700">⛔ {{ count($avisosPend) }} factura(s) con AVISO: revísalas antes de enviar (no se puede enviar hasta validarlas)</p>
                            <ul class="mb-2 ml-4 text-red-800 list-disc">
                                @foreach ($avisosPend as $av)
                                    <li><span class="font-semibold">{{ $av['factura'] }} · {{ $av['empresa'] }}</span> ({{ $av['total'] }} €): {{ $av['avisos'] }}</li>
                                @endforeach
                            </ul>
                            <button type="button" wire:click="validarAvisos('{{ $id }}')"
                                wire:confirm="¿Has revisado {{ count($avisosPend) }} factura(s) con aviso? Si las validas, se podrán enviar tal cual."
                                class="px-3 py-1 text-xs font-semibold text-white bg-red-600 rounded hover:bg-red-700">✔ He revisado los avisos</button>
                        </div>
                    @endif
                    <div class="flex flex-wrap gap-2">
                        @if ($e['fase'] === 'separado')
                            <x-button.secondary
                                wire:click="enviarPrueba('{{ $id }}')"
                                wire:loading.attr="disabled"
                                wire:target="enviarPrueba('{{ $id }}')"
                                title="Manda de verdad solo los 5 primeros correos que tocan, todos a TU dirección ({{ auth()->user()->email }}) y con [PRUEBA] en el asunto. No copia nada a OneDrive ni archiva la entrada, y no cuenta como enviado: después sigue disponible la Fase 2 real."
                                wire:confirm="Prueba: se mandarán 5 correos (los 5 primeros) SOLO a {{ auth()->user()->email }}, con [PRUEBA] en el asunto. No llegan a ningún cliente. ¿Seguir?"
                            >
                                <span wire:loading.remove wire:target="enviarPrueba('{{ $id }}')">Prueba · 5 correos a mí</span>
                                <span wire:loading wire:target="enviarPrueba('{{ $id }}')">⏳ Probando…</span>
                            </x-button.secondary>
                            @if (($envioArmado[$id] ?? 0) > time() - 120)
                                <button type="button" wire:click="enviarCorreos('{{ $id }}')" wire:loading.attr="disabled"
                                    class="px-4 py-2 text-sm font-semibold text-white rounded-md shadow" style="background:#dc2626">
                                    ⚠️ Confirmar envío REAL a clientes
                                </button>
                                <x-button.secondary wire:click="cancelarEnvio('{{ $id }}')">Cancelar</x-button.secondary>
                            @else
                                <x-button.primary wire:click="enviarCorreos('{{ $id }}')" wire:loading.attr="disabled" wire:target="enviarCorreos('{{ $id }}')" :disabled="(bool) $avisosPend">
                                    <span wire:loading.remove wire:target="enviarCorreos('{{ $id }}')">Fase 2 · Enviar correos (REAL)</span>
                                    <span wire:loading wire:target="enviarCorreos('{{ $id }}')">⏳ Enviando…</span>
                                </x-button.primary>
                            @endif
                        @endif
                        <x-button.secondary
                            wire:click="empezarDeNuevo('{{ $id }}')"
                            wire:loading.attr="disabled"
                            wire:target="empezarDeNuevo('{{ $id }}')"
                        >
                            Empezar de nuevo (otro PDF)
                        </x-button.secondary>
                    </div>
                @endif

            </div>{{-- /col-izq --}}
            <div class="col-der" style="position:static">
                {{-- Destinatarios de este cliente: lista editable (cambios en lote), con filtro y enlace al Excel real --}}
                <div class="p-3" x-data="{ abierto: true }">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <h3 class="text-sm font-semibold text-gray-800"><button type="button" x-on:click="abierto = ! abierto" class="font-semibold" title="Plegar / desplegar los destinatarios"><span x-text="abierto ? '▾' : '▸'"></span> Destinatarios</button></h3>
                        <x-button.primary
                            class="!py-1 !px-2 text-xs"
                            wire:click="cargarDestinatarios('{{ $id }}')"
                            wire:loading.attr="disabled"
                            wire:target="cargarDestinatarios('{{ $id }}')"
                        >
                            <span wire:loading.remove wire:target="cargarDestinatarios('{{ $id }}')">{{ $d ? 'Recargar' : 'Cargar lista' }}</span>
                            <span wire:loading wire:target="cargarDestinatarios('{{ $id }}')">⏳ Cargando…</span>
                        </x-button.primary>
                        @php($nCambios = count($cambios[$id] ?? []))
                        <div class="flex items-center gap-2 ml-auto">
                            @if ($nCambios)
                                <button type="button" wire:click="descartarCambios('{{ $id }}')" wire:loading.attr="disabled"
                                    title="Deshace los cambios marcados en amarillo y vuelve a leer la lista tal como está en el Excel. No toca el Excel."
                                    class="text-xs text-gray-500 underline hover:text-gray-700">Descartar</button>
                            @endif
                            <button type="button" wire:click="guardarCambios('{{ $id }}')" wire:loading.attr="disabled" @disabled(! $nCambios)
                                title="{{ $id === 'Suma' ? 'Los cambios marcados en amarillo (enviar, correo, idioma) se guardan en Entidades al pulsar este botón. El estado, CC, CCO y contacto se cambian en la ficha de la entidad.' : 'Aquí se cambia si se envía a cada cliente, su correo, su idioma o su estado. Los cambios en amarillo se escriben en el Excel al pulsar este botón; hasta entonces el envío no los usa.' }}"
                                class="px-3 py-1.5 text-sm font-semibold rounded-md shadow"
                                style="{{ $nCambios ? 'background:#f59e0b;color:#fff' : 'background:#e5e7eb;color:#9ca3af;cursor:default' }}">
                                💾 {{ $id === 'Suma' ? 'Guardar en Entidades' : 'Guardar en TODO' }}{{ $nCambios ? " ({$nCambios})" : '' }}
                            </button>
                        </div>
                    </div>

                    <div x-show="abierto" x-cloak>
                    @if ($d && isset($d['error']))
                        <p class="text-xs text-red-600">⚠️ {{ $d['error'] }}</p>
                    @elseif ($d)
                        @foreach (($d['avisos'] ?? []) as $aviso)
                            <p class="text-xs text-amber-600">⚠️ {{ $aviso }}</p>
                        @endforeach

                        <div class="flex flex-wrap items-center gap-3 my-2 text-xs">
                            <label class="flex items-center gap-1">
                                <input type="radio" wire:model.live="filtroEnviar.{{ $id }}" value="todos"> Todos ({{ count($this->destinatariosVisibles[$id]) }})
                            </label>
                            <label class="flex items-center gap-1">
                                <input type="radio" wire:model.live="filtroEnviar.{{ $id }}" value="si"> Enviar = sí ({{ count(array_filter($this->destinatariosVisibles[$id], fn($f) => $f['enviar'])) }})
                            </label>
                            <label class="flex items-center gap-1">
                                <input type="radio" wire:model.live="filtroEnviar.{{ $id }}" value="no"> Enviar = no ({{ count(array_filter($this->destinatariosVisibles[$id], fn($f) => ! $f['enviar'])) }})
                            </label>
                            @if (! empty($d['lote']['dir']))
                                <label class="flex items-center gap-1 font-semibold text-indigo-700" title="Enseña solo los clientes que tienen alguna factura en el último lote separado ({{ $d['lote']['dir'] }}: {{ $d['lote']['pdfs'] }} facturas), para comprobar a quién va a llegar este envío.">
                                    <input type="checkbox" wire:model.live="soloLote.{{ $id }}"> Solo con factura en este envío ({{ count(array_filter($d['filas'], fn($f) => ! empty($f['en_lote']))) }})
                                </label>
                            @endif
                            @php($nInact = count(array_filter($d['filas'], fn($f) => ! in_array(mb_strtolower(trim($f['estado'] ?? '')), ['', 'activo', 'activa'], true))))
                            <label class="flex items-center gap-1 ml-auto text-gray-500" title="Clientes con Estado en el Excel (baja, inactivo, liquidada...). Por defecto no se enseñan.">
                                <input type="checkbox" wire:model.live="verInactivas.{{ $id }}"> Ver inactivas ({{ $nInact }})
                            </label>
                        </div>
                        @if (! empty($d['lote']['rutaWindows']))
                            <div class="mb-2">
                                <span class="text-xs font-semibold text-gray-700">📂 Carpeta con las {{ $d['lote']['pdfs'] }} facturas separadas (clic para copiar la ruta y pégala en el Explorador):</span>
                                <x-contabilidad.resultado-fichero :r="['ruta' => $d['lote']['rutaWindows']]" />
                            </div>
                        @endif
                        @if (! empty($d['lote']['sin_correo']))
                            <p class="mb-1 text-xs text-red-600">⚠️ Marcadas para enviar pero sin correo: {{ implode(' · ', $d['lote']['sin_correo']) }}</p>
                        @endif
                        @if (! empty($d['lote']['sin_entidad']))
                            <p class="mb-1 text-xs text-red-600">⚠️ {{ count($d['lote']['sin_entidad']) }} factura(s) del lote {{ $d['lote']['dir'] }} no casan (ni por CIF ni por nombre) con ninguna entidad de Appmos: {{ implode(' · ', $d['lote']['sin_entidad']) }}</p>
                        @endif
                        @if (! empty($d['xlsxPathWindows']))
                            <div class="mb-2">
                                <x-contabilidad.resultado-fichero :r="['ruta' => $d['xlsxPathWindows']]" />
                            </div>
                        @endif

                        <div class="overflow-auto border rounded" style="max-height:calc(100vh - 17rem)">
                            <table class="min-w-full text-xs divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-2 py-1 text-left">Cliente</th>
                                        <th class="px-2 py-1 text-left">Mail</th>
                                        <th class="px-2 py-1 text-left">Idioma</th>
                                        <th class="px-2 py-1 text-left">Enviar</th>
                                        <th class="px-2 py-1 text-left">Estado</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse ($this->destinatariosFiltrados[$id] as $fila)
                                        <tr @if (isset($cambios[$id][$fila['fila']])) style="background:#fef3c7" @elseif (! in_array(mb_strtolower(trim($fila['estado'] ?? '')), ['', 'activo', 'activa'], true)) style="opacity:.55" @endif>
                                            <td class="px-2 py-1">{{ $fila['cliente'] }}</td>
                                            <td class="px-2 py-1">
                                                <input type="text" value="{{ $fila['mail'] }}" wire:key="mail-{{ $id }}-{{ $fila['fila'] }}-{{ md5($fila['mail']) }}"
                                                    wire:change="editarDestinatario('{{ $id }}', {{ $fila['fila'] }}, 'mail', $event.target.value)"
                                                    class="w-full px-1 py-0.5 text-xs border border-transparent rounded hover:border-gray-300 focus:border-indigo-400" style="min-width:12rem" placeholder="(sin correo)">
                                            </td>
                                            <td class="px-2 py-1">
                                                @php($idi = strtoupper($fila['idioma'] ?: 'ES'))
                                                <button type="button" wire:click="editarDestinatario('{{ $id }}', {{ $fila['fila'] }}, 'idioma', '{{ $idi === 'EN' ? 'ES' : 'EN' }}')"
                                                    title="Pulsa para cambiar el idioma del correo ({{ $idi === 'EN' ? 'a ES' : 'a EN' }})" class="px-2 rounded hover:bg-gray-100">{{ $idi }}</button>
                                            </td>
                                            <td class="px-2 py-1">
                                                <button type="button" title="Pulsa para cambiar"
                                                    wire:click="editarDestinatario('{{ $id }}', {{ $fila['fila'] }}, 'enviar', '{{ $fila['enviar'] ? '' : '1' }}')"
                                                    class="px-2 rounded hover:bg-gray-100 {{ $fila['enviar'] ? 'text-green-700 font-semibold' : 'text-gray-400' }}">{{ $fila['enviar'] ? 'sí' : 'no' }}</button>
                                            </td>
                                            <td class="px-2 py-1 whitespace-nowrap">
                                                @php($est = mb_strtolower(trim($fila['estado'] ?? '')))
                                                @php($activa = in_array($est, ['', 'activo', 'activa'], true))
                                                @php($ciclo = ['activo' => 'baja', 'baja' => 'inactivo', 'inactivo' => 'liquidada'])
                                                @php($sig = $activa ? 'baja' : ($ciclo[$est] ?? 'activo'))
                                                @php($col = $activa ? ['#dcfce7', '#86efac', '#166534'] : (str_starts_with($est, 'baja') ? ['#fee2e2', '#fca5a5', '#991b1b'] : (str_starts_with($est, 'liquid') ? ['#e5e7eb', '#9ca3af', '#374151'] : ['#fef3c7', '#fcd34d', '#92400e'])))
                                                @if ($id === 'Suma')
                                                <span title="El estado se cambia en la ficha de la entidad" style="display:inline-block;padding:1px 10px;border-radius:9999px;font-size:.75rem;font-weight:600;border:1px solid {{ $col[1] }};background:{{ $col[0] }};color:{{ $col[2] }}">{{ $activa ? 'activo' : $fila['estado'] }}</span>
                                                @else
                                                <button type="button" wire:click="cambiarEstado('{{ $id }}', {{ $fila['fila'] }}, '{{ $sig }}')"
                                                    title="Pulsa para cambiar a «{{ $sig }}» (activo → baja → inactivo → liquidada → activo)"
                                                    style="display:inline-block;padding:1px 10px;border-radius:9999px;font-size:.75rem;font-weight:600;border:1px solid {{ $col[1] }};background:{{ $col[0] }};color:{{ $col[2] }}">{{ $activa ? 'activo' : $fila['estado'] }}</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="px-2 py-3 text-center text-gray-400">Sin filas para este filtro.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                    </div>
                </div>
            </div>
            </div>{{-- /fila-tarjeta --}}
            </div>
            @if ($id === 'Suma')
                <div wire:key="control-facturacion" class="p-4 mt-4 bg-white border rounded-lg shadow tarjeta-ancha">
                    @php($ctl = $this->controlEstado())
                    @php($rep = $this->repartoEstado())
                    <div @if ($ctl['enCurso'] || $rep['enCurso']) wire:poll.5s @endif class="text-xs">
                        <h2 class="mb-2 text-lg font-semibold text-gray-900">Control de facturación <span class="text-sm font-normal text-gray-500">· mes {{ $this->etiquetaMes($mesSuma) }}</span></h2>
                        <div class="flex flex-wrap items-center gap-3">
                            <x-subir-fichero wire:model="controlExcel" accept=".xlsx" :fichero="$controlExcel" texto="Excel de SAGE (opcional)"
                                title="No hace falta: el control sale de las facturas del mes. Solo si prefieres hacerlo con el ResumenCliente_….xlsx de SAGE" />
                            <button type="button" wire:click="generarControl" wire:loading.attr="disabled" wire:target="controlExcel,generarControl" @disabled($ctl['enCurso'])
                                title="Lee las facturas del mes en OneDrive, deja el «control facturacion» y el «reparto Marta-Susana» en la carpeta del año y envía los dos a Susana"
                                class="px-3 py-1 text-white bg-indigo-600 rounded-md hover:bg-indigo-700">📑 Generar control y reparto y enviar a Susana</button>
                            <button type="button" wire:click="regenerarReparto" wire:loading.attr="disabled" wire:target="regenerarReparto" @disabled($rep['enCurso'])
                                title="Rehace el Excel de reparto Marta/Susana del último control, con el reparto actual de Entidades (por si ha habido cambios)"
                                class="px-3 py-1 text-white bg-indigo-600 rounded-md hover:bg-indigo-700">🔄 Regenerar reparto</button>
                            @error('controlExcel') <span class="text-red-700">{{ $message }}</span> @enderror
                            @if ($rep['enCurso']) <span class="text-gray-600">⏳ Regenerando reparto…</span> @endif
                            @if ($ctl['enCurso']) <span class="text-gray-600">⏳ Un PC está en ello…</span> @endif
                        </div>
                        @if ($controlAviso)<p class="mt-2 text-indigo-700">{{ $controlAviso }}</p>@endif
                        @if ($rep['error'])<p class="mt-2" style="color:#b91c1c">⚠️ No se pudo regenerar el reparto: {{ $rep['error'] }}</p>@endif
                        @if ($rep['enlace'])<p class="mt-2" style="color:#047857">✓ {{ $rep['nombre'] }} · {{ $rep['ultima']->r['fecha'] ?? '' }} · <a href="{{ $rep['enlace'] }}" download class="text-indigo-700 underline">⬇ Descargar reparto</a></p>@endif
                        {{-- Líneas «fuera» del reparto (fondo común, compensaciones…), 1-dic-2026 --}}
                        <div class="mt-3">
                            @php($persReparto = \Illuminate\Support\Facades\Schema::hasTable('reparto_personas') ? \App\Models\RepartoPersona::whereIn('clave', $columnasAjuste)->orderBy('id')->get(['clave', 'nombre', 'iniciales']) : collect())
                            <button type="button" wire:click="plegarAjustesReparto" class="flex items-center gap-1 text-sm font-medium text-gray-700" aria-expanded="{{ $ajustesAbiertos ? 'true' : 'false' }}">
                                <span>{{ $ajustesAbiertos ? '▾' : '▸' }}</span> Líneas fuera del reparto (fondo común, compensaciones…)
                            </button>
                            @if ($ajustesAbiertos)
                                <div class="p-3 mt-2 bg-white border border-yellow-300 rounded-md">
                                    <p class="mb-2 text-xs text-gray-500">Base en € (con signo); se les suma IVA 21 % y la retención de cada persona. Meses vacío = todos los meses, o «2026-11, 2026-12».</p>
                                    <div class="overflow-x-auto">
                                    <table class="w-full text-xs border-separate" style="border-spacing:.25rem .5rem">
                                        <thead><tr class="text-left text-gray-500">
                                            <th style="min-width:18rem">
                                                <span class="flex items-center gap-2">Concepto
                                                    @php($equipoLibre = ! \Illuminate\Support\Facades\Schema::hasTable('sumas') ? collect() : \App\Models\Suma::orderBy('nombre')->get(['id', 'nombre'])->filter(fn ($q) => ! in_array(optional(\App\Models\RepartoPersona::where('suma_id', $q->id)->first())->clave, $columnasAjuste, true)))
                                                    <select wire:model.live="personaAjuste" class="px-1 py-0.5 text-xs font-normal text-indigo-700 border-gray-300 rounded" title="Añadir una persona del equipo como columna">
                                                        <option value="">＋ persona</option>
                                                        @foreach ($equipoLibre as $q)<option value="{{ $q->id }}">{{ $q->nombre }}</option>@endforeach
                                                    </select>
                                                </span>
                                            </th>
                                            @foreach ($persReparto as $p)
                                                <th style="min-width:4.5rem" class="text-center">
                                                    <span title="{{ $p->nombre }}" class="cursor-help">{{ $p->iniciales }}</span>
                                                    <button type="button" wire:click="quitarColumnaAjuste('{{ $p->clave }}')" title="Quitar la columna de {{ $p->nombre }}" class="ml-1 text-red-700">✕</button>
                                                </th>
                                            @endforeach
                                            <th style="min-width:8rem">Meses</th><th>Activa</th><th></th></tr></thead>
                                        <tbody>
                                            @foreach ($ajustesReparto as $i => $a)
                                                <tr wire:key="ajrep-{{ $i }}">
                                                    <td><input type="text" wire:model="ajustesReparto.{{ $i }}.concepto" class="w-full px-2 py-1 text-xs border-gray-300 rounded" style="min-width:18rem"></td>
                                                    @foreach ($persReparto as $p)
                                                        <td><input type="text" inputmode="decimal" wire:model="ajustesReparto.{{ $i }}.importes.{{ $p->clave }}" class="w-full px-2 py-1 text-xs text-right border-gray-300 rounded"></td>
                                                    @endforeach
                                                    <td><input type="text" wire:model="ajustesReparto.{{ $i }}.meses" placeholder="todos" class="w-full px-2 py-1 text-xs border-gray-300 rounded"></td>
                                                    <td class="text-center"><input type="checkbox" wire:model="ajustesReparto.{{ $i }}.activo"></td>
                                                    <td><button type="button" wire:click="quitarAjusteReparto({{ $i }})" title="Quitar la línea" class="px-1 text-red-700">✕</button></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-4 mt-3">
                                        <button type="button" wire:click="anadirAjusteReparto" class="text-indigo-700 underline">+ Añadir línea</button>
                                        <button type="button" wire:click="guardarAjustesReparto" class="px-3 py-1 text-white bg-indigo-600 rounded-md hover:bg-indigo-700">💾 Guardar líneas</button>
                                        @if ($ajustesAviso)<span class="text-indigo-700">{{ $ajustesAviso }}</span>@endif
                                    </div>
                                </div>
                            @endif
                        </div>
                        @if ($ctl['ultima'] && ! $ctl['enCurso'])
                            @if ($ctl['ultima']->estado === 'ok')
                                <p class="mt-2" style="color:#047857">✓ {{ $ctl['ultima']->r['fichero'] ?? '' }} en <i>{{ $ctl['ultima']->r['carpeta'] ?? '' }}</i> · {{ $ctl['ultima']->r['resumen'] ?? '' }}
                                    <span class="text-gray-500">· {{ $ctl['ultima']->r['fecha'] ?? '' }}{{ ! empty($ctl['ultima']->r['pc']) ? ' · '.$ctl['ultima']->r['pc'] : '' }}</span>
                                    @if ($ctl['enlace']) · <a href="{{ $ctl['enlace'] }}" download class="text-indigo-700 underline">⬇ Descargar</a>@endif</p>
                                @if (! empty($ctl['ultima']->r['apartado']))<p class="text-gray-500">El anterior del mismo mes quedó como «{{ $ctl['ultima']->r['apartado'] }}».</p>@endif
                                @foreach (array_slice($ctl['ultima']->r['problemas'] ?? [], 0, 15) as $av)<p style="color:#b91c1c">⚠️ {{ $av }}</p>@endforeach
                                @foreach (array_slice($ctl['ultima']->r['avisos'] ?? [], 0, 15) as $av)<p style="color:#b45309">⚠️ {{ $av }}</p>@endforeach
                                @if (! empty($ctl['ultima']->r['correo']) && empty($ctl['ultima']->r['solo_envio']))<p class="font-semibold text-gray-800">✉ {{ $ctl['ultima']->r['correo'] }}</p>@endif
                                <p class="mt-1">
                                    <button type="button" wire:click="enviarControl" class="px-3 py-1 rounded-md border {{ $confirmarEnvioControl ? 'text-white bg-red-600 border-red-600' : 'text-indigo-700 border-indigo-300' }}">
                                        {{ $confirmarEnvioControl ? '¿Seguro? Pulsa otra vez: correo real a Susana con el control y el reparto' : '✉ Enviar a Susana el control y el reparto de '.$this->etiquetaMes($mesSuma) }}</button>
                                </p>
                            @else
                                <p class="mt-2" style="color:#b91c1c">⚠️ No se pudo generar{{ ! empty($ctl['ultima']->r['error']) ? ': '.$ctl['ultima']->r['error'] : ' (mira el aviso de tareas)' }}</p>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
            @if ($id === 'Balerga')
                @php($rem = $this->remesaEstado())
                <div wire:key="remesa-balerga" class="p-4 mt-4 bg-white border rounded-lg shadow tarjeta-ancha"
                     x-data="{
                         async guardar(url, nombre) {
                             if (! window.showSaveFilePicker) { window.location.href = url; return; }
                             try {
                                 const h = await window.showSaveFilePicker({ suggestedName: nombre, types: [{ description: 'Remesa SEPA XML', accept: { 'application/xml': ['.xml'] } }] });
                                 const w = await h.createWritable();
                                 await w.write(await (await fetch(url)).blob());
                                 await w.close();
                             } catch (e) { if (e.name !== 'AbortError') window.location.href = url; }
                         },
                     }">
                    <div class="flex flex-wrap items-center gap-3">
                        <h2 class="text-lg font-semibold text-gray-900">Remesa para el Banco Sabadell</h2>
                        <x-neteges-info>Fichero de adeudos SEPA CORE en formato SEPA XML (pain.008; el banco no admite el .txt del Cuaderno 19 a quien no es microempresa) con un recibo por inquilino domiciliado y el importe de su factura del último lote. Sale solo al terminar «Enviar correos (REAL)»; aquí puedes rehacerla (por ejemplo, con otra fecha de cobro). Los datos fijos de cada inquilino (IBAN, mandato, concepto) están en OneDrive\_Clientes\_Clientes_Info\Balerga Digital\Sepa. Una copia queda archivada en _Clientes\año\Balerga año\Domiciliaciones Balerga año\mes.</x-neteges-info>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 mt-2 text-sm">
                        <label class="flex items-center gap-2">Fecha de cobro
                            <input type="date" wire:model="remesaCobro" class="py-1 text-sm border-gray-300 rounded-md shadow-sm" title="Vacío = el día hábil siguiente a la fecha de las facturas">
                        </label>
                        <x-button.secondary wire:click="regenerarRemesa" wire:loading.attr="disabled" wire:target="regenerarRemesa">🔄 Regenerar remesa</x-button.secondary>
                        @if ($rem['enCurso'])<span class="text-amber-700">⏳ Generándola en un PC…</span>@endif
                        @if ($rem['enlace'])
                            <button type="button" x-on:click="guardar(@js($rem['enlace']), @js($rem['nombre']))"
                                    class="px-3 py-1.5 text-sm font-semibold text-white bg-indigo-600 rounded-md shadow hover:bg-indigo-700">💾 Guardar {{ $rem['nombre'] }} en…</button>
                        @endif
                    </div>
                    @if ($rem['texto'] !== '')
                        <pre class="p-3 mt-3 overflow-auto text-xs whitespace-pre-wrap rounded-md {{ $rem['ok'] ? 'bg-gray-50 text-gray-800' : 'bg-red-50 text-red-800' }}">{{ $rem['texto'] }}</pre>
                        <p class="mt-1 text-xs text-gray-500">Generada el {{ $rem['fecha'] }}. Comprueba la lista de arriba y sube el fichero al Sabadell.</p>
                    @elseif (! $rem['enCurso'])
                        <p class="mt-2 text-xs text-gray-500">Todavía no se ha generado ninguna desde esta pantalla.</p>
                    @endif
                </div>

                {{-- Informes de Balerga (antes solo en Proc.Mensuales; 1-dic-2026) --}}
                @if (rescue(fn () => (bool) auth()->user()?->can('proceso.pm.informes_balerga'), false))
                <div wire:key="informes-balerga" class="mt-4 overflow-hidden bg-white border rounded-lg shadow tarjeta-ancha" x-data="{ abierto: false }">
                    <div class="flex items-center gap-2 p-4 bg-gray-50">
                        <button type="button" x-on:click="abierto = ! abierto" class="flex items-center gap-2 text-left">
                            <span x-text="abierto ? '▾' : '▸'"></span>
                            <h2 class="text-lg font-semibold text-gray-900">Informes de Balerga</h2>
                        </button>
                        <x-neteges-info>@include('livewire.contabilidad._informes-balerga-info')</x-neteges-info>
                        <span class="text-xs text-gray-500">resumen mensual y P&amp;L trimestral para Albena</span>
                    </div>
                    <div x-show="abierto" x-cloak class="p-4">
                        @livewire('contabilidad.informes-balerga', ['embebido' => true], key('informes-balerga-en-facturacion'))
                    </div>
                </div>
                @endif
            @endif
        @endforeach

        {{-- Genérico: facturas de cualquier proveedor (separar_generico.py), sin correo --}}
        @php($g = $generico)
        @if ($proceso === 'Generico')
        @php($genAncha = $this->genericoPermitido && $g['fase'] !== 'vacio')
        <div wire:key="cliente-Generico" class="p-4 bg-white border rounded-lg shadow tarjeta-ancha"
             x-data="genericoCarpeta()" style="--izq:clamp(40rem, 62%, 66rem)">
        <div class="fila-tarjeta">
        <div class="col-izq">
            <p class="mb-3 text-xs text-gray-500">
                Uno o muchos ficheros (PDF o fotos jpg/png…; también escaneados: se leen con OCR).
                Sale un PDF por factura, con proveedor y número en el nombre.
            </p>

            @if (! $this->genericoPermitido)
                <p class="text-xs text-amber-600">⚠️ No disponible en este servidor.</p>
            @elseif ($g['fase'] === 'vacio')
                <label class="block mb-1 text-xs font-medium text-gray-600">Cliente (a quien van las facturas) <span class="text-emerald-700">· recomendado</span>
                    <span class="inline-flex items-center justify-center w-4 h-4 ml-1 font-bold text-indigo-700 border border-indigo-300 rounded-full cursor-help align-middle" style="font-size:10px"
                          title="Sale de Entidades (nombre + NIF) y nunca se propone como proveedor. Al elegir la carpeta o los ficheros se rellena solo si su nombre lo deja claro («Sunbelt 2026»).">i</span></label>
                <input type="text" wire:model.blur="genericoCliente" list="gen-entidades" placeholder="Elígelo de Entidades (escribe para buscar)"
                       class="block w-full mb-1 text-sm border-gray-300 rounded-md shadow-sm">
                <datalist id="gen-entidades" wire:ignore>
                    @foreach (array_keys($this->entidadesCliente) as $opcion)
                        <option value="{{ $opcion }}"></option>
                    @endforeach
                </datalist>
                @if ($genericoCliente === '')
                    <p class="mb-1 text-xs text-amber-600">⚠️ Mejor elegirlo: sin cliente, se adivina (la empresa que más se repite) y puede
                        confundirlo con el proveedor si todas las facturas son del mismo.</p>
                @elseif (! isset($this->entidadesCliente[$genericoCliente]))
                    <p class="mb-1 text-xs text-amber-600">⚠️ No está en Entidades: elígelo de la lista para que use también su NIF
                        (así lo reconoce aunque el OCR lea mal el nombre).</p>
                @elseif ($genericoClienteOrigen !== '')
                    <p class="mb-1 text-xs text-emerald-700">✔ Propuesto por {{ $genericoClienteOrigen }}. Si no es, cámbialo.</p>
                @endif
                <div class="mb-3"></div>

                <label class="block mb-2 text-xs font-medium text-gray-600">Facturas (PDF o imágenes; una, varias o toda la carpeta)</label>
                <template x-if="soportado">
                    <div>
                        <div class="flex items-center gap-2">
                            <x-button.secondary x-on:click="elegirCarpeta()" title="Renombra los PDF en su sitio (Chrome/Edge piden permiso para editar la carpeta)">📁 Elegir carpeta…</x-button.secondary>
                            <span class="text-xs text-gray-400" x-show="! carpeta && ! sueltos">o</span>
                            <span x-show="! carpeta && ! sueltos">
                                <x-subir-fichero multiple accept="application/pdf,.pdf,image/*" texto="Subir PDF o imágenes"
                                    :elegido="count($archivosGenerico) === 1 ? $archivosGenerico[0]['nombre'] : (count($archivosGenerico) > 1 ? count($archivosGenerico).' ficheros' : null)"
                                    :quitar="count($archivosGenerico) === 1 ? '$wire.quitarArchivoGenerico(0)' : null"
                                    :title="count($archivosGenerico) === 1 ? $archivosGenerico[0]['nombre'] : (count($archivosGenerico) > 1 ? implode(' · ', array_column($archivosGenerico, 'nombre')) : 'Desde cualquier carpeta (también las que Chrome no deja abrir)')"
                                    x-on:change="subirSueltos($event.target.files); $event.target.value = ''" />
                            </span>
                            {{-- 1-nov-2026: quitado «Elegir ficheros…» (showOpenFilePicker): lo cubre «Subir PDF o imágenes». --}}
                            <button type="button" x-on:click="ayuda = ! ayuda" class="text-lg font-bold text-indigo-700" title="¿Por qué no se pueden arrastrar?">*</button>
                        </div>
                        <div x-show="ayuda" x-cloak class="p-2 mt-2 text-xs text-gray-700 border border-indigo-200 rounded bg-indigo-50">
                            <strong>¿Por qué no se pueden arrastrar?</strong> Al arrastrar (o elegir con el botón normal de
                            subir ficheros) el navegador solo le da a la página una <em>copia</em> de cada fichero: ni sabe en
                            qué carpeta estaba ni puede escribir en ella, así que no se podrían renombrar allí. Eligiendo la
                            carpeta, Chrome/Edge piden permiso para editarla y así los PDF se renombran en su sitio.
                            Con arrastrar solo se podría descargar un .zip.
                        </div>
                        <template x-if="carpeta || sueltos">
                            <div class="mt-2">
                                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-600">
                                    <span><span x-show="carpeta">📁 <strong x-text="carpeta"></strong> · </span><span x-show="sueltos && ! carpeta">📄 Ficheros sueltos · </span><span x-text="marcados.length + ' de ' + ficheros.length + ' marcados'"></span></span>
                                    <button type="button" x-on:click="marcar(true)" class="text-indigo-700 hover:underline">todos</button>
                                    <button type="button" x-on:click="marcar(false)" class="text-indigo-700 hover:underline">ninguno</button>
                                </div>
                                <div class="mt-1 overflow-auto border rounded" style="max-height:18rem">
                                    <template x-for="f in ficheros" :key="f.nombre">
                                        <label class="flex items-center gap-2 px-2 py-1 text-xs border-b cursor-pointer last:border-b-0">
                                            <input type="checkbox" x-model="f.marcado" class="border-gray-300 rounded">
                                            <span class="text-gray-700 break-all" x-text="f.nombre"></span>
                                        </label>
                                    </template>
                                    <p x-show="! ficheros.length" class="px-2 py-2 text-xs text-gray-400">No hay PDF ni imágenes en esta carpeta.</p>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
                <template x-if="! soportado">
                    <p class="mt-1 mb-1 text-xs text-amber-700">Este navegador no deja escribir en tus carpetas (usa Chrome o Edge para renombrar en su sitio). Aquí el resultado sale en un .zip.</p>
                </template>
                {{-- Subir copias: sin File System Access API, o carpetas que Chrome bloquea (C:\ProgramData,
                     Archivos de programa, AppData...). El resultado va solo en el .zip. --}}
                <div class="mt-2" x-show="! carpeta && ! sueltos">
                    <div class="flex flex-wrap items-center text-xs text-gray-600 gap-x-3 gap-y-1" x-show="! soportado">
                        <x-subir-fichero multiple accept="application/pdf,.pdf,image/*" texto="Subir PDF o imágenes"
                            x-on:change="subirSueltos($event.target.files); $event.target.value = ''" />
                    </div>
                    @if (count($archivosGenerico) > 1)
                        <div class="mt-2 overflow-auto border rounded" style="max-height:16rem">
                            @foreach ($archivosGenerico as $i => $a)
                                <div wire:key="gen-arch-{{ $i }}-{{ md5($a['ruta']) }}" class="flex items-center justify-between gap-2 px-2 py-1 text-xs border-b last:border-b-0">
                                    <span class="text-gray-700 break-all">{{ $a['nombre'] }}</span>
                                    <button type="button" wire:click="quitarArchivoGenerico({{ $i }})" class="text-gray-400 hover:text-red-600" title="Quitar">✕</button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
                @error('nuevoArchivoGenerico')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror

                <div class="mt-4">
                    <p class="mb-1 text-xs font-medium text-gray-600">Formato del nombre</p>
                    <div class="grid gap-2 sm:grid-cols-2" style="max-width:36rem">
                        @foreach ([['proveedor', 'Proveedor primero', 'Facturas recibidas', 'Xatelite Fra 123.pdf'], ['numero', 'Número primero', 'Facturas emitidas', '26 00014 SUNBELT_… Julio.pdf']] as [$v, $tit, $sub, $ej])
                            <label class="flex items-start gap-2 p-2 border rounded-md cursor-pointer {{ $genericoFormato === $v ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50' }}">
                                <input type="radio" wire:model.live="genericoFormato" value="{{ $v }}" class="mt-0.5 border-gray-300">
                                <span class="text-xs leading-tight">
                                    <span class="block font-semibold text-gray-800">{{ $tit }} <span class="font-normal text-gray-500">· {{ $sub }}</span></span>
                                    <span class="block mt-0.5 font-mono text-gray-500">{{ $ej }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @if ($genericoFormato === 'numero')
                        <p class="mt-1 text-xs text-gray-500" style="max-width:36rem">Número de factura y detrás el nombre original tal cual (si no lo hay, el cliente de la tabla). Abonos: «Abo» tras el número.</p>
                    @endif
                </div>
                <div class="flex items-center gap-3 mt-4">
                    <x-button.primary x-on:click="analizar()" x-bind:disabled="ocupado">
                        <span x-show="! ocupado">Fase 1 · Analizar</span>
                        <span x-show="ocupado" x-cloak>⏳ Trabajando…</span>
                    </x-button.primary>
                    <span class="text-xs text-gray-500" x-text="estado"></span>
                </div>
            @else
                <div class="p-2 mb-3 text-xs border rounded bg-gray-50 text-gray-700">
                    <div>📄 <span class="font-medium">{{ $g['nombreOriginal'] }}</span></div>
                    @if ($g['destinatario'])
                        <div class="mt-1 text-gray-500">Destinatario (no se usa como proveedor): {{ $g['destinatario'] }}</div>
                    @endif
                    <div class="mt-1">
                        @if ($g['fase'] === 'analizado')
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-yellow-100 text-yellow-800">Analizado, revisa la tabla</span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-green-100 text-green-800">PDFs generados</span>
                        @endif
                    </div>
                    @if (! empty($resultados['Generico']))
                        <div class="flex flex-col mt-2 gap-y-1">
                            @foreach ($resultados['Generico'] as $r)
                                <x-contabilidad.resultado-fichero :r="$r" />
                            @endforeach
                        </div>
                    @endif
                </div>

                <p class="mb-1 text-xs text-gray-500">
                    Las filas con el mismo <b>Grupo</b> salen en un solo PDF (por defecto, las seguidas con el mismo número y proveedor): para unir
                    páginas que no se han detectado, pon el mismo número de grupo; para separar, uno distinto. Arrastra ⠿ para cambiar el orden. Corrige lo que el OCR haya leído mal.
                    Clic en una fila para ver su página en grande a la derecha; ↻ la gira 90° (las torcidas ya vienen giradas).
                </p>
                <div class="mb-3 overflow-auto border rounded" style="max-height:calc(100vh - 16rem)">
                    <table class="min-w-full text-xs divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-1 py-1"></th>
                                <th class="px-1 py-1 text-left">Pág.</th>
                                <th class="px-1 py-1 text-left" title="Mismo grupo = mismo PDF">Grupo</th>
                                <th class="px-1 py-1"></th>
                                <th class="px-1 py-1 text-left">Tipo</th>
                                <th class="px-1 py-1 text-left">Proveedor</th>
                                <th class="px-1 py-1 text-left">Número</th>
                                <th class="px-1 py-1 text-left">Nombre final</th>
                                <th class="px-1 py-1"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @php($grupoRepetido = array_map(fn ($n) => $n > 1, array_count_values(array_column($genericoPaginas, 'grupo'))))
                            @foreach ($genericoPaginas as $i => $f)
                                @if (count($archivosGenerico) > 1 && ($f['archivo'] ?? '') !== ($genericoPaginas[$i - 1]['archivo'] ?? null))
                                    <tr wire:key="gen-arch-cab-{{ $i }}"><td colspan="8" class="px-1 pt-2 pb-1 text-xs font-semibold text-gray-600 bg-gray-50">📄 {{ $f['archivo'] ?? '' }}</td></tr>
                                @endif
                                <tr wire:key="gen-pag-{{ $f['pagina'] }}" x-on:click="sel = {{ $i }}" x-on:focusin="sel = {{ $i }}"
                                    :style="(sel === {{ $i }} ? 'background:#e0e7ff;' : '') + (arrastrando !== null && sobre === {{ $i }} && arrastrando !== {{ $i }} ? 'box-shadow:inset 0 3px 0 #4f46e5;' : '')" style="cursor:pointer"
                                    x-on:dragover.prevent="$event.dataTransfer.dropEffect = 'move'; sobre = {{ $i }}" x-on:drop.prevent="if (arrastrando !== null && arrastrando !== {{ $i }}) { $wire.moverPagina(arrastrando, {{ $i }}); sel = {{ $i }}; } arrastrando = null">
                                    <td class="px-1 py-1 text-gray-400 select-none" style="cursor:grab" draggable="true" title="Arrastra para cambiar el orden"
                                        x-on:dragstart="$event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', '{{ $i }}'); $event.dataTransfer.setDragImage($el.parentElement, 0, 0); arrastrando = {{ $i }}"
                                        x-on:dragend="arrastrando = null; sobre = null">⠿</td>
                                    <td class="px-1 py-1 text-gray-500">{{ $f['pagina'] }}</td>
                                    <td class="px-1 py-1">
                                        <input type="number" min="1" wire:model.blur="genericoPaginas.{{ $i }}.grupo" style="width:3.5rem"
                                               title="Mismo número de grupo = se juntan en un solo PDF"
                                               class="py-0.5 px-1 text-xs border-gray-300 rounded {{ $grupoRepetido[$f['grupo'] ?? 0] ?? false ? 'bg-indigo-100 font-semibold' : '' }}">
                                    </td>
                                    <td class="px-1 py-1">
                                        @if ($g['id'])
                                            {{-- La miniatura es de la página tal cual viene; se gira aquí con el giro que se aplicará --}}
                                            @php($mini = route('contabilidad.facturacion-pdf.miniatura', [$g['id'], $f['pagina']]))
                                            @php($giro = (int) ($f['giro'] ?? 0))
                                            <div style="width:4rem; height:4rem; display:flex; align-items:center; justify-content:center">
                                                <img src="{{ $mini }}" alt="Página {{ $f['pagina'] }}" loading="lazy"
                                                     style="max-width:4rem; max-height:4rem; transform:rotate({{ $giro }}deg); border:1px solid #d1d5db; background:#fff">
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-1 py-1">
                                        <select wire:model.live="genericoPaginas.{{ $i }}.tipo" class="py-0.5 pl-1 pr-6 text-xs border-gray-300 rounded">
                                            <option value="Fra">Fra</option>
                                            <option value="Abo">Abo</option>
                                            <option value="Pre">Pre</option>
                                            <option value="Prof">Proforma</option>
                                        </select>
                                    </td>
                                    <td class="px-1 py-1">
                                        <input type="text" wire:model.blur="genericoPaginas.{{ $i }}.proveedor"
                                               style="min-width:8rem" class="w-full py-0.5 px-1 text-xs border-gray-300 rounded {{ trim($f['proveedor'] ?? '') === '' ? 'bg-red-50' : '' }}">
                                    </td>
                                    <td class="px-1 py-1">
                                        <input type="text" wire:model.blur="genericoPaginas.{{ $i }}.numero"
                                               style="min-width:6rem" class="w-full py-0.5 px-1 text-xs border-gray-300 rounded {{ trim($f['numero'] ?? '') === '' ? 'bg-red-50' : '' }}">
                                    </td>
                                    @php($nomFinal = $genericoNombres[(string) ($f['pagina'] ?? '')] ?? '')
                                    <td class="px-1 py-1 text-xs {{ str_starts_with($nomFinal, '↑') ? 'text-gray-400 italic' : 'font-mono text-gray-700' }} whitespace-nowrap" title="{{ $nomFinal }}">{{ $nomFinal }}</td>
                                    <td class="px-1 py-1 whitespace-nowrap">
                                        <button type="button" wire:click="girarPagina({{ $i }})"
                                                class="text-gray-400 hover:text-gray-700" title="Girar 90° (se aplica al generar los PDF)">↻</button>
                                        <button type="button" x-on:click.stop="if ({{ $i }} > 0) { $wire.moverPagina({{ $i }}, {{ $i - 1 }}); sel = {{ $i - 1 }}; }"
                                                class="text-gray-400 hover:text-gray-700" title="Subir una posición">▲</button>
                                        <button type="button" x-on:click.stop="if ({{ $i }} < {{ count($genericoPaginas) - 1 }}) { $wire.moverPagina({{ $i }}, {{ $i + 1 }}); sel = {{ $i + 1 }}; }"
                                                class="text-gray-400 hover:text-gray-700" title="Bajar una posición">▼</button>
                                        @if ($i > 0)
                                            <button type="button" wire:click="igualQueAnterior({{ $i }})"
                                                    class="text-gray-400 hover:text-gray-700" title="Igual que la anterior (misma factura)">↑=</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <label class="flex items-center gap-2 mb-2 text-xs text-gray-700" @if ($genericoFormato === 'numero') style="display:none" @endif>
                    <input type="checkbox" wire:model="genericoNombreOriginal" class="border-gray-300 rounded">
                    Poner el nombre original detrás (<span class="font-mono">Proveedor Fra 123 - nombre original.pdf</span>)
                </label>
                <label class="flex items-center gap-2 mb-2 text-xs text-gray-700" x-show="hayCarpeta() || sueltos">
                    <input type="checkbox" wire:model="genericoNoMover" class="border-gray-300 rounded">
                    No mover los originales (se quedan donde están, en todos los marcados; no van a «originales»)
                </label>
                <div class="flex flex-wrap gap-2">
                    <x-button.primary x-on:click="generar()" x-bind:disabled="ocupado">
                        <span x-show="! ocupado" x-text="hayCarpeta() || sueltos ? 'Fase 2 · Generar y renombrar en la carpeta' : 'Fase 2 · Generar PDFs'"></span>
                        <span x-show="ocupado" x-cloak>⏳ Trabajando…</span>
                    </x-button.primary>
                    @if ($g['fase'] === 'generado')
                        <x-button.secondary x-show="soportado && ultimo.length" x-cloak x-on:click="guardarTodas()" x-bind:disabled="ocupado" title="Escribe todos los PDF, ya con su nombre, en la carpeta que elijas (sin .zip)">💾 Guardar todas en una carpeta…</x-button.secondary>
                    @endif
                    @if ($g['fase'] === 'generado' && $g['zip'])
                        <x-button.secondary wire:click="descargarZipGenerico">⬇️ Descargar .zip</x-button.secondary>
                    @endif
                    @if ($g['fase'] === 'generado')
                        <x-button.secondary wire:click="abrirCorreoGenerico">📧 Enviar por correo…</x-button.secondary>
                    @endif
                    @if ($g['fase'] === 'generado' && count($this->clientesOcr))
                        <span class="flex items-center gap-1">
                            <select wire:model="genericoOcr" class="py-1 text-xs border-gray-300 rounded-md">
                                <option value="">Facturas OCR de…</option>
                                @foreach (array_keys($this->clientesOcr) as $co)<option value="{{ $co }}">{{ $co }}</option>@endforeach
                            </select>
                            <x-button.secondary wire:click="pasarAFacturasOcr">📥 Pasar a Facturas OCR</x-button.secondary>
                        </span>
                    @endif
                    <x-button.secondary
                        wire:click="empezarDeNuevoGenerico" x-on:click="limpiar()"
                        wire:loading.attr="disabled"
                        wire:target="empezarDeNuevoGenerico"
                    >
                        Empezar de nuevo
                    </x-button.secondary>
                </div>
                @if ($avisoOcr !== '')<p class="mt-2 text-xs text-gray-700">{{ $avisoOcr }}</p>@endif
                @if ($g['fase'] === 'generado' && $genMailAbierto)
                    <div class="p-3 mt-3 text-xs border border-indigo-200 rounded-md bg-indigo-50" style="max-width:44rem">
                        <p class="mb-2 font-semibold text-gray-700">📧 Un solo correo con todos los PDF generados ({{ count($genericoNombres ? array_filter($genericoNombres, fn ($n) => ! str_starts_with($n, '↑')) : []) }})</p>
                        <div class="grid gap-1 mb-2" style="grid-template-columns:4.5rem 1fr">
                            <label class="pt-1 text-gray-600">Para</label>
                            <input type="text" wire:model.blur="genMailPara" class="py-1 text-xs border-gray-300 rounded" placeholder="correo@cliente.com (varios con ;)">
                            <label class="pt-1 text-gray-600">CC</label>
                            <input type="text" wire:model.blur="genMailCc" class="py-1 text-xs border-gray-300 rounded">
                            <label class="pt-1 text-gray-600">Asunto</label>
                            <input type="text" wire:model.blur="genMailAsunto" class="py-1 text-xs border-gray-300 rounded">
                            <label class="pt-1 text-gray-600">Texto</label>
                            <textarea wire:model.blur="genMailTexto" rows="8" class="text-xs border-gray-300 rounded"></textarea>
                        </div>
                        <p class="mb-2 text-gray-500">Sale desde tu buzón ({{ auth()->user()->email }}) con el logo de Suma. Adjuntos: {{ implode(' · ', array_filter($genericoNombres, fn ($n) => ! str_starts_with($n, '↑'))) }}</p>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($genMailArmado > time() - 120)
                                <button type="button" wire:click="enviarCorreoGenerico" wire:loading.attr="disabled" class="px-3 py-1 text-xs font-semibold text-white rounded shadow" style="background:#dc2626">⚠️ Confirmar envío REAL</button>
                                <x-button.secondary wire:click="$set('genMailArmado', 0)">Cancelar</x-button.secondary>
                            @else
                                <x-button.primary wire:click="enviarCorreoGenerico" wire:loading.attr="disabled">Enviar</x-button.primary>
                                <x-button.secondary wire:click="$set('genMailAbierto', false)">Cerrar</x-button.secondary>
                            @endif
                            <span wire:loading wire:target="enviarCorreoGenerico">⏳ Enviando…</span>
                            @if ($genMailMsg !== '')<span class="{{ str_starts_with($genMailMsg, '✔') ? 'text-emerald-700' : 'text-red-700' }}">{{ $genMailMsg }}</span>@endif
                        </div>
                    </div>
                @endif
                <p class="mt-2 text-xs text-gray-600" x-show="estado" x-text="estado"></p>
                <p class="mt-2 text-xs text-gray-500" x-show="hayCarpeta() || sueltos">
                    En la carpeta: los PDF que salen enteros y sin girar solo se renombran; los que se parten, giran o
                    son imágenes se escriben nuevos y el original va a la subcarpeta <strong>originales</strong>.
                    <span x-show="sueltos && ! hayCarpeta()">Con ficheros sueltos, al generar se abre su carpeta: pulsa
                    «Seleccionar carpeta» y acepta el permiso de edición (si no, solo sale el .zip).</span>
                </p>
            @endif
        </div>{{-- /col-izq --}}
        @if ($genAncha && $g['id'])
            {{-- Página seleccionada en grande, con el alto de la pantalla y el giro que se aplicará --}}
            <div class="col-der">
                <div class="visor">
                    @foreach ($genericoPaginas as $i => $f)
                        @php($giro = (int) ($f['giro'] ?? 0))
                        {{-- Imagen al instante; en cuanto PDF.js pinta la página se cambia por el PDF con texto seleccionable --}}
                        <div wire:key="gen-grande-{{ $f['pagina'] }}" x-show="sel === {{ $i }}" x-cloak data-giro="{{ $giro % 360 }}"
                             x-data="paginaPdf('{{ route('contabilidad.facturacion-pdf.master', $g['id']) }}', {{ (int) $f['pagina'] }})"
                             x-effect="if (sel === {{ $i }}) $nextTick(() => pintar())">
                            <img loading="lazy" x-show="! hecho"
                                 src="{{ route('contabilidad.facturacion-pdf.miniatura', [$g['id'], $f['pagina']]) }}" alt="Página {{ $f['pagina'] }}"
                                 style="background:#fff; box-shadow:0 4px 16px rgba(0,0,0,.2); transform:rotate({{ $giro }}deg);
                                        {{ $giro % 180 ? 'max-width:100cqh; max-height:100cqw' : 'max-width:100cqw; max-height:100cqh' }}">
                            <div class="gen-pag" x-ref="destino" wire:ignore x-show="hecho" x-cloak></div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-1 text-xs text-center text-gray-500" x-text="'Página ' + (sel + 1) + ' de {{ count($genericoPaginas) }}'"></p>
            </div>
        @endif
        </div>{{-- /fila-tarjeta --}}
        </div>
        @endif
    </div>


    @include('livewire.contabilidad._salida', ['salida' => $solo !== '' ? \App\Support\ResumenSalida::de($salida) : $salida])
    </div>
</div>
