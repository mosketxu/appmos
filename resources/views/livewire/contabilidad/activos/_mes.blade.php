{{-- 1. Activación: lo adquirido en el mes --}}
<h3 class="font-semibold">1. Asiento de activación de {{ substr($per, 5) }}/{{ substr($per, 0, 4) }}</h3>
<p class="text-sm text-gray-600">Lo que se activa este mes: al <b>Debe</b> el inmovilizado y al <b>Haber</b> la cuenta de activación (730… en las nóminas).</p>
@if (collect($activacion['lineas'])->contains(fn ($x) => $x['cuenta'] === ''))
    <div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">⚠️ Falta la cuenta de activación de alguna línea. Se pone una sola vez en <button type="button" wire:click="ir('ajustes')" class="font-semibold underline">Cuentas y personal</button>.</div>
@endif
@include('livewire.contabilidad.activos._asiento', ['lineas' => $activacion['lineas'], 'nada' => 'Este mes no hay asiento de activación.'])
@if ($activacion['sin'])<p class="text-sm text-gray-600">Además, {{ $activacion['sin'] }} activo(s) de factura por {{ $eur($activacion['sin_importe']) }} € sin asiento de activación (se contabilizan directamente contra el proveedor). Si alguno se registró como gasto, pon su contrapartida en la ficha.</p>@endif

<h3 class="pt-2 font-semibold">2. Asiento de amortización de {{ substr($per, 5) }}/{{ substr($per, 0, 4) }}</h3>
<p class="text-sm text-gray-600">Es el apunte que hay que meter en SAGE este mes: al <b>Debe</b> el gasto (68x) y al <b>Haber</b> la amortización acumulada (28x) de cada tipo de inmovilizado. Debe y Haber suman lo mismo.</p>
@if (collect($resumen)->contains(fn ($x) => ! $x['gasto'] || ! $x['amort']))
    <div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">⚠️ Hay líneas sin cuenta contable. Se ponen una sola vez en <button type="button" wire:click="ir('ajustes')" class="font-semibold underline">Cuentas y personal</button>.</div>
@endif
@include('livewire.contabilidad.activos._asiento', ['lineas' => $asiento, 'nada' => 'Este mes no hay nada que amortizar.'])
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
