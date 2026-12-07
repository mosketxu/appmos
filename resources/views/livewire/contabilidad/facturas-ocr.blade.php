<div class=""
    x-data="{ avisos: [],
        {{-- Historial del navegador: abrir una factura añade UNA entrada (pasar a otra la sustituye) y «atrás» (o el botón del ratón) vuelve al listado --}}
        historia(id) {
            if (id) {
                history.state && history.state.focr ? history.replaceState({ focr: id }, '') : history.pushState({ focr: id }, '');
            } else if (history.state && history.state.focr) {
                history.back();
            }
        } }"
    x-on:proceso-terminado.window="avisos.push({ id: Date.now() + '-' + Math.random(), mensaje: $event.detail.mensaje })"
    x-on:focr-historia.window="historia($event.detail.id || '')"
    x-on:focr-abierta.window="setTimeout(() => window.focrFoco && window.focrFoco(), 120)"
    {{-- Atajos con la factura abierta: Ctrl+Intro valida, Alt+Intro rechaza. Ninguno lo usan Chrome, Edge ni Firefox dentro de la página
         (AltGr = Ctrl+Alt en teclado español: se ignora). Antes se sale del campo para que se guarde lo que se estaba escribiendo --}}
    x-on:keydown.window="
        if ($event.key !== 'Enter' || $event.shiftKey || $event.metaKey || ($event.ctrlKey === $event.altKey)) return;
        const b = document.querySelector('[data-atajo=\'' + ($event.ctrlKey ? 'validar' : 'rechazar') + '\']');
        if (! b) return;
        $event.preventDefault();
        if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur();
        setTimeout(() => b.click(), 120);
    "
    x-on:popstate.window="const e = $event.state; if (e && e.focr) { if ($wire.sel !== e.focr) $wire.abrir(e.focr) } else if ($wire.sel) { $wire.cerrar() }"
>
    {{-- Estilos propios: el app.css de Tailwind 2 está compilado y purgado --}}
    <style>
        .focr-card { background:#fff; border:1px solid #e5e7eb; border-radius:.5rem; box-shadow:0 1px 2px rgba(0,0,0,.05); }
        /* Web: arriba, dos columnas: IVA/periodo/ficheros base a la izquierda y las facturas subidas (con scroll) a la derecha */
        .focr-pag { display:grid; grid-template-columns:minmax(0,1fr) 27rem; grid-template-areas:"izq der" "lista der"; grid-template-rows:auto 1fr; gap:1rem; align-items:start; }
        .focr-pag.comprimida { grid-template-columns:minmax(0,1fr) 13rem; grid-template-areas:"izq der" "lista lista"; }
        .focr-pag.comprimida .focr-der { align-self:start; }
        @media (max-width:1100px) { .focr-pag, .focr-pag.comprimida { grid-template-columns:minmax(0,1fr); grid-template-areas:"izq" "der" "lista"; grid-template-rows:auto; } }
        .focr-izq { display:flex; flex-direction:column; gap:.75rem; min-width:0; }
        .focr-der { display:flex; flex-direction:column; min-width:0; }
        .focr-der-cuerpo { display:flex; flex-direction:column; flex:1 1 auto; min-height:0; }
        .focr-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:.75rem 1rem; }
        .focr-lbl { display:block; font-size:.75rem; font-weight:600; color:#4b5563; margin-bottom:.15rem; }
        .focr-in { width:100%; font-size:.875rem; border:1px solid #d1d5db; border-radius:.375rem; padding:.3rem .5rem; background:#fff; }
        .focr-in.ok { border-color:#34d399; background:#f0fdf4; }
        .focr-in.revisar { border-color:#f59e0b; background:#fffbeb; }
        .focr-in.falta { border-color:#ef4444; background:#fef2f2; }
        .focr-btn { display:inline-flex; align-items:center; gap:.35rem; padding:.4rem .8rem; border-radius:.375rem; font-size:.875rem; font-weight:600; border:1px solid transparent; cursor:pointer; }
        .focr-btn:disabled { opacity:.5; cursor:not-allowed; }
        .b-indigo { background:#4f46e5; color:#fff; } .b-indigo:hover { background:#4338ca; }
        .b-verde { background:#059669; color:#fff; } .b-verde:hover { background:#047857; }
        .b-rojo { background:#fff; color:#b91c1c; border-color:#fca5a5; } .b-rojo:hover { background:#fef2f2; }
        .b-gris { background:#fff; color:#374151; border-color:#d1d5db; } .b-gris:hover { background:#f9fafb; }
        .focr-tabla { width:100%; font-size:.8125rem; border-collapse:collapse; }
        .focr-tabla th { text-align:left; font-weight:600; color:#6b7280; background:#f9fafb; padding:.4rem .5rem; border-bottom:1px solid #e5e7eb; position:sticky; top:0; }
        /* Fila de botones/filtros de cada pestaña del listado: se queda arriba al desplazarse (la caja de la lista tiene su propio scroll) */
        .focr-barra-fija { position:sticky; top:0; z-index:6; background:#fff; }
        .focr-card .focr-tabla th { top:var(--focr-barra, 0px); }   /* la cabecera de la tabla se pega justo debajo de la barra fija (altura medida abajo) */
        .focr-cut { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .focr-sub { font-weight:400; font-size:.65rem; color:#9ca3af; white-space:nowrap; }
        .focr-tabla td { padding:.35rem .5rem; border-bottom:1px solid #f3f4f6; vertical-align:top; }
        .focr-tabla tr.clic:hover td { background:#eef2ff; cursor:pointer; }
        .focr-chip { display:inline-block; padding:0 .4rem; border-radius:9999px; font-size:.7rem; font-weight:600; line-height:1.3rem; }
        .c-ok { background:#d1fae5; color:#065f46; } .c-revisar { background:#fef3c7; color:#92400e; } .c-falta { background:#fee2e2; color:#991b1b; }
        .c-gris { background:#f3f4f6; color:#4b5563; }
        .focr-tabs { display:flex; gap:2px; border-bottom:1px solid #d1d5db; }
        .focr-tabs button { padding:.45rem 1rem; font-size:.875rem; font-weight:600; color:#6b7280; border:1px solid transparent; border-bottom:0; border-radius:.375rem .375rem 0 0; }
        .focr-tabs button.on { background:#fff; color:#047857; border-color:#d1d5db; margin-bottom:-1px; box-shadow:inset 0 3px 0 #059669; }
        /* Revisión a pantalla completa: PDF lo más grande posible y los datos a la derecha */
        .focr-rev { position:fixed; inset:0; z-index:60; background:#111827; display:flex; flex-direction:column; }
        .focr-rev-bar { display:flex; align-items:center; gap:.6rem; padding:.4rem .75rem; background:#1f2937; color:#e5e7eb; font-size:.85rem; }
        .focr-rev-body { flex:1; display:flex; min-height:0; }
        .focr-rev-pdf { flex:1; min-width:0; background:#374151; }
        .focr-rev-pdf { display:flex; flex-direction:column; }
        .focr-pdfbar { display:flex; align-items:center; gap:.35rem; padding:.3rem .5rem; background:#374151; color:#e5e7eb; font-size:.8rem; }
        .focr-pdfbar button { background:#4b5563; color:#fff; border-radius:.25rem; padding:.1rem .5rem; }
        .focr-pdfbar button:hover { background:#6b7280; }
        .focr-pags { flex:1; overflow:auto; padding:.75rem; }
        .focr-pag { position:relative; margin:0 auto .75rem; box-shadow:0 2px 8px rgba(0,0,0,.5); background:#fff; }
        .focr-pag canvas { display:block; }
        .focr-rev-form .focr-in { padding:.15rem .4rem; font-size:.8rem; }
        .focr-rev-form .focr-lbl { font-size:.66rem; margin-bottom:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
        .focr-rev-form .g4 { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); gap:.3rem .45rem; }
        .focr-avisos { font-size:.72rem; line-height:1.25; max-height:4.6rem; overflow-y:auto; padding:.3rem .5rem; margin-bottom:.4rem; border:1px solid #fcd34d; border-radius:.3rem; background:#fffbeb; color:#78350f; }
        .focr-imp { width:100%; margin-top:.3rem; border-collapse:separate; border-spacing:.35rem .15rem; font-size:.72rem; }
        .focr-imp th { font-size:.66rem; font-weight:600; color:#4b5563; text-align:left; }
        .focr-imp td:first-child { color:#6b7280; width:1.6rem; }
        .focr-imp td:last-child { width:3.4rem; }
        .focr-imp .focr-in { text-align:right; }
        .focr-nocuadra { margin-bottom:.45rem; padding:.45rem .6rem; border:3px solid #dc2626; border-radius:.4rem; background:#fee2e2; color:#7f1d1d; font-weight:700; font-size:.8rem; line-height:1.35; animation:focr-parpadeo 1s ease-in-out 3; }
        @keyframes focr-parpadeo { 50% { background:#fca5a5; } }
        @keyframes focr-paginas { 50% { background:#fef08a; color:#713f12; } }
        .focr-in.mal { border:2px solid #dc2626 !important; background:#fee2e2 !important; }
        .focr-busc { position:relative; }
        .focr-flecha { position:absolute; right:.3rem; top:.35rem; color:#6b7280; font-size:.8rem; }
        .focr-lista { position:absolute; z-index:5; left:0; right:0; top:100%; max-height:300px; overflow-y:auto; background:#fff; border:1px solid #d1d5db; border-radius:.375rem; box-shadow:0 6px 16px rgba(0,0,0,.15); font-size:.8rem; }
        .focr-lista div { padding:.25rem .5rem; cursor:pointer; }
        .focr-lista div.on, .focr-lista div:hover { background:#eef2ff; }
        .textLayer { position:absolute; inset:0; overflow:hidden; line-height:1; text-align:initial; }
        .textLayer span, .textLayer br { color:transparent; position:absolute; white-space:pre; cursor:text; transform-origin:0% 0%; }
        .textLayer ::selection { background:rgba(59,130,246,.35); }
        .focr-caja { position:absolute; border:2px solid #f59e0b; background:rgba(245,158,11,.15); pointer-events:none; }
        /* La barra Validar/Rechazar queda pegada abajo: si al corregir un importe desaparece el aviso «no cuadra», no se mueve y el clic no se pierde */
        .focr-rev-form { display:flex; flex-direction:column; }
        .focr-rev-form > * { flex-shrink:0; }
        /* En pantallas medianas los botones no caben en una fila: bajan a la siguiente en vez de quedar fuera (11-nov) */
        .focr-acciones { flex-wrap:wrap; row-gap:.4rem; margin-top:auto; position:sticky; bottom:-.75rem; padding:.55rem 0 .75rem; background:#f9fafb; box-shadow:0 -6px 8px -6px rgba(0,0,0,.18); }
        .focr-acciones .focr-btn { padding:.35rem .95rem; font-size:.8rem; justify-content:center; }
        .focr-acciones .focr-btn.acc-validar { min-width:min(14rem, 100%); }
        @media (min-width:1280px) { .focr-acciones .focr-btn { padding-top:.85rem; padding-bottom:.85rem; } .focr-acciones .focr-in { padding-top:.6rem; padding-bottom:.6rem; } }
        .focr-rev-form { flex:0 0 var(--focr-form-ancho, 45%); min-width:300px; background:#f9fafb; overflow-y:auto; padding:.75rem; border-left:1px solid #374151; }
        /* Pantallas anchas (apaisadas): mitad y mitad; en las normales 55/45 */
        @media (min-width:1600px) { .focr-rev-form { flex-basis:var(--focr-form-ancho, 50%); } }
        /* Barra para arrastrar y repartir el ancho entre el visor del PDF y los datos (se recuerda; doble clic = volver al reparto de siempre) */
        .focr-divisor { flex:0 0 9px; cursor:col-resize; background:#4b5563; position:relative; touch-action:none; }
        .focr-divisor::after { content:''; position:absolute; top:50%; left:2px; width:5px; height:44px; margin-top:-22px; border-left:1px solid #9ca3af; border-right:1px solid #9ca3af; box-sizing:border-box; }
        .focr-divisor:hover, .focr-divisor.arrastrando { background:#6366f1; }
        .focr-rev-form .fila { display:grid; grid-template-columns:1fr 1fr; gap:.5rem; margin-bottom:.5rem; }
        .focr-rev-form .fila3 { display:grid; grid-template-columns:1fr 1fr 1fr auto; gap:.35rem; margin-bottom:.35rem; align-items:end; }
        .focr-sec { font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:#6b7280; margin:.75rem 0 .35rem; }
    </style>

    <script>
        /* Fin de la lectura de la carpeta (puede tardar minutos): pitido, aviso del escritorio si se ha permitido y marca en el título de la pestaña. */
        if (! window.__focrAvisoFin) {
            window.__focrAvisoFin = true;
            window.addEventListener('lectura-terminada', () => {
                try {
                    const ctx = new (window.AudioContext || window.webkitAudioContext)();
                    [880, 1175].forEach((f, i) => { const o = ctx.createOscillator(), g = ctx.createGain(); o.frequency.value = f; o.connect(g); g.connect(ctx.destination);
                        g.gain.setValueAtTime(0.15, ctx.currentTime + i * 0.22); o.start(ctx.currentTime + i * 0.22); o.stop(ctx.currentTime + i * 0.22 + 0.18); });
                } catch (e) {}
                try { if (window.Notification && Notification.permission === 'granted') new Notification('Facturas OCR', { body: 'Ha terminado de leer las facturas.' }); } catch (e) {}
                const base = document.title.replace(/^✅ Lectura terminada · /, '');
                document.title = '✅ Lectura terminada · ' + base;
                const quitar = () => { document.title = base; window.removeEventListener('focus', quitar); };
                window.addEventListener('focus', quitar);
            });
        }
    </script>

    @if ($sincronizarPendiente)
        {{-- Hay ficheros base nuevos (plan, mayor, proveedores): la pantalla sale ya y los instala ahora, con este aviso --}}
        <div wire:init="sincronizarInicial"></div>
        <x-contabilidad.procesando target="sincronizarInicial" :visible="true" titulo="Actualizando los ficheros base de SAGE…"
                                   nota="Hay un plan, mayor o listado de proveedores nuevo y se está rehaciendo la base. Puede tardar un minuto." />
    @endif

    <div class="fixed flex flex-col gap-2 top-4 right-4" style="z-index:70; width:24rem; max-width:calc(100vw - 2rem)">
        <template x-for="aviso in avisos" :key="aviso.id">
            <div x-on:click="avisos = avisos.filter(a => a.id !== aviso.id)" title="Clic para cerrar" class="cursor-pointer flex items-start gap-2 p-3 bg-white border border-gray-300 rounded-lg shadow-lg">
                <pre class="flex-1 font-sans text-sm text-gray-800 whitespace-pre-wrap" x-text="aviso.mensaje"></pre>
                <button type="button" class="text-lg leading-none text-gray-400 hover:text-gray-700"
                        x-on:click="avisos = avisos.filter(a => a.id !== aviso.id)">&times;</button>
            </div>
        </template>
    </div>

    <script>
        // Visor de PDF propio (PDF.js) para poder recordar el zoom entre facturas y recuadrar datos
        // Buscador de cuenta (proveedor / contrapartida): la lista se pide una vez a Livewire y se filtra aquí
        // Cursor en el último campo usado: al pasar a otra factura se vuelve a ese campo (identificado por su wire:model o, en los combos, por su buscador)
        window.focrUltimoCampo = window.focrUltimoCampo || null;
        window.focrClaveCampo = function (el, f) {
            const m = el.getAttribute('wire:model.blur') || el.getAttribute('wire:model') || el.getAttribute('wire:model.live');
            if (m) return m;
            const busc = el.closest('.focr-busc');
            if (busc) return 'busc:' + (busc.getAttribute('x-data') || '');
            return 'idx:' + Array.from(f.querySelectorAll('input,select,textarea')).indexOf(el);
        };
        document.addEventListener('focusin', (e) => {
            const f = e.target.closest && e.target.closest('.focr-rev-form');
            if (f && /^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName)) window.focrUltimoCampo = window.focrClaveCampo(e.target, f);
        });
        window.focrFoco = function () {
            const f = document.querySelector('.focr-rev-form');
            if (! f || ! window.focrUltimoCampo) return;
            const el = Array.from(f.querySelectorAll('input,select,textarea')).find((x) => window.focrClaveCampo(x, f) === window.focrUltimoCampo);
            if (el && ! el.disabled && el.offsetParent !== null) { el.focus(); try { el.select && el.select(); } catch (e) {} }
        };
        // Altura real de la barra fija de cada caja de lista: la cabecera de la tabla se pega justo debajo (sin hueco por el que asomen las filas)
        if (! window.__focrBarraH) {
            window.__focrBarraH = setInterval(() => {
                document.querySelectorAll('.focr-card.overflow-auto').forEach((caja) => {
                    const barra = caja.querySelector('.focr-barra-fija');
                    const h = barra ? barra.offsetHeight + 'px' : '0px';
                    if (caja.style.getPropertyValue('--focr-barra') !== h) caja.style.setProperty('--focr-barra', h);
                });
            }, 300);
        }
        window.focrListas = window.focrListas || {};
        window.addEventListener('focr-listas', () => { window.focrListas = {}; });
        window.buscador = function (lista, campo, libre) {
            const norm = (t) => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
            return {
                lista: [], q: '', open: false, i: 0,
                async init() {
                    const clave = lista + ':' + this.$wire.cliente;
                    if (!window.focrListas[clave]) window.focrListas[clave] = await this.$wire.lista(lista);
                    this.lista = window.focrListas[clave];
                    this.mostrar();
                    // Si se edita un proveedor o se vuelve a proponer, la lista de este combo se vuelve a pedir (sin recargar la página)
                    window.addEventListener('focr-listas', async () => {
                        if (! this.$el.isConnected) return;
                        window.focrListas[clave] = await this.$wire.lista(lista);
                        this.lista = window.focrListas[clave];
                        if (! this.open) this.mostrar();
                    });
                    this.$wire.$watch('form', () => { if (!this.open) this.mostrar(); });
                },
                valor() { return (this.$wire.form || {})[campo] || ''; },
                etiqueta(v) { const r = this.lista.find((x) => x[0] === v); return v ? (r ? v + ' · ' + r[1] : v) : ''; },
                mostrar() { this.q = this.etiqueta(this.valor()); },
                // Ancho = el de la entrada más larga del listado del combo («cuenta nombre»), no todo el espacio libre
                get ancho() {
                    const n = this.lista.reduce((m, r) => Math.max(m, (r[0] + ' ' + r[1]).length), 0);
                    return Math.min(70, Math.max(18, n + 5)) + 'ch';
                },
                get res() {
                    const q = norm(this.q);
                    // Un número de cuenta que no está en la lista (p.ej. 216000) se ofrece como «➕ cuenta nueva»; solo cuando el filtro
                    // no encuentra nada, así mientras se escribe se sigue pudiendo elegir una existente
                    const num = q.trim();
                    const nueva = campo === 'contrapartida' && /^\d{3,}$/.test(num) && !this.lista.some((r) => r[0] === num)
                        ? [[num, '➕ cuenta nueva (no está en la lista): Intro para crearla', true]] : [];
                    // Proveedor: un número de cuenta que no está en la lista se ofrece el primero como «proveedor nuevo con esta cuenta»
                    // (Alex elige el número, 15-oct-2026); debajo, las existentes que coincidan
                    if (campo === 'cuenta' && /^\d{5,}$/.test(num) && !this.lista.some((r) => r[0] === num)) {
                        const ps0 = q.split(/\s+/).filter(Boolean);
                        const f0 = this.lista.filter((r) => { const t = norm(r[0] + ' ' + r[1]); return ps0.every((p) => t.includes(p)); });
                        return [[num, '➕ proveedor nuevo con esta cuenta (Intro)', true], ...f0];
                    }
                    if (this.lista.length === 1 && !this.lista[0][0]) return nueva.length ? nueva : this.lista;   // mensaje de error
                    if (!q) return this.lista;
                    if (q === norm(this.etiqueta(this.valor()))) return nueva.length ? nueva : this.lista;   // puesta antes sin crearla
                    const ps = q.split(/\s+/).filter(Boolean);
                    const f = this.lista.filter((r) => { const t = norm(r[0] + ' ' + r[1]); return ps.every((p) => t.includes(p)); });
                    return f.length ? f : nueva;
                },
                abrir() { this.open = true; this.i = 0; },
                alternar() { if (this.open) return this.cerrar(); this.$refs.q.focus(); },
                cerrar() { this.open = false; this.mostrar(); },
                salir() {
                    setTimeout(() => {
                        // proveedor: un número tecleado que no está en la lista no se pierde al salir del campo
                        const v = this.q.trim();
                        if (campo === 'cuenta' && /^\d{5,}$/.test(v) && v !== this.valor() && !this.lista.some((x) => x[0] === v)) return this.cuentaLibre(v);
                        if (this.open) this.cerrar();
                    }, 150);
                },
                mover(d) { this.open = true; this.i = Math.max(0, Math.min(this.res.length - 1, this.i + d)); },
                elegir(r) {
                    if (!r[0]) return;
                    if (r[2] && campo === 'contrapartida') return this.crearCuenta(r[0]);
                    if (r[2] && campo === 'cuenta') return this.cuentaLibre(r[0]);
                    this.open = false; this.$wire.set('form.' + campo, r[0]); this.q = this.etiqueta(r[0]); this.$refs.q.classList.remove('falta'); },
                // Cuenta de proveedor elegida a mano (no está en SAGE): si algo no encaja se avisa y se pregunta, pero decide el usuario
                async cuentaLibre(cta) {
                    this.open = false;
                    const av = await this.$wire.avisoCuentaProveedor(cta);
                    if (av && !await preguntar('¿Estás seguro? ' + av + '\n\n¿Usar la cuenta ' + cta + ' para este proveedor igualmente?')) { this.mostrar(); return; }
                    await this.$wire.set('form.' + campo, cta);
                    this.q = this.etiqueta(cta);
                    this.$refs.q.classList.remove('falta');
                },
                // Cuenta de contrapartida que no existe: se pregunta si crearla y su nombre; queda guardada para este cliente
                async crearCuenta(cta) {
                    this.open = false;
                    if (!await preguntar('La cuenta ' + cta + ' no está en el plan de cuentas. ¿Quieres crear una cuenta nueva?')) { this.mostrar(); return; }
                    const nombre = prompt('Nombre (concepto) de la cuenta ' + cta + ':', '');
                    if (nombre === null || !nombre.trim()) { this.mostrar(); return; }
                    const err = await this.$wire.crearCuenta(cta, nombre);
                    if (err) { alert(err); this.mostrar(); return; }
                    this.lista = [...this.lista.filter((x) => x[0] !== cta), [cta, nombre.trim() + ' (nueva, crearla en SAGE)']];
                    this.q = this.etiqueta(cta);
                    this.$refs.q.classList.remove('falta');
                },
                intro() {
                    const r = this.res[this.i];
                    if (this.open && r) return this.elegir(r);
                    const v = this.q.trim().split(/[\s·]/)[0];
                    if (campo === 'contrapartida' && /^\d{3,}$/.test(v) && !this.lista.some((x) => x[0] === v)) return this.crearCuenta(v);
                    if (campo === 'cuenta' && /^\d{3,}$/.test(v) && !this.lista.some((x) => x[0] === v)) return this.cuentaLibre(v);
                    if (/^\d{3,}$/.test(v)) { this.open = false; this.$wire.set('form.' + campo, v); this.$refs.q.classList.remove('falta'); }
                },
            };
        };

        window.visorPdf = function (url, miniatura, siguiente) {
            let pdf = null;   // fuera del objeto de Alpine: su proxy rompe los campos privados de PDF.js
            return {
                url, zoom: 'ancho', escala: 1, modo: null, paginas: 0,
                init() {
                    try { this.zoom = localStorage.getItem('focr-zoom') || 'ancho'; } catch (e) {}
                    this.$nextTick(() => this.previa());   // $refs aún no está en init()
                    this.lib()
                        .then(() => pdfjsLib.getDocument({ url: this.url, disableRange: true, disableStream: true }).promise)
                        .then((d) => { pdf = d; this.paginas = d.numPages; return this.pintar(); })
                        .then(() => {
                            // Mientras se revisa esta, se precarga la siguiente (PDF y miniatura quedan en la caché)
                            (siguiente || []).forEach((u) => fetch(u, { credentials: 'same-origin' }).catch(() => {}));
                        });
                },
                // Miniatura de la 1ª página al instante, hasta que PDF.js pinta el PDF de verdad
                previa() {
                    if (!miniatura) return;
                    const cont = this.$refs.pags, img = new Image();
                    img.onload = () => {
                        if (pdf || !cont || !cont.isConnected) return;
                        const anchoPt = img.naturalWidth * 72 / 100;
                        const w = this.zoom === 'ancho' ? cont.clientWidth - 28 : anchoPt * parseFloat(this.zoom);
                        img.style.cssText = 'display:block; margin:0 auto; background:#fff; box-shadow:0 2px 8px rgba(0,0,0,.5); width:' + w + 'px';
                        cont.innerHTML = '';
                        cont.appendChild(img);
                    };
                    img.src = miniatura;
                },
                lib() {
                    if (window.pdfjsLib) return Promise.resolve();
                    return new Promise((ok, ko) => {
                        const s = document.createElement('script');
                        s.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
                        s.onload = () => {
                            // El worker viene de otro dominio (cdnjs): se arranca desde un blob que lo importa
                            const w = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                            pdfjsLib.GlobalWorkerOptions.workerPort = new Worker(URL.createObjectURL(new Blob([`importScripts('${w}');`], { type: 'text/javascript' })));
                            ok();
                        };
                        s.onerror = ko;
                        document.head.appendChild(s);
                    });
                },
                get etiqueta() { return this.zoom === 'ancho' ? 'Ancho' : Math.round(parseFloat(this.zoom) * 100) + ' %'; },
                async pintar() {
                    const cont = this.$refs.pags, dpr = window.devicePixelRatio || 1;
                    if (!pdf || !cont || !cont.isConnected) return;   // ya se ha pasado a otra factura
                    const ancho = cont.clientWidth - 28;
                    cont.innerHTML = '';
                    for (let n = 1; n <= pdf.numPages; n++) {
                        const pg = await pdf.getPage(n);
                        const v1 = pg.getViewport({ scale: 1 });
                        const esc = this.zoom === 'ancho' ? ancho / v1.width : parseFloat(this.zoom);
                        this.escala = esc;
                        const vp = pg.getViewport({ scale: esc * dpr });
                        const caja = document.createElement('div');
                        caja.className = 'focr-pag';
                        caja.style.width = (vp.width / dpr) + 'px';
                        caja.style.height = (vp.height / dpr) + 'px';
                        const c = document.createElement('canvas');
                        c.width = vp.width; c.height = vp.height;
                        c.style.width = (vp.width / dpr) + 'px'; c.style.height = (vp.height / dpr) + 'px';
                        caja.appendChild(c);
                        this.recuadrar(caja, n);
                        cont.appendChild(caja);
                        await pg.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
                        // Capa de texto invisible encima: se puede seleccionar, doble clic y copiar
                        const capa = document.createElement('div');
                        capa.className = 'textLayer';
                        capa.style.setProperty('--scale-factor', esc);
                        caja.appendChild(capa);
                        pdfjsLib.renderTextLayer({ textContentSource: await pg.getTextContent(), container: capa,
                            viewport: pg.getViewport({ scale: esc }), textDivs: [] });
                    }
                },
                guardar() { try { localStorage.setItem('focr-zoom', this.zoom); } catch (e) {} },
                mas(d) {
                    let z = this.zoom === 'ancho' ? this.escala : parseFloat(this.zoom);
                    z = Math.min(5, Math.max(0.3, Math.round((z * (d > 0 ? 1.15 : 1 / 1.15)) * 100) / 100));
                    this.zoom = String(z); this.guardar(); this.pintar();
                },
                ajustar() { this.zoom = 'ancho'; this.guardar(); this.pintar(); },
                // Arrastrar un recuadro sobre la página: se manda en fracciones de la página a leerZona()
                recuadrar(caja, pagina) {
                    let ini = null, marco = null;
                    const pos = (e) => { const r = caja.getBoundingClientRect(); return [(e.clientX - r.left) / r.width, (e.clientY - r.top) / r.height]; };
                    caja.addEventListener('mousedown', (e) => {
                        if (!this.modo) return;
                        e.preventDefault();
                        ini = pos(e);
                        marco = document.createElement('div'); marco.className = 'focr-caja'; caja.appendChild(marco);
                    });
                    caja.addEventListener('mousemove', (e) => {
                        if (!ini) return;
                        const p = pos(e);
                        Object.assign(marco.style, {
                            left: Math.min(ini[0], p[0]) * 100 + '%', top: Math.min(ini[1], p[1]) * 100 + '%',
                            width: Math.abs(p[0] - ini[0]) * 100 + '%', height: Math.abs(p[1] - ini[1]) * 100 + '%',
                        });
                    });
                    const fin = (e) => {
                        if (!ini) return;
                        const p = pos(e), a = ini, campo = this.modo;
                        ini = null; this.modo = null;
                        setTimeout(() => marco && marco.remove(), 1500);
                        if (Math.abs(p[0] - a[0]) < 0.005 || Math.abs(p[1] - a[1]) < 0.003) return;
                        this.$wire.leerZona(campo, pagina, a[0], a[1], p[0], p[1]);
                    };
                    caja.addEventListener('mouseup', fin);
                    caja.addEventListener('mouseleave', fin);
                },
            };
        };
    </script>

    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'contabilidad.facturas-ocr'])
    @include('livewire.contabilidad._subnav', ['activa' => 'contabilidad.facturas-ocr'])

    @php
        $fmt = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '';
        $eur = fn ($v) => ($v === null || $v === '') ? '' : number_format((float) $v, 2, ',', '.');
        $chip = fn ($e) => ['ok' => 'c-ok', 'revisar' => 'c-revisar', 'falta' => 'c-falta', 'sin_iva' => 'c-revisar'][$e] ?? 'c-gris';
        // Resumen de importes para las tablas: base, % (o "varios"), IVA
        $importes = function ($d) {
            $ls = array_values(array_filter($d['lineas'] ?? [], fn ($l) => ($l['base'] ?? '') !== '' && $l['base'] !== null));
            $pcts = array_values(array_unique(array_map(fn ($l) => rtrim(rtrim(number_format((float) ($l['pct'] ?? 0), 2, ',', ''), '0'), ','), $ls)));
            return [
                'base' => $ls ? array_sum(array_map(fn ($l) => (float) $l['base'], $ls)) : null,
                'iva' => $ls ? array_sum(array_map(fn ($l) => (float) ($l['cuota'] ?? 0), $ls)) : null,
                'pct' => count($pcts) > 1 ? 'varios' : ($pcts[0] ?? ''),
                'detalle' => implode(' · ', array_map(fn ($l) => number_format((float) $l['base'], 2, ',', '.').' al '.$l['pct'].' % = '.number_format((float) ($l['cuota'] ?? 0), 2, ',', '.'), $ls)),
            ];
        };
        $etiqEstado = ['pendiente' => ['⏳', 'Pendiente', 'c-gris'], 'rechazada' => ['✖', 'Rechazada', 'c-falta'], 'ilegible' => ['👁', 'No legible', 'c-falta'], 'validada' => ['✔', 'Validada', 'c-ok']];
    @endphp

    <div class="p-4 space-y-4">
        <h1 class="flex flex-wrap items-center text-2xl font-semibold text-gray-900 gap-x-3 gap-y-2">
            <span>Facturas OCR — recibidas y emitidas —</span>
            @include('livewire.contabilidad._selector-cliente')
            @if ($entidad)
                <span class="text-sm font-normal text-gray-500">{{ $entidad->entidad }} · {{ $entidad->nif }}</span>
            @endif
        </h1>
        @include('livewire._ficheros_base', ['eid' => (int) ($entidad->id ?? 0), 'clave' => 'ocr'])
        @include('livewire.contabilidad._modal-cliente-nuevo')
        @include('livewire.contabilidad.facturas-ocr._modal-validada')

        @if ($otroPc)
            <div class="focr-nocuadra" style="animation:none; border-color:#f59e0b; background:#fffbeb; color:#78350f">
                ⚠️ {{ $otroPc['pc'] }} ha tocado estas facturas hace {{ max(1, (int) round((time() - strtotime($otroPc['fecha'])) / 60)) }} min.
                <span style="font-weight:400">Si acabas de cambiar de PC, espera a que OneDrive termine de sincronizar y recarga la página.</span>
            </div>
        @endif
        @foreach ($fallidas as $f)
            <div class="focr-nocuadra" style="animation:none">
                ⚠️ {{ basename($f['ruta']) }} ({{ $f['datos']['proveedor'] ?? '' }} {{ $f['datos']['su_factura'] ?? '' }}): {{ $f['error_validar'] }}
                <span style="font-weight:400">Ha vuelto a pendientes con tus datos; corrígelo y valida otra vez.</span>
            </div>
        @endforeach
        @if ($conflictos)
            <div class="focr-nocuadra" style="animation:none">
                ⚠️ OneDrive ha creado copias en conflicto ({{ implode(', ', $conflictos) }}): se ha trabajado a la vez en dos PCs.
                <span style="font-weight:400">Avísame antes de seguir para juntarlas.</span>
            </div>
        @endif
        @if ($cliente !== '')
            {{-- 1. Parámetros y facturas. Web: dos columnas (izquierda: IVA, periodo y ficheros base; derecha: facturas subidas con su estado y scroll).
                 PC: la tarjeta de siempre con la carpeta de entrada. --}}
            @if ($web)
                <div class="focr-pag" x-data="{ comprimida: (() => { try { return localStorage.getItem('focr-subidas-comprimida') === '1' } catch (e) { return false } })() }" :class="{ 'comprimida': comprimida }">
                    <div class="focr-izq" style="grid-area:izq">
                        <div class="p-4 focr-card">
                            @include('livewire.contabilidad.facturas-ocr._parametros')
                        </div>
                        @include('livewire.contabilidad.facturas-ocr._ficheros-base')
                    </div>
                    <div class="focr-der p-3 focr-card" style="grid-area:der">
                        @include('livewire.contabilidad.facturas-ocr._subida')
                    </div>
                    {{-- El listado va al lado de las facturas subidas: si estas se despliegan crecen lo necesario y el listado se estrecha; contraídas, el listado ocupa todo el ancho --}}
                    <div style="grid-area:lista; min-width:0">
                        @include('livewire.contabilidad.facturas-ocr._listado')
                    </div>
                </div>
            @else
                <div class="p-4 focr-card">
                    <div class="focr-grid">
                        <div style="grid-column:1/-1">

                        <label class="focr-lbl">Carpeta con las facturas (solo los PDF de esa carpeta, sin subcarpetas)</label>
                        <div class="flex gap-2" style="align-items:center">
                            <input type="text" wire:model.live.debounce.500ms="carpeta" class="focr-in" style="font-family:monospace">
                            <button type="button" wire:click="elegirCarpeta" wire:loading.attr="disabled" class="focr-btn b-gris" style="white-space:nowrap">
                                <span wire:loading.remove wire:target="elegirCarpeta">📁 Elegir carpeta…</span>
                                <span wire:loading wire:target="elegirCarpeta">Elige la carpeta en la ventana de Windows…</span>
                            </button>
                        </div>
                        @error('carpeta') <div class="mt-1 text-xs text-red-600">{{ $message }}</div> @enderror
                        <div class="mt-1 text-xs text-gray-500">{{ $pdfs }} PDF en la carpeta.</div>
                        </div>
                    </div>
                    @include('livewire.contabilidad.facturas-ocr._parametros')
                </div>
                @include('livewire.contabilidad.facturas-ocr._ficheros-base')
            @endif

            @unless ($web)
                @include('livewire.contabilidad.facturas-ocr._listado')
            @endunless
        @endif
    </div>

    {{-- Revisión de una factura a pantalla completa --}}
    @if ($actual)
        @php
            $conf = $actual['confianza'] ?? [];
            $cl = fn ($k) => $conf[$k] ?? '';
            $e = $etiqEstado[$actual['estado']] ?? ['', $actual['estado'], 'c-gris'];
        @endphp
        <div class="focr-rev" x-data x-on:keydown.escape.window="$wire.cerrar()">
            <div class="focr-rev-bar">
                <button type="button" wire:click="mover(-1)" class="focr-btn b-gris" style="padding:.2rem .6rem" title="Anterior">◀</button>
                {{-- Contador: solo las pendientes (antes contaba también rechazadas e ilegibles, y al rechazar no bajaba; 11-nov) --}}
                @php
                    $idsPend = array_column(array_filter($cola, fn ($c) => $c['estado'] === 'pendiente'), 'id');
                    $posPend = array_search($actual['id'], $idsPend, true);
                    $otrasCola = count($cola) - count($idsPend);
                @endphp
                <span title="Pendientes de revisar{{ $otrasCola ? ' (además hay '.$otrasCola.' rechazadas/ilegibles al final de la cola)' : '' }}">
                    {{ $posPend !== false ? $posPend + 1 : '–' }} / {{ count($idsPend) }} pend.@if ($otrasCola)<small style="opacity:.7"> · {{ $otrasCola }} rech.</small>@endif
                </span>
                <button type="button" wire:click="mover(1)" class="focr-btn b-gris" style="padding:.2rem .6rem" title="Siguiente">▶</button>
                <span class="focr-chip {{ $e[2] }}">{{ $e[0] }} {{ $e[1] }}</span>
                <span class="truncate" style="flex:1" title="{{ $actual['ruta'] }}">{{ basename($actual['ruta']) }}</span>
                @if ($guardando) <span class="focr-chip c-gris" title="Excel, mover el PDF y aprender de las ya validadas, en segundo plano">💾 guardando {{ $guardando }}…</span> @endif
                @if ($actual['estado'] !== 'validada')
                    <button @disabled($lecturaDesde) type="button" wire:click="reproponer" wire:loading.attr="disabled" class="focr-btn b-gris" style="padding:.2rem .6rem"
                            title="Vuelve a calcular los datos con lo ya leído del PDF (rápido; pierde lo cambiado a mano en esta factura)">
                        <span wire:loading.remove wire:target="reproponer">↻ Volver a proponer</span>
                        <span wire:loading wire:target="reproponer">Proponiendo…</span>
                    </button>
                    @php $variasFacturas = collect($actual['avisos'] ?? [])->contains(fn ($a) => str_contains($a, 'usa «Separar»')); @endphp
                    <button type="button" wire:click="separar" wire:loading.attr="disabled" class="focr-btn {{ $variasFacturas ? '' : 'b-gris' }}" style="{{ $variasFacturas ? 'background:#d97706; color:#fff; ' : '' }}padding:.2rem .6rem"
                            title="Parte este PDF en uno por factura (si lleva varias) y deja el original en la subcarpeta Separadas">
                        <span wire:loading.remove wire:target="separar">✂️ Separar</span>
                        <span wire:loading wire:target="separar">Separando…</span>
                    </button>
                    <button @disabled($lecturaDesde) type="button" wire:click="releerOcr" wire:loading.attr="disabled" class="focr-btn b-gris" style="padding:.2rem .6rem"
                            title="Vuelve a leer el PDF con el OCR de Windows (para escaneados o mal leídos; tarda unos segundos)">
                        <span wire:loading.remove wire:target="releerOcr">🔍 Leer con OCR</span>
                        <span wire:loading wire:target="releerOcr">Leyendo con OCR…</span>
                    </button>
                    @if ($web)
                        <button @disabled($lecturaDesde) type="button" wire:click="escaneoDeCalidad" wire:loading.attr="disabled" class="focr-btn b-gris" style="padding:.2rem .6rem"
                                title="La manda a un PC con el OCR de Windows (lee mejor NIF y fechas que el del servidor) y la propone de nuevo. Tarda unos segundos.">
                            <span wire:loading.remove wire:target="escaneoDeCalidad">✨ Escaneo de calidad</span>
                            <span wire:loading wire:target="escaneoDeCalidad">Pidiéndolo a un PC…</span>
                        </button>
                    @endif
                @endif
                <a href="{{ route('contabilidad.facturas-ocr.pdf', [$cliente, $actual['id']]) }}" target="_blank" class="focr-btn b-gris" style="padding:.2rem .6rem">↗ Abrir aparte</a>
                {{-- Calculadora: se calcula en el navegador (no toca la factura). Enter = calcular; las flechas ↑ recuperan lo anterior --}}
                <span wire:ignore style="position:relative; display:inline-block"
                      x-data="{ abierta: false, expr: '', res: '', hist: [], k: -1,
                          calc() {
                              const e = this.expr.replace(/,/g, '.').replace(/(\d+(?:\.\d+)?)%/g, '($1/100)');
                              if (! e.trim()) return;
                              if (! /^[0-9+\-*\/().\s]+$/.test(e)) { this.res = 'Solo números y + − × ÷ ( ) %'; return; }
                              try {
                                  const v = Function('\'use strict\'; return (' + e + ')')();
                                  if (! isFinite(v)) throw 0;
                                  this.res = (Math.round(v * 100) / 100).toFixed(2); this.hist.unshift(this.expr); this.k = -1;
                              } catch (x) { this.res = 'Operación no válida'; }
                          },
                          tecla(t) { this.expr += t; this.$refs.q.focus() },
                          copiar() { navigator.clipboard && navigator.clipboard.writeText(this.res.replace('.', ',')) },
                          historia(d) { this.k = Math.max(-1, Math.min(this.hist.length - 1, this.k + d)); this.expr = this.k < 0 ? '' : this.hist[this.k] },
                      }"
                      x-on:keydown.escape.stop="abierta = false">
                    <button type="button" class="focr-btn b-gris" style="padding:.2rem .6rem" title="Calculadora"
                            x-on:click="abierta = ! abierta; if (abierta) $nextTick(() => $refs.q.focus())">🧮 Calculadora</button>
                    <div x-show="abierta" x-cloak x-on:click.outside="abierta = false"
                         style="position:absolute; right:0; top:110%; z-index:60; width:15rem; padding:.5rem; background:#fff; color:#111827; border:1px solid #9ca3af; border-radius:.5rem; box-shadow:0 8px 24px rgba(0,0,0,.3)">
                        <input type="text" x-ref="q" x-model="expr" placeholder="p. ej. 121/1,21 o 100*(1+21%)"
                               x-on:keydown.enter.prevent="calc()" x-on:keydown.arrow-up.prevent="historia(1)" x-on:keydown.arrow-down.prevent="historia(-1)"
                               style="width:100%; padding:.25rem .4rem; border:1px solid #d1d5db; border-radius:.3rem; font-size:.9rem; text-align:right">
                        <div style="min-height:1.6rem; margin:.25rem 0; text-align:right; font-weight:700; font-size:1.1rem" x-text="res"></div>
                        <div style="display:grid; grid-template-columns:repeat(4, 1fr); gap:.2rem">
                            @foreach (['7', '8', '9', '/', '4', '5', '6', '*', '1', '2', '3', '-', '0', ',', '%', '+', '(', ')'] as $t)
                                <button type="button" x-on:click="tecla(@js($t))" style="padding:.25rem 0; background:#f3f4f6; border:1px solid #d1d5db; border-radius:.3rem">{{ ['/' => '÷', '*' => '×'][$t] ?? $t }}</button>
                            @endforeach
                            <button type="button" x-on:click="expr = expr.slice(0, -1); $refs.q.focus()" style="padding:.25rem 0; background:#f3f4f6; border:1px solid #d1d5db; border-radius:.3rem">⌫</button>
                            <button type="button" x-on:click="expr = ''; res = ''; $refs.q.focus()" style="padding:.25rem 0; background:#f3f4f6; border:1px solid #d1d5db; border-radius:.3rem">C</button>
                        </div>
                        <div style="display:flex; gap:.3rem; margin-top:.3rem">
                            <button type="button" x-on:click="calc()" style="flex:1; padding:.3rem; background:#059669; color:#fff; border-radius:.3rem; font-weight:700">=</button>
                            <button type="button" x-on:click="copiar()" x-show="res && ! isNaN(res)" style="padding:.3rem .6rem; background:#e5e7eb; border-radius:.3rem" title="Copiar el resultado">Copiar</button>
                        </div>
                    </div>
                </span>
                <button type="button" wire:click="cerrar" class="focr-btn b-gris" style="padding:.2rem .6rem">✕ Cerrar (Esc)</button>
            </div>
            @if ($lecturaDesde)
                <div style="background:#fef3c7; color:#92400e; padding:.35rem .75rem; font-size:.8rem; display:flex; gap:.75rem; align-items:center; flex-wrap:wrap">
                    <b>⏳ Leyendo las facturas subidas…</b> Validar, rechazar y volver a proponer se activan al terminar; mientras, puedes mirar las facturas.
                    <div style="flex:1; min-width:12rem">@include('livewire.contabilidad.facturas-ocr._progreso')</div>
                </div>
            @endif
            <div class="focr-rev-body">
                <div class="focr-rev-pdf" wire:key="pdf-{{ $actual['id'] }}-{{ md5($actual['ruta']) }}" wire:ignore
                     @php $sig = $cola[($posicion === false ? -1 : $posicion) + 1] ?? null; @endphp
                     x-data="visorPdf(@js(route('contabilidad.facturas-ocr.pdf', [$cliente, $actual['id']]).'?r='.md5($actual['ruta'])),
                                      @js(route('contabilidad.facturas-ocr.miniatura', [$cliente, $actual['id']]).'?r='.md5($actual['ruta'])),
                                      @js($sig ? [route('contabilidad.facturas-ocr.pdf', [$cliente, $sig['id']]).'?r='.md5($sig['ruta']),
                                                  route('contabilidad.facturas-ocr.miniatura', [$cliente, $sig['id']]).'?r='.md5($sig['ruta'])] : []))"
                     x-on:resize.window.debounce.300ms="if (zoom === 'ancho') pintar()">
                    <div class="focr-pdfbar">
                        <button type="button" x-on:click="mas(-1)" title="Menos zoom">−</button>
                        <span x-text="etiqueta" style="min-width:3.5rem; text-align:center"></span>
                        <button type="button" x-on:click="mas(1)" title="Más zoom (también Ctrl + rueda)">+</button>
                        <button type="button" x-on:click="ajustar()">Ajustar al ancho</button>
                        <span x-show="paginas > 0" x-text="paginas + (paginas === 1 ? ' página' : ' páginas')"
                              :style="paginas > 1 ? 'background:#facc15; color:#422006; font-weight:700; padding:.15rem .55rem; border-radius:.3rem; animation:focr-paginas 1s infinite' : 'color:#9ca3af; padding:.15rem .4rem'"
                              :title="paginas > 1 ? 'Este PDF tiene varias páginas: puede llevar varias facturas (usa Separar)' : ''"></span>
                        <span style="flex:1"></span>
                        <span class="focr-recuadro" x-show="!modo">Recuadrar en el PDF:
                            <button type="button" x-on:click="modo='cif'">NIF</button>
                            <button type="button" x-on:click="modo='su_factura'">Nº factura</button>
                            <button type="button" x-on:click="modo='fecha'">Fecha</button>
                            <button type="button" x-on:click="modo='total'">Total</button>
                            <button type="button" x-on:click="modo='proveedor'">Proveedor</button>
                            <button type="button" x-on:click="modo='isp'" title="Marcar la leyenda de inversión del sujeto pasivo para rechazar la factura">Inv. suj. pasivo</button>
                        </span>
                        <span x-show="modo" style="color:#fde68a">Arrastra un recuadro sobre <b x-text="{cif:'el NIF', su_factura:'el nº de factura', fecha:'la fecha', total:'el total', proveedor:'el proveedor', isp:'la inversión del sujeto pasivo'}[modo]"></b>
                            <button type="button" x-on:click="modo=null">Cancelar</button></span>
                    </div>
                    <div class="focr-pags" x-ref="pags" x-on:wheel="if ($event.ctrlKey) { $event.preventDefault(); mas($event.deltaY < 0 ? 1 : -1) }"
                         :style="modo ? 'cursor:crosshair' : ''"></div>
                </div>
                <div class="focr-divisor" wire:ignore x-data="focrDivisor()" :class="{ arrastrando }" title="Arrastra para dar más o menos ancho al visor y a los datos (doble clic: restablecer)"
                     x-on:mousedown="empezar($event)" x-on:touchstart.prevent="empezar($event)"
                     x-on:mousemove.window="mover($event)" x-on:touchmove.window="mover($event)"
                     x-on:mouseup.window="soltar()" x-on:touchend.window="soltar()" x-on:dblclick="restablecer()"></div>
                <div class="focr-rev-form">
                    @if (! empty($actual['error_validar']))
                        <div class="focr-nocuadra" style="animation:none">⚠️ {{ $actual['error_validar'] }}</div>
                    @endif
                    @if (! empty($actual['avisos']))
                        <div class="focr-avisos">
                            @foreach ($actual['avisos'] as $a) <div>• {{ $a }}</div> @endforeach
                        </div>
                    @endif
                    @php $noCuadra = ($descuadre !== null && abs($descuadre) >= 0.015) || $lineasMal; @endphp
                    @if ($gemelas)
                        <div class="focr-avisos" style="max-height:none; border-color:#93c5fd; background:#eff6ff; color:#1e3a8a">
                            ℹ️ Hay {{ count($gemelas) > 1 ? 'otras '.count($gemelas).' facturas' : 'otra factura' }} con el mismo nº:
                            <b>{{ implode(', ', $gemelas) }}</b>. Esta es la primera: al validarla, {{ count($gemelas) > 1 ? 'esas quedarán' : 'esa quedará' }} como duplicada.
                        </div>
                    @endif
                    @if (! empty($avisosDup))
                        <div class="focr-avisos" style="max-height:none; border-color:#fcd34d; background:#fffbeb; color:#78350f">
                            @foreach ($avisosDup as $m) <div>ℹ️ {{ $m }}</div> @endforeach
                        </div>
                    @endif
                    @if ($duplicados)
                        <div class="focr-nocuadra">
                            <div style="font-size:1.05rem">⚠️ FACTURA DUPLICADA</div>
                            @foreach ($duplicados as $m) <div>{{ $m }}</div> @endforeach
                            <div style="display:flex; gap:.5rem; align-items:center; margin-top:.3rem">
                                <button @disabled($lecturaDesde) type="button" wire:click="marcarDuplicada" wire:loading.attr="disabled" class="focr-btn" style="background:#dc2626; color:#fff; padding:.2rem .7rem; font-size:.78rem">
                                    Sí, es duplicada → a la carpeta Duplicadas
                                </button>
                                <span style="font-weight:400; font-size:.72rem">Si de verdad es otra factura, valida (te lo preguntará).</span>
                            </div>
                        </div>
                    @endif
                    @if ($noCuadra)
                        <div class="focr-nocuadra">
                            <div style="font-size:1.05rem">⚠️ LA FACTURA NO CUADRA</div>
                            @if ($descuadre !== null && abs($descuadre) >= 0.015)
                                <div>Total {{ $eur($totalNum) }} € y bases + IVA − retención dan {{ $eur($totalNum - $descuadre) }} €: diferencia <b>{{ $eur($descuadre) }} €</b></div>
                            @endif
                            @foreach ($lineasMal as $m) <div>{{ $m }}</div> @endforeach
                            <div style="font-weight:400; font-size:.72rem">Revisa los importes (o la propia factura, que puede venir mal calculada) antes de validar.</div>
                        </div>
                    @endif
                    @error('zona') <div class="focr-avisos" style="background:#fef2f2; border-color:#fca5a5; color:#991b1b">{{ $message }}</div> @enderror
                    <div wire:loading wire:target="leerZona" class="focr-avisos" style="background:#eef2ff; border-color:#c7d2fe; color:#312e81">Leyendo el recuadro…</div>
                    @error('validar') <pre class="focr-avisos" style="white-space:pre-wrap; background:#fef2f2; border-color:#fca5a5; color:#991b1b">{{ $message }}</pre> @enderror

                    @php $esEm = ($form['tipo'] ?? 'R') === 'E'; @endphp
                    <div class="g4">
                        <div style="grid-column:1 / -1; display:flex; gap:.5rem; align-items:center; font-size:.75rem">
                            <label class="focr-lbl" style="margin:0">Tipo de factura</label>
                            <select wire:change="cambiarTipo($event.target.value)" class="focr-in" style="width:auto; padding:.1rem .4rem; {{ $esEm ? 'background:#ecfdf5; border-color:#34d399' : '' }}"
                                    title="Se detecta sola; si no acierta, elígela. Al cambiarla se vuelve a proponer con el cliente / proveedor que toque.">
                                @php $forz = ! empty($form['tipo_forzado']); @endphp
                                <option value="A" @selected(! $forz)>Detectar sola ({{ $esEm ? 'emitida' : 'recibida' }})</option>
                                <option value="R" @selected($forz && ! $esEm)>Recibida (proveedor)</option>
                                <option value="E" @selected($forz && $esEm)>Emitida (cliente)</option>
                            </select>
                            @if ($esEm) <span class="focr-chip c-ok">EMITIDA · va a la pestaña Emitidas del plugin</span> @endif
                        </div>
                        <div style="grid-column:span 3">
                            <label class="focr-lbl">{{ $esEm ? 'Cliente' : 'Proveedor' }}
                                @if ($esNuevo) <span class="focr-chip c-revisar">nuevo</span> @endif
                                @if (! empty($actual['motivo_proveedor'])) <span style="font-weight:400; color:#9ca3af">· {{ $actual['motivo_proveedor'] }}</span> @endif
                            </label>
                            <div class="focr-busc" wire:ignore wire:key="bcuenta-{{ $actual['id'] }}" x-data="buscador('proveedores', 'cuenta', true)">
                                <input type="text" x-ref="q" class="focr-in {{ $cl('proveedor') }}" style="padding-right:1.4rem" x-model="q" placeholder="cuenta / nombre / NIF"
                                       x-on:focus="$el.select(); abrir()" x-on:click="abrir()" x-on:input="abrir()" x-on:keydown.down.prevent="mover(1)" x-on:keydown.up.prevent="mover(-1)"
                                       x-on:keydown.enter.prevent="intro()" x-on:keydown.escape.stop="cerrar()" x-on:blur="salir()">
                                <button type="button" class="focr-flecha" tabindex="-1" x-on:mousedown.prevent="alternar()">▾</button>
                                <div class="focr-lista" x-show="open && res.length" x-cloak>
                                    <template x-for="(r, k) in res" :key="r[0]">
                                        <div :class="k === i ? 'on' : ''" x-on:mousedown.prevent="elegir(r)"><b x-text="r[0]"></b> <span x-text="r[1]"></span></div>
                                    </template>
                                </div>
                            </div>
                        </div>
                        <div style="align-self:end">
                            <button type="button" wire:click="cuentaNueva" class="focr-btn b-gris" style="width:100%; justify-content:center; padding:.2rem .3rem; font-size:.72rem" title="{{ $esEm ? 'Cliente nuevo: siguiente 430 libre' : 'Proveedor nuevo: siguiente 410 libre' }}">+ Cuenta nueva</button>
                        </div>

                        <div style="grid-column:span 2"><label class="focr-lbl">Nombre</label><input type="text" wire:model.blur="form.proveedor" class="focr-in"></div>
                        <div>
                            <label class="focr-lbl">CIF europeo
                            </label>
                            <input type="text" wire:model.blur="form.cif" class="focr-in {{ $cifAviso ? 'mal' : '' }}">
                            @if ($cifAviso)
                                <div style="font-size:.68rem; color:#b91c1c; line-height:1.2">⚠️ {{ $cifAviso }}</div>
                            @endif
                            @if (($form['cp'] ?? '') !== '')
                                <div style="font-size:.68rem; color:#6b7280">CP {{ $form['cp'] }} {{ $form['provincia'] ?? '' }}</div>
                            @endif
                        </div>
                        @unless ($esEm)<div><label class="focr-lbl">Nombre corto fichero</label><input type="text" wire:model.blur="form.nombre_fichero" class="focr-in" placeholder="p.ej. Aquaservice"></div>@endunless

                        <div><label class="focr-lbl" style="font-size:.62rem">Serie</label><input type="text" wire:model.blur="form.serie" class="focr-in" style="font-size:.75rem; padding:.2rem .3rem"></div>
                        <div style="grid-column:span {{ $esEm ? 1 : 3 }}"><label class="focr-lbl" @if ($esEm) title="Solo el número; la serie va en su casilla" @endif>Nº factura</label><input type="text" wire:model.blur="form.su_factura" class="focr-in {{ $cl('su_factura') }}"></div>
                        @unless ($esEm)<div><label class="focr-lbl">F. registro</label><input type="date" wire:model.blur="form.fecha_registro" class="focr-in"></div>@endunless
                        <div><label class="focr-lbl">{{ $esEm ? 'Fecha' : 'F. expedición' }}</label><input type="date" wire:model.blur="form.fecha_expedicion" class="focr-in {{ $cl('fecha') }}"></div>
                        <div><label class="focr-lbl">{{ $esEm ? 'F. operación' : 'F. operación' }}</label><input type="date" wire:model.blur="form.fecha_operacion" class="focr-in"></div>

                        {{-- Cl.Ope y Cod.Trans: 2 dígitos (estrechos); Contrapartida ocupa todo lo que sobra (cabe «cuenta · concepto»); Canal a su derecha --}}
                        <div style="grid-column:1 / -1; display:flex; gap:.45rem; align-items:flex-end">
                            @if ($pluginsIsp && ! $esEm)
                                <div style="flex:0 0 6rem"><label class="focr-lbl" title="Cada tipo sale en su propio plugin al guardar el Excel para SAGE">Tipo</label>
                                    <select wire:model.live="form.tipo_op" class="focr-in" @if (($form['tipo_op'] ?? '') !== '') style="background-color:#fef3c7; font-weight:600" @endif><option value="">Nacional</option><option value="ADC">ADC</option><option value="ISP">ISP</option></select></div>
                            @endif
                            <div style="flex:0 0 4.2rem"><label class="focr-lbl" title="Clave de operación (M)">Clave Ope</label>
                                <select wire:model.live="form.clave_operacion" class="focr-in">@foreach (array_unique(['', 'I', 'P', (string) ($form['clave_operacion'] ?? '')]) as $co)<option value="{{ $co }}">{{ $co === '' ? '—' : $co }}</option>@endforeach</select></div>
                            <div style="flex:0 0 4.2rem"><label class="focr-lbl" title="Código de transacción">Cod.Trans</label><input type="text" wire:model.blur="form.codigo_transaccion" maxlength="2" class="focr-in" style="text-align:center"></div>
                            <div style="flex:1 1 0; min-width:6rem">
                                <label class="focr-lbl">Contrapartida</label>
                                <div class="focr-busc" wire:ignore wire:key="bcontrapartida-{{ $actual['id'] }}" x-data="buscador('cuentas', 'contrapartida', false)" style="width:100%">
                                    <input type="text" x-ref="q" class="focr-in {{ ($form['contrapartida'] ?? '') === '' ? 'falta' : '' }}" style="padding-right:1.4rem" x-model="q" placeholder="cuenta / nombre"
                                           x-on:focus="$el.select(); abrir()" x-on:click="abrir()" x-on:input="abrir()" x-on:keydown.down.prevent="mover(1)" x-on:keydown.up.prevent="mover(-1)"
                                           x-on:keydown.enter.prevent="intro()" x-on:keydown.escape.stop="cerrar()" x-on:blur="salir()">
                                    <button type="button" class="focr-flecha" tabindex="-1" x-on:mousedown.prevent="alternar()">▾</button>
                                    <div class="focr-lista" x-show="open && res.length" x-cloak>
                                        <template x-for="(r, k) in res" :key="r[0]">
                                            <div :class="k === i ? 'on' : ''" x-on:mousedown.prevent="elegir(r)"><b x-text="r[0]"></b> <span x-text="r[1]"></span></div>
                                        </template>
                                    </div>
                                </div>
                            </div>
                            @if ($analitica)
                                <div style="flex:0 0 4.6rem;position:relative" x-data="{ open: false, i: -1, opts: @js($this->canalesCliente()),
                                        pick(v) { $wire.set('form.canal', v); this.$refs.cn.value = v; this.open = false; },
                                        abrir() { this.open = true; this.i = this.opts.indexOf(String($wire.form.canal ?? '')); },
                                        mover(d) { if (! this.open) { this.abrir(); } else if (this.opts.length) { this.i = (this.i + d + this.opts.length) % this.opts.length; } } }"><label class="focr-lbl" title="Canal (analítica)">Canal</label><input type="text" x-ref="cn" wire:model.blur="form.canal" class="focr-in" style="text-align:center" autocomplete="off"
                                        x-on:focus="abrir(); $el.select()" x-on:blur="open = false" x-on:keydown.escape="open = false"
                                        x-on:keydown.arrow-down.prevent="mover(1)" x-on:keydown.arrow-up.prevent="mover(-1)"
                                        x-on:keydown.enter="if (open && i >= 0) { $event.preventDefault(); pick(opts[i]); }">
                                    <div x-show="open" x-cloak style="position:absolute;z-index:40;left:0;min-width:100%;background:#fff;border:1px solid #cbd5e1;border-radius:.4rem;box-shadow:0 4px 12px rgba(0,0,0,.15);margin-top:2px">
                                        <template x-for="(o, n) in opts" :key="o">
                                            <div x-on:mousedown.prevent="pick(o)" x-on:mouseenter="i = n" x-text="o" style="padding:.25rem .5rem;text-align:center;cursor:pointer" :style="n === i ? 'background:#dbeafe;font-weight:600' : ''"></div>
                                        </template>
                                    </div></div>
                            @endif
                        </div>
                        @if ($sii)
                            <div style="grid-column:span 4"><label class="focr-lbl">Comentario SII</label><input type="text" wire:model.blur="form.comentario" maxlength="40" class="focr-in"></div>
                        @else
                            <div style="grid-column:span 4"></div>   {{-- sin SII el Comentario SII va vacío (cliente.json -> "sii") --}}
                        @endif
                    </div>

                    <div class="g4" style="margin-top:.45rem; padding-top:.4rem; border-top:1px solid #e5e7eb">
                        <div><label class="focr-lbl">Total factura {{ $isp ? '(= base, ISP)' : '' }}</label><input type="text" wire:model.blur="form.total" class="focr-in {{ $cl('importes') }} {{ $descuadre !== null && abs($descuadre) >= 0.015 ? 'mal' : '' }}" style="text-align:right"></div>
                        <div><label class="focr-lbl">Moneda</label>
                            <select wire:model.live="form.moneda" class="focr-in">
                                @foreach (\App\Support\Cambio::monedas() as $cod => $nombre)
                                    <option value="{{ $cod }}">{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div style="align-self:end; padding-bottom:.15rem">
                            @if ($descuadre !== null)
                                @if (abs($descuadre) < 0.015)
                                    <span class="focr-chip c-ok">✔ Cuadra</span>
                                @else
                                    <span class="focr-chip c-falta" style="font-size:.8rem; padding:.1rem .6rem">✖ NO CUADRA {{ $eur($descuadre) }}</span>
                                @endif
                            @endif
                        </div>
                    </div>
                    @php $cambio = $this->propuestaCambio(); @endphp
                    @if (! empty($form['original']))
                        <div class="flex gap-2" style="align-items:center; font-size:.8rem; margin:.3rem 0">
                            <span class="focr-chip c-ok">Convertida: {{ $eur((float) str_replace(',', '.', $form['original']['importe'])) }} {{ $form['moneda'] }} × {{ number_format($form['original']['tipo'], 5, ',', '.') }} (cambio del {{ \Illuminate\Support\Carbon::parse($form['original']['fecha'])->format('d/m/Y') }})</span>
                            <button type="button" wire:click="deshacerConversion" class="focr-btn b-gris">↩ Volver a {{ $form['moneda'] }}</button>
                        </div>
                    @elseif ($cambio && isset($cambio['error']))
                        <div style="font-size:.8rem; margin:.3rem 0; color:#b45309">{{ $cambio['error'] }}</div>
                    @elseif ($cambio)
                        <div class="flex gap-2" style="align-items:center; font-size:.8rem; margin:.3rem 0">
                            <span>{{ number_format($cambio['importe'], 2, ',', '.') }} {{ $cambio['moneda'] }} ≈ <b>{{ number_format($cambio['euros'], 2, ',', '.') }} €</b>
                                ({{ $cambio['fuente'] }}, {{ \Illuminate\Support\Carbon::parse($cambio['fecha'])->format('d/m/Y') }}{{ $cambio['oficial'] ? '' : ', orientativo' }})</span>
                            <button type="button" wire:click="convertirMoneda" wire:loading.attr="disabled" wire:target="convertirMoneda" class="focr-btn b-verde">Convertir a €</button>
                        </div>
                    @endif
                    <table class="focr-imp">
                        <tr><th></th><th>Base</th><th>% IVA @if ($pluginsIsp)<datalist id="focr-iva-auto"><option value="921"><option value="910"><option value="821"><option value="810"></datalist>@endif</th><th>Cuota</th><th></th></tr>
                        @foreach ([0, 1, 2] as $i)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td><input type="text" wire:model.blur="form.lineas.{{ $i }}.base" class="focr-in {{ isset($lineasMal[$i]) ? 'mal' : '' }}"></td>
                                <td><input type="text" wire:model.blur="form.lineas.{{ $i }}.pct" @if (($form['tipo_op'] ?? '') !== '') list="focr-iva-auto" title="Código de IVA: 921 / 821 (21 %) o 910 / 810 (10 %)" @endif class="focr-in {{ isset($lineasMal[$i]) ? 'mal' : '' }}"></td>
                                <td><input type="text" wire:model.blur="form.lineas.{{ $i }}.cuota" class="focr-in {{ isset($lineasMal[$i]) ? 'mal' : '' }}"></td>
                                <td title="La cuota se calcula sola al cambiar la base o el %"></td>
                            </tr>
                        @endforeach
                        <tr>
                            <td title="Retención">Ret.</td>
                            <td><input type="text" wire:model.blur="form.base_retencion" class="focr-in" placeholder="base"></td>
                            <td><input type="text" wire:model.blur="form.pct_retencion" class="focr-in" placeholder="%"></td>
                            <td><input type="text" wire:model.blur="form.cuota_retencion" class="focr-in" placeholder="cuota"></td>
                            <td><input type="text" wire:model.blur="form.codigo_retencion" class="focr-in" placeholder="cód." style="width:3.2rem; text-align:left"></td>
                        </tr>
                    </table>

                    @if ($actual['estado'] !== 'validada')
                        <div class="flex gap-2 focr-acciones" style="align-items:center">
                            @php
                                $cpNueva = $planCp && ($form['contrapartida'] ?? '') !== '' && ! isset($planCp[(string) $form['contrapartida']]);
                                $sinConvertir = ($form['moneda'] ?? 'EUR') !== 'EUR' && empty($form['original'])
                                    && (float) str_replace(',', '.', $form['total'] ?? '') === (float) ($actual['propuesta']['total'] ?? 0);
                                $pregunta = trim(($sinConvertir ? 'La factura está en '.$form['moneda'].' y los importes no se han convertido a euros. ' : '').($duplicados ? 'Parece DUPLICADA. ' : '').($noCuadra ? 'La factura NO CUADRA. ' : '')
                                    .($cpNueva ? 'La contrapartida '.$form['contrapartida'].' no está en el plan de cuentas (puedes crearla con «➕ cuenta nueva»). ' : ''));
                            @endphp
                            {{-- La pregunta se lee del propio botón al pulsar (data-*): wire:confirm se quedaba con la de antes
                                 al cambiar los datos de la factura (p.ej. tras "Leer con OCR" ya cuadraba y seguía preguntando) --}}
                            <button @disabled($lecturaDesde) type="button" data-atajo="validar" title="Validar (Ctrl + Intro)" wire:loading.attr="disabled" wire:target="validar" class="focr-btn b-verde acc-validar" style="flex:0 0 auto"
                                    data-pregunta="{{ $pregunta ? $pregunta.' ¿Validarla igualmente?' : '' }}" data-forzar="{{ $duplicados ? '1' : '0' }}"
                                    data-choque="{{ $choqueCuenta ?? '' }}"
                                    x-data x-on:click="const c = $el.dataset.choque;
                                        if (c && !await preguntar(c + ' Si la usas, en SAGE quedarían dos proveedores en la misma cuenta. ¿Quieres usarla igualmente?')) return;
                                        if (c && !await preguntar('¿Seguro del todo? Solo tiene sentido si el listado de proveedores de SAGE que tengo no está al día y esa cuenta es de verdad de este proveedor.')) return;
                                        const m = $el.dataset.pregunta; if (m && !await preguntar(m)) return; $wire.validar($el.dataset.forzar === '1', !!m, !!c)">
                                <span wire:loading.remove wire:target="validar">✅ Validar <small style="opacity:.75; font-weight:400">Ctrl+Intro</small></span>
                                <span wire:loading wire:target="validar">Guardando…</span>
                            </button>
                            <button @disabled($lecturaDesde) type="button" wire:click="rechazar('ISP')" wire:loading.attr="disabled" wire:target="rechazar" class="focr-btn b-gris" title="Rechazar por inversión del sujeto pasivo: añade _ISP al final del nombre del PDF">ISP</button>
                            <button @disabled($lecturaDesde) type="button" wire:click="rechazar('ADC')" wire:loading.attr="disabled" wire:target="rechazar" class="focr-btn b-gris" title="Rechazar por ADC (adquisición intracomunitaria): añade _ADC al final del nombre del PDF">ADC</button>
                            <button @disabled($lecturaDesde) type="button" wire:click="rechazar('A MANO')" wire:loading.attr="disabled" wire:target="rechazar" class="focr-btn b-gris" title="La llevo a mano fuera de Appmos (p. ej. IVA complejo): la rechaza con el motivo que escribas y el PDF vuelve a la carpeta tampón de Facturas recibidas">A mano</button>
                            <button @disabled($lecturaDesde) type="button" wire:click="marcarDuplicada" wire:loading.attr="disabled" wire:target="marcarDuplicada" class="focr-btn b-gris" title="Duplicada: añade _DUPLICADA al final del nombre y la mueve a la carpeta Duplicadas del periodo elegido">Duplicada</button>
                            <button @disabled($lecturaDesde) type="button" wire:click="rechazar('EMITIDA')" wire:loading.attr="disabled" wire:target="rechazar" class="focr-btn b-gris" title="Es una factura emitida por el cliente, no recibida: la rechaza y añade _EMITIDA al final del nombre del PDF">Emitida</button>
                            <input type="text" wire:model.blur="motivo" class="focr-in" style="flex:1; min-width:8rem; max-width:22rem" placeholder="Motivo del rechazo">
                            <button @disabled($lecturaDesde) type="button" data-atajo="rechazar" title="Rechazar (Alt + Intro): el motivo se añade al final del nombre del PDF (sin motivo, _RECHAZADA); no se mueve" wire:click="rechazar" wire:loading.attr="disabled" wire:target="rechazar" class="focr-btn b-rojo">✖ Rechazar</button>
                        </div>
                        @if (in_array($actual['estado'], ['rechazada', 'ilegible'], true))
                            <div style="margin-top:.35rem">
                                <button type="button" wire:click="reabrir('{{ $actual['id'] }}')" class="focr-btn b-gris" style="font-size:.7rem; padding:.15rem .5rem">↺ Volver a pendiente</button>
                            </div>
                        @endif
                    @else
                        <div class="flex gap-2" style="margin-top:.55rem; align-items:center; flex-wrap:wrap">
                            <span class="focr-chip c-ok">✔ Validada el {{ $actual['validada_el'] ?? '' }}{{ ! empty($actual['fila_excel']) ? ' · fila '.$actual['fila_excel'].' de '.($actual['excel'] ?? '') : '' }}</span>
                            <button type="button" wire:loading.attr="disabled" class="focr-btn b-gris" style="font-size:.75rem; padding:.2rem .6rem"
                                    wire:click="reabrir('{{ $actual['id'] }}')"
                                    wire:confirm="Se quita su fila del Excel del mes y vuelve a pendientes para corregirla y validarla otra vez. Si ese Excel ya se importó en SAGE, bórrala también en SAGE. ¿Seguir?">
                                ✎ Corregir (volver a pendiente)
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
        {{-- Recuadro central al instante en las acciones lentas de la revisión (el global solo sale pasados 0,8 s) --}}
        <x-contabilidad.procesando target="reproponer" titulo="Proponiendo proveedor y cuentas…" nota="Un momento. No cierres la página." />
        <x-contabilidad.procesando target="separar" titulo="Separando el PDF y leyendo las facturas…" nota="Un momento. No cierres la página." />
        <x-contabilidad.procesando target="releerOcr" titulo="Leyendo la factura con OCR…" nota="Puede tardar unos segundos." />
        <x-contabilidad.procesando target="escaneoDeCalidad" titulo="Pidiendo el escaneo de calidad a un PC…" nota="Un momento." />
        <x-contabilidad.procesando target="leerZona" titulo="Leyendo la zona marcada…" nota="Un momento." />
        <x-contabilidad.procesando target="validar" titulo="Guardando la factura…" nota="Un momento." />
    @endif

<script>
    // Barra que reparte el ancho entre el visor del PDF y los datos de la factura (arrastrar; se recuerda en este navegador; doble clic = restablecer)
    window.focrDivisor = window.focrDivisor || function () {
        const CLAVE = 'focr-form-ancho';
        const raiz = document.documentElement;
        try { const g = localStorage.getItem(CLAVE); if (g) raiz.style.setProperty('--focr-form-ancho', g); } catch (e) {}
        const fin = () => window.dispatchEvent(new Event('resize'));   // el PDF «ajustado al ancho» se vuelve a pintar
        return {
            arrastrando: false,
            empezar(e) { e.preventDefault(); this.arrastrando = true; document.body.style.userSelect = 'none'; document.body.style.cursor = 'col-resize'; },
            mover(e) {
                if (! this.arrastrando) return;
                const x = e.touches ? e.touches[0].clientX : e.clientX;
                const r = this.$el.parentElement.getBoundingClientRect();
                const p = Math.max(22, Math.min(70, (r.right - x) / r.width * 100));
                raiz.style.setProperty('--focr-form-ancho', p.toFixed(1) + '%');
            },
            soltar() {
                if (! this.arrastrando) return;
                this.arrastrando = false;
                document.body.style.userSelect = ''; document.body.style.cursor = '';
                try { localStorage.setItem(CLAVE, raiz.style.getPropertyValue('--focr-form-ancho').trim()); } catch (e) {}
                fin();
            },
            restablecer() {
                raiz.style.removeProperty('--focr-form-ancho');
                try { localStorage.removeItem(CLAVE); } catch (e) {}
                fin();
            },
        };
    };
    // Subida de facturas en la web: huella SHA-1 en el navegador (los 12 primeros hex = id de la factura, como id_fichero() de Python)
    window.focrSubida = window.focrSubida || function () {
        const sha1 = async (file) => {
            const buf = await crypto.subtle.digest('SHA-1', await file.arrayBuffer());
            return [...new Uint8Array(buf)].map(b => b.toString(16).padStart(2, '0')).join('').slice(0, 12);
        };
        return {
            archivos: [], encima: false,
            async elegir(lista) {
                const fs = [...lista].filter(f => /\.pdf$/i.test(f.name));
                if (!fs.length) return;
                const vistos = new Set();
                this.archivos = [];
                for (const f of fs) {
                    const a = { clave: Math.random().toString(36).slice(2), nombre: f.name, file: f, estado: 'huella', pct: 0, texto: '', id: '' };
                    this.archivos.push(a);
                }
                for (const a of this.archivos) {
                    try { a.id = await sha1(a.file); } catch (e) { a.estado = 'error'; a.texto = 'no puedo calcular la huella (¿https?)'; }
                }
                const ok = this.archivos.filter(a => a.estado === 'huella');
                const r = await this.$wire.huellasNuevas(ok.map(a => [a.id, a.nombre]));
                const subir = [];
                for (const a of ok) {
                    if (r.conocidas && r.conocidas[a.id]) { a.estado = 'ya'; a.texto = r.conocidas[a.id]; }
                    else if (vistos.has(a.id)) { a.estado = 'ya'; a.texto = 'repetida en esta subida'; }
                    else { vistos.add(a.id); a.estado = 'subiendo'; subir.push(a); }
                }
                if (!subir.length) return;
                // De 10 en 10: PHP descarta en silencio los ficheros que pasan de max_file_uploads (20) en una misma petición
                for (let i = 0; i < subir.length; i += 10) {
                    const lote = subir.slice(i, i + 10);
                    await new Promise((fin, fallo) => this.$wire.uploadMultiple('pdfsSubidos', lote.map(a => a.file), fin, fallo,
                        (e) => lote.forEach(a => a.pct = e.detail.progress)));
                    lote.forEach(a => { a.estado = 'subida'; });
                    await this.$wire.recibirPdfs();
                }
            },
        };
    };
</script>
</div>
