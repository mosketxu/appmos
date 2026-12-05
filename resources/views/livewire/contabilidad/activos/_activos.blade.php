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
    <label class="{{ $gris }} cursor-pointer ml-auto" title="Trae el histórico del Excel «Amortizacion» (modelo Durcal). Volver a subirlo sustituye lo importado antes; no toca lo dado de alta aquí.">
        ⬆ Importar Excel de amortización
        <input type="file" wire:model="ficheroAmort" accept=".xlsx,.xlsm" class="hidden">
    </label>
    <span wire:loading wire:target="ficheroAmort" class="text-sm text-amber-700">⏳ Importando…</span>
</div>

{{-- La tabla tiene su propio scroll para que los títulos queden siempre a la vista --}}
<div class="bg-white border rounded-lg shadow" style="overflow:auto; max-height:80vh">
    <table class="w-full text-sm">
        {{-- Títulos y totales arriba, siempre a la vista --}}
        <thead style="position:sticky; top:0; z-index:1; background:#f3f4f6"><tr>
            @foreach (['sID', 'Proveedor / empleado', 'Factura', 'Cuenta', 'Adquisición', 'Comienzo', 'Años', 'Importe', 'Cuota del mes', 'Amortizado', 'Pendiente', 'Fin', ''] as $i => $t)
                <th style="{{ $th }}{{ $i >= 7 && $i <= 10 ? '; text-align:right' : '' }}">{{ $t }}</th>
            @endforeach
        </tr>
        @if ($filtrados->count())
            <tr class="font-bold" style="background:#eef2ff; box-shadow:0 1px 0 #d1d5db">
                <td colspan="7" style="{{ $td }}; background:#eef2ff">Total · {{ $filtrados->count() }} activos</td>
                @foreach (['importe', 'cuota', 'acumulado', 'pendiente'] as $k)<td style="{{ $num }}; background:#eef2ff">{{ $eur($totales[$k]) }}</td>@endforeach
                <td colspan="2" style="{{ $td }}; background:#eef2ff"></td>
            </tr>
        @endif
        </thead>
        <tbody>
        @forelse ($filtrados->take($limite) as $a)
            @php $s = $sit[$a->id]; @endphp
            <tr wire:key="a-{{ $a->id }}" class="hover:bg-gray-50" @if ($a->fecha_baja) style="color:#9ca3af" @endif>
                <td style="{{ $td }}">{{ $a->codigo }}</td>
                <td style="{{ $td }}">{{ $a->empleado ?: $a->proveedor }} @if ($a->origen === 'nomina' || $a->empleado)<span title="Activación de nómina">👤</span>@endif</td>
                <td style="{{ $td }}" @if ($a->descripcion) title="{{ $a->descripcion }}" @endif>{{ $a->num_factura ?: ($a->descripcion && ! $a->empleado ? 'ⓘ' : '') }} @if ($a->empleado && $a->porcentaje)<span class="text-xs text-gray-500">{{ $eur($a->porcentaje) }} %</span>@endif</td>
                <td style="{{ $td }}; white-space:nowrap">{{ $a->cuenta }} <span class="text-xs text-gray-500">{{ $a->cuenta_nombre }}</span></td>
                <td style="{{ $td }}">{{ $a->fecha_adquisicion->format('d/m/Y') }}</td>
                <td style="{{ $td }}">{{ $a->fecha_inicio->format('d/m/Y') }}</td>
                <td style="{{ $num }}">{{ rtrim(rtrim(number_format($a->meses / 12, 2, ',', ''), '0'), ',') }}</td>
                <td style="{{ $num }}">{{ $eur($a->importe) }}</td>
                <td style="{{ $num }}">{{ $eur($s['cuota']) }}</td>
                <td style="{{ $num }}">{{ $eur($s['acumulado']) }}</td>
                <td style="{{ $num }}">{{ $eur($s['pendiente']) }}</td>
                <td style="{{ $td }}; white-space:nowrap">{{ $a->fecha_baja ? 'baja '.$a->fecha_baja->format('d/m/Y') : ($s['fin'] ? substr($s['fin'], 5).'/'.substr($s['fin'], 0, 4) : '') }}</td>
                <td style="{{ $td }}; white-space:nowrap">
                    <button type="button" wire:click="verCuadro({{ $a->id }})" title="Ver el cuadro de amortización">📊</button>
                    <button type="button" wire:click="editar({{ $a->id }})" title="Editar / dar de baja">✏️</button>
                    <button type="button" wire:click="borrar({{ $a->id }})" wire:confirm="¿Borrar este activo? (si se ha vendido o retirado, mejor ponle fecha de baja)" title="Borrar">🗑️</button>
                </td>
            </tr>
            @if ($ver === $a->id)
                <tr wire:key="c-{{ $a->id }}"><td colspan="13" class="p-2 bg-indigo-50">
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
                </td></tr>
            @endif
        @empty
            <tr><td colspan="13" class="p-4 text-center text-gray-500">{{ $hay ? 'Ningún activo coincide con el filtro.' : 'Este cliente no tiene activos todavía: dalos de alta o importa su Excel de amortización.' }}</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($filtrados->count() > $limite)<button type="button" wire:click="masFilas" class="{{ $gris }}">Ver más ({{ $filtrados->count() - $limite }} sin mostrar)</button>@endif
