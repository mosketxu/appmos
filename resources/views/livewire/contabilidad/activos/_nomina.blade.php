<div class="flex flex-wrap items-center gap-3">
    <label class="text-sm text-gray-700">Nómina del mes
        <select wire:model.live="nomMes" class="py-1 text-sm border-gray-300 rounded-md">
            @foreach (\App\Http\Livewire\Contabilidad\ProcesosMensuales::MESES['ES'] as $i => $n)<option value="{{ $i + 1 }}">{{ sprintf('%02d', $i + 1) }} {{ $n }} {{ \App\Support\Anio::paraMes($i + 1) }}</option>@endforeach
        </select>
    </label>
    <label class="{{ $boton }} cursor-pointer">⬆ Subir el Excel de nóminas
        <input type="file" wire:model="ficheroNomina" accept=".xls,.xlsx,.XLS" class="hidden">
    </label>
    <span wire:loading wire:target="ficheroNomina" class="text-sm text-amber-700">⏳ Leyendo…</span>
    <span class="text-xs text-gray-500">El fichero se lee y se borra: no se guarda.</span>
</div>
@if (! $empleados)<p class="text-sm text-red-700">Antes hay que decir quién se activa y en qué porcentaje (pestaña «Cuentas y personal»).</p>@endif

@if ($nomina)
    <div class="overflow-x-auto bg-white border rounded-lg shadow">
        <table class="w-full text-sm">
            <thead><tr>@foreach (['Empleado', 'Cuenta', '%', 'Devengado', 'SS empresa', 'A activar', 'Años', 'Cuota mensual'] as $i => $t)<th style="{{ $th }}{{ $i >= 2 ? '; text-align:right' : '' }}">{{ $t }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($nomina['lineas'] as $i => $l)
                <tr wire:key="n-{{ $i }}">
                    <td style="{{ $td }}">{{ $l['empleado'] }}</td><td style="{{ $td }}">{{ $l['cuenta'] }} {{ $l['cuenta_nombre'] }}</td>
                    <td style="{{ $num }}">{{ $eur($l['porcentaje']) }}</td><td style="{{ $num }}">{{ $eur($l['bruto']) }}</td><td style="{{ $num }}">{{ $eur($l['ssocial']) }}</td>
                    <td style="{{ $num }}"><b>{{ $eur($l['importe']) }}</b></td><td style="{{ $num }}">{{ round($l['meses'] / 12, 2) }}</td><td style="{{ $num }}">{{ $eur($l['mensual']) }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr class="font-bold bg-gray-50"><td colspan="5" style="{{ $td }}">Total {{ substr($nomina['periodo'], 5) }}/{{ substr($nomina['periodo'], 0, 4) }}</td><td style="{{ $num }}">{{ $eur($nomina['total']) }}</td><td></td><td style="{{ $num }}">{{ $eur($nomina['mensual']) }}</td></tr></tfoot>
        </table>
    </div>
    @if ($nomina['sin'])<p class="text-sm text-amber-700">⚠️ Marcados para activar que no salen en esta nómina: {{ implode(' · ', $nomina['sin']) }}</p>@endif
    @if ($yaNomina || $nomConfirmar)
        <div style="padding:.5rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">
            ⚠️ ¿Estás seguro? Ese mes ya tiene {{ $yaNomina }} activaciones.
            <button type="button" wire:click="altaNomina('sustituir')" wire:confirm="Se borran las {{ $yaNomina }} que hay de ese mes y se dan de alta estas. ¿Seguir?" class="ml-2 {{ $gris }}">Sustituirlas</button>
            <button type="button" wire:click="altaNomina('sumar')" wire:confirm="Quedarán las que hay MÁS estas. ¿Seguir?" class="{{ $gris }}">Añadir además</button>
        </div>
    @elseif ($nomina['lineas'])
        <button type="button" wire:click="altaNomina" wire:loading.attr="disabled" class="{{ $boton }}">✓ Dar de alta estas activaciones</button>
    @else
        <p class="text-sm text-red-700">Ninguno de los empleados marcados aparece en la nómina ({{ $nomina['en_nomina'] }} trabajadores leídos).</p>
    @endif
@endif

@if (! empty($asientoNomina['lineas']))
    <div class="overflow-x-auto bg-white border rounded-lg shadow">
        <div class="flex flex-wrap items-center justify-between p-2 text-sm font-semibold border-b bg-gray-50">
            <span>🧾 Asiento propuesto de la nómina · {{ \Carbon\Carbon::parse($asientoNomina['fecha'])->format('d/m/Y') }}</span>
            <span class="{{ $asientoNomina['cuadra'] ? 'text-green-700' : 'text-red-600' }}">{{ $asientoNomina['cuadra'] ? '✔ cuadra' : '⚠ NO cuadra' }}</span>
        </div>
        <table class="w-full text-sm">
            <thead><tr>@foreach (['Cuenta', 'Nombre', 'Debe', 'Haber', 'Comentario'] as $i => $t)<th style="{{ $th }}{{ in_array($i, [2, 3]) ? '; text-align:right' : '' }}">{{ $t }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach ($asientoNomina['lineas'] as $i => $l)
                <tr wire:key="an-{{ $i }}">
                    <td style="{{ $td }}">{{ $l['cuenta'] }}</td><td style="{{ $td }}">{{ $l['nombre'] }}</td>
                    <td style="{{ $num }}">{{ $l['debe'] ? $eur($l['debe']) : '' }}</td><td style="{{ $num }}">{{ $l['haber'] ? $eur($l['haber']) : '' }}</td><td style="{{ $td }}">{{ $l['comentario'] }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr class="font-bold bg-gray-50"><td colspan="2" style="{{ $td }}">TOTAL</td><td style="{{ $num }}">{{ $eur($asientoNomina['debe']) }}</td><td style="{{ $num }}">{{ $eur($asientoNomina['haber']) }}</td><td></td></tr></tfoot>
        </table>
        @foreach ($asientoNomina['avisos'] as $a)<p class="px-2 text-xs text-amber-700">⚠ {{ $a }}</p>@endforeach
        <p class="px-2 py-1 text-xs text-gray-500">Mismo criterio que los asientos de nóminas del mayor (ene–oct 2026, al céntimo). Solo totales por cuenta; con embargo, el código del trabajador está en <code>config/contabilidad.php</code>.</p>
    </div>
@endif
@if (! empty($asientoNomina['nota']))<p class="text-xs text-amber-700">No he podido proponer el asiento de la nómina: {{ $asientoNomina['nota'] }}.</p>@endif
