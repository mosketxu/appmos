{{-- Responder desde la pantalla (5-dic-2026). Enviar va en dos pasos en el servidor. --}}
<div class="p-3 border-b bg-indigo-50" wire:key="resp-{{ md5($rModo.$rBoton.$sel) }}" style="{{ $rModo === 'borrador' ? 'flex:1; min-height:0' : 'max-height:65%; flex-shrink:0' }}; overflow-y:auto">
    <div class="flex items-center justify-between">
        <div class="text-sm font-semibold text-gray-700">{{ $rModo === 'borrador' ? '✉ Enviar este borrador' : ($rModo === 'nuevo' ? '✉ Correo nuevo' : ($rModo === 'reenvio' ? '➜ Reenviar (con sus adjuntos)' : ($rTodos ? '↩ Responder a todos' : '↩ Responder'))) }}</div>
        <button type="button" wire:click="cerrarRespuesta" wire:confirm="¿Descartar lo escrito?" class="text-xs text-gray-500 underline">Descartar</button>
    </div>
    <label class="block mt-1 text-xs text-gray-600">Para
        <input type="text" wire:model.live.debounce.300ms="rPara" autocomplete="off" class="w-full text-xs border-gray-300 rounded"></label>
    @if ($rCampo === 'rPara' && $sugerencias)
        <div class="bg-white border rounded shadow-sm" wire:key="sug-rPara">
            @foreach ($sugerencias as $s)
                <div class="flex items-center text-xs border-b" wire:key="s-{{ md5($s['email']) }}">
                    <button type="button" wire:click="elegirDireccion('{{ addslashes($s['email']) }}')" class="flex-1 px-2 py-1 text-left truncate hover:bg-indigo-50">{{ $s['nombre'] }} <span class="text-gray-500">{{ $s['email'] }}</span></button>
                    <button type="button" wire:click="olvidarDireccion('{{ addslashes($s['email']) }}')" class="px-2 py-1 text-red-700" title="No volver a sugerir esta dirección">✕</button>
                </div>
            @endforeach
        </div>
    @endif
    @error('rPara') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
    <label class="block mt-1 text-xs text-gray-600">CC
        <input type="text" wire:model.live.debounce.300ms="rCc" autocomplete="off" class="w-full text-xs border-gray-300 rounded"></label>
    @if ($rCampo === 'rCc' && $sugerencias)
        <div class="bg-white border rounded shadow-sm" wire:key="sug-rCc">
            @foreach ($sugerencias as $s)
                <div class="flex items-center text-xs border-b" wire:key="s-{{ md5($s['email']) }}">
                    <button type="button" wire:click="elegirDireccion('{{ addslashes($s['email']) }}')" class="flex-1 px-2 py-1 text-left truncate hover:bg-indigo-50">{{ $s['nombre'] }} <span class="text-gray-500">{{ $s['email'] }}</span></button>
                    <button type="button" wire:click="olvidarDireccion('{{ addslashes($s['email']) }}')" class="px-2 py-1 text-red-700" title="No volver a sugerir esta dirección">✕</button>
                </div>
            @endforeach
        </div>
    @endif
    @error('rCc') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
    @if ($rModo === 'nuevo' || $rModo === 'borrador')
        <label class="block mt-1 text-xs text-gray-600">Asunto
            <input type="text" wire:model="rAsunto" class="w-full text-xs border-gray-300 rounded"></label>
    @endif
    @if ($rModo === 'borrador')
        @if ($editorBorrador !== null)
            <div class="mt-1 bg-white border border-gray-300 rounded caja-editor" wire:ignore wire:key="editor-borrador-{{ md5($sel) }}">
            <div class="flex gap-1 px-1 py-1 text-xs border-b barra-editor">
                <button type="button" data-cmd="bold" class="px-2 border rounded" title="Negrita (Ctrl+B)"><b>N</b></button>
                <button type="button" data-cmd="italic" class="px-2 border rounded" title="Cursiva (Ctrl+I)"><i>K</i></button>
                <button type="button" data-cmd="underline" class="px-2 border rounded" title="Subrayado (Ctrl+U)"><u>S</u></button>
                <button type="button" data-cmd="insertUnorderedList" class="px-2 border rounded" title="Lista con puntos">• Lista</button>
                <button type="button" data-cmd="insertOrderedList" class="px-2 border rounded" title="Lista numerada">1. Lista</button>
                <button type="button" data-cmd="createLink" class="px-2 border rounded" title="Poner un enlace al texto marcado">🔗</button>
                <button type="button" data-cmd="removeFormat" class="px-2 border rounded" title="Quitar el formato">⌫ formato</button>
            </div>
                <iframe class="editor-borrador" sandbox="allow-same-origin" referrerpolicy="no-referrer" srcdoc="{{ $editorBorrador }}" title="Texto del borrador" style="width:100%; height:42vh; min-height:14rem; border:0; resize:vertical"></iframe>
            </div>
        @endif
    @else
        <div class="mt-1 bg-white border border-gray-300 rounded caja-editor" wire:ignore wire:key="editor-{{ md5($rModo.$rBoton.$sel) }}">
            <style>.editor-correo ul{list-style:disc;padding-left:1.5rem}.editor-correo ol{list-style:decimal;padding-left:1.5rem}.editor-correo a{color:#2563eb;text-decoration:underline}.editor-correo img{max-width:100%}.editor-correo:empty:before{content:attr(data-vacio);color:#9ca3af}</style>
            <div class="flex gap-1 px-1 py-1 text-xs border-b barra-editor">
                <button type="button" data-cmd="bold" class="px-2 border rounded" title="Negrita (Ctrl+B)"><b>N</b></button>
                <button type="button" data-cmd="italic" class="px-2 border rounded" title="Cursiva (Ctrl+I)"><i>K</i></button>
                <button type="button" data-cmd="underline" class="px-2 border rounded" title="Subrayado (Ctrl+U)"><u>S</u></button>
                <button type="button" data-cmd="insertUnorderedList" class="px-2 border rounded" title="Lista con puntos">• Lista</button>
                <button type="button" data-cmd="insertOrderedList" class="px-2 border rounded" title="Lista numerada">1. Lista</button>
                <button type="button" data-cmd="createLink" class="px-2 border rounded" title="Poner un enlace al texto marcado">🔗</button>
                <button type="button" data-cmd="removeFormat" class="px-2 border rounded" title="Quitar el formato">⌫ formato</button>
            </div>
            <div class="p-2 text-sm editor-correo" contenteditable="true" style="min-height:8rem; outline:none" data-vacio="{{ $rModo === 'respuesta' ? 'Escribe tu respuesta (la firma y el correo original se añaden solos)…' : 'Texto (opcional); la firma se añade sola…' }} Puedes pegar imágenes.">{!! \App\Support\CorreoHtml::limpiar($rHtml, false)['html'] ?: e($rTexto) !!}</div>
        </div>
    @endif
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
            <button type="button" wire:click="guardarRespuesta" wire:loading.attr="disabled" wire:target="guardarRespuesta,rSubidas" class="px-3 py-1 text-sm bg-white border rounded hover:bg-gray-50">{{ $rModo === 'borrador' ? 'Guardar cambios' : 'Guardar en Borradores' }}</button>
            <span wire:loading wire:target="guardarRespuesta" class="text-xs text-amber-700">⏳</span>
        </div>
    @endif
</div>
