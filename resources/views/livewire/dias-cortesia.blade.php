<div class="inline-block imp-noprint">
    <button type="button" wire:click="abrir" class="imp-btn" style="border-radius:6px" title="Pedir a la AEAT días sin notificaciones para tus clientes">🏖 Días de cortesía</button>

    @if ($abierto)
        @php
            $enCurso = $tarea && in_array($tarea->estado, ['pendiente', 'en_curso'], true);
            $fecha = fn ($d) => substr($d, 6, 2).'/'.substr($d, 4, 2).'/'.substr($d, 0, 4);
            $marcados = $clientes->whereIn('id', array_map('intval', $sel));
        @endphp
        <div style="position:fixed; inset:0; z-index:60; background:rgba(0,0,0,.35); display:flex; align-items:center; justify-content:center; white-space:normal; text-align:left"
            @if ($enCurso) wire:poll.5s @endif>
            <div class="p-4 text-sm bg-white rounded-lg shadow-xl" style="width:900px; max-width:96vw; max-height:92vh; overflow:auto">
                <div class="flex items-center justify-between mb-2">
                    <b class="text-lg">🏖 Días de cortesía (AEAT)</b>
                    <button type="button" wire:click="cerrar" class="px-2 text-xl leading-none text-gray-500 hover:text-gray-800">×</button>
                </div>

                @unless ($probado)
                    <div class="p-2 mb-2 font-semibold text-red-800 border border-red-300 rounded bg-red-50">
                        ⚠️ Este proceso está SIN PROBAR entero (marcar, firmar y bajar el recibo). Hazlo primero con UN SOLO cliente y comprueba el recibo.
                    </div>
                @endunless

                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <label>Año <select wire:model.live="anio" class="py-1 text-sm border-gray-300 rounded-md">
                        @foreach ([now()->year, now()->year + 1] as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
                    </select></label>
                    <label>PC <select wire:model.live="pc" class="py-1 text-sm border-gray-300 rounded-md">
                        <option value="">—</option>
                        @foreach ($pcs as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach
                    </select></label>
                    <button type="button" wire:click="actualizarCertificados" class="imp-btn" style="border-radius:6px" title="Volver a leer los certificados instalados en ese PC">↻ Certificados</button>
                    @if ($escaneado)<span class="text-xs text-gray-500">leídos el {{ date('d/m/Y H:i', strtotime($escaneado)) }}</span>@endif
                </div>

                <div class="grid gap-3" style="grid-template-columns:minmax(0,3fr) minmax(0,2fr)">
                    <div>
                        <div class="flex items-center gap-3 mb-1">
                            <b>Clientes ({{ $marcados->count() }} de {{ $clientes->count() }})</b>
                            <button type="button" wire:click="marcarTodos(true)" class="text-blue-700 underline">Todos con certificado</button>
                            <button type="button" wire:click="marcarTodos(false)" class="text-blue-700 underline">Ninguno</button>
                        </div>
                        <div class="border border-gray-200 rounded" style="max-height:46vh; overflow:auto">
                            @forelse ($clientes as $c)
                                <label class="flex items-center gap-2 px-2 py-1 border-b border-gray-100 hover:bg-gray-50" wire:key="cor-{{ $c['id'] }}">
                                    <input type="checkbox" value="{{ $c['id'] }}" wire:model.live="sel" @disabled(! $c['ok'])>
                                    <span title="{{ $c['detalle'] }}">{{ $c['icono'] }}</span>
                                    <span class="flex-1 {{ $c['ok'] ? '' : 'text-gray-400' }}">{{ $c['nombre'] }}
                                        @if ($c['ultima'])<span class="block text-xs text-gray-500">{{ $c['ultima'] }}</span>@endif
                                    </span>
                                    @unless ($c['ok'])<span class="text-xs text-red-700">{{ $c['detalle'] }}</span>@endunless
                                </label>
                            @empty
                                <div class="p-2 text-gray-500">No tienes clientes activos como responsable.</div>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <b>Fechas</b> <span class="text-gray-500">({{ count($dias) }} de 30 · las mismas para todos)</span>
                        <div class="flex flex-wrap items-center gap-1 mt-1">
                            Del <input type="date" wire:model="desde" min="{{ $anio }}-01-01" max="{{ $anio }}-12-31" class="py-1 text-sm border-gray-300 rounded-md">
                            al <input type="date" wire:model="hasta" min="{{ $anio }}-01-01" max="{{ $anio }}-12-31" class="py-1 text-sm border-gray-300 rounded-md">
                            <button type="button" wire:click="anadirRango" class="imp-btn" style="border-radius:6px">+ Rango</button>
                        </div>
                        <div class="flex flex-wrap items-center gap-1 mt-1">
                            Día <input type="date" wire:model="suelto" min="{{ $anio }}-01-01" max="{{ $anio }}-12-31" class="py-1 text-sm border-gray-300 rounded-md">
                            <button type="button" wire:click="anadirDia" class="imp-btn" style="border-radius:6px">+ Día</button>
                            @if ($dias)<button type="button" wire:click="vaciar" class="text-blue-700 underline">Vaciar</button>@endif
                        </div>
                        <div class="flex flex-wrap gap-1 mt-2">
                            @foreach ($dias as $d)
                                <span class="px-2 py-0.5 bg-green-100 rounded" wire:key="dia-{{ $d }}">{{ $fecha($d) }}
                                    <button type="button" wire:click="quitar('{{ $d }}')" class="text-gray-500 hover:text-red-700">×</button></span>
                            @endforeach
                        </div>
                        @if ($dias && $dias[0] < now()->addDays(8)->format('Ymd'))
                            <div class="mt-1 text-red-700">⚠️ Hay días con menos de 7 de antelación: la AEAT no los dejará elegir.</div>
                        @endif
                    </div>
                </div>

                @if ($mensaje)<div class="p-2 mt-2 border border-amber-300 rounded bg-amber-50">{{ $mensaje }}</div>@endif

                @if ($confirmando)
                    <div class="p-3 mt-2 border-2 rounded {{ $probado ? 'border-blue-300 bg-blue-50' : 'border-red-400 bg-red-50' }}">
                        @unless ($probado)
                            <div class="mb-1 text-base font-bold text-red-800">⚠️ SIN PROBAR: hazlo primero solo para un cliente.</div>
                        @endunless
                        <div>Vas a pedir <b>{{ count($dias) }} días</b> de {{ $anio }} para <b>{{ $marcados->count() }} cliente(s)</b> desde <b>{{ $pc }}</b>:</div>
                        <div class="text-gray-700">{{ $marcados->pluck('nombre')->join(', ') }}</div>
                        <div class="mt-1 text-gray-700">{{ implode(', ', array_map($fecha, $dias)) }}</div>
                        <div class="mt-1">Se firma ante la AEAT. En el primero pulsas tú «Firmar y Enviar»; en los demás, el programa.</div>
                        @if (! $probado && $marcados->count() > 1)
                            <label class="flex items-center gap-2 mt-2 text-red-800">
                                <input type="checkbox" wire:model.live="entiendo"> Sé que está sin probar y quiero hacerlo con {{ $marcados->count() }} clientes a la vez.
                            </label>
                        @endif
                        <div class="flex gap-2 mt-2">
                            <button type="button" wire:click="ejecutar" wire:loading.attr="disabled" class="px-3 py-1 text-white bg-red-600 rounded hover:bg-red-700">Sí, ejecutar</button>
                            <button type="button" wire:click="$set('confirmando', false)" class="imp-btn" style="border-radius:6px">Cancelar</button>
                        </div>
                    </div>
                @else
                    <div class="mt-3 text-right">
                        <button type="button" wire:click="confirmar" class="px-4 py-1 text-white bg-blue-600 rounded hover:bg-blue-700" @disabled($enCurso)>Ejecutar…</button>
                    </div>
                @endif

                @if ($tarea)
                    <div class="mt-3">
                        <b>Última petición</b> (tarea #{{ $tarea->id }}): {{ ['pendiente' => '⏳ esperando al PC', 'en_curso' => '⏳ en marcha', 'ok' => 'terminada', 'error' => '✖ con error: comprueba en la AEAT qué ha quedado presentado', 'cancelada' => 'cancelada'][$tarea->estado] ?? $tarea->estado }}
                        @if (trim((string) $tarea->log))
                            <pre class="p-2 mt-1 text-xs bg-gray-100 rounded" style="max-height:20vh; overflow:auto; white-space:pre-wrap">{{ mb_substr((string) $tarea->log, -4000) }}</pre>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
