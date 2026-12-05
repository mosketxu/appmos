@php $in = 'w-full text-sm border-gray-300 rounded-md'; @endphp
<div class="p-3 space-y-2 bg-white border rounded-lg">
    <h3 class="font-semibold">Cuentas de inmovilizado y años de amortización</h3>
    <table class="w-full text-sm">
        <thead><tr>@foreach (['Cuenta', 'Nombre', 'Años', 'Gasto (68x)', 'Amort. acumulada (28x)', 'Activación nóminas (73x)', ''] as $t)<th style="{{ $th }}">{{ $t }}</th>@endforeach</tr></thead>
        @foreach ($cuentas as $i => $c)
            <tr wire:key="cu-{{ $i }}-{{ $c['id'] }}">
                @foreach (['cuenta', 'nombre', 'anios', 'cuenta_gasto', 'cuenta_amort', 'cuenta_activacion'] as $k)<td style="{{ $td }}"><input type="text" wire:model="cuentas.{{ $i }}.{{ $k }}" class="{{ $in }}"></td>@endforeach
                <td style="{{ $td }}"><button type="button" wire:click="quitarFila('cuentas', {{ $i }})" title="Quitar (se aplica al guardar)">✕</button></td>
            </tr>
        @endforeach
    </table>
    <button type="button" wire:click="nuevaCuenta" class="{{ $gris }}">＋ Cuenta</button>
</div>

<div class="p-3 space-y-2 bg-white border rounded-lg">
    <div class="flex flex-wrap items-center gap-3">
        <h3 class="font-semibold">Personal que se activa y % por cuenta</h3>
        <label class="{{ $gris }} cursor-pointer ml-auto" title="Excel con id, nombre, observaciones (ACTIVAR) y una columna «Proyecto 206001» por cuenta. Sustituye la lista.">⬆ Importar personal.xlsx
            <input type="file" wire:model="ficheroPersonal" accept=".xlsx" class="hidden"></label>
    </div>
    <p class="text-xs text-gray-500">El nombre tiene que ser el mismo que sale en la nómina.</p>
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr><th style="{{ $th }}">Activar</th><th style="{{ $th }}">Id</th><th style="{{ $th }}; min-width:18rem">Nombre</th>
                @foreach ($cuentas as $c)@if ($c['cuenta'] !== '' && ! str_starts_with($c['cuenta'], '21'))<th style="{{ $th }}">{{ $c['nombre'] }}<br>{{ $c['cuenta'] }}</th>@endif @endforeach
                <th style="{{ $th }}"></th></tr></thead>
            @foreach ($empleados as $i => $emp)
                <tr wire:key="em-{{ $i }}-{{ $emp['id'] }}">
                    <td style="{{ $td }}; text-align:center"><input type="checkbox" wire:model="empleados.{{ $i }}.activar"></td>
                    <td style="{{ $td }}"><input type="text" wire:model="empleados.{{ $i }}.codigo" class="text-sm border-gray-300 rounded-md" style="width:4rem"></td>
                    <td style="{{ $td }}"><input type="text" wire:model="empleados.{{ $i }}.nombre" class="{{ $in }}"></td>
                    @foreach ($cuentas as $c)@if ($c['cuenta'] !== '' && ! str_starts_with($c['cuenta'], '21'))<td style="{{ $td }}"><input type="text" wire:model="empleados.{{ $i }}.reparto.c{{ $c['cuenta'] }}" class="text-sm text-right border-gray-300 rounded-md" style="width:4.5rem" placeholder="%"></td>@endif @endforeach
                    <td style="{{ $td }}"><button type="button" wire:click="quitarFila('empleados', {{ $i }})" title="Quitar (se aplica al guardar)">✕</button></td>
                </tr>
            @endforeach
        </table>
    </div>
    <button type="button" wire:click="nuevoEmpleado" class="{{ $gris }}">＋ Empleado</button>
</div>
<button type="button" wire:click="guardarAjustes" class="{{ $boton }}">💾 Guardar cuentas y personal</button>
