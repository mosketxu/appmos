{{-- Botones propios (como los pasos rápidos de Outlook). --}}
<div class="flex flex-wrap items-center gap-1 mb-2">
    <button type="button" wire:click="nuevoCorreo" class="px-2 py-1 text-xs font-semibold text-white bg-indigo-600 rounded shadow-sm hover:bg-indigo-700">✉ Nuevo correo</button>
    <div class="relative" x-data @click.outside="$wire.mostrarMover && ($wire.mostrarMover = false)" @keydown.escape.window="$wire.mostrarMover && ($wire.mostrarMover = false)">
        <button type="button" wire:click="abrirMover" class="px-2 py-1 text-xs font-semibold bg-white border border-indigo-300 rounded shadow-sm text-indigo-700 hover:bg-indigo-50" title="Mueve el correo abierto (o los marcados) a una carpeta">📁 Mover a… ▾</button>
        @if ($mostrarMover)
            <div class="absolute bg-white border rounded shadow-lg" style="z-index:40; top:100%; left:0; width:min(44rem, 90vw)">
                @include('livewire._correo_destinos', ['accion' => 'moverA'])
            </div>
        @endif
    </div>
    @foreach ($botones as $b)
        <button type="button" wire:key="bt-{{ $b->id }}" wire:click="ejecutarBoton({{ $b->id }})" wire:loading.attr="disabled" wire:target="ejecutarBoton"
                class="px-2 py-1 text-xs bg-white border rounded shadow-sm hover:bg-indigo-50"
                title="{{ collect([$b->tipo === 'reenviar' ? 'Reenviar (pide confirmación)' : null, $b->tipo === 'nuevo' ? 'Correo nuevo' : null, $b->marcar_leido ? 'Marcar como leído' : null, $b->carpeta ? 'Mover a '.$b->carpeta : null])->filter()->implode(' · ') }}">{{ $b->tipo === 'reenviar' ? '➜' : ($b->tipo === 'nuevo' ? '✉' : '📁') }} {{ $b->nombre }}</button>
    @endforeach
    <button type="button" wire:click="alternarEditorBotones" class="px-2 py-1 text-xs text-gray-600 border border-dashed rounded hover:bg-gray-50">⚙ {{ $editandoBotones ? 'Cerrar' : 'Botones' }}</button>
</div>
@if ($editandoBotones)
    <div class="grid gap-3 p-3 mb-2 text-xs bg-white border rounded shadow-sm md:grid-cols-2">
        <div style="max-height:18rem; overflow-y:auto">
            @forelse ($botones as $b)
                <div wire:key="ed-{{ $b->id }}" class="flex items-center gap-2 py-1 border-b">
                    <button type="button" wire:click="moverBoton({{ $b->id }}, -1)" title="Antes">▲</button>
                    <button type="button" wire:click="moverBoton({{ $b->id }}, 1)" title="Después">▼</button>
                    <button type="button" wire:click="editarBoton({{ $b->id }})" class="flex-1 text-left hover:underline" style="min-width:0"><b>{{ $b->nombre }}</b> <span class="text-gray-500">{{ $b->tipo ? ($b->tipo === 'nuevo' ? 'correo nuevo' : 'reenviar') : '' }}{{ $b->carpeta ? ' → '.$b->carpeta : '' }}</span></button>
                    <button type="button" wire:click="borrarBoton({{ $b->id }})" wire:confirm="¿Borrar el botón «{{ $b->nombre }}»?" title="Borrar">🗑</button>
                </div>
            @empty
                <div class="text-gray-400">Todavía no tienes botones.</div>
            @endforelse
        </div>
        <div class="space-y-1">
            <div class="font-semibold text-gray-700">{{ $bId ? 'Editar botón' : 'Botón nuevo' }}</div>
            <input type="text" wire:model="btNombre" placeholder="Nombre del botón" class="w-full text-xs border-gray-300 rounded">
            @error('btNombre') <div class="text-red-600">{{ $message }}</div> @enderror
            <select wire:model.live="btTipo" class="w-full text-xs border-gray-300 rounded">
                <option value="">Archivar (marcar leído y/o mover)</option>
                <option value="reenviar">Reenviar el correo (y después marcar/mover)</option>
                <option value="nuevo">Correo nuevo a unos destinatarios</option>
            </select>
            @if ($btTipo !== '')
                <input type="text" wire:model="btPara" placeholder="Para: direcciones separadas por comas" class="w-full text-xs border-gray-300 rounded">
                @error('btPara') <div class="text-red-600">{{ $message }}</div> @enderror
            @endif
            @if ($btTipo === 'nuevo')
                <input type="text" wire:model="btAsunto" placeholder="Asunto" class="w-full text-xs border-gray-300 rounded">
            @else
                <label class="block"><input type="checkbox" wire:model="btLeido"> Marcar como leído</label>
                <input type="text" wire:model.live.debounce.300ms="btBuscar" placeholder="Buscar carpeta…" class="w-full text-xs border-gray-300 rounded">
                <select wire:model="btCarpetaId" class="w-full text-xs border-gray-300 rounded">
                    <option value="">(no mover)</option>
                    @foreach ($destinosBoton as $d)<option value="{{ $d['id'] }}">{{ $d['ruta'] }}</option>@endforeach
                </select>
                @error('btCarpetaId') <div class="text-red-600">{{ $message }}</div> @enderror
            @endif
            <div class="flex gap-2">
                <button type="button" wire:click="guardarBoton" class="px-3 py-1 text-white bg-indigo-600 rounded">Guardar</button>
                @if ($bId)<button type="button" wire:click="limpiarBoton" class="px-3 py-1 border rounded">Cancelar</button>@endif
            </div>
        </div>
    </div>
@endif
