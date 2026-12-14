<div x-data x-on:keydown.escape.window="if ($wire.comOb || $wire.editEnt || $wire.ciEnt || $wire.pdEnt) $wire.cerrarModales()">
    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'todo'])
    @include('livewire._subnav_impuestos', ['activa' => 'seguimiento'])

    @php
        $color = \App\Support\Impuestos::COLOR;
        $letra = \App\Support\Impuestos::LETRA;
        $etq = \App\Support\Impuestos::ESTADOS;
        $vistas = ['anio' => 'Año', 'T1' => 'T1', 'T2' => 'T2', 'T3' => 'T3', 'T4' => 'T4', 'A' => 'Anuales'];
        $vistaSel = explode(',', $vista);   // varios periodos con Ctrl+clic
        $sinAsignar = $this->sinAsignar;
        $tarea = $this->tareaPdfsEstado;
    @endphp

    {{-- Ficha al pasar el ratón por una marca: estado, a qué pasa con el clic y la leyenda de colores (15-oct-2026) --}}
    @php
        $tipEstados = collect(['no', 'pendiente', 'revision', 'revisado', 'presentado', 'visto', 'nopresenta'])->map(fn ($k) => ['k' => $k, 'c' => $color[$k] ?? '', 'l' => $letra[$k] ?? '',
            'n' => $k === 'no' ? 'Vacío · no tiene que presentarlo' : $etq[$k]])->values();
    @endphp
    <div id="imp-tip" wire:ignore data-estados='@json($tipEstados)' class="imp-noprint"
        style="display:none; position:fixed; z-index:80; pointer-events:none; background:#fff; border:1px solid #9ca3af; border-radius:8px; box-shadow:0 8px 22px rgba(0,0,0,.22); padding:8px 10px; font-size:12px; color:#1f2937; min-width:250px"></div>

    <style>
        [x-cloak] { display: none !important; }
        .imp-tabla { border-collapse: separate; border-spacing: 0; font-size: 12px; background: #fff; }
        .imp-tabla th { background: #f9fafb; color: #6b7280; font-weight: 600; padding: 3px 4px; border-bottom: 1px solid #d1d5db; text-align: center; white-space: nowrap; }
        .imp-tabla td { padding: 2px 3px; border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
        .imp-tabla tr.imp-ult td { border-bottom: 1px solid #d1d5db; }
        .imp-sticky { position: sticky; left: 0; z-index: 2; background: #fff; min-width: 190px; max-width: 260px; border-right: 1px solid #e5e7eb; }
        th.imp-sticky { background: #f9fafb; z-index: 3; text-align: left; }
        .imp-qb { border-left: 2px solid #9ca3af; }
        .imp-tabla .imp-mod { border-left: 1px solid #e3e6ea; }
        .imp-tabla th[wire\:click]:hover { background: #eef2ff; }
        .imp-cel { display: inline-flex; align-items: center; gap: 1px; justify-content: center; min-width: 38px; }
        .imp-m { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 4px; border: 1px solid transparent;
                 color: #fff; font-weight: 700; font-size: 13px; line-height: 1; cursor: pointer; padding: 0; }
        .imp-m.no { background: #fff; border: 1px dashed transparent; }
        .imp-fantasma { display: inline-flex; align-items: center; opacity: .45; outline: 1px dashed #6b7280; outline-offset: 1px; border-radius: 4px; }
        .imp-fantasma:hover { opacity: .8; }
        .imp-cel:hover .imp-m.no { border-color: #9ca3af; }
        .imp-m:hover { filter: brightness(1.12); }
        .imp-pdf { display: inline-flex; padding: 0; margin: 0; background: none; border: 0; cursor: pointer; line-height: 0; }
        .imp-pdf svg { width: 19px; height: 19px; }
        .imp-xl svg { width: 19px; height: 19px; }
        .imp-pdf.gris { color: #cbd5e1 !important; }
        .imp-pdf.gris:hover { color: #94a3b8 !important; }
        .imp-xl.gris:hover svg { opacity: .8; }
        .imp-pdfw { position: relative; display: inline-flex; }
        .imp-pop { position: fixed; top: 0; left: 0; right: auto; z-index: 40; background: #fff; border: 1px solid #9ca3af; border-radius: 6px; box-shadow: 0 6px 18px rgba(0,0,0,.2);
                   padding: 4px; min-width: 220px; max-width: 340px; text-align: left; white-space: normal; }
        .imp-pop a, .imp-pop button { display: block; width: 100%; text-align: left; padding: 3px 6px; font-size: 12px; color: #1f2937; border-radius: 4px; background: none; border: 0; cursor: pointer; }
        .imp-pop a:hover, .imp-pop button:hover { background: #f3f4f6; }
        .imp-qw:hover .imp-qx { display: block; }
        .imp-qx { display: none; position: absolute; top: -8px; right: -7px; width: 13px; height: 13px; border-radius: 9999px; background: #b91c1c; color: #fff; font-size: 11px; line-height: 12px; text-align: center; padding: 0; border: 0; cursor: pointer; z-index: 5; }
        .imp-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: #374151; }
        .imp-chip i { display: inline-block; width: 14px; height: 14px; border-radius: 3px; font-style: normal; text-align: center; line-height: 18px; color: #fff; font-weight: 700; }
        .imp-btn { padding: 3px 10px; font-size: 13px; border: 1px solid #d1d5db; background: #fff; color: #374151; }
        .imp-btn.on { background: #4f46e5; border-color: #4f46e5; color: #fff; }
        @page { size: A4 landscape; margin: 8mm; }
        @media print {
            nav, header, .hojas, .imp-noprint, .imp-pdfw, .imp-pdf, .imp-xl, .imp-qx, .imp-com:not(.tiene), .imp-av.sin_comunicar, #imp-fichero, button[title="Información"] { display: none !important; }
            body { background: #fff !important; }
            .imp-solo-print { display: block !important; }
            #imp-pagina { padding: 0 !important; }
            .overflow-x-auto { overflow: visible !important; border: 0 !important; box-shadow: none !important; }
            .imp-tabla { font-size: 9px; }
            .imp-tabla th, .imp-tabla td { padding: 1px 2px; }
            .imp-sticky { position: static !important; min-width: 0; max-width: 150px; white-space: normal !important; }
            .imp-m { width: 15px; height: 15px; font-size: 10px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .imp-chip i { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .imp-cel { min-width: 0; }
            tr { break-inside: avoid; }
            thead { display: table-header-group; }
        }
        .imp-cel { position: relative; }
        .imp-av { background: none; border: 0; padding: 0 1px; margin: 0; position: relative; display: inline-flex; align-items: center; vertical-align: middle; font-size: 13px; line-height: 1; white-space: nowrap; cursor: pointer; color: #9ca3af; opacity: .7; }
        .imp-av .ok { position: absolute; right: -3px; bottom: -3px; font-size: 9px; line-height: 1; background: #fff; border-radius: 50%; padding: 0 1px; }
        .imp-pet { background: none; border: 0; padding: 0 1px; margin: 0; position: relative; display: inline-flex; align-items: center; vertical-align: middle; font-size: 13px; line-height: 1; cursor: pointer; }
        .imp-pet .ok { position: absolute; right: -3px; bottom: -3px; font-size: 9px; line-height: 1; background: #fff; border-radius: 50%; padding: 0 1px; color: #16a34a; }
        .imp-av.comunicado { color: #2563eb; opacity: 1; }
        .imp-av.respondido { color: #16a34a; opacity: 1; }
        .imp-falta { font-size: 12px; margin-left: 1px; }
        .imp-av.sin_comunicar:hover { opacity: 1; }
        .imp-avp { text-align: left; white-space: normal; width: 300px; padding: 8px; left: 0; right: auto; font-size: 12px; }
        .imp-avp .e { display: block; width: 100%; padding: 3px 6px; margin-bottom: 2px; border-radius: 4px; border: 1px solid transparent; background: none; text-align: left; cursor: pointer; }
        .imp-avp .e.on { border-color: #9ca3af; background: #f3f4f6; font-weight: 600; }
        .imp-com { background: none; border: 0; padding: 0; margin: 0; line-height: 0; cursor: pointer; color: #9ca3af; }
        .imp-com svg { width: 19px; height: 19px; }
        .imp-com.tiene { color: #f59e0b; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .imp-com.tiene:hover { color: #d97706; }
        .imp-com:not(.tiene) { opacity: .7; }
        .imp-com:not(.tiene):hover { opacity: 1; color: #6b7280; }
        .imp-xl.gris svg, .imp-xl.imp-pdf.gris svg { filter: grayscale(1); opacity: .45; }
        .imp-com.oculta:not(.tiene) { visibility: hidden; }
        .imp-cel:hover .imp-com.oculta:not(.tiene) { visibility: visible; }
        .imp-btn:first-child { border-radius: 6px 0 0 6px; } .imp-btn:last-child { border-radius: 0 6px 6px 0; }
    </style>

    <div class="p-3 space-y-2" id="imp-pagina">
        <div class="imp-solo-print" style="display:none; font-size:12px">
            <b style="font-size:16px">Impuestos {{ $ejercicio }}</b> · vista: {{ $this->vistaTexto() }}
            @if ($filtroModelo !== '') · impuesto {{ $filtroModelo }} @endif @if ($filtroGrupo !== '') · grupo {{ $filtroGrupo === 'ninguno' ? 'ninguno' : ($grupos->firstWhere('id', (int) $filtroGrupo)->nombre ?? '') }} @endif @if (trim($buscar) !== '') · «{{ $buscar }}» @endif @if ($filtroAviso !== '') · aviso: {{ ['sin_comunicar' => 'sin comunicar', 'comunicado' => 'comunicado', 'respondido' => 'respondido', 'falta' => 'falta comunicar'][$filtroAviso] }} @endif @if ($soloPendientes) · solo con pendientes @endif @if ($filtroEstados) · estados: {{ collect($filtroEstados)->map(fn ($k) => \App\Support\Impuestos::ESTADOS[$k])->implode(', ') }} @endif
            · {{ $verTodos ? 'todos los clientes' : 'mis clientes' }} · impreso el {{ now()->format('d/m/Y H:i') }}
            <div style="display:flex; flex-wrap:wrap; gap:2px 12px; margin-top:3px; font-size:10px">
                @foreach (['pendiente', 'revision', 'revisado', 'presentado', 'visto', 'nopresenta'] as $e)
                    <span class="imp-chip"><i class="imp-m" style="width:13px; height:13px; font-size:9px; background:{{ $color[$e] }}">{{ $letra[$e] }}</i>{{ $etq[$e] }}</span>
                @endforeach
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3 imp-noprint">
            <h1 class="text-2xl font-semibold text-gray-900">Impuestos</h1>
            <x-neteges-info>Una fila por cliente. Orden: trimestre → mes → impuesto (01 02 03 | T1, 04 05 06 | T2…; el D2 entre T1 y 04) y al final las anuales. Pulsa el título de un trimestre
            o de «Anuales» para comprimirlo (queda una casilla con lo peor que haya dentro: rojo con el nº de pendientes). Los meses solo salen si algún cliente declara por meses.
            IS, depósito de cuentas y legalización muestran el ejercicio anterior (IS {{ $ejercicio - 1 }} se sigue en {{ $ejercicio }}). 202: pagos 1P (abril), 2P (octubre) y 3P (diciembre); el mes anterior sale una réplica difuminada (la misma casilla, se marca en cualquiera de las dos).
            Si un cliente tiene dos declaraciones del mismo impuesto, la segunda lleva delante las 3 primeras letras de su etiqueta.</x-neteges-info>
            <div class="flex items-center gap-1">
                <button type="button" wire:click="cambiarEjercicio(-1)" class="px-2 py-0.5 bg-white border border-gray-300 rounded hover:bg-gray-50">◀</button>
                <span class="px-2 font-semibold">{{ $ejercicio }}</span>
                <button type="button" wire:click="cambiarEjercicio(1)" class="px-2 py-0.5 bg-white border border-gray-300 rounded hover:bg-gray-50">▶</button>
            </div>
            <div class="inline-flex">
                @foreach ($vistas as $k => $t)
                    <button type="button" wire:click="elegirVista('{{ $k }}', $event.ctrlKey || $event.metaKey, $event.shiftKey)" class="imp-btn {{ in_array($k, $vistaSel, true) ? 'on' : '' }}"
                        title="{{ $k === 'anio' ? 'Año completo' : 'Clic: solo '.($k === 'A' ? 'los impuestos anuales' : $t).' · Ctrl+clic: añadirlo o quitarlo · Mayús+clic: rango desde el último pulsado' }}">{{ $t }}</button>
                @endforeach
            </div>
            @livewire('dias-cortesia', [], key('dias-cortesia'))
            <div class="inline-flex">
                @foreach (\App\Support\Impuestos::MESES as $i => $t)
                    @php $cierra = ($i + 1) % 3 === 0; @endphp
                    <button type="button" wire:click="elegirVista('{{ sprintf('%02d', $i + 1) }}', $event.ctrlKey || $event.metaKey, $event.shiftKey)" class="imp-btn {{ in_array(sprintf('%02d', $i + 1), $vistaSel, true) ? 'on' : '' }}" style="padding:3px 7px"
                        title="{{ $cierra ? 'Mes '.$t.' y, como cierra el trimestre, también los trimestrales T'.(($i + 1) / 3).' y los pagos del 202 que toquen' : 'Solo los impuestos mensuales de '.$t }} · Ctrl+clic: añadirlo o quitarlo · Mayús+clic: rango desde el último pulsado">{{ $t }}@if ($cierra) <span style="opacity:.75">+T{{ ($i + 1) / 3 }}</span>@endif</button>
                @endforeach
            </div>
            {{-- Leyenda: botón junto a los meses; el detalle en un modal --}}
            <div x-data="{ ley: false }" x-on:keydown.escape.window="ley = false" class="imp-noprint">
                <button type="button" x-on:click="ley = true" class="imp-btn" style="border-radius:6px" title="Qué significa cada color y cómo se usa">❓ Leyenda</button>
                <template x-teleport="body">
                <div x-show="ley" x-cloak style="display:none; position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.35); align-items:center; justify-content:center" x-bind:style="ley ? 'display:flex' : 'display:none'" x-on:click.self="ley = false">
                    <div class="p-4 bg-white rounded-lg shadow-xl" style="width:560px; max-width:94vw; max-height:90vh; overflow:auto">
                        <div class="flex items-center justify-between mb-2">
                            <b class="text-lg">Leyenda</b>
                            <button type="button" x-on:click="ley = false" class="px-2 text-xl leading-none text-gray-500 hover:text-gray-800">×</button>
                        </div>
                        <div class="flex flex-col gap-1.5 mb-3">
<span class="imp-chip"><i class="imp-m" style="width:18px; height:18px; border:1px dashed #9ca3af; background:#fff"></i>vacío = no tiene que presentarlo</span>
            @foreach (['pendiente', 'revision', 'revisado', 'presentado', 'visto', 'nopresenta'] as $e)
                <span class="imp-chip"><i class="imp-m" style="width:18px; height:18px; font-size:11px; background:{{ $color[$e] }}">{{ $letra[$e] }}</i>{{ $etq[$e] }} <b>({{ $cuenta[$e] }})</b></span>
            @endforeach
                        </div>
                        <div class="text-sm text-gray-700">Un clic en la casilla pasa al siguiente estado: vacío → pendiente → listo para revisión → revisado → presentado → visto por Marta (este último solo lo marca ella).
                Mayús+clic en una casilla = «no se presenta este periodo» (gris –: p. ej. un 111, 115 o 349 sin movimientos; otro Mayús+clic o un clic lo reabre como pendiente).
                La casilla vacía (no hay obligación) solo se dibuja al pasar el ratón por encima, para poder activarla.<br>
                Icono PDF: de color = hay PDF; gris = pulsa para subirlo (el borrador en revisión/revisado, el presentado después). Hojas apiladas = varios documentos.
                💬 = comentarios de la casilla.</div>
                    </div>
                </div>
                </template>
            </div>
            @if ($this->puedeTodos() && $sinAsignar->count())
                <button type="button" wire:click="$toggle('mostrarSinAsignar')" class="imp-btn {{ $mostrarSinAsignar ? 'on' : '' }}" style="border-radius:6px; border-color:#f59e0b; margin-left:auto"
                    title="PDF de OneDrive que no se han podido atribuir a ningún cliente">📄 {{ $sinAsignar->sum('n') }} PDF sin cliente</button>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-3 text-sm imp-noprint" style="position:sticky; top:0; z-index:25; background:#f9fafb; padding:.4rem 0">   {{-- fila de filtros y botones: fija al desplazarse por los clientes --}}
            {{-- Buscar cliente con la ✕ de borrar dentro (sale si hay algo escrito) y, justo después, Míos / Todos (15-oct-2026) --}}
            <div style="position:relative; display:inline-block">
                <input type="text" wire:model.live.debounce.300ms="buscar" placeholder="Buscar cliente…" class="py-1 text-sm border-gray-300 rounded-md" style="padding-right:1.6rem">
                @if ($buscar !== '')
                    <button type="button" wire:click="$set('buscar', '')" title="Borrar la búsqueda" aria-label="Borrar la búsqueda"
                        style="position:absolute; right:.35rem; top:50%; transform:translateY(-50%); background:none; border:0; padding:0 2px; color:#6b7280; font-size:15px; line-height:1; cursor:pointer">✕</button>
                @endif
            </div>
            @if ($this->puedeTodos())
                <div style="display:inline-flex" title="Míos: solo tus impuestos (los de tus clientes o asignados a ti). Todos: los de todos los clientes">
                    <button type="button" wire:click="$set('verTodos', false)" class="imp-btn {{ $verTodos ? '' : 'on' }}">👤 Míos</button>
                    <button type="button" wire:click="$set('verTodos', true)" class="imp-btn {{ $verTodos ? 'on' : '' }}">👥 Todos</button>
                </div>
            @endif
            <select wire:model.live="filtroModelo" class="py-1 text-sm border-gray-300 rounded-md">
                <option value="">Todos los impuestos</option>
                @foreach ($modelos as $m)
                    <option value="{{ $m->codigo }}">{{ $m->codigo }} · {{ $m->nombre }}</option>
                @endforeach
            </select>
            @if ($grupos->count())
                <select wire:model.live="filtroGrupo" class="py-1 text-sm border-gray-300 rounded-md" title="Filtrar por grupo de empresas">
                    <option value="">Todos los grupos</option>
                    @foreach ($grupos as $gr)<option value="{{ $gr->id }}">{{ $gr->nombre }}</option>@endforeach
                    <option value="ninguno">Sin grupo</option>
                </select>
            @endif
            <select wire:model.live="filtroAviso" class="py-1 text-sm border-gray-300 rounded-md" title="Filtrar por el aviso al cliente (✉) de los periodos que se ven">
                <option value="">Aviso al cliente: todos</option>
                <option value="sin_comunicar">✉ Sin comunicar</option>
                <option value="comunicado">✉ Comunicado</option>
                <option value="respondido">✉✔ Respondido</option>
                <option value="falta">❗ Falta comunicar algún impuesto</option>
            </select>
            {{-- Filtro por estado de la casilla, varios a la vez (15-oct-2026): p. ej. todo menos «Presentado». Ninguno marcado = todos. --}}
            @php $nEst = count($filtroEstados); $todosEst = array_keys(\App\Support\Impuestos::COLOR); @endphp
            <div class="imp-pdfw" style="position:relative" x-data="{ o: false }" x-on:click.outside="o = false">
                <button type="button" x-on:click="o = !o" class="py-1 text-sm bg-white border border-gray-300 rounded-md" style="padding-left:.6rem; padding-right:.6rem; {{ $nEst ? 'border-color:#4f46e5; color:#4338ca; font-weight:600' : '' }}"
                    title="Ver solo las casillas de los estados marcados">Estados: {{ $nEst ? collect($filtroEstados)->map(fn ($k) => $letra[$k])->implode(' ') : 'todos' }} ▾</button>
                <div class="imp-pop imp-avp" x-show="o" x-cloak style="display:none; width:260px">
                    @foreach ($todosEst as $k)
                        <label style="display:flex; align-items:center; gap:6px; padding:2px 4px; cursor:pointer">
                            <input type="checkbox" value="{{ $k }}" wire:model.live="filtroEstados" class="border-gray-300 rounded">
                            <span class="imp-m" style="background:{{ $color[$k] }}; cursor:pointer">{{ $letra[$k] }}</span> {{ $etq[$k] }}
                        </label>
                    @endforeach
                    <div style="display:flex; gap:4px; border-top:1px solid #e5e7eb; margin-top:4px; padding-top:4px">
                        <button type="button" class="e" style="text-align:center" wire:click="$set('filtroEstados', [])">Todos</button>
                        <button type="button" class="e" style="text-align:center" wire:click="$set('filtroEstados', {{ json_encode(array_values(array_diff($todosEst, ['presentado', 'visto', 'nopresenta']))) }})" title="Pendiente, revisión y revisado">Sin presentar</button>
                    </div>
                </div>
            </div>
            <label class="inline-flex items-center gap-1"><input type="checkbox" wire:model.live="soloPendientes" class="border-gray-300 rounded"> Solo con pendientes</label>
            <label class="inline-flex items-center gap-1"><input type="checkbox" wire:model.live="incluirBajas" class="border-gray-300 rounded"> Incluir bajas e inactivos</label>
            <button type="button" onclick="window.print()" class="imp-btn" style="border-radius:6px" title="Imprimir la lista tal como está en pantalla (A4 apaisado)" aria-label="Imprimir">🖨</button>
            <button type="button" wire:click="exportarExcel" wire:loading.attr="disabled" wire:target="exportarExcel" class="imp-btn" style="border-radius:6px" title="Descargar en Excel la lista tal como está filtrada, con colores y comentarios" aria-label="Excel"><svg width="22" height="22" viewBox="0 0 24 24" style="display:block"><rect x="8" y="2" width="14" height="20" rx="2" fill="#fff" stroke="#21a366" stroke-width="1.4"/><path d="M12 7h8M12 11h8M12 15h8M12 19h8M16 2v20" stroke="#21a366" stroke-width="1" opacity=".55"/><rect x="1" y="5" width="13" height="14" rx="2" fill="#107c41"/><path d="M4.6 9l6 6M10.6 9l-6 6" stroke="#fff" stroke-width="2" stroke-linecap="round"/></svg></button>
            @if ($this->puedeTodos())
                <button type="button" wire:click="actualizarPdfs" wire:loading.attr="disabled" class="imp-btn" style="border-radius:6px"
                    title="Un PC busca en OneDrive los PDF de impuestos de {{ $ejercicio }} y los sube aquí">🔄 Buscar PDF en OneDrive</button>
                <button type="button" wire:click="actualizarLibros" class="imp-btn" style="border-radius:6px"
                    title="Un PC mira si has modificado a mano algún libro de IVA (Excel «IVA …») en OneDrive y actualiza la copia de la casilla 303. Se hace solo cada pocos minutos; el botón lo fuerza.">📒 Actualizar libros IVA</button>
                @if (preg_match('/^\d{2}$/', (string) $vista))
                    <button type="button" wire:click="agruparIva" wire:loading.attr="disabled" class="imp-btn" style="border-radius:6px"
                        title="Deja en Grupo/Impuestos/MM Mes una versión reducida de los libros de IVA y las retenciones de este mes de cada empresa del Grupo: sin pestañas de control ni avisos, sin facturas sin IVA y sin las notas de Appmos; lo que hayas añadido tú se queda. Los que ya estén allí no se tocan.">🧾 Agrupar IVA y retenciones del Grupo</button>
                    @php $ti = $this->tareaIvaGrupo; $ri = $ti ? json_decode($ti->resultado ?? 'null', true) : null; @endphp
                    @if ($ti)
                        @if (in_array($ti->estado, ['pendiente', 'en_curso']))<span wire:poll.5s></span>@endif
                        @php $colorTi = ['ok' => '#15803d', 'error' => '#b91c1c'][$ti->estado] ?? '#4338ca'; @endphp
                        <span class="text-xs" style="color: {{ $colorTi }}" title="{{ is_array($ri) ? ($ri['fichero'] ?? '') : '' }}">
                            {{ ['pendiente' => '⏳ IVA en cola', 'en_curso' => '⏳ Agrupando IVA…', 'ok' => '✅ IVA agrupado', 'error' => '❌ IVA con error'][$ti->estado] ?? $ti->estado }}
                            {{ \Illuminate\Support\Carbon::parse($ti->terminada_at ?? $ti->created_at)->diffForHumans() }}
                        </span>
                        <x-neteges-info>
                            Último agrupado de IVA y retenciones: {{ \Illuminate\Support\Carbon::parse($ti->terminada_at ?? $ti->created_at)->diffForHumans() }}
                            @if (is_array($ri) && isset($ri['resumen'])) · {{ $ri['resumen'] }} @endif
                            @if (is_array($ri) && ! empty($ri['fichero'])) <br>Carpeta: <b>{{ $ri['fichero'] }}</b> @endif
                            @foreach ((array) ($ri['creados'] ?? []) as $x) <br>✅ {{ $x }} @endforeach
                            @foreach ((array) ($ri['distintos'] ?? []) as $x) <br>⚠ No coincide: {{ $x }} @endforeach
                            @foreach ((array) ($ri['avisos'] ?? []) as $x) <br>ℹ {{ $x }} @endforeach
                            @if (is_array($ri) && ! empty($ri['error'])) <br>Error: {{ $ri['error'] }} @endif
                        </x-neteges-info>
                    @endif
                    <button type="button" wire:click="agruparVencimientos" wire:loading.attr="disabled" class="imp-btn" style="border-radius:6px"
                        title="Junta en un solo Excel los vencimientos de este mes de las empresas del Grupo, con el formato de Z:\VENCIMIENTOS\Vencimientos _MM_AAAA.xlsx. Toma el «MM Vtos …» que has repasado en la carpeta Vtos de cada empresa (el más reciente) y lo deja en Grupo/Vencimientos/MM AAAA.">📅 Agrupar vencimientos del Grupo</button>
                    @php $tg = $this->tareaVencGrupo; $rg = $tg ? json_decode($tg->resultado ?? 'null', true) : null; @endphp
                    @if ($tg)
                        @if (in_array($tg->estado, ['pendiente', 'en_curso']))<span wire:poll.5s></span>@endif
                        @php $colorTg = ['ok' => '#15803d', 'error' => '#b91c1c'][$tg->estado] ?? '#4338ca'; @endphp
                        <span class="text-xs" style="color: {{ $colorTg }}" title="{{ is_array($rg) ? ($rg['fichero'] ?? '') : '' }}">
                            {{ ['pendiente' => '⏳ Agrupado en cola', 'en_curso' => '⏳ Agrupando…', 'ok' => '✅ Agrupado terminado', 'error' => '❌ Agrupado con error'][$tg->estado] ?? $tg->estado }}
                            {{ \Illuminate\Support\Carbon::parse($tg->terminada_at ?? $tg->created_at)->diffForHumans() }}
                        </span>
                        <x-neteges-info>
                            Último agrupado de vencimientos: {{ \Illuminate\Support\Carbon::parse($tg->terminada_at ?? $tg->created_at)->diffForHumans() }} ·
                            {{ ['pendiente' => 'en cola', 'en_curso' => 'en marcha…', 'ok' => 'terminado', 'error' => 'con error'][$tg->estado] ?? $tg->estado }}
                            @if (is_array($rg) && isset($rg['resumen'])) · {{ $rg['resumen'] }} @endif
                            @if (is_array($rg) && ! empty($rg['fichero'])) <br>Fichero: <b>{{ $rg['fichero'] }}</b> @endif
                            @if (is_array($rg) && ! empty($rg['error'])) <br>Error: {{ $rg['error'] }} @endif
                        </x-neteges-info>
                    @endif
                @endif
                @if ($tarea)
                    @if (in_array($tarea->estado, ['pendiente', 'en_curso']))<span wire:poll.5s class="text-xs text-indigo-700">⏳ buscando…</span>@endif
                    <x-neteges-info>
                Última búsqueda de PDF en OneDrive: {{ \Illuminate\Support\Carbon::parse($tarea->terminada_at ?? $tarea->created_at)->diffForHumans() }} ·
                {{ ['pendiente' => 'en cola', 'en_curso' => 'en marcha…', 'ok' => 'terminada', 'error' => 'con error'][$tarea->estado] ?? $tarea->estado }}
                @php $res = json_decode($tarea->resultado ?? 'null', true); @endphp
                @if (is_array($res) && isset($res['resumen'])) · {{ $res['resumen'] }} @endif
                    </x-neteges-info>
                @endif
            @endif
        </div>

        @if ($aviso)
            <div class="text-xs text-indigo-700 imp-noprint">{{ $aviso }}</div>
        @endif
        @error('archivo') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
        <div wire:loading wire:target="archivo" class="text-xs text-indigo-700 imp-noprint">Subiendo el fichero…</div>

        {{-- PDF de OneDrive que no se han podido atribuir a un cliente --}}
        @if ($mostrarSinAsignar && $sinAsignar->count())
            <div class="p-3 bg-white border border-amber-300 rounded-lg" style="max-width:900px">
                <div class="mb-1 text-sm font-semibold">PDF sin cliente <span class="font-normal text-gray-500">— elige un nombre y busca la entidad: se asignan todos los de ese nombre y se recuerda para los próximos</span></div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($sinAsignar as $s)
                        <button type="button" wire:click="$set('asignarTexto', @js($s->cliente_texto))"
                            class="imp-btn {{ $asignarTexto === $s->cliente_texto ? 'on' : '' }}" style="border-radius:6px">{{ $s->cliente_texto ?: '(sin nombre)' }} <b>{{ $s->n }}</b></button>
                    @endforeach
                </div>
                @if ($asignarTexto !== '')
                    <div class="mt-2 text-sm">
                        «{{ $asignarTexto }}» es →
                        <input type="text" wire:model.live.debounce.300ms="buscarEnt" placeholder="Buscar entidad…" class="py-1 text-sm border-gray-300 rounded-md" autofocus>
                        <input type="text" wire:model="asignarEtiqueta" placeholder="Etiqueta (solo si es otra declaración del mismo cliente)" class="py-1 text-sm border-gray-300 rounded-md" style="width:340px">
                        @foreach ($this->resultadosEntidad as $e)
                            <button type="button" wire:click="asignar({{ $e->id }})" class="imp-btn" style="border-radius:6px; margin-left:4px">{{ $e->entidad }}{{ $e->estado == 1 ? '' : ' (baja)' }}</button>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        @if ($editEnt)
            <div class="imp-noprint" style="position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.35); display:flex; align-items:center; justify-content:center" wire:click.self="cerrarEntidad">
                <div style="background:#fff; border-radius:8px; padding:14px; width:min(1600px, 96vw); max-height:90vh; overflow:auto; box-shadow:0 10px 30px rgba(0,0,0,.3)">
                    <div class="flex items-start justify-between gap-3">
                        <div class="font-semibold text-gray-900">{{ \Illuminate\Support\Facades\DB::table('entidades')->where('id', $editEnt)->value('entidad') }}</div>
                        <div class="flex items-center gap-3">
                            <a href="{{ route('entidad.edit', $editEnt) }}" class="text-xs text-indigo-700 hover:underline" target="_blank">Abrir la ficha de la entidad ↗</a>
                            <button type="button" wire:click="cerrarEntidad" class="text-gray-400 hover:text-gray-700" title="Cerrar">✕</button>
                        </div>
                    </div>
                    @livewire('entidad-impuestos', ['entidadId' => $editEnt], key('ei-modal-'.$editEnt))
                </div>
            </div>
        @endif

        @if ($pdEnt)
            @livewire('impuesto-peticion', ['entId' => $pdEnt, 'periodo' => $pdPer, 'ejercicio' => $ejercicio, 'verTodos' => $verTodos], key('pd-'.$pdEnt.'-'.$pdPer))
        @endif
        @if ($fbEnt)
            <div class="imp-noprint" style="position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.35); display:flex; align-items:center; justify-content:center" wire:click.self="cerrarFicherosBase" x-on:keydown.escape.window="$wire.cerrarFicherosBase()">
                <div style="background:#fff; border-radius:8px; padding:14px; width:min(1100px, 96vw); max-height:90vh; overflow:auto; box-shadow:0 10px 30px rgba(0,0,0,.3)">
                    <div class="flex items-start justify-between gap-3 mb-2">
                        <div class="font-semibold text-gray-900">📂 Ficheros base de SAGE · {{ \Illuminate\Support\Facades\DB::table('entidades')->where('id', $fbEnt)->value('entidad') }}</div>
                        <button type="button" wire:click="cerrarFicherosBase" class="text-gray-400 hover:text-gray-700" title="Cerrar">✕</button>
                    </div>
                    @livewire('ficheros-base-subida', ['entidadId' => $fbEnt, 'abierto' => true], key('fb-imp-'.$fbEnt))
                </div>
            </div>
        @endif
        @if ($mrEnt)
            <div class="imp-noprint" style="position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.35); display:flex; align-items:center; justify-content:center" wire:click.self="mrCerrar" x-on:keydown.escape.window="$wire.mrCerrar()">
                <div style="background:#fff; border-radius:8px; padding:14px; width:min(1100px, 96vw); max-height:90vh; overflow:auto; box-shadow:0 10px 30px rgba(0,0,0,.3)">
                    <div class="flex items-start justify-between gap-3 mb-2">
                        <div class="font-semibold text-gray-900">🔎 Revisión del mayor · {{ \Illuminate\Support\Facades\DB::table('entidades')->where('id', $mrEnt)->value('entidad') }} · {{ $mrPer }}</div>
                        <button type="button" wire:click="mrCerrar" class="text-gray-400 hover:text-gray-700" title="Cerrar">✕</button>
                    </div>
                    @livewire('contabilidad.revision-mayor', ['entidadId' => $mrEnt, 'periodo' => $mrPer, 'modal' => true], key('mr-'.$mrEnt.'-'.$mrPer))
                </div>
            </div>
        @endif
        @if ($vtEnt)
            @livewire('impuesto-vencimientos', ['entId' => $vtEnt, 'periodo' => $vtPer, 'notarios' => $vtNotarios], key('vt-'.$vtEnt.'-'.$vtPer.'-'.(int) $vtNotarios))
        @endif
        @if ($ciEnt)
            @livewire('impuesto-correo', ['entId' => $ciEnt, 'bloque' => $ciBloque, 'ejercicio' => $ejercicio, 'verTodos' => $verTodos], key('ci-'.$ciEnt.'-'.$ciBloque.'-'.$ejercicio))
        @endif

        @if ($comOb)
            @php $cd = $this->comentariosAbiertos; @endphp
            <div class="imp-noprint" style="position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.35); display:flex; align-items:center; justify-content:center" wire:click.self="cerrarComentarios">
                <div style="background:#fff; border-radius:8px; padding:14px; width:min(560px, 94vw); max-height:80vh; overflow:auto; box-shadow:0 10px 30px rgba(0,0,0,.3)">
                    <div class="flex items-start justify-between gap-3 mb-2">
                        <div>
                            <div class="font-semibold text-gray-900">{{ $cd['ob']->entidad }}</div>
                            <div class="text-xs text-gray-500">{{ ctype_digit($cd['ob']->codigo) ? 'M'.$cd['ob']->codigo : $cd['ob']->codigo }}@if ($cd['ob']->etiqueta !== '') · {{ $cd['ob']->etiqueta }}@endif · {{ \App\Support\Impuestos::etiquetaPeriodo($comPer, $ejercicio, $cd['ob']->desfase) }}</div>
                        </div>
                        <button type="button" wire:click="cerrarComentarios" class="text-gray-400 hover:text-gray-700" title="Cerrar">✕</button>
                    </div>
                    @forelse ($cd['lista'] as $c)
                        <div class="py-1.5 border-b border-gray-100" wire:key="cm-{{ $c->id }}">
                            <div class="flex items-center justify-between text-xs text-gray-500">
                                <span><b>{{ $c->name ?: '—' }}</b> · {{ \Illuminate\Support\Carbon::parse($c->created_at)->format('d/m/Y H:i') }}</span>
                                @if ($c->user_id === auth()->id() || $this->puedeTodos())
                                    <button type="button" wire:click="borrarComentario({{ $c->id }})" wire:confirm="¿Borrar este comentario?" class="text-gray-400 hover:text-red-600">✕</button>
                                @endif
                            </div>
                            @if ($c->texto !== '') <div class="text-sm text-gray-800" style="white-space:pre-wrap">{{ $c->texto }}</div> @endif
                            @if ($c->obligatorio)
                                <div class="mt-1 text-xs" style="color: {{ $c->validado_at ? '#15803d' : '#b91c1c' }}">
                                    @if ($c->validado_at) ✔ Leído y validado por {{ $c->validador ?: '—' }} el {{ \Illuminate\Support\Carbon::parse($c->validado_at)->format('d/m/Y H:i') }}
                                    @else ⚠ Lectura obligatoria: mientras no se valide, la casilla avisa y no deja cambiar el estado. @endif
                                    <button type="button" wire:click="validarComentario({{ $c->id }})" class="ml-1 px-2 py-0.5 border rounded" style="border-color: currentColor">{{ $c->validado_at ? 'Desmarcar' : 'Leído y validado' }}</button>
                                </div>
                            @endif
                            @if ($c->user_id === auth()->id() || $this->puedeTodos())
                                <button type="button" wire:click="alternarObligatorio({{ $c->id }})" class="text-xs text-gray-500 hover:underline">{{ $c->obligatorio ? 'Quitar lectura obligatoria' : '⚠ Hacer de lectura obligatoria' }}</button>
                            @endif
                            @if ($c->adjunto_nombre)
                                <a href="{{ route('impuestos.adjunto', $c->id) }}" target="_blank" class="text-sm text-indigo-700 hover:underline">📎 {{ $c->adjunto_nombre }}
                                    <span class="text-xs text-gray-400">({{ ($c->adjunto_tam ?? 0) > 1048576 ? number_format($c->adjunto_tam / 1048576, 1, ',', '.').' MB' : number_format(($c->adjunto_tam ?? 0) / 1024, 0, ',', '.').' KB' }})</span></a>
                                <button type="button" wire:click="quitarAdjunto({{ $c->id }})" wire:confirm="¿Borrar el fichero de este comentario? El comentario se queda; el fichero se elimina." class="text-gray-400 hover:text-red-600" title="Borrar el fichero (el comentario se queda)">🗑</button>
                            @elseif ($c->user_id === auth()->id() || $this->puedeTodos())
                                <button type="button" x-on:click="$wire.adjuntarA = {{ $c->id }}; document.getElementById('imp-fichero-com').click()" class="text-xs text-indigo-700 hover:underline" title="Un fichero por comentario, hasta 20 MB">📎 Adjuntar fichero</button>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-500">Todavía no hay comentarios.</p>
                    @endforelse
                    <form wire:submit="comentar" class="mt-2">
                        <textarea wire:model="comTexto" rows="2" placeholder="Nuevo comentario…" class="w-full text-sm border-gray-300 rounded-md" autofocus
                            x-on:keydown.ctrl.enter.prevent="$wire.comentar()"></textarea>
                        <div class="flex flex-wrap items-center gap-2 mt-1">
                            <x-subir-fichero wire:model="comArchivo" :fichero="$comArchivo" neutro texto="Adjuntar fichero"
                                title="Un fichero por comentario, hasta 20 MB. Sin texto, se guarda al elegirlo; con texto, pulsa «Añadir comentario»" />
                            @error('comArchivo') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                            <label class="text-sm text-gray-700" title="Hasta que alguien lo marque como leído y validado, la casilla avisa y no deja cambiar el estado"><input type="checkbox" wire:model="comObligatorio" class="mr-1">⚠ Lectura obligatoria para presentar</label>
                        </div>
                        <div class="flex items-center gap-2 mt-1">
                            <button type="submit" wire:loading.attr="disabled" wire:target="comArchivo" class="px-3 py-1 text-sm text-white bg-indigo-600 rounded-md hover:bg-indigo-700">Añadir comentario</button>
                            <span class="text-xs text-gray-400">Ctrl+Intro también lo añade</span>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        <input id="imp-fichero-com" type="file" wire:model="adjArchivo" style="display:none">
        <input id="imp-fichero" type="file" accept="application/pdf,.xlsx,.xls" wire:model="archivo" style="display:none">

        <div class="overflow-x-auto bg-white border rounded-lg shadow">
            <table class="imp-tabla">
                <thead>
                    <tr>
                        <th class="imp-sticky" rowspan="3">Cliente</th>
                        @foreach ($bloques as $bl)
                            @php $plegado = $bl['plegable'] && in_array($bl['k'], $plegados, true); @endphp
                            <th colspan="{{ $plegado ? 1 : count($bl['cols']) }}" @if ($plegado) rowspan="3" @endif class="imp-qb"
                                style="{{ $bl['plegable'] ? 'cursor:pointer' : '' }}"
                                @if ($bl['plegable']) wire:click="alternarBloque('{{ $bl['k'] }}')" title="{{ $plegado ? 'Desplegar' : 'Comprimir' }} {{ $bl['titulo'] }}" @endif>
                                {{ $bl['titulo'] }} @if ($bl['plegable']) <span class="text-gray-400">{{ $plegado ? '▸' : '▾' }}</span> @endif</th>
                        @endforeach
                    </tr>
                    <tr>
                        @foreach ($bloques as $bl)
                            @if (! ($bl['plegable'] && in_array($bl['k'], $plegados, true)))
                                @php $gr = collect($bl['cols'])->groupBy('g'); @endphp
                                @foreach ($gr as $g => $cs)
                                    <th colspan="{{ $cs->count() }}" class="{{ $loop->first ? 'imp-qb' : '' }}" style="border-left:1px solid #cbd5e1">{{ $g }}</th>
                                @endforeach
                            @endif
                        @endforeach
                    </tr>
                    <tr>
                        @foreach ($bloques as $bl)
                            @if (! ($bl['plegable'] && in_array($bl['k'], $plegados, true)))
                                @php $gAnt = null; @endphp
                                @foreach ($bl['cols'] as $col)
                                    @php $barra = $gAnt !== null && $col['g'] !== $gAnt; $gAnt = $col['g']; @endphp
                                    <th class="{{ ! $barra && ! $loop->first ? 'imp-mod' : '' }}" style="font-weight:500{{ $barra ? '; border-left:1px solid #cbd5e1' : '' }}" title="{{ $col['cod'] }}">{{ $col['cod'] }}</th>
                                @endforeach
                            @endif
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($filas as $entId => $f)
                        @php
                            $ent = $f['ent'];
                            // Petición de documentación y aviso (sobre) son de los impuestos: Revisión del mayor y Vencimientos (MAYOR, VENC) no los llevan
                            $conImp = fn ($bk) => collect($f['matriz'][$bk] ?? [])->flatten(1)->contains(fn ($x) => ! in_array($x[0]->codigo, ['MAYOR', 'VENC', 'BANC', '303C', '111C', 'DURCAL'], true));
                        @endphp
                        <tr wire:key="c-{{ $entId }}" class="imp-ult">
                            <td class="imp-sticky" style="white-space:nowrap">
                                <button type="button" wire:click="abrirEntidad({{ $entId }})" class="font-medium text-left text-gray-900 hover:underline" style="background:none; border:0; padding:0; cursor:pointer"
                                    title="Añadir o quitar los impuestos de este cliente. Responsable: {{ $ent->resp ?: '—' }}">{{ $ent->entidad }}</button>
                                <button type="button" wire:click="abrirFicherosBase({{ $entId }})" title="Subir los ficheros base de SAGE de este cliente" class="text-xs" style="background:none; border:0; padding:0 2px; cursor:pointer">📂</button>
                                @if ($ent->estado_ent != 1) <span class="text-xs text-amber-700">(baja)</span> @endif
                                @if ($ent->grupo) <span class="text-xs text-indigo-700" style="background:#eef2ff; border-radius:4px; padding:0 4px" title="Grupo">{{ $ent->grupo }}</span> @endif
                                @if ($ent->redeme || $ent->gran_empresa)<div style="line-height:1.2; margin-top:1px">@if ($ent->redeme) <span class="text-xs text-teal-800" style="background:#ccfbf1; border-radius:4px; padding:0 4px" title="Inscrita en el registro de devolución mensual (REDEME)">REDEME</span> @endif @if ($ent->gran_empresa) <span class="text-xs text-teal-800" style="background:#ccfbf1; border-radius:4px; padding:0 4px" title="Gran empresa (impuestos mensuales)">Gran empresa</span> @endif</div>@endif
                            </td>
                            @foreach ($bloques as $bl)
                                @if ($bl['plegable'] && in_array($bl['k'], $plegados, true))
                                    @php
                                        $res = $f['resumen'][$bl['k']] ?? [];
                                        $peor = collect(['pendiente', 'revision', 'revisado', 'presentado', 'visto', 'nopresenta'])->first(fn ($e) => ($res[$e] ?? 0) > 0);
                                        $tit = collect($res)->map(fn ($n, $e) => $n.' '.strtolower($etq[$e]))->implode(' · ');
                                    @endphp
                                    <td class="imp-qb" style="text-align:center" title="{{ $tit }}">
                                        @if ($conImp($bl['k'])) @include('livewire._impuesto-peticion', ['entId' => $entId, 'bl' => $bl, 'pet' => $pet]) @include('livewire._impuesto-aviso', ['entId' => $entId, 'bl' => $bl, 'avisos' => $avisos, 'avisoCom' => $avisoCom]) @endif
                                        @if ($peor)
                                            <span class="imp-m" style="background:{{ $color[$peor] }}; cursor:default">{{ $peor === 'pendiente' ? $res['pendiente'] : $letra[$peor] }}</span>
                                        @endif
                                    </td>
                                @else
                                    @php $gAnt = null; @endphp
                                    @foreach ($bl['cols'] as $ci => $col)
                                        @php $barra = $gAnt !== null && $col['g'] !== $gAnt; $gAnt = $col['g']; @endphp
                                        <td class="{{ $loop->first ? 'imp-qb' : ($barra ? '' : 'imp-mod') }}" style="text-align:left; white-space:nowrap{{ $barra ? '; border-left:1px solid #cbd5e1' : '' }}">
                                            @php
                                                $celdas = $f['matriz'][$bl['k']][$ci] ?? [];
                                                $doble = ! in_array($col['cod'], ['MAYOR', 'VENC', 'BANC', 'DURCAL'], true);   // todos los impuestos (y los que se añadan): huecos fijos; los procesos mensuales quedan como estaban   // impuesto + check de control mensual: el check cae siempre en la misma vertical
                                                $hijas = fn ($x) => in_array($x[0]->codigo, ['303C', '111C'], true);
                                                $hayPropio = collect($celdas)->contains(fn ($x) => ! $hijas($x));   // ya tiene el check del impuesto este mes: no se añade el de control
                                                $mostrar = array_values(array_filter($celdas, fn ($x) => $hayPropio ? ! $hijas($x) : true));
                                            @endphp
                                            @if ($doble)<div style="display:flex; align-items:center">@endif
                                            @if ($loop->first && $doble)
                                                {{-- huecos fijos: documento ▢ sobre, para que alineen aunque falte alguno --}}
                                                <span style="display:inline-flex; align-items:center; min-width:26px">@if ($conImp($bl['k'])) @include('livewire._impuesto-peticion', ['entId' => $entId, 'bl' => $bl, 'pet' => $pet]) @endif</span><span style="display:inline-flex; align-items:center; min-width:30px">@if ($conImp($bl['k'])) @include('livewire._impuesto-aviso', ['entId' => $entId, 'bl' => $bl, 'avisos' => $avisos, 'avisoCom' => $avisoCom]) @endif</span>
                                            @elseif ($loop->first && $conImp($bl['k'])) @include('livewire._impuesto-peticion', ['entId' => $entId, 'bl' => $bl, 'pet' => $pet]) @include('livewire._impuesto-aviso', ['entId' => $entId, 'bl' => $bl, 'avisos' => $avisos, 'avisoCom' => $avisoCom]) @endif
                                            @if ($doble)<span style="display:inline-flex; align-items:center">@endif
                                            @foreach ($mostrar as $x)
                                                @php [$ob, $per, $e] = $x; @endphp
                                                @if (! empty($x[3]))
                                                    {{-- réplica fantasma del pago del 202 (mes anterior al de presentación): la misma casilla, se marca aquí o allí --}}
                                                    <span class="imp-fantasma" title="Réplica para que no se escape: el {{ $per }} se presenta el mes siguiente. Es la misma casilla: marcarla aquí o allí es lo mismo.">@include('livewire._impuesto-celda-fila')</span>
                                                @else
                                                    @include('livewire._impuesto-celda-fila')
                                                @endif
                                            @endforeach
                                            @if ($doble)</span>@endif
                                            @if ($doble)</div>@endif
                                        </td>
                                    @endforeach
                                @endif
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="2" class="p-4 text-gray-500">
                            Nada que mostrar. @if (! $verTodos && $this->puedeTodos()) Pulsa «Todos» para ver los de todos. @endif
                            Los impuestos de cada cliente se definen en Entidades → zona «Impuestos».
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($coment)
            <div class="imp-solo-print" style="display:none; font-size:9px">
                <b>Comentarios</b>
                @foreach ($coment as $clave => $lista)
                    @php [$oid, $pp] = explode('|', $clave); $oo = $obsPorId[(int) $oid] ?? null; @endphp
                    @if ($oo)
                        @foreach ($lista as $c)
                            <div>{{ $oo->entidad }} · {{ ctype_digit($oo->codigo) ? 'M'.$oo->codigo : $oo->codigo }}{{ $oo->etiqueta !== '' ? ' ('.$oo->etiqueta.')' : '' }} {{ $pp }}: {{ $c[0] }}{{ $c[3] ? ' [adjunto: '.$c[3].']' : '' }} <span style="color:#6b7280">— {{ $c[1] }}, {{ \Illuminate\Support\Carbon::parse($c[2])->format('d/m/y') }}</span></div>
                        @endforeach
                    @endif
                @endforeach
            </div>
        @endif
    </div>
</div>

@script
<script>window.impSubir = (wire, clave, id, carpeta) => {
    // Subir un PDF/Excel a una casilla con el selector clásico del navegador (<input type=file>), el mismo que Acciones PDF.
    // 1-nov-2026: antes se usaba showOpenFilePicker (recordaba la carpeta), pero Chrome/Edge rechazan con él ficheros de carpetas que consideran
    // «del sistema» («No se puede abrir el archivo»); el clásico no tiene esa limitación. La ruta de la carpeta del cliente se sigue copiando al
    // portapapeles: pegarla en «Nombre» del cuadro de Windows y Intro lleva allí.
        wire.subirA = clave;
        if (carpeta && navigator.clipboard) { navigator.clipboard.writeText(carpeta).catch(() => {}); }
        document.getElementById('imp-fichero').click();
    };

    // Menús de las casillas y del sobre (.imp-pop): van en posición fija junto a su botón, para que la tabla (con scroll) no los corte
    // cuando hay pocas filas (15-oct-2026: con un solo cliente filtrado el menú del sobre no se veía).
    if (!window.impPopIni) {
        window.impPopIni = true;
        const colocar = (p) => {
            const w = p.parentElement; if (!w || !p.getClientRects().length) return;   // offsetParent es null siempre en position:fixed: no sirve para saber si está visible
            const r = w.getBoundingClientRect(), pw = p.offsetWidth, ph = p.offsetHeight;
            let x = p.classList.contains('imp-avp') ? r.left : r.right - pw, y = r.bottom + 2;
            if (y + ph > window.innerHeight - 8) y = Math.max(8, r.top - ph - 2);
            x = Math.min(Math.max(8, x), window.innerWidth - pw - 8);
            p.style.left = x + 'px'; p.style.top = y + 'px';
            if (ph > window.innerHeight - 16) { p.style.maxHeight = (window.innerHeight - 16) + 'px'; p.style.overflow = 'auto'; p.style.top = '8px'; }
        };
        const todas = () => document.querySelectorAll('.imp-pop').forEach(colocar);
        document.addEventListener('click', (ev) => { if (ev.target.closest && ev.target.closest('.imp-pdfw')) setTimeout(todas, 0); }, true);
        window.addEventListener('scroll', todas, true);
        window.addEventListener('resize', todas);
        Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(todas, 0)));
    }

    // Ficha de la marca (#imp-tip): sigue al ratón por las marcas de estado; se monta una sola vez
    if (!window.impTipIni) {
        window.impTipIni = true;
        let cur = null, curE = null, ultimo = null;
        const ocultar = () => { const t = document.getElementById('imp-tip'); if (t) t.style.display = 'none'; cur = null; curE = null; };
        const mover = (ev) => {
            if (!ev) return;
            ultimo = ev;
            const t = document.getElementById('imp-tip'); if (!t) return;
            const b = ev.target.closest && ev.target.closest('.imp-m[data-e]');
            if (!b) { if (cur) ocultar(); return; }
            if (b === cur && b.dataset.e === curE) return;
            cur = b; curE = b.dataset.e;
            const est = JSON.parse(t.dataset.estados || '[]'), e = b.dataset.e, sig = b.dataset.sig;
            const chip = (x) => `<i style="display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:3px;font-style:normal;font-weight:700;font-size:10px;color:#fff;background:${x.c || '#fff'};${x.k === 'no' ? 'border:1px dashed #9ca3af;' : ''}">${x.l}</i>`;
            const nom = (k) => (est.find(x => x.k === k) || {}).n || k;
            let h = `<div style="font-weight:600;margin-bottom:2px">${b.dataset.t.replace(/</g, '&lt;')}</div>`;
            h += `<div style="margin-bottom:6px">Ahora: <b>${nom(e)}</b><br>` + (sig ? `Clic → <b>${nom(sig)}</b> · Mayús+clic → ${e === 'nopresenta' ? 'Pendiente' : 'No se presenta'}` : '<span style="color:#b91c1c">Lo ha validado Marta: solo ella lo cambia</span>') + '</div>';
            h += est.map(x => `<div style="display:flex;align-items:center;gap:6px;padding:1px 3px;border-radius:4px;${x.k === e ? 'background:#eef2ff;font-weight:600' : ''}">${chip(x)}<span>${x.n}</span>${x.k === e ? '<span style="margin-left:auto;color:#4f46e5">← ahora</span>' : (x.k === sig ? '<span style="margin-left:auto;color:#16a34a">← clic</span>' : '')}</div>`).join('');
            t.innerHTML = h; t.style.display = 'block';
            const r = b.getBoundingClientRect(), w = t.offsetWidth, hh = t.offsetHeight;
            let x = r.right + 8, y = r.top - 6;
            if (x + w > window.innerWidth - 8) x = r.left - w - 8;
            if (y + hh > window.innerHeight - 8) y = window.innerHeight - hh - 8;
            t.style.left = Math.max(8, x) + 'px'; t.style.top = Math.max(8, y) + 'px';
        };
        document.addEventListener('mousemove', mover);
        // tras el clic Livewire cambia la marca: se repinta la ficha sin tener que mover el ratón
        document.addEventListener('click', (ev) => { if (ev.target.closest && ev.target.closest('.imp-m[data-e]')) { [400, 1000].forEach(ms => setTimeout(() => { if (!ultimo) return; cur = null; const u = ultimo; mover({ target: document.elementFromPoint(u.clientX, u.clientY) || u.target, clientX: u.clientX, clientY: u.clientY }); }, ms)); } }, true);
        window.addEventListener('scroll', ocultar, true);
    }

    // Al imprimir, encoge la tabla (zoom) para que quepa en el ancho del folio apaisado
    const ajustar = () => {
        const t = document.querySelector('.imp-tabla'); if (!t) return;
        t.style.zoom = ''; const ancho = t.scrollWidth, util = 1040; if (ancho > util) t.style.zoom = (util / ancho).toFixed(3);
    };
    window.addEventListener('beforeprint', ajustar);
    window.addEventListener('afterprint', () => { const t = document.querySelector('.imp-tabla'); if (t) t.style.zoom = ''; });
</script>
@endscript
