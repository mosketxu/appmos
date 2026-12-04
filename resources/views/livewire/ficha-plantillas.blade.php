<div class="p-2">
    <h1 class="text-2xl font-semibold text-gray-900">Plantillas de ficha</h1>
    <p class="text-sm text-gray-500">Son comunes a todas las entidades. Renombrar un campo conserva lo escrito; quitarlo lo oculta (se recupera deshaciendo el cambio).
        @if (auth()->user()->can('entidades.todas')) <a href="{{ route('entidad.cambios-todos') }}" class="text-indigo-600 underline">Registro de cambios</a> @endif</p>
    @php $input = 'py-1 text-sm border-gray-300 rounded-md'; @endphp
    @if ($editId === null)
        @if ($editar) <div class="my-2"><x-button.secondary wire:click="nueva">+ Nueva plantilla</x-button.secondary></div> @endif
        @foreach ($plantillas as $p)
            <div class="flex flex-wrap items-start gap-3 p-2 mb-1 border border-gray-200 rounded-md" wire:key="p-{{ $p->id }}">
                <div style="flex:1 1 20rem">
                    <div class="font-semibold text-gray-800">{{ $p->nombre }} <span class="text-xs font-normal text-gray-400">{{ $usos[$p->id] ?? 0 }} ficha(s)</span></div>
                    @foreach ($p->secciones as $s)
                        <div class="text-xs text-gray-500"><b>{{ $s['nombre'] }}</b>{{ $s['repetible'] ? ' (repetible)' : '' }}: {{ implode(', ', array_column($s['campos'], 'etiqueta')) }}</div>
                    @endforeach
                </div>
                @if ($editar)
                    <button type="button" wire:click="editar({{ $p->id }})" class="text-sm text-indigo-600">✎ Editar</button>
                    @if (empty($usos[$p->id])) <button type="button" wire:click="borrar({{ $p->id }})" wire:confirm="¿Borrar la plantilla {{ $p->nombre }}?" class="text-sm text-red-600">Borrar</button> @endif
                @endif
            </div>
        @endforeach
    @else
        <form wire:submit.prevent="guardar" class="p-3 my-2 space-y-3 border border-indigo-200 rounded-lg bg-indigo-50">
            <div class="flex flex-wrap gap-2">
                <input type="text" wire:model="nombre" placeholder="Nombre de la plantilla" class="{{ $input }}" style="width:20rem">
                <input type="text" wire:model="descripcion" placeholder="Descripción (opcional)" class="{{ $input }}" style="flex:1 1 20rem">
            </div>
            @error('nombre') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            @foreach ($secciones as $si => $s)
                <div class="p-2 bg-white border border-gray-200 rounded-md" wire:key="s-{{ $si }}">
                    <div class="flex flex-wrap items-center gap-3 mb-2">
                        <input type="text" wire:model="secciones.{{ $si }}.nombre" placeholder="Nombre del subapartado" class="{{ $input }} font-semibold" style="width:18rem">
                        <label class="text-xs text-gray-600"><input type="checkbox" wire:model="secciones.{{ $si }}.repetible" class="rounded"> Repetible (varios: contactos, pagos…)</label>
                        <button type="button" wire:click="quitarSeccion({{ $si }})" wire:confirm="¿Quitar el subapartado entero?" class="text-xs text-red-600" style="margin-left:auto">Quitar subapartado</button>
                    </div>
                    @foreach ($s['campos'] as $ci => $c)
                        <div class="flex flex-wrap items-center gap-2 mb-1" wire:key="c-{{ $si }}-{{ $ci }}">
                            <input type="text" wire:model="secciones.{{ $si }}.campos.{{ $ci }}.etiqueta" placeholder="Campo" class="{{ $input }}" style="width:18rem">
                            <select wire:model.live="secciones.{{ $si }}.campos.{{ $ci }}.tipo" class="{{ $input }}">
                                @foreach (App\Models\FichaPlantilla::TIPOS as $k => $v) <option value="{{ $k }}">{{ $v }}</option> @endforeach
                            </select>
                            @if (($c['tipo'] ?? '') === 'lista')
                                <input type="text" wire:model="secciones.{{ $si }}.campos.{{ $ci }}.opciones" placeholder="Opciones separadas por comas" class="{{ $input }}" style="width:18rem">
                            @endif
                            <button type="button" wire:click="mover({{ $si }}, {{ $ci }}, -1)" title="Subir" class="text-gray-500">▲</button>
                            <button type="button" wire:click="mover({{ $si }}, {{ $ci }}, 1)" title="Bajar" class="text-gray-500">▼</button>
                            <button type="button" wire:click="quitarCampo({{ $si }}, {{ $ci }})" title="Quitar campo" class="text-red-600">✕</button>
                        </div>
                    @endforeach
                    <button type="button" wire:click="anadirCampo({{ $si }})" class="text-xs font-semibold text-indigo-600">+ Campo</button>
                </div>
            @endforeach
            <button type="button" wire:click="anadirSeccion" class="text-sm font-semibold text-indigo-600">+ Subapartado</button>
            <div class="flex items-center gap-3">
                <x-button.button type="submit" color="blue">Guardar plantilla</x-button.button>
                <button type="button" wire:click="cancelar" class="text-sm text-gray-600 underline">Cancelar</button>
            </div>
        </form>
    @endif
</div>
