<div class="px-2 py-1 text-xs border-b">
    @if ($archivo === null)
        <button type="button" wire:click="prepararArchivo" wire:loading.attr="disabled" wire:target="prepararArchivo" class="w-full px-2 py-1 text-left border rounded hover:bg-gray-50"
                title="Propone la carpeta de cada enviado (donde está el resto de la conversación). No mueve nada hasta que confirmes">
            <span wire:loading.remove wire:target="prepararArchivo">📂 Archivar enviados…</span>
            <span wire:loading wire:target="prepararArchivo">Mirando las conversaciones…</span>
        </button>
    @else
        <div class="mb-1"><b>{{ count($archivo['mover']) }}</b> con carpeta clara. Se quedan: {{ $archivo['resto']['pendientes'] }} con la conversación en la entrada,
            {{ $archivo['resto']['sin'] }} sin carpeta y {{ $archivo['resto']['varias'] }} repartidos en varias. Pulsa uno para verlo; desmarca los que no quieras mover.</div>
        <div class="border rounded" style="max-height:45vh; overflow-y:auto">
            @foreach ($archivo['mover'] as $m)
                <div class="flex gap-1 p-1 border-b {{ $sel === $m['id'] ? 'bg-indigo-100' : '' }}" wire:key="arch-{{ md5($m['id']) }}">
                    <input type="checkbox" value="{{ $m['id'] }}" class="border-gray-300 rounded" @checked(! in_array($m['id'], $archivoNo, true))
                           x-data x-on:change="$wire.set('archivoNo', $el.checked ? $wire.archivoNo.filter(i => i !== $el.value) : [...$wire.archivoNo, $el.value], false)">
                    <button type="button" class="flex-1 text-left hover:bg-indigo-50" style="min-width:0" wire:click="seleccionar('{{ $m['id'] }}')" title="Ver el correo">
                        <span class="block truncate">{{ $m['asunto'] ?: '(sin asunto)' }}</span>
                        <span class="block text-gray-500 truncate">{{ \Carbon\Carbon::parse($m['fecha'])->timezone('Europe/Madrid')->format('d/m') }} · {{ $m['para'] }}</span>
                        <span class="block text-indigo-700 truncate">📁 {{ $m['ruta'] }}</span>
                    </button>
                </div>
            @endforeach
        </div>
        <div class="flex gap-1 mt-1">
            @if ($archivo['mover'])
                <button type="button" wire:click="archivar" wire:loading.attr="disabled" wire:target="archivar" class="px-2 py-1 text-white bg-indigo-600 rounded">Mover los marcados</button>
            @endif
            <button type="button" wire:click="cerrarArchivo" class="px-2 py-1 border rounded">Cerrar</button>
        </div>
    @endif
</div>
