<div class="flex flex-wrap items-center gap-2">
    <button type="button" wire:click="nuevo" class="{{ $boton }}">＋ Nuevo activo (factura)</button>
    <input type="text" wire:model.live.debounce.400ms="buscar" placeholder="Buscar proveedor, factura, nombre…" class="text-sm border-gray-300 rounded-md" style="min-width:18rem">
    <select wire:model.live="filtroCuenta" class="text-sm border-gray-300 rounded-md">
        <option value="">Todas las cuentas</option>
        @foreach ($cuentasFiltro as $c => $n)<option value="{{ $c }}">{{ $c }} {{ $n }}</option>@endforeach
    </select>
    <select wire:model.live="filtroEstado" class="text-sm border-gray-300 rounded-md">
        <option value="vivos">Amortizando</option><option value="amortizados">Ya amortizados</option><option value="baja">De baja</option><option value="todos">Todos</option>
    </select>
    <button type="button" wire:click="$toggle('comprimida')" class="{{ $gris }}" title="Comprimida: solo activo, cuenta, contrapartida, fecha de activación y control, junto a los periodos">{{ $comprimida ? '⇥ Ver todas las columnas' : '⇤ Comprimir' }}</button>
    <span class="inline-flex items-center gap-1 text-sm text-gray-600">Desplegar:
        @foreach (['anios' => 'Años', 'trimestres' => 'Trimestres', 'meses' => 'Meses'] as $k => $t)<button type="button" wire:click="nivel('{{ $k }}')" class="{{ $gris }}">{{ $t }}</button>@endforeach
    </span>
    <label class="{{ $gris }} cursor-pointer ml-auto" title="Trae el histórico del Excel «Amortizacion» (modelo Durcal). Volver a subirlo sustituye lo importado antes; no toca lo dado de alta aquí.">
        ⬆ Importar Excel de amortización
        <input type="file" wire:model="ficheroAmort" accept=".xlsx,.xlsm" class="hidden">
    </label>
    <span wire:loading wire:target="ficheroAmort" class="text-sm text-amber-700">⏳ Importando…</span>
</div>

@php
    // Columnas fijas a la izquierda: [clave, título, ancho en rem, numérica]
    $info = $comprimida
        ? [['activo', 'Activo', 19, false], ['cuenta', 'Cuenta', 5.5, false], ['contra', 'Contrapartida', 7, false], ['fecha', 'F. activación', 7, false], ['control', 'Control', 5.5, true]]
        : [['sid', 'sID', 3.5, false], ['activo', 'Proveedor / empleado', 17, false], ['factura', 'Factura', 0, false], ['cuenta', 'Cuenta', 0, false], ['contra', 'Contrapartida', 0, false],
           ['fecha', 'F. activación', 0, false], ['comienzo', 'Comienzo', 0, false], ['anios', 'Años', 0, true], ['importe', 'Importe', 0, true], ['cuota', 'Cuota del mes', 0, true],
           ['acumulado', 'Amortizado', 0, true], ['pendiente', 'Pendiente', 0, true], ['control', 'Control', 0, true], ['fin', 'Fin', 0, false], ['acciones', '', 0, false]];
    $fijas = $comprimida ? 5 : 2;
    $izq = 0;
    foreach ($info as $n => $c) {
        $info[$n]['estilo'] = $n < $fijas ? "position:sticky; left:{$izq}rem; width:{$c[2]}rem; min-width:{$c[2]}rem; max-width:{$c[2]}rem; overflow:hidden; text-overflow:ellipsis" : '';
        $info[$n]['fija'] = $n < $fijas;
        $izq += $n < $fijas ? $c[2] : 0;
    }
    $nCols = count($info) + count($periodos['cols']);
    $cab = $th.'; border-right:1px solid #e5e7eb';
    $valor = fn (array $cuadro, array $meses) => array_sum(array_map(fn ($m) => $cuadro[$m] ?? 0, $meses));
    $fondo = fn (array $c) => $c['tipo'] === 'a' ? '#e0e7ff' : ($c['tipo'] === 't' ? '#f3f4f6' : ($c['meses'][0] === $per ? '#fef9c3' : ''));
    $peso = fn (array $c) => $c['tipo'] === 'm' ? '' : '; font-weight:600';
    $plegar = 'font-weight:700; color:#4338ca; cursor:pointer';
@endphp
{{-- La tabla tiene su propio scroll: títulos y totales siempre arriba, y las primeras columnas fijas al ir a la derecha --}}
<div class="bg-white border rounded-lg shadow" style="overflow:auto; max-height:80vh">
    <table class="text-sm" style="border-collapse:separate; border-spacing:0; min-width:100%; white-space:nowrap">
        <thead style="position:sticky; top:0; z-index:2">
            <tr>
                @foreach ($info as $c)
                    <th rowspan="3" style="{{ $cab }}; vertical-align:bottom{{ $c[3] ? '; text-align:right' : '' }}; {{ $c['estilo'] }}{{ $c['fija'] ? '; z-index:3' : '' }}">{{ $c[1] }}</th>
                @endforeach
                @foreach ($periodos['anios'] as $y)
                    <th wire:key="ha-{{ $y['anio'] }}" @if ($y['abierto']) colspan="{{ $y['ancho'] }}" @else rowspan="3" @endif style="{{ $cab }}; vertical-align:{{ $y['abierto'] ? 'middle' : 'bottom' }}; text-align:{{ $y['abierto'] ? 'left' : 'right' }}; background:#e0e7ff">
                        <button type="button" wire:click="plegarAnio({{ $y['anio'] }})" style="{{ $plegar }}; position:sticky; left:{{ $izq + .5 }}rem" title="{{ $y['abierto'] ? 'Plegar' : 'Desplegar' }} {{ $y['anio'] }}">{{ $y['abierto'] ? '▾' : '▸' }} {{ $y['anio'] }}</button>
                    </th>
                @endforeach
            </tr>
            <tr>
                @foreach ($periodos['anios'] as $y)
                    @if ($y['abierto'])
                        @foreach ($y['trims'] as $q => $ab)
                            <th wire:key="ht-{{ $y['anio'] }}-{{ $q }}" @if ($ab) colspan="4" @else rowspan="2" @endif style="{{ $cab }}; vertical-align:{{ $ab ? 'middle' : 'bottom' }}; text-align:{{ $ab ? 'left' : 'right' }}">
                                <button type="button" wire:click="plegarTrim({{ $y['anio'] }}, {{ $q }})" style="{{ $plegar }}; position:sticky; left:{{ $izq + .5 }}rem" title="{{ $ab ? 'Ocultar' : 'Ver' }} los meses">{{ $ab ? '▾' : '▸' }} T{{ $q }}-{{ substr($y['anio'], 2) }}</button>
                            </th>
                        @endforeach
                        <th rowspan="2" style="{{ $cab }}; vertical-align:bottom; text-align:right; background:#e0e7ff">Total {{ $y['anio'] }}</th>
                    @endif
                @endforeach
            </tr>
            <tr>
                @foreach ($periodos['anios'] as $y)
                    @foreach ($y['trims'] as $q => $ab)
                        @if ($ab)
                            @for ($m = $q * 3 - 2; $m <= $q * 3; $m++)
                                <th style="{{ $cab }}; text-align:right{{ sprintf('%d-%02d', $y['anio'], $m) === $per ? '; background:#fef9c3' : '' }}">{{ ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][$m - 1] }}-{{ substr($y['anio'], 2) }}</th>
                            @endfor
                            <th style="{{ $cab }}; text-align:right">Total T{{ $q }}</th>
                        @endif
                    @endforeach
                @endforeach
            </tr>
            @if ($filtrados->count())
                <tr class="font-bold">
                    @foreach ($info as $n => $c)
                        <td style="{{ $td }}; background:#eef2ff; border-bottom:1px solid #9ca3af{{ $c[3] ? '; text-align:right' : '' }}; {{ $c['estilo'] }}{{ $c['fija'] ? '; z-index:3' : '' }}">
                            @if ($c[0] === 'activo') Total · {{ $filtrados->count() }} activos
                            @elseif (in_array($c[0], ['importe', 'cuota', 'acumulado', 'pendiente', 'control'])) {{ $eur($totales[$c[0]]) }}
                            @endif
                        </td>
                    @endforeach
                    @foreach ($periodos['cols'] as $c)
                        <td style="{{ $num }}; background:#eef2ff; border-bottom:1px solid #9ca3af">{{ $eur($valor($porMes, $c['meses'])) }}</td>
                    @endforeach
                </tr>
            @endif
        </thead>
        <tbody>
        @forelse ($filtrados->take($limite) as $a)
            @php $s = $sit[$a->id]; @endphp
            <tr wire:key="a-{{ $a->id }}" @if ($a->fecha_baja) style="color:#9ca3af" @endif>
                @foreach ($info as $c)
                    <td style="{{ $td }}{{ $c[3] ? '; text-align:right' : '' }}; {{ $c['estilo'] }}{{ $c['fija'] ? '; z-index:1; background:#fff' : '' }}"
                        @if ($c[0] === 'activo' && $comprimida) title="{{ $a->empleado ?: trim($a->proveedor.' '.$a->num_factura.' — '.$a->descripcion, ' —') }}" @elseif ($c[0] === 'factura' && $a->descripcion) title="{{ $a->descripcion }}" @endif>
                        @switch($c[0])
                            @case('sid') {{ $a->codigo }} @break
                            @case('activo')
                                @if ($comprimida)
                                    <button type="button" wire:click="editar({{ $a->id }})" title="Editar / dar de baja">✏️</button>
                                    <button type="button" wire:click="verCuadro({{ $a->id }})" title="Ver el cuadro de amortización">📊</button>
                                    {{ $a->empleado ?: ($a->proveedor ? $a->proveedor.' '.$a->num_factura : $a->descripcion) }}
                                @else
                                    {{ $a->empleado ?: $a->proveedor }} @if ($a->origen === 'nomina' || $a->empleado)<span title="Activación de nómina">👤</span>@endif
                                @endif
                                @break
                            @case('factura') {{ $a->num_factura ?: ($a->descripcion && ! $a->empleado ? 'ⓘ' : '') }} @if ($a->empleado && $a->porcentaje)<span class="text-xs text-gray-500">{{ $eur($a->porcentaje) }} %</span>@endif @break
                            @case('cuenta') {{ $a->cuenta }} @if (! $comprimida)<span class="text-xs text-gray-500">{{ $a->cuenta_nombre }}</span>@endif @break
                            @case('contra') {{ $a->cuenta_gasto }} @break
                            @case('fecha') {{ $a->fecha_adquisicion->format('d/m/Y') }} @break
                            @case('comienzo') {{ $a->fecha_inicio->format('d/m/Y') }} @break
                            @case('anios') {{ rtrim(rtrim(number_format($a->meses / 12, 2, ',', ''), '0'), ',') }} @break
                            @case('importe') {{ $eur($a->importe) }} @break
                            @case('cuota') {{ $eur($s['cuota']) }} @break
                            @case('acumulado') {{ $eur($s['acumulado']) }} @break
                            @case('pendiente') {{ $eur($s['pendiente']) }} @break
                            @case('control') @if (abs($s['control']) < 0.005)<span style="color:#16a34a" title="El cuadro suma lo que hay que amortizar">✓</span>@else<span style="color:#b91c1c; font-weight:700" title="El cuadro no suma lo que hay que amortizar">{{ $eur($s['control']) }}</span>@endif @break
                            @case('fin') {{ $a->fecha_baja ? 'baja '.$a->fecha_baja->format('d/m/Y') : ($s['fin'] ? substr($s['fin'], 5).'/'.substr($s['fin'], 0, 4) : '') }} @break
                            @case('acciones')
                                <button type="button" wire:click="verCuadro({{ $a->id }})" title="Ver el cuadro de amortización">📊</button>
                                <button type="button" wire:click="editar({{ $a->id }})" title="Editar / dar de baja">✏️</button>
                                <button type="button" wire:click="borrar({{ $a->id }})" wire:confirm="¿Borrar este activo? (si se ha vendido o retirado, mejor ponle fecha de baja)" title="Borrar">🗑️</button>
                                @break
                        @endswitch
                    </td>
                @endforeach
                @foreach ($periodos['cols'] as $c)
                    <td style="{{ $num }}{{ $peso($c) }}{{ $fondo($c) ? '; background:'.$fondo($c) : '' }}">{{ $eur($valor($s['cuadro'], $c['meses'])) }}</td>
                @endforeach
            </tr>
            @if ($ver === $a->id)
                <tr wire:key="c-{{ $a->id }}"><td colspan="{{ $nCols }}" class="p-2 bg-indigo-50" style="white-space:normal"><div style="position:sticky; left:.5rem; max-width:calc(100vw - 5rem)">
                    <div class="flex flex-wrap gap-2">
                        @foreach (collect($s['cuadro'])->groupBy(fn ($v, $k) => substr($k, 0, 4), true) as $anio => $meses)
                            <div class="p-2 text-xs bg-white border rounded min-w-[7.5rem]">
                                <div class="font-bold">{{ $anio }} · {{ $eur($meses->sum()) }}</div>
                                {{-- Siempre los 12 meses, para que queden alineados entre años --}}
                                @for ($m = 1; $m <= 12; $m++)
                                    @php($k = sprintf('%s-%02d', $anio, $m))
                                    <div class="flex justify-between gap-3 tabular-nums" @if ($k === $per) style="background:#fef9c3" @endif><span>{{ substr($k, 5) }}</span><span>{{ $meses->has($k) ? $eur($meses[$k]) : '' }}</span></div>
                                @endfor
                            </div>
                        @endforeach
                    </div>
                    @if ($a->amort_inicial)<div class="mt-1 text-xs text-gray-600">Amortización inicial (fuera del cuadro): {{ $eur($a->amort_inicial) }}</div>@endif
                    @if ($a->observaciones)<div class="mt-1 text-xs text-gray-600">{{ $a->observaciones }}</div>@endif
                </div></td></tr>
            @endif
        @empty
            <tr><td colspan="{{ $nCols }}" class="p-4 text-gray-500">{{ $hay ? 'Ningún activo coincide con el filtro.' : 'Este cliente no tiene activos todavía: dalos de alta o importa su Excel de amortización.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($filtrados->count() > $limite)<button type="button" wire:click="masFilas" class="{{ $gris }}">Ver más ({{ $filtrados->count() - $limite }} sin mostrar)</button>@endif
