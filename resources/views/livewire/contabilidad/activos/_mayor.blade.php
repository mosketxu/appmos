<div class="flex flex-wrap items-center gap-3">
    <button type="button" wire:click="leerMayor" wire:loading.attr="disabled" wire:target="leerMayor" class="{{ $boton }}">▶ Buscar en el mayor lo que falta por dar de alta</button>
    <span wire:loading wire:target="leerMayor" class="text-sm text-amber-700">⏳ Leyendo el mayor…</span>
    <span class="text-xs text-gray-500">Cargos en cuentas 20x y 21x del último mayor subido que no coinciden con ningún activo.</span>
</div>
@if ($mayorLeido)
    <div class="overflow-x-auto bg-white border rounded-lg shadow">
        <table class="w-full text-sm">
            <thead><tr>@foreach (['Fecha', 'Asiento', 'Cuenta', 'Proveedor', 'Factura', 'Comentario', 'Importe', ''] as $t)<th style="{{ $th }}">{{ $t }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse ($delMayor as $i => $l)
                <tr wire:key="m-{{ $i }}-{{ $l['asiento'] }}">
                    <td style="{{ $td }}">{{ $l['fecha'] ? date('d/m/Y', strtotime($l['fecha'])) : '' }}</td><td style="{{ $td }}">{{ $l['asiento'] }}</td>
                    <td style="{{ $td }}">{{ $l['cuenta'] }} <span class="text-xs text-gray-500">{{ $l['cuenta_nombre'] }}</span></td>
                    <td style="{{ $td }}">{{ $l['proveedor'] }}</td><td style="{{ $td }}">{{ $l['num_factura'] }}</td><td style="{{ $td }}">{{ $l['comentario'] }}</td>
                    <td style="{{ $num }}">{{ $eur($l['importe']) }}</td>
                    <td style="{{ $td }}"><button type="button" wire:click="activarDelMayor({{ $i }})" class="{{ $gris }}">Activar</button></td>
                </tr>
            @empty
                <tr><td colspan="8" class="p-4 text-center text-gray-500">No falta nada: todos los cargos en 20x y 21x tienen su activo.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endif
