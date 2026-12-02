<div class="text-sm">
    @if (! $puede)
        <p class="text-gray-600">No tienes permiso para este proceso.</p>
    @elseif (! $ent)
        <p style="color:#b91c1c">⚠️ No encuentro la entidad Balerga Digital (NIF {{ \App\Http\Livewire\Contabilidad\InformesBalerga::NIF }}) en Entidades.</p>
    @else
    <div class="flex flex-wrap items-center gap-3 mt-3">
        <label class="flex items-center gap-2">Mes que se informa
            <input type="month" wire:model.live="periodo" class="py-1 text-base font-normal border-gray-300 rounded-md shadow-sm">
        </label>
        @if (empty($embebido))<x-neteges-info>@include('livewire.contabilidad._informes-balerga-info')</x-neteges-info>@endif
        <x-button.primary wire:click="procesar" wire:loading.attr="disabled" wire:target="procesar" :disabled="! $valido || ($informe['enCurso'] ?? false)">
            <span wire:loading.remove wire:target="procesar">⚙️ Generar informe de {{ $periodo }}</span>
            <span wire:loading wire:target="procesar">⏳ Revisando…</span>
        </x-button.primary>
        @if ($trimestre) <span class="px-2 py-0.5 rounded-md" style="background:#e0e7ff;color:#3730a3">📆 Cierre del {{ $trimestre }}.º trimestre de {{ $anio }}: toca también el informe trimestral</span> @endif
    </div>


    <div class="mt-3">
        @livewire('ficheros-base-subida', ['entidadId' => (int) $ent->id, 'tipos' => $embebido ? ['pyg', 'balance'] : ['mayor', 'sys', 'pyg', 'balance'], 'abierto' => true, 'periodo' => $periodo], key('fb-informes-balerga-'.$ent->id.'-'.$periodo))
    </div>

    <div class="mt-3" @if ($informe['enCurso'] ?? false) wire:poll.5s @endif>
        @if ($aviso !== '')<p class="text-indigo-700">{{ $aviso }}</p>@endif
        @if ($informe['enCurso'] ?? false)
            <p class="text-amber-700">⏳ Un PC está preparando el informe…</p>
        @elseif ($informe && $informe['ok'] !== null)
            <div class="p-3 rounded-md {{ $informe['ok'] ? 'bg-gray-50 border border-gray-200' : 'bg-red-50 border border-red-300' }}">
                @if ($informe['ok'] && $informe['enlace'])
                    <a href="{{ $informe['enlace'] }}" download class="px-3 py-1.5 text-sm font-semibold text-white bg-indigo-600 rounded-md shadow hover:bg-indigo-700">⬇ Descargar {{ $informe['nombre'] }}</a>
                @elseif (! $informe['ok'])
                    <p class="font-semibold text-red-700">⚠️ No se pudo generar el informe:</p>
                @endif
                <pre class="mt-2 overflow-auto text-xs whitespace-pre-wrap {{ $informe['ok'] ? 'text-gray-700' : 'text-red-800' }}">{{ $informe['texto'] }}</pre>
                <p class="mt-1 text-xs text-gray-500">Generado el {{ $informe['fecha'] }}.</p>
            </div>
        @endif
    </div>

    {{-- Alarma propia (no la del navegador): falta algún fichero o parece anterior al cierre del mes --}}
    @if ($alarma)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40" wire:key="alarma-informes-balerga" x-data x-on:keydown.escape.window="$wire.cerrarAlarma()">
            <div class="w-full max-w-lg p-5 bg-white border-2 rounded-lg shadow-xl" style="border-color:{{ $alarma['bloquea'] ? '#dc2626' : '#f59e0b' }}">
                <h3 class="text-base font-semibold" style="color:{{ $alarma['bloquea'] ? '#b91c1c' : '#b45309' }}">{{ $alarma['bloquea'] ? '⛔' : '⚠️' }} {{ $alarma['titulo'] }}</h3>
                <ul class="mt-3 ml-4 space-y-1 text-sm text-gray-800 list-disc">
                    @foreach ($alarma['lineas'] as $l)<li>{{ $l }}</li>@endforeach
                </ul>
                <div class="flex justify-end gap-2 mt-4">
                    @if ($alarma['bloquea'])
                        <x-button.primary wire:click="cerrarAlarma">Entendido</x-button.primary>
                    @else
                        <x-button.secondary wire:click="cerrarAlarma">Voy a subirlos</x-button.secondary>
                        <button type="button" wire:click="procesar(true)" class="px-4 py-2 text-sm font-semibold text-white rounded-md shadow" style="background:#d97706">Generar igualmente</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
    @endif
</div>
