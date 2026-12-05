@php $in = 'w-full text-sm border-gray-300 rounded-md'; @endphp
<div style="position:fixed;inset:0;z-index:60;background:rgba(17,24,39,.55);display:flex;padding:3vh 12px;overflow-y:auto">
    <div class="p-4 space-y-3 bg-white rounded-lg shadow-xl" style="width:100%;max-width:760px;margin:auto">
        <div class="flex justify-between">
            <h2 class="text-lg font-semibold">{{ $editId ? 'Editar activo' : 'Nuevo activo' }}</h2>
            <button type="button" wire:click="cerrarFicha" class="px-2 text-xl text-gray-500">✕</button>
        </div>
        <datalist id="activo-cuentas">@foreach ($cuentas as $c)<option value="{{ $c['cuenta'] }}">{{ $c['nombre'] }}</option>@endforeach</datalist>
        <div class="grid gap-2 md:grid-cols-3">
            @foreach ([
                ['proveedor', 'Proveedor', 'text', 2], ['num_factura', 'Nº de factura', 'text', 1], ['descripcion', 'Descripción', 'text', 3],
                ['importe', 'Importe a activar (sin IVA)', 'text', 1], ['fecha_adquisicion', 'Fecha de adquisición', 'date', 1], ['fecha_inicio', 'Comienza a amortizar', 'date', 1],
                ['amort_inicial', 'Amortización inicial (ya amortizado)', 'text', 1], ['valor_residual', 'Valor residual', 'text', 1], ['primer_mes', 'Se contabiliza desde (factura tardía)', 'month', 1],
                ['cuenta', 'Cuenta de inmovilizado', 'cuenta', 1], ['cuenta_nombre', 'Nombre de la cuenta', 'text', 2],
                ['cuenta_gasto', 'Cuenta de gasto (68x)', 'text', 1], ['cuenta_amort', 'Cuenta de amort. acumulada (28x)', 'text', 1], ['cuenta_activacion', 'Contrapartida de activación (si lleva asiento)', 'text', 1],
                ['anios', 'Años de vida útil', 'text', 1], ['meses', 'Meses', 'text', 1], ['empleado', 'Empleado (si es nómina)', 'text', 1],
                ['fecha_baja', 'Fecha de baja', 'date', 1], ['motivo_baja', 'Motivo de la baja', 'text', 2], ['observaciones', 'Observaciones', 'text', 3],
            ] as [$k, $t, $tipo, $ancho])
                @if ($k === 'empleado')
                    <div class="block text-xs text-gray-600" style="grid-column:span {{ $ancho }} / span {{ $ancho }}">{{ $t }}
                        <x-buscador-select model="f.empleado" :valor="$f['empleado'] ?? ''" :opciones="$this->empleadosCombo()" :nuevo="true" ancho="100%" />
                    </div>
                    @continue
                @endif
                <label class="block text-xs text-gray-600" style="grid-column:span {{ $ancho }} / span {{ $ancho }}">{{ $t }}
                    <input type="{{ $tipo === 'cuenta' ? 'text' : $tipo }}" @if ($tipo === 'cuenta') list="activo-cuentas" @endif
                           @if (in_array($k, ['cuenta', 'anios', 'meses', 'fecha_adquisicion', 'fecha_inicio', 'importe', 'valor_residual', 'amort_inicial', 'primer_mes'])) wire:model.blur="f.{{ $k }}" @else wire:model="f.{{ $k }}" @endif class="{{ $in }}">
                </label>
            @endforeach
        </div>
        <div class="text-xs text-gray-500">
            @if ($previa = $this->previa())<p class="text-sm text-gray-800">{{ $previa }}</p>@endif
            <p>Si no empieza el día 1, el primer mes se prorratea por días.</p>
            <p><b>Amortización inicial</b>: importe ya amortizado antes y que no sale en el cuadro. La cuota no cambia; «Comienza a amortizar» es desde cuándo sigue el cuadro.</p>
            <p><b>Se contabiliza desde</b>: si la factura llega tarde, pon el comienzo real y aquí el mes en que la registras: ese mes junta todos los atrasados.</p>
            <p><b>Cuenta 28x</b>: la cuenta contable de amortización acumulada (el Haber del asiento de dotación; el Debe es la 68x). No es un importe.</p>
        </div>
        @if ($error)<div style="padding:.4rem .6rem; background:#fee2e2; border:1px solid #dc2626; border-radius:.4rem; color:#7f1d1d; font-size:.85rem">{{ $error }}</div>@endif
        @if ($aviso)<div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">⚠️ {{ $aviso }}</div>@endif
        <div class="flex justify-end gap-2">
            <button type="button" wire:click="cerrarFicha" class="{{ $gris }}">Cancelar</button>
            @if ($aviso)<button type="button" wire:click="guardar(true)" class="{{ $boton }}">Sí, guardar</button>
            @else<button type="button" wire:click="guardar" class="{{ $boton }}">Guardar</button>@endif
        </div>
    </div>
</div>
