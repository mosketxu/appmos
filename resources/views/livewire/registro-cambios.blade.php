<div>
    @if ($entidad) @livewire('menu',['entidad'=>$entidad,'ruta'=>'entidad.cambios','iconos'=>false],key('menu-'.$entidad->id)) @endif
    <div class="p-1 mx-2">
        <div class="flex flex-wrap items-center" style="column-gap:1.5rem; row-gap:.25rem">
            <h1 class="text-2xl font-semibold text-gray-900">Registro de cambios{{ $entidad ? ' de '.$entidad->entidad : '' }}</h1>
            @if ($entidad) <x-buscador-entidad :entidad="$entidad" ruta="entidad.cambios"/> @endif
        </div>
        <div class="flex flex-wrap items-center gap-3 mt-2">
            <select wire:model.live="usuario" class="py-1 text-sm border-gray-300 rounded-md">
                <option value="">Todos los usuarios</option>
                @foreach ($usuarios as $u) <option value="{{ $u->id }}">{{ $u->name }}</option> @endforeach
            </select>
            <select wire:model.live="tipo" class="py-1 text-sm border-gray-300 rounded-md">
                <option value="">Todo</option>
                @foreach (App\Support\Cambios::TIPOS as $k => [$clase, $nombre]) <option value="{{ $k }}">{{ $nombre }}</option> @endforeach
            </select>
        </div>
        @if ($error !== '') <p class="p-2 mt-2 text-sm text-red-700 rounded-md bg-red-50">{{ $error }}</p> @endif
    </div>
    <div class="mx-2 mb-4">
        @forelse ($cambios as $c)
            @php $detalle = App\Support\Cambios::detalle($c); $no = App\Support\Cambios::impedimento($c); @endphp
            <div class="p-2 mb-1 text-sm border border-gray-200 rounded-md" wire:key="cambio-{{ $c->id }}" x-data="{ ver: {{ count($detalle) <= 4 ? 'true' : 'false' }} }">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-gray-500">{{ $c->created_at?->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</span>
                    <b class="text-gray-800">{{ $c->user->name ?? 'Automático' }}</b>
                    <span>{{ $c->accion === 'creado' ? 'creó' : ($c->accion === 'borrado' ? 'borró' : 'modificó') }}</span>
                    <span class="text-gray-800">{{ App\Support\Cambios::TIPOS[$c->tipo][1] ?? $c->tipo }}{{ $c->nombre ? ': '.$c->nombre : '' }}</span>
                    @if (! $entidad && $c->entidad_id) <a href="{{ route('entidad.cambios', $c->entidad_id) }}" class="text-xs text-indigo-600 underline">{{ $nombres[$c->entidad_id] ?? '' }}</a> @endif
                    @if ($c->deshace_id) <span class="text-xs text-yellow-700">(al deshacer)</span> @endif
                    <button type="button" x-on:click="ver = ! ver" class="text-xs text-indigo-600">{{ count($detalle) }} dato(s)</button>
                    <span style="margin-left:auto">
                        @if ($c->deshecho_en) <span class="text-xs text-gray-400">Deshecho el {{ $c->deshecho_en->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</span>
                        @elseif (! $no) <button type="button" wire:click="deshacer({{ $c->id }})" wire:confirm="¿Deshacer este cambio?" class="px-2 text-xs text-red-700 border border-red-200 rounded">↶ Deshacer</button>
                        @endif
                    </span>
                </div>
                @if ($confirmar === $c->id)
                    <div class="p-2 mt-1 rounded-md bg-yellow-50 text-yellow-900">¿Estás seguro? Después de este cambio se volvió a modificar: <b>{{ implode(', ', $tocados) }}</b>. Si deshaces, eso posterior se pierde (quedará anotado).
                        <button type="button" wire:click="deshacer({{ $c->id }}, true)" class="ml-2 font-semibold text-red-700 underline">Sí, deshacer</button>
                        <button type="button" wire:click="noDeshacer" class="ml-2 underline">No</button>
                    </div>
                @endif
                <table x-show="ver" x-cloak class="w-full mt-1 text-xs">
                    @foreach ($detalle as [$campo, $antes, $despues])
                        <tr class="border-t border-gray-100">
                            <td class="pr-2 text-gray-500 align-top" style="width:22%">{{ $campo }}</td>
                            <td class="pr-2 text-red-700 align-top" style="width:39%; overflow-wrap:anywhere; white-space:pre-line">{{ $c->accion === 'creado' ? '' : ($antes === '' ? '(vacío)' : $antes) }}</td>
                            <td class="text-green-700 align-top" style="overflow-wrap:anywhere; white-space:pre-line">{{ $c->accion === 'borrado' ? '' : ($despues === '' ? '(vacío)' : $despues) }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        @empty
            <p class="py-4 text-sm italic text-gray-400">Sin cambios registrados. El registro empieza el 4/12/2026.</p>
        @endforelse
        @if ($hayMas) <button type="button" wire:click="mas" class="text-sm text-indigo-600 underline">Ver más</button> @endif
    </div>
</div>
