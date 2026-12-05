<h3 class="font-semibold">Asiento de amortización de {{ substr($per, 5) }}/{{ substr($per, 0, 4) }}</h3>
<p class="text-sm text-gray-600">Es el apunte que hay que meter en SAGE este mes: al <b>Debe</b> el gasto (68x) y al <b>Haber</b> la amortización acumulada (28x) de cada tipo de inmovilizado. Debe y Haber suman lo mismo.</p>
@if (collect($resumen)->contains(fn ($x) => ! $x['gasto'] || ! $x['amort']))
    <div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">⚠️ Hay líneas sin cuenta contable. Se ponen una sola vez en <button type="button" wire:click="ir('ajustes')" class="font-semibold underline">Cuentas y personal</button>.</div>
@endif
<div class="overflow-x-auto bg-white border rounded-lg shadow" style="max-width:62rem">
    <table class="w-full text-sm">
        <thead><tr>@foreach (['Cuenta', 'Concepto', 'Debe', 'Haber'] as $i => $t)<th style="{{ $th }}{{ $i >= 2 ? '; text-align:right' : '' }}">{{ $t }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($asiento as $x)
            <tr><td style="{{ $td }}; font-weight:600">@if ($x['cuenta']){{ $x['cuenta'] }}@else<span style="color:#b91c1c">falta</span>@endif</td>
                <td style="{{ $td }}{{ $x['haber'] ? '; padding-left:2rem' : '' }}">{{ $x['concepto'] }}</td>
                <td style="{{ $num }}">{{ $eur($x['debe']) }}</td><td style="{{ $num }}">{{ $eur($x['haber']) }}</td></tr>
        @empty
            <tr><td colspan="4" class="p-4 text-center text-gray-500">Este mes no hay nada que amortizar.</td></tr>
        @endforelse
        </tbody>
        @if ($asiento)<tfoot><tr class="font-bold bg-gray-50"><td colspan="2" style="{{ $td }}">Total</td><td style="{{ $num }}">{{ $eur(array_sum(array_column($asiento, 'debe'))) }}</td><td style="{{ $num }}">{{ $eur(array_sum(array_column($asiento, 'haber'))) }}</td></tr></tfoot>@endif
    </table>
</div>
@if ($detalleMes->count())
    <details class="bg-white border rounded-lg">
        <summary class="px-3 py-2 text-sm font-semibold cursor-pointer">Detalle ({{ $detalleMes->count() }} activos)</summary>
        <table class="w-full text-sm">
            @foreach ($detalleMes as $a)
                <tr wire:key="d-{{ $a->id }}"><td style="{{ $td }}">{{ $a->codigo }}</td><td style="{{ $td }}">{{ $a->empleado ?: ($a->proveedor ?: $a->descripcion) }} {{ $a->num_factura }}</td><td style="{{ $td }}">{{ $a->cuenta }}</td><td style="{{ $num }}">{{ $eur($sit[$a->id]['cuota']) }}</td></tr>
            @endforeach
        </table>
    </details>
@endif
