<div @keydown.enter.prevent>
    <button type="button" wire:click="abrir" class="flex items-center w-full gap-2 px-3 py-2 overflow-hidden text-xs text-white bg-indigo-600 border border-transparent rounded-md shadow-sm hover:bg-indigo-700">
        <span class="font-semibold">Reparto</span>
        <span class="flex gap-1">
            @forelse ($repartos as $r)
                <span class="px-2 leading-4 font-semibold text-indigo-800 bg-indigo-100 rounded-full whitespace-nowrap" style="font-size:.7rem" title="{{ $r->persona->nombre }}" wire:key="tag-{{ $r->id }}">{{ $r->persona->iniciales }} {{ rtrim(rtrim(number_format($r->porcentaje, 2, ',', ''), '0'), ',') }}%</span>
            @empty
                <span class="text-indigo-200">Sin reparto</span>
            @endforelse
        </span>
    </button>

    <x-modal.dialog wire:model="showModal">
        <x-slot name="title">Reparto de la facturación</x-slot>
        <x-slot name="content">
            <div class="space-y-2">
                @foreach ($filas as $i => $f)
                    <div class="flex items-start gap-2" wire:key="fila-{{ $i }}">
                        <div class="grow">
                            <select wire:model.live="filas.{{ $i }}.suma_id" class="w-full py-1 text-sm border-gray-300 rounded-md" @disabled(! $editar)>
                                <option value="">— persona —</option>
                                @foreach ($equipo as $p)
                                    <option value="{{ $p->id }}">{{ $p->nombre }}{{ ($retenciones[$p->id] ?? 0) > 0 ? ' · ret. '.($retenciones[$p->id] + 0).' %' : '' }}</option>
                                @endforeach
                            </select>
                            @error("filas.$i.suma_id") <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                        </div>
                        <div>
                            <input type="number" step="any" min="0" max="100" wire:model.live="filas.{{ $i }}.porcentaje" class="w-24 py-1 text-sm border-gray-300 rounded-md" placeholder="%" @disabled(! $editar)>
                            @error("filas.$i.porcentaje") <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                        </div>
                        @if ($editar)
                            <button type="button" wire:click="quitarFila({{ $i }})" class="px-2 text-red-600" title="Quitar">✕</button>
                        @endif
                    </div>
                @endforeach
                @if ($editar)
                    <button type="button" wire:click="anadirFila" class="text-sm text-indigo-700 hover:underline">＋ Añadir persona al reparto</button>
                @endif
                <div class="text-sm {{ $suma > 100 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">
                    Sin asignar (Alex): {{ rtrim(rtrim(number_format(100 - $suma, 2, '.', ''), '0'), '.') }} %{{ $suma > 100 ? ' · ¡mira que la suma pasa de 100!' : '' }}
                </div>
            </div>

            @if ($editar)
                <details class="mt-4 text-sm">
                    <summary class="cursor-pointer text-gray-600">Iniciales y retención de IRPF de las personas</summary>
                    <div class="mt-2 space-y-1">
                        @foreach ($personas as $id => $d)
                            <div class="flex items-center gap-2" wire:key="pers-{{ $id }}">
                                <input type="text" wire:model="personas.{{ $id }}.nombre" class="w-40 py-1 text-sm border-gray-300 rounded-md">
                                <input type="text" wire:model="personas.{{ $id }}.iniciales" maxlength="6" class="w-16 py-1 text-sm border-gray-300 rounded-md" title="Iniciales">
                                <input type="number" step="any" wire:model="personas.{{ $id }}.retencion" class="w-20 py-1 text-sm border-gray-300 rounded-md" title="% de IRPF que se retiene a esta persona"> <span class="text-xs text-gray-500">% ret.</span>
                            </div>
                        @endforeach
                        <button type="button" wire:click="guardarPersonas" class="text-xs text-indigo-700 hover:underline">Guardar cambios de personas</button>
                    </div>
                </details>
            @endif
        </x-slot>
        <x-slot name="footer">
            <button type="button" wire:click="$set('showModal', false)" class="px-3 py-1 text-sm bg-white border border-gray-300 rounded">{{ $editar ? 'Cancelar' : 'Cerrar' }}</button>
            @if ($editar)
                <button type="button" wire:click="guardar" class="px-3 py-1 text-sm text-white bg-indigo-600 rounded">Guardar reparto</button>
            @endif
        </x-slot>
    </x-modal.dialog>
</div>
