<h3 class="font-semibold">Asiento de dotación de {{ substr($per, 5) }}/{{ substr($per, 0, 4) }}</h3>
<div class="overflow-x-auto bg-white border rounded-lg shadow">
    <table class="w-full text-sm">
        <thead><tr>@foreach (['Cuenta inmovilizado', 'Gasto (Debe)', 'Amort. acumulada (Haber)', 'Activos', 'Dotación'] as $i => $t)<th style="{{ $th }}{{ $i >= 3 ? '; text-align:right' : '' }}">{{ $t }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse ($resumen as $x)
            <tr><td style="{{ $td }}">{{ $x['cuenta'] }} {{ $x['nombre'] }}</td><td style="{{ $td }}">{{ $x['gasto'] ?: '— sin poner —' }}</td><td style="{{ $td }}">{{ $x['amort'] ?: '— sin poner —' }}</td><td style="{{ $num }}">{{ $x['n'] }}</td><td style="{{ $num }}">{{ $eur($x['cuota']) }}</td></tr>
        @empty
            <tr><td colspan="5" class="p-4 text-center text-gray-500">Este mes no hay nada que amortizar.</td></tr>
        @endforelse
        </tbody>
        @if ($resumen)<tfoot><tr class="font-bold bg-gray-50"><td colspan="3" style="{{ $td }}">Total</td><td style="{{ $num }}">{{ array_sum(array_column($resumen, 'n')) }}</td><td style="{{ $num }}">{{ $eur(array_sum(array_column($resumen, 'cuota'))) }}</td></tr></tfoot>@endif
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
