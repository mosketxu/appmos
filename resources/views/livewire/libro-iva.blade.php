<div>
    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'todo'])
    @include('livewire._subnav_impuestos', ['activa' => 'iva'])

<div class="p-4" style="max-width:1100px" @if ($espera !== '') wire:poll.3s="revisar" @endif>
    <style>
        .li-card { background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:14px 16px; margin-bottom:12px }
        .li-h { font-weight:600; color:#111827; margin-bottom:8px }
        .li-btn { padding:4px 12px; font-size:13px; border:1px solid #d1d5db; background:#fff; border-radius:6px; color:#374151; cursor:pointer; text-decoration:none; display:inline-block }
        .li-btn.pri { background:#4f46e5; border-color:#4f46e5; color:#fff }
        .li-btn[disabled] { opacity:.5; cursor:default }
        .li-t { width:100%; border-collapse:collapse; font-size:13px } .li-t td, .li-t th { padding:3px 8px; border-bottom:1px solid #f1f5f9 }
        .li-n { text-align:right; font-variant-numeric:tabular-nums } .li-ok { color:#15803d } .li-mal { color:#b91c1c } .li-gris { color:#6b7280 }
        .li-sub { background:#fef3c7; font-weight:600 }
    </style>

    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
        <h1 class="text-xl font-semibold">📒 Libro de IVA (303)</h1>
    </div>

    @include('livewire._ficheros_base', ['eid' => (int) $entidadId, 'clave' => 'libro-iva'])

    @if ($error)<div style="background:#fee2e2;border:1px solid #fca5a5;border-radius:8px;padding:8px 12px;margin-bottom:12px;font-size:13px;color:#991b1b">{{ $error }}</div>@endif
    @if ($mensaje)
        <div style="background:#e0e7ff;border:1px solid #a5b4fc;border-radius:8px;padding:8px 12px;margin-bottom:12px;font-size:13px;color:#3730a3;display:flex;justify-content:space-between;gap:12px">
            <span>⏳ {{ $mensaje }}</span>
            @if ($espera !== '')<button type="button" wire:click="cancelarEspera" class="li-btn" style="padding:0 8px">dejar de esperar</button>@endif
        </div>
    @endif

    <div class="li-card">
        <div class="li-h">1 · Empresa y periodo</div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
            <x-buscador-select model="entidadId" :valor="$entidadId" :opciones="$empresas" ancho="26rem" />
            @if ($this->puedeTodos())
                <button type="button" wire:click="$toggle('verTodos')" class="li-btn" style="{{ $verTodos ? 'background:#4f46e5;border-color:#4f46e5;color:#fff' : '' }}"
                    title="Por defecto solo ves las empresas que llevas tú">{{ $verTodos ? '👥 Viendo todas' : '👤 Solo las mías · ver todas' }}</button>
            @endif
            <input type="number" wire:model.lazy="ejercicio" class="border-gray-300 rounded-md text-sm" style="width:5.5rem">
            @php $per = $this->periodicidad(); @endphp
            <select wire:model="periodo" class="border-gray-300 rounded-md text-sm">
                @if ($per !== 'M')
                    @foreach (['1T','2T','3T','4T'] as $p)<option>{{ $p }}</option>@endforeach
                @endif
                @if ($per === '' || ($per === 'T' && $this->conControlMensual()))<option disabled>── mensual ──</option>@endif
                @if ($per !== 'T' || $this->conControlMensual())
                    @foreach (range(1, 12) as $m)<option>{{ str_pad($m, 2, '0', STR_PAD_LEFT) }}</option>@endforeach
                @endif
            </select>
            @can('entidades.editar')
                <select wire:change="cambiarPeriodicidad($event.target.value)" class="border-gray-300 rounded-md text-sm" title="Se guarda en la ficha de la entidad (Impuestos)">
                    <option value="" @selected($per === '') disabled>303: ¿periodicidad?</option>
                    <option value="T" @selected($per === 'T')>303 trimestral</option>
                    <option value="M" @selected($per === 'M')>303 mensual</option>
                </select>
            @else
                @if ($per)<span class="li-gris" style="font-size:12px">{{ $per === 'M' ? 'presenta el 303 mensual' : 'presenta el 303 trimestral' }}</span>@endif
            @endcan
        </div>
        @if ($ultimo)
            <div class="li-gris" style="font-size:12px;margin-top:6px">Último libro de esta empresa: {{ $ultimo['periodo'] }} · {{ $ultimo['tipo'] }} {{ number_format(abs($ultimo['resultado_final']), 2, ',', '.') }} € · {{ $ultimo['fecha'] }} ({{ $ultimo['pc'] }})</div>
        @endif
    </div>

    <div class="li-card">
        <div class="li-h">2 · Carpeta donde están los Excel</div>
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <code style="background:#f3f4f6;padding:4px 8px;border-radius:4px;font-size:13px">{{ $carpeta ? 'OneDrive\\'.str_replace('/', '\\', $carpeta) : '— sin carpeta asignada a esta empresa —' }}</code>
            @php $arbol = $this->arbolCarpetas(); @endphp
            @if ($arbol['dirs'])
                <x-explorador-carpetas model="carpetaElegida" :dirs="$arbol['dirs']" :marcas="$arbol['marcas']" :actual="$carpeta" refrescar="actualizarCarpetas" />
            @endif
            <button type="button" wire:click="actualizarCarpetas" wire:loading.attr="disabled" class="li-btn" @disabled($espera !== '')
                title="Un PC vuelve a leer las carpetas de OneDrive (tarda unos 30 s)">🔄 {{ $arbol['dirs'] ? 'Actualizar lista' : 'Leer carpetas de OneDrive' }}</button>
            <button type="button" wire:click="comprobar" wire:loading.attr="disabled" class="li-btn" @disabled($espera !== '' || $carpeta === '')>🔍 Comprobar carpeta</button>
        </div>
        <div class="li-gris" style="font-size:12px;margin-top:6px">Navega por las carpetas de OneDrive (o escribe para buscar) y elige la carpeta IVA de la empresa; se recuerda. La lista la lee un PC de OneDrive; «Actualizar lista» la vuelve a leer.</div>
        @if ($listado)
            @php $orig = $this->originalDelPeriodo(); @endphp
            <table class="li-t" style="margin-top:10px">
                <tr>
                    <td class="{{ $orig ? 'li-ok' : 'li-mal' }}" style="width:24px">{{ $orig ? '✔' : '✖' }}</td>
                    <td>{{ $orig['fichero'] ?? 'No hay original de '.$ejercicio.'-'.$periodo.' (un Excel «'.(str_ends_with($periodo, 'T') ? 'T'.substr($periodo, 0, 1) : $periodo).' '.$ejercicio.'…»)' }}</td>
                    <td class="li-gris">original del periodo</td>
                </tr>
                @foreach ($listado['libros'] as $l)
                    @php $res = $listado['resultados'][$l['periodo']] ?? null; @endphp
                    <tr><td class="li-ok">✔</td><td>{{ $l['fichero'] }}</td>
                        <td class="li-gris">libro hecho · {{ $l['periodo'] }}@if ($res) · final {{ number_format($res['resultado_final'], 2, ',', '.') }} €@endif</td></tr>
                @endforeach
                @if (! count($listado['libros']))<tr><td colspan="3" class="li-gris">Aún no hay libros «IVA …» en la carpeta.</td></tr>@endif
            </table>
        @endif
    </div>

    <div class="li-card">
        <div class="li-h">¿El Excel del periodo no está en la carpeta?</div>
        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:4px 12px">
        <x-subir-fichero wire:model="excelSubido" accept=".xlsx,.xlsm" :fichero="$excelSubido" texto="Excel del libro de IVA" />
        <div class="li-gris" style="font-size:12px;flex:1 1 16rem">Elígelo aquí (el export del libro de IVA de {{ $periodo }} {{ $ejercicio }}): al generar, el PC lo copia a la carpeta de arriba con el nombre que toca y trabaja con él. Si ya había uno del periodo, se guarda el anterior como «_anterior …».</div>
        </div>
        @error('excelSubido')<div style="color:#b91c1c;font-size:13px">{{ $message }}</div>@enderror
    </div>

    <div class="li-card" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
        <label style="font-size:13px" title="Solo cambia el texto del resultado cuando sale a favor. Por defecto, «A DEVOLVER» si la entidad es gran empresa o REDEME; si no, «A COMPENSAR» (también en el 4T/diciembre: elígelo tú).">
            Si sale a favor:
            <select wire:model="devolver" style="font-size:13px" @disabled($this->soloCuarto())><option value="1" @selected(! $this->soloCuarto() && $devolver)>A DEVOLVER</option><option value="0" @selected($this->soloCuarto() || ! $devolver)>A COMPENSAR</option></select></label>
        @if ($this->soloCuarto())<span class="li-gris" style="font-size:12px">En trimestral solo se devuelve en el 4T.</span>@endif
        <button type="button" wire:click="generar(false)" wire:loading.attr="disabled" class="li-btn pri" @disabled($espera !== '' || $carpeta === '')>▶ Generar libro de IVA {{ $periodo }} {{ $ejercicio }}</button>
        @if ($avisoSinLibro !== '')
            <div style="position:fixed; inset:0; z-index:70; background:rgba(0,0,0,.4); display:flex; align-items:center; justify-content:center" wire:key="aviso-sin-libro">
                <div style="background:#fff; border-radius:10px; padding:18px 20px; width:480px; max-width:94vw; box-shadow:0 10px 30px rgba(0,0,0,.25)">
                    <div style="font-weight:700; font-size:16px; margin-bottom:8px">⚠ Falta el libro del periodo</div>
                    <div style="font-size:14px; color:#374151; line-height:1.4">{{ $avisoSinLibro }}</div>
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:14px">
                        <button type="button" class="li-btn" wire:click="volverAComprobar">Volver a comprobar la carpeta</button>
                        <button type="button" class="li-btn" wire:click="$set('avisoSinLibro', '')">Entendido</button>
                    </div>
                </div>
            </div>
        @endif
        @if ($preguntaAcumulado)
            <div style="position:fixed; inset:0; z-index:70; background:rgba(0,0,0,.4); display:flex; align-items:center; justify-content:center" wire:key="pregunta-acumulado">
                <div style="background:#fff; border-radius:10px; padding:18px 20px; width:480px; max-width:94vw; box-shadow:0 10px 30px rgba(0,0,0,.25)">
                    <div style="font-weight:700; font-size:16px; margin-bottom:8px">¿Es acumulado?</div>
                    <div style="font-size:14px; color:#374151; line-height:1.4">El {{ $periodo }} {{ $ejercicio }} todavía no ha terminado. Si estás juntando varios meses, el fichero se llamará con esos meses («IVA {{ sprintf('%02d', $this->mesesAcumulables()[0] ?? 10) }} … {{ $ejercicio }} …»).</div>
                    <label style="display:block; font-size:14px; margin-top:10px">Acumulado desde {{ sprintf('%02d', $this->mesesAcumulables()[0] ?? 10) }} hasta
                        <select wire:model="acumuladoHasta" style="font-size:13px">@foreach ($this->mesesAcumulables() as $mm)<option value="{{ $mm }}">{{ sprintf('%02d', $mm) }}</option>@endforeach</select></label>
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:14px">
                        <button type="button" class="li-btn" wire:click="$set('preguntaAcumulado', false)">Cancelar</button>
                        <button type="button" class="li-btn" wire:click="generarAcumulado(false)">No, es el {{ $periodo }} completo</button>
                        <button type="button" class="li-btn pri" wire:click="generarAcumulado(true)">Sí, es acumulado</button>
                    </div>
                </div>
            </div>
        @endif
        @if ($avisoPeriodo !== '')
            <div style="position:fixed; inset:0; z-index:70; background:rgba(0,0,0,.4); display:flex; align-items:center; justify-content:center" wire:key="aviso-periodo">
                <div style="background:#fff; border-radius:10px; padding:18px 20px; width:480px; max-width:94vw; box-shadow:0 10px 30px rgba(0,0,0,.25)">
                    <div style="font-weight:700; font-size:16px; margin-bottom:8px">⚠ ¿Es este el periodo?</div>
                    <div style="font-size:14px; color:#374151; line-height:1.4">{{ $avisoPeriodo }}</div>
                    <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:14px">
                        <button type="button" class="li-btn" wire:click="$set('avisoPeriodo', '')">Revisar el periodo</button>
                        <button type="button" class="li-btn" wire:click="generar(true)">Generar de todos modos</button>
                    </div>
                </div>
            </div>
        @endif
        @if ($this->presentaM216())<span style="font-size:12px;color:#4338ca">Esta empresa presenta el M216: el libro llevará la tabla por proveedor junto al bloque ISP.</span>@endif
        <span class="li-gris" style="font-size:12px">Lo hace un PC con OneDrive y deja el Excel «IVA …» en la misma carpeta, junto al original.</span>
    </div>

    @if ($libro)
        @php $f2 = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
        <div class="li-card">
            <div class="li-h">3 · Resultado {{ $libro['periodo'] }} <span class="li-gris" style="font-weight:400;font-size:12px">· hecho en {{ $libro['pc'] }}@if (! empty($libro['fecha'])) · {{ \Illuminate\Support\Carbon::parse($libro['fecha'])->format('d/m/Y H:i') }}@endif</span></div>
            @if (! empty($libro['m303']))
                @php $m = $libro['m303']; $fila = fn ($x) => ($x['base'] ?? 0) != 0 || ($x['cuota'] ?? 0) != 0; @endphp
                <table class="li-t">
                    <tr class="li-sub"><td colspan="3">IVA DEVENGADO</td><td class="li-n">Base</td><td class="li-n">Cuota</td></tr>
                    @foreach ($m['devengado'] as $x)@if ($fila($x) || ($x['cas'] ?? '') !== '')<tr><td class="li-gris">[{{ $x['cas'] }}]</td><td colspan="2">{{ $x['txt'] }}</td><td class="li-n">{{ $f2($x['base']) }}</td><td class="li-n">{{ $f2($x['cuota']) }}</td></tr>@endif @endforeach
                    <tr><td class="li-gris">[27]</td><td colspan="3"><b>Total cuota devengada (IVA repercutido)</b></td><td class="li-n"><b>{{ $f2($m['total_devengado']) }}</b></td></tr>
                    <tr class="li-sub"><td colspan="3">IVA DEDUCIBLE</td><td class="li-n">Base</td><td class="li-n">Cuota</td></tr>
                    @foreach ($m['deducible'] as $x)@if ($fila($x) || ($x['cas'] ?? '') !== '')<tr><td class="li-gris">[{{ $x['cas'] }}]</td><td colspan="2">{{ $x['txt'] }}</td><td class="li-n">{{ $f2($x['base']) }}</td><td class="li-n">{{ $f2($x['cuota']) }}</td></tr>@endif @endforeach
                    <tr><td class="li-gris">[45]</td><td colspan="3"><b>Total a deducir (IVA soportado)</b></td><td class="li-n"><b>{{ $f2($m['total_deducible']) }}</b></td></tr>
                    <tr><td class="li-gris">[46]</td><td colspan="3"><b>Diferencia (27 − 45) · resultado del periodo</b></td><td class="li-n"><b>{{ $f2($m['diferencia']) }}</b></td></tr>
                    @if ($m['compensar_anterior'] > 0)<tr><td class="li-gris">[78]</td><td colspan="3">Cuotas a compensar de periodos anteriores</td><td class="li-n">−{{ $f2($m['compensar_anterior']) }}</td></tr>@endif
                    <tr class="li-sub"><td class="li-gris">[71]</td><td colspan="3">RESULTADO DE LA AUTOLIQUIDACIÓN · {{ $m['tipo'] }}</td><td class="li-n">{{ $f2(abs($m['resultado'])) }}</td></tr>
                    @if (! empty($m['exentas']))
                        <tr class="li-sub"><td colspan="3">OPERACIONES EXENTAS (informativo)</td><td class="li-n">Base</td><td></td></tr>
                        @foreach ($m['exentas'] as $x)<tr><td class="li-gris">@if ($x['cas'])[{{ $x['cas'] }}]@endif</td><td colspan="2">{{ $x['txt'] }}</td><td class="li-n">{{ $f2($x['base']) }}</td><td></td></tr>@endforeach
                    @endif
                </table>
                <div class="li-gris" style="font-size:12px;margin-top:6px">Resumen al estilo del modelo 303 (casillas orientativas, sin bienes de inversión ni prorrata). Resultado del periodo anterior: {{ $libro['anterior'] === null ? 'no encontrado (0)' : $f2(abs($libro['anterior'])).' · '.($libro['anterior'] >= 0 ? 'a pagar' : 'a compensar') }}.</div>
            @else
            <table class="li-t">
                <tr><td>IVA repercutido (emitidas: {{ $libro['emitidas']['emitida'] }} facturas)</td><td class="li-n">{{ $f2($libro['repercutido']) }}</td></tr>
                <tr><td>IVA soportado (nacionales {{ $libro['recibidas']['nacional'] }} + aduanas {{ $libro['recibidas']['aduanas'] }})</td><td class="li-n">{{ $f2($libro['soportado']) }}</td></tr>
                <tr><td class="li-gris">ADC {{ $libro['recibidas']['adc'] }} · ISP {{ $libro['recibidas']['isp'] }} · IVA 0 / a revisar {{ $libro['recibidas']['iva0'] }} — no computan (autoliquidado: {{ $f2($libro['adc']) }} / {{ $f2($libro['isp']) }})</td><td></td></tr>
                <tr><td><b>Resultado del periodo</b></td><td class="li-n"><b>{{ $f2(abs($libro['resultado_periodo'])) }} · {{ $libro['resultado_periodo'] >= 0 ? 'A PAGAR' : ($devolver && ! $this->soloCuarto() ? 'A DEVOLVER' : 'A COMPENSAR') }}</b></td></tr>
                <tr><td>Resultado del periodo anterior</td><td class="li-n">{{ $libro['anterior'] === null ? 'no encontrado (0)' : $f2(abs($libro['anterior'])).' · '.($libro['anterior'] >= 0 ? 'A pagar' : 'A compensar') }}</td></tr>
                <tr class="li-sub"><td>RESULTADO FINAL</td><td class="li-n">{{ $f2(abs($libro['resultado_final'])) }} · {{ $libro['tipo'] }}</td></tr>
            </table>
            @endif
            <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap">
                @foreach ($libro['ficheros'] ?? [] as $fi)
                    <a class="li-btn" download href="{{ $this->enlace($fi) }}">⬇ {{ str_ends_with($fi, '.txt') ? 'Avisos (.txt)' : 'Excel del libro' }}</a>
                @endforeach
            </div>
            <div class="li-h" style="margin-top:12px">Avisos ({{ $libro['n_avisos'] ?? count($libro['avisos']) }})</div>
            @forelse ($libro['avisos'] as $a)<div class="li-gris" style="font-size:13px">• {{ $a }}</div>@empty<div class="li-gris" style="font-size:13px">Sin avisos.</div>@endforelse
            @if (($libro['n_avisos'] ?? 0) > count($libro['avisos']))<div class="li-gris" style="font-size:12px">… y {{ $libro['n_avisos'] - count($libro['avisos']) }} más en la pestaña AVISOS.</div>@endif
        </div>
    @endif
</div>
</div>
