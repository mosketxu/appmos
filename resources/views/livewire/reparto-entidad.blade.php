<div @keydown.enter.prevent>
    <button type="button" wire:click="abrir" class="px-3 py-1 text-sm text-white bg-indigo-600 rounded hover:bg-indigo-700">Reparto</button>
    <div class="flex flex-wrap gap-1 mt-1">
        @forelse ($repartos as $r)
            <span class="px-2 py-0.5 text-xs font-semibold text-indigo-800 bg-indigo-100 rounded-full" title="{{ $r->persona->nombre }}" wire:key="tag-{{ $r->id }}">{{ $r->persona->iniciales }} {{ rtrim(rtrim(number_format($r->porcentaje, 2, ',', ''), '0'), ',') }}%</span>
        @empty
            <span class="text-xs text-gray-400">Sin reparto (todo sin asignar)</span>
        @endforelse
    </div>

    <x-modal.dialog wire:model="showModal">
        <x-slot name="title">Reparto de la facturación</x-slot>
        <x-slot name="content">
            <div class="space-y-2">
                @foreach ($filas as $i => $f)
                    <div class="flex items-start gap-2" wire:key="fila-{{ $i }}">
                        <div class="grow">
                            <select wire:model.live="filas.{{ $i }}.persona_id" class="w-full py-1 text-sm border-gray-300 rounded-md" @disabled(! $editar)>
                                <option value="">— persona —</option>
                                @foreach ($catalogo as $p)
                                    <option value="{{ $p->id }}">{{ $p->nombre }} ({{ $p->iniciales }}){{ $p->retencion > 0 ? ' · ret. '.($p->retencion + 0).' %' : '' }}</option>
                                @endforeach
                            </select>
                            @error("filas.$i.persona_id") <div class="text-xs text-red-600">{{ $message }}</div> @enderror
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
                    <summary class="cursor-pointer text-gray-600">Personas (nueva, iniciales y retención)</summary>
                    <div class="mt-2 space-y-1">
                        @foreach ($personas as $id => $d)
                            <div class="flex items-center gap-2" wire:key="pers-{{ $id }}">
                                <input type="text" wire:model="personas.{{ $id }}.nombre" class="w-40 py-1 text-sm border-gray-300 rounded-md">
                                <input type="text" wire:model="personas.{{ $id }}.iniciales" maxlength="6" class="w-16 py-1 text-sm border-gray-300 rounded-md" title="Iniciales">
                                <input type="number" step="any" wire:model="personas.{{ $id }}.retencion" class="w-20 py-1 text-sm border-gray-300 rounded-md" title="% de IRPF que se retiene a esta persona"> <span class="text-xs text-gray-500">% ret.</span>
                            </div>
                        @endforeach
                        <button type="button" wire:click="guardarPersonas" class="text-xs text-indigo-700 hover:underline">Guardar cambios de personas</button>
                        <div class="pt-2 mt-2 border-t border-gray-200">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="text" wire:model="nuevoNombre" class="w-40 py-1 text-sm border-gray-300 rounded-md" placeholder="Nueva persona">
                                <input type="text" wire:model="nuevoIniciales" maxlength="6" class="w-16 py-1 text-sm border-gray-300 rounded-md" placeholder="Inic.">
                                <input type="number" step="any" wire:model="nuevoRetencion" class="w-20 py-1 text-sm border-gray-300 rounded-md" placeholder="% ret.">
                                <button type="button" wire:click="crearPersona" class="px-2 py-1 text-xs text-white bg-indigo-600 rounded">Crear y añadir</button>
                            </div>
                            @error('nuevoNombre') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                        </div>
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
