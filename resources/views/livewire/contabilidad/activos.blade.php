<div>
    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'contabilidad.activos'])
    @include('livewire.contabilidad._subnav', ['activa' => 'contabilidad.procesos-mensuales'])

    @php
        $eur = fn ($v) => abs((float) $v) < 0.005 ? '' : number_format((float) $v, 2, ',', '.');
        $th = 'padding:.35rem .5rem; text-align:left; font-size:.75rem; color:#374151; background:#f3f4f6; border-bottom:1px solid #d1d5db; white-space:nowrap';
        $td = 'padding:.25rem .5rem; border-bottom:1px solid #f3f4f6';
        $num = $td.'; text-align:right; white-space:nowrap';
        $boton = 'px-3 py-1.5 text-sm font-semibold text-white bg-indigo-600 rounded-md hover:bg-indigo-700';
        $gris = 'px-3 py-1.5 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50';
    @endphp

    <div class="p-4 space-y-4">
        <div><a href="{{ route('contabilidad.procesos-mensuales') }}" class="text-sm text-indigo-600 underline">← Volver a Procesos mensuales</a></div>
        <h1 class="flex flex-wrap items-center text-2xl font-semibold text-gray-900 gap-x-3 gap-y-2">
            <span>Activos y amortizaciones</span>
            <span class="font-normal" style="display:inline-block"><x-buscador-select model="entidadId" :valor="$entidadId" :opciones="$empresas" ancho="22rem" clase="text-base" placeholder="— elige un cliente —" :max="80" vacio="Ningún cliente coincide" /></span>
        </h1>

        @if (! $e)
            <p class="text-sm text-gray-500">No tienes clientes asignados.</p>
        @else
            @include('livewire._ficheros_base', ['eid' => $e->id, 'clave' => 'activos'])

            <div class="flex flex-wrap items-center gap-2">
                @foreach (['activos' => '📋 Activos ('.$hay.')', 'nomina' => '👥 Activar nómina', 'mayor' => '📒 Desde el mayor', 'mes' => '📅 Amortización del mes', 'ajustes' => '⚙️ Cuentas y personal'] as $k => $t)
                    <button type="button" wire:click="ir('{{ $k }}')" class="px-4 py-1.5 font-semibold border-2 rounded-md"
                            style="border-color:#4f46e5; {{ $vista === $k ? 'background:#4f46e5; color:#fff' : 'background:#fff; color:#4f46e5' }}">{{ $t }}</button>
                @endforeach
                <label class="flex items-center gap-1 ml-2 text-sm text-gray-700">Mes <input type="month" wire:model.live="periodo" class="py-1 text-sm border-gray-300 rounded-md"></label>
                @if ($hay)<button type="button" wire:click="exportar" wire:loading.attr="disabled" wire:target="exportar" class="{{ $gris }}">
                    <span wire:loading.remove wire:target="exportar">⬇ Excel</span><span wire:loading wire:target="exportar">⏳ Preparando…</span></button>@endif
            </div>

            @if ($msg)<div style="padding:.4rem .6rem; background:#dcfce7; border:1px solid #16a34a; border-radius:.4rem; color:#14532d; font-size:.85rem">{{ $msg }}</div>@endif
            @if ($error && ! $editando)<div style="padding:.4rem .6rem; background:#fee2e2; border:1px solid #dc2626; border-radius:.4rem; color:#7f1d1d; font-size:.85rem">{{ $error }}</div>@endif

            @include('livewire.contabilidad.activos._'.$vista)

            @if ($editando)@include('livewire.contabilidad.activos._ficha')@endif
        @endif
    </div>
</div>
