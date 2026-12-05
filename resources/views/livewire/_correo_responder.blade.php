{{-- Responder desde la pantalla (5-dic-2026). Enviar va en dos pasos en el servidor. --}}
<div class="p-3 border-b bg-indigo-50" wire:key="resp-{{ md5($rModo.$rBoton.$sel) }}" style="max-height:65%; overflow-y:auto; flex-shrink:0">
    <div class="flex items-center justify-between">
        <div class="text-sm font-semibold text-gray-700">{{ $rModo === 'nuevo' ? '✉ Correo nuevo' : ($rModo === 'reenvio' ? '➜ Reenviar (con sus adjuntos)' : ($rTodos ? '↩ Responder a todos' : '↩ Responder')) }}</div>
        <button type="button" wire:click="cerrarRespuesta" wire:confirm="¿Descartar lo escrito?" class="text-xs text-gray-500 underline">Descartar</button>
    </div>
    <label class="block mt-1 text-xs text-gray-600">Para
        <input type="text" wire:model="rPara" class="w-full text-xs border-gray-300 rounded"></label>
    @error('rPara') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
    <label class="block mt-1 text-xs text-gray-600">CC
        <input type="text" wire:model="rCc" class="w-full text-xs border-gray-300 rounded"></label>
    @error('rCc') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
    @if ($rModo === 'nuevo')
        <label class="block mt-1 text-xs text-gray-600">Asunto
            <input type="text" wire:model="rAsunto" class="w-full text-xs border-gray-300 rounded"></label>
    @endif
    <textarea wire:model="rTexto" rows="7" class="w-full mt-1 text-sm border-gray-300 rounded" placeholder="{{ $rModo === 'respuesta' ? 'Escribe tu respuesta (la firma y el correo original se añaden solos)…' : 'Texto (opcional); la firma se añade sola…' }}"></textarea>
    @error('rTexto') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
    <div class="flex flex-wrap items-center gap-2 mt-1 text-xs text-gray-600">
        <x-subir-fichero wire:model="rSubidas" multiple texto="Adjuntar ficheros" title="Hasta 12 MB cada uno." />
        <span wire:loading wire:target="rSubidas" class="text-amber-700">⏳ Subiendo…</span>
        @foreach ((array) $rSubidas as $f)<span class="px-2 py-0.5 bg-white border rounded">📎 {{ $f->getClientOriginalName() }}</span>@endforeach
    </div>
    @foreach ($errors->get('rSubidas*') as $msgs) @foreach ((array) $msgs as $msg) <div class="text-xs text-red-600">{{ $msg }}</div> @endforeach @endforeach
    @if ($rConfirmar !== '')
        <div class="p-2 mt-2 text-sm bg-yellow-100 border border-yellow-300 rounded" wire:key="conf-{{ $rConfirmar }}">
            <div>¿Enviar ahora a <b>{{ $rPara }}</b>@if (trim($rCc) !== '') (CC: <b>{{ $rCc }}</b>)@endif{{ count((array) $rSubidas) ? ' con '.count((array) $rSubidas).' adjunto(s)' : '' }}?</div>
            <div class="flex gap-2 mt-1">
                <button type="button" wire:click="enviarRespuesta" wire:loading.attr="disabled" wire:target="enviarRespuesta" class="px-3 py-1 text-sm text-white bg-green-600 rounded hover:bg-green-700">✔ Sí, enviar</button>
                <button type="button" wire:click="$set('rConfirmar','')" class="px-3 py-1 text-sm bg-white border rounded">Seguir editando</button>
                <span wire:loading wire:target="enviarRespuesta" class="text-xs text-amber-700">⏳ Enviando…</span>
            </div>
        </div>
    @else
        <div class="flex flex-wrap gap-2 mt-2">
            <button type="button" wire:click="pedirEnvio" wire:loading.attr="disabled" wire:target="pedirEnvio,rSubidas" class="px-3 py-1 text-sm text-white bg-indigo-600 rounded hover:bg-indigo-700">Enviar…</button>
            <button type="button" wire:click="guardarRespuesta" wire:loading.attr="disabled" wire:target="guardarRespuesta,rSubidas" class="px-3 py-1 text-sm bg-white border rounded hover:bg-gray-50">Guardar en Borradores</button>
            <span wire:loading wire:target="guardarRespuesta" class="text-xs text-amber-700">⏳</span>
        </div>
    @endif
</div>
