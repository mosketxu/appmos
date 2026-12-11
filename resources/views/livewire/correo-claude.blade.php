<div wire:init="aprenderPropuestas" wire:poll.{{ ($doc && $doc->estado === 'procesando') || $esperaClaude ? '3s' : '30s' }}>
    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'todo'])
    <div class="p-3">
        <div class="flex items-baseline gap-3 mb-2">
            <h1 class="text-lg font-semibold text-gray-800">✉ Correo</h1>
            <span class="text-xs text-gray-500">Tu bandeja de entrada ({{ auth()->user()->email }}). El correo se ve aquí en claro; a Claude solo le llega <b>anonimizado</b> y tras tu visto bueno.</span>
        </div>
        @if ($cerrado)
            <div class="p-2 mb-2 text-sm text-red-800 bg-red-100 border border-red-300 rounded">El correo (Graph) no está configurado en este servidor.</div>
        @endif
        @if ($sinPermiso)
            <div class="p-3 mb-2 text-sm text-red-800 bg-red-50 border border-red-300 rounded" style="white-space:pre-line">{{ $sinPermiso }}</div>
        @endif
        @if ($aviso)
            {{-- Rojo si es un fallo o algo que no se ha hecho; verde solo si ha ido bien --}}
            @php
                $esError = preg_match('/^(No |Todavía no|La captura debe|Las capturas solo)/u', $aviso) || $aviso === \App\Support\Confidencialidad::MENSAJE_CERRADO;
            @endphp
            <div @if ($esError) role="alert" @endif class="p-2 mb-2 text-sm border rounded {{ $esError ? 'text-red-800 bg-red-100 border-red-400 font-semibold' : 'text-green-800 bg-green-100 border-green-300' }}">{{ $aviso }}</div>
        @endif

        @include('livewire._correo_botones')

        <div id="correo-grid" wire:ignore.self style="display:grid; align-items:stretch; overflow-x:auto; grid-template-columns: minmax(8rem, var(--w1,208px)) 8px minmax(12rem, var(--w2,360px)) 8px minmax(14rem, 1fr) 8px minmax(14rem, var(--w4,400px))">
            {{-- ============ Carpetas ============ --}}
            <div class="bg-white border rounded shadow-sm" style="min-width:0; overflow-y:auto; height:calc(100vh - 13.5rem); min-height:22rem">
                <div class="px-3 py-2 text-xs font-semibold text-gray-500 border-b">Carpetas</div>
                @foreach ($carpetas['plana'] as $f)
                    @php $activa = $carpeta === $f['id'] || ($carpeta === 'inbox' && $f['id'] === $carpetas['inbox']); @endphp
                    <div wire:key="f-{{ md5($f['id']) }}" class="flex items-center text-sm border-b border-gray-50 {{ $activa ? 'bg-indigo-100 font-semibold' : 'hover:bg-indigo-50' }}"
                         style="padding-left:{{ 0.25 + $f['nivel'] * 0.9 }}rem" data-carpeta="{{ $f['id'] }}">
                        @if ($f['hijos'] > 0)
                            <button type="button" wire:click="alternar('{{ $f['id'] }}')" class="w-4 text-xs text-gray-400">{{ $f['abierta'] ? '▾' : '▸' }}</button>
                        @else
                            <span class="w-4"></span>
                        @endif
                        <button type="button" wire:click="irACarpeta('{{ $f['id'] }}')" class="flex items-baseline justify-between flex-1 gap-1 py-1 pr-2 text-left" style="min-width:0">
                            <span class="truncate">{{ $f['nombre'] }}</span>
                            @if ($f['id'] === ($carpetas['borradores'] ?? null))<span class="text-xs text-gray-500">{{ $f['total'] ?: '' }}</span>
                            @elseif ($f['noLeidos'] > 0)<span class="text-xs font-semibold text-blue-700">{{ $f['noLeidos'] }}</span>@endif
                        </button>
                    </div>
                @endforeach
                <div class="px-3 py-2 text-xs text-gray-400">Arrastra un correo a una carpeta para moverlo.</div>
            </div>

            <div class="col-res" data-var="--w1" data-sign="1" style="cursor:col-resize; display:flex; justify-content:center" title="Arrastra para cambiar el ancho (doble clic: restablecer)"><div style="width:3px; height:100%; background:#e5e7eb; border-radius:2px"></div></div>
            {{-- ============ Izquierda: lista de correos ============ --}}
            <div class="bg-white border rounded shadow-sm" style="min-width:0; display:flex; flex-direction:column; height:calc(100vh - 13.5rem); min-height:22rem">
                <div class="flex gap-1 p-2 border-b">
                    <input type="text" wire:model.live.debounce.600ms="busqueda" placeholder="Buscar en el buzón…" class="flex-1 text-sm border-gray-300 rounded" style="min-width:0">
                    <button type="button" wire:click="refrescar" class="px-2 text-sm border rounded hover:bg-gray-50" title="Actualizar">↻</button>
                </div>
                @if (! $soloConv && trim($busqueda) !== '')
                    <label class="block px-2 py-1 text-xs text-gray-600 border-b"><input type="checkbox" wire:model.live="enTodo" class="border-gray-300 rounded"> En todo el buzón</label>
                @endif
                <div class="px-2 py-1 border-b">
                    <button type="button" wire:click="alternarConv" class="w-full px-2 py-1 text-xs text-left rounded border {{ $soloConv ? 'bg-indigo-100 border-indigo-300 font-semibold text-indigo-800' : 'hover:bg-gray-50' }}"
                            title="Muestra solo los correos con los que has hablado con Claude, estén en la carpeta que estén">💬 Solo con conversación con Claude ({{ $soloConv ? count($lista) : $nPendientes }}){{ $soloConv ? ' ✓' : '' }}</button>
                    @if ($soloConv)
                        <div class="flex gap-1 mt-1">
                            @foreach (['pendientes' => 'Pendientes ('.$nPendientes.')', 'cerradas' => 'Cerradas ('.$nCerradas.')', 'todas' => 'Todas ('.count($idsConversacion).')'] as $k => $texto)
                                <button type="button" wire:key="ver-{{ $k }}" wire:click="verConversaciones('{{ $k }}')" class="flex-1 px-1 py-0.5 text-xs border rounded {{ $convVer === $k ? 'bg-indigo-600 text-white' : 'hover:bg-gray-50' }}">{{ $texto }}</button>
                            @endforeach
                        </div>
                    @endif
                    @if ($soloConv)<div class="mt-1 text-xs text-gray-500">{{ count($idsConversacion) }} {{ count($idsConversacion) === 1 ? 'conversación guardada' : 'conversaciones guardadas' }}; las carpetas de la izquierda son solo las que tienen alguna. @if ($convCarpeta !== '')<button type="button" wire:click="$set('convCarpeta','')" class="text-indigo-600 underline">Ver de todas las carpetas</button>@endif</div>@endif
                </div>
                @if (! $soloConv && $carpeta === ($carpetas['enviados'] ?? null))
                    @include('livewire._correo_archivar')
                @endif
                @if ($marcados)
                    <div class="relative flex flex-wrap items-center gap-1 px-2 py-1 text-xs border-b bg-indigo-50">
                        <b>{{ count($marcados) }} marcados</b>
                        <button type="button" wire:click="eliminarVarios" class="px-2 py-0.5 text-red-700 bg-white border rounded">🗑 Eliminar</button>
                        <button type="button" wire:click="$toggle('mostrarMoverVarios')" class="px-2 py-0.5 bg-white border rounded">📁 Mover a… ▾</button>
                        <button type="button" wire:click="marcarComo(true)" class="px-2 py-0.5 bg-white border rounded">Leídos</button>
                        <button type="button" wire:click="marcarComo(false)" class="px-2 py-0.5 bg-white border rounded">No leídos</button>
                        <button type="button" wire:click="marcarTodos" class="underline">todos</button>
                        <button type="button" wire:click="limpiarMarcas" class="underline">ninguno</button>
                        @if ($mostrarMoverVarios)
                            <div wire:click="cerrarMover" wire:keydown.escape.window="cerrarMover" style="position:fixed; inset:0; z-index:9"></div>
                            <div class="absolute z-10 bg-white border rounded shadow-lg" style="top:100%; left:0; width:min(40rem, 80vw)">
                                    @include('livewire._correo_destinos', ['accion' => 'moverVarios'])
                            </div>
                        @endif
                    </div>
                @endif
                <div class="flex items-center gap-1 px-2 py-1 text-xs border-b bg-gray-50">
                    <span class="text-gray-500">Ordenar:</span>
                    @foreach (['fecha' => 'Fecha', 'de' => 'De', 'para' => 'Para', 'asunto' => 'Asunto'] as $k => $t)
                        <button type="button" wire:key="ord-{{ $k }}" wire:click="ordenarPor('{{ $k }}')" class="px-1.5 py-0.5 border rounded {{ $orden === $k ? 'bg-indigo-600 text-white' : 'bg-white hover:bg-gray-50' }}" title="Ordenar por {{ mb_strtolower($t) }}; púlsalo otra vez para invertir">{{ $t }}{{ $orden === $k ? ($sentido === 'asc' ? ' ▲' : ' ▼') : '' }}</button>
                    @endforeach
                </div>
                <div style="overflow-y:auto; flex:1">
                    @forelse ($lista as $c)
                        @php $f = \Carbon\Carbon::parse($c['fecha'])->timezone('Europe/Madrid'); @endphp
                        <div draggable="true" role="button" tabindex="0" data-correo="{{ $c['id'] }}" wire:key="c-{{ md5($c['id']) }}" wire:click="seleccionar('{{ $c['id'] }}')"
                                class="block w-full px-3 py-2 text-left border-b cursor-pointer hover:bg-indigo-50 {{ $sel === $c['id'] ? 'bg-indigo-100' : '' }}" style="user-select:none; -webkit-user-drag:element">
                            <div class="flex items-baseline justify-between gap-2">
                                <input type="checkbox" wire:click.stop="alternarMarca('{{ $c['id'] }}')" @checked(in_array($c['id'], $marcados, true)) wire:key="chk-{{ md5($c['id']) }}-{{ in_array($c['id'], $marcados, true) ? 1 : 0 }}" class="self-center border-gray-300 rounded" aria-label="Marcar">
                                <span class="flex-1 text-sm truncate {{ $c['leido'] ? 'text-gray-700' : 'font-bold text-blue-700' }}">{{ (($soloConv ? $convCarpeta : $carpeta) === ($carpetas['borradores'] ?? '-') && ! $buscandoEnTodo) || (($c['para'] ?? '') !== '' && mb_strtolower((string) ($c['de'] ?? '')) === mb_strtolower((string) auth()->user()->email)) ? 'Para: '.(($c['para'] ?? '') ?: '—') : $c['nombre'] }}</span>
                                <span class="text-xs text-gray-400 whitespace-nowrap">{{ $f->isToday() ? $f->format('H:i') : ($f->isCurrentYear() ? $f->format('d/m H:i') : $f->format('d/m/Y')) }}
                                    @if ($soloConv || $buscandoEnTodo || $carpeta !== ($carpetas['eliminados'] ?? null))
                                        <button type="button" wire:click.stop="eliminarId('{{ $c['id'] }}')" class="px-1 rounded hover:bg-red-50" title="Eliminar (va a Elementos eliminados)" aria-label="Eliminar">🗑</button>
                                    @endif
                                </span>
                            </div>
                            @if (in_array($c['id'], $idsConversacion, true))
                                @php $cerrada = in_array($c['id'], $cerradas, true); @endphp
                                <button type="button" wire:key="cer-{{ md5($c['id']) }}" wire:click.stop="alternarCerrada('{{ $c['id'] }}')" class="float-right px-1 ml-1 text-xs border rounded {{ $cerrada ? 'bg-green-100 border-green-300 text-green-800' : 'bg-white text-gray-500' }}" title="{{ $cerrada ? 'Conversación cerrada: pulsa para volver a dejarla pendiente' : 'Marcar la conversación como cerrada' }}">{{ $cerrada ? '☑ Cerrada' : '☐ Cerrada' }}</button>
                            @endif
                            <div class="text-xs truncate {{ $c['leido'] ? 'text-gray-600' : 'font-semibold text-blue-700' }}">@if (in_array($c['id'], $idsConversacion, true))💬 @endif@if ($c['adjuntos'])📎 @endif{{ $c['asunto'] ?: '(sin asunto)' }}</div>
                            @if (! empty($c['carpeta']))<div class="text-xs text-indigo-600 truncate">📁 {{ $c['carpeta'] }}</div>@endif
                            @if (isset($propuestas[$c['id']]))
                                <button type="button" wire:key="prop-{{ md5($c['id']) }}" wire:click.stop="aceptarPropuesta('{{ $c['id'] }}')" class="float-right px-1.5 ml-1 text-xs text-yellow-800 bg-yellow-100 border border-yellow-300 rounded" title="Propuesta {{ $propuestas[$c['id']]['motivo'] }}: pulsa para aplicar el botón{{ $propuestas[$c['id']]['boton']->tipo === 'reenviar' ? ' (pedirá confirmación antes de reenviar)' : '' }}">💡 {{ $propuestas[$c['id']]['boton']->nombre }}</button>
                            @endif
                            <div class="text-xs text-gray-400 truncate">{{ $c['extracto'] }}</div>
                        </div>
                    @empty
                        <div class="p-4 text-sm text-gray-400">{{ $soloConv ? (['pendientes' => 'No hay conversaciones pendientes.', 'cerradas' => 'No hay conversaciones cerradas.', 'todas' => 'Todavía no hay correos con conversación con Claude (o no se encuentran).'][$convVer]) : ($busqueda ? 'No hay correos con ese texto.' : 'Sin correos.') }}</div>
                    @endforelse
                    @if (! $soloConv && count($lista) >= $max && $max < 200)
                        <button type="button" wire:click="masCorreos" class="block w-full p-2 text-sm text-indigo-700 hover:bg-indigo-50">Cargar más…</button>
                    @endif
                </div>
            </div>

            <div class="col-res" data-var="--w2" data-sign="1" style="cursor:col-resize; display:flex; justify-content:center" title="Arrastra para cambiar el ancho (doble clic: restablecer)"><div style="width:3px; height:100%; background:#e5e7eb; border-radius:2px"></div></div>
            {{-- ============ Centro: el correo ============ --}}
            <div class="bg-white border rounded shadow-sm" style="min-width:0; display:flex; flex-direction:column; height:calc(100vh - 13.5rem); min-height:22rem">
                @if ($m)
                    <div class="p-3 border-b">
                        <div class="text-base font-semibold text-gray-800">{{ $m['asunto'] ?: '(sin asunto)' }}</div>
                        <div class="mt-1 text-sm text-gray-700"><b>{{ $m['nombre'] ?: $m['de'] }}</b> <span class="text-gray-500">&lt;{{ $m['de'] }}&gt;</span>
                            <span class="float-right text-xs text-gray-400">{{ \Carbon\Carbon::parse($m['fecha'])->timezone('Europe/Madrid')->format('d/m/Y H:i') }}</span></div>
                        @if (isset($propuestas[$sel]))
                            <div class="flex flex-wrap items-center gap-2 p-1 mt-1 text-xs bg-yellow-100 border border-yellow-300 rounded" wire:key="prop-abierto-{{ md5($sel) }}">
                                <span>💡 Propuesta {{ $propuestas[$sel]['motivo'] }}:</span>
                                <button type="button" wire:click="aceptarPropuesta('{{ $sel }}')" class="px-2 py-0.5 font-semibold bg-white border rounded">{{ $propuestas[$sel]['boton']->tipo === 'reenviar' ? '➜' : '📁' }} {{ $propuestas[$sel]['boton']->nombre }}</button>
                                <button type="button" wire:click="rechazarPropuesta" class="text-gray-600 underline" title="No volver a proponer esto para este remitente">✕ no es esa</button>
                            </div>
                        @endif
                        <div class="relative flex flex-wrap gap-1 mt-1">
                            @if ($m['borrador'] ?? false)
                                <button type="button" wire:click="abrirBorrador" class="px-2 py-0.5 text-xs text-white bg-green-600 rounded hover:bg-green-700">✏ Editar y enviar</button>
                            @endif
                            <button type="button" wire:click="reenviar" class="px-2 py-0.5 text-xs border border-indigo-300 text-indigo-700 rounded hover:bg-indigo-50">➜ Reenviar</button>
                            <button type="button" wire:click="marcarComo(false)" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50" title="Marcar como no leído">● No leído</button>
                            <button type="button" wire:click="responder(false)" class="px-2 py-0.5 text-xs text-white bg-indigo-600 rounded hover:bg-indigo-700">↩ Responder</button>
                            <button type="button" wire:click="responder(true)" class="px-2 py-0.5 text-xs border border-indigo-300 text-indigo-700 rounded hover:bg-indigo-50">↩ Responder a todos</button>
                            @if ($carpeta !== ($carpetas['eliminados'] ?? null))
                                <button type="button" wire:click="eliminar" class="px-2 py-0.5 text-xs text-red-700 border rounded hover:bg-red-50" title="Lo manda a Elementos eliminados (se puede recuperar de allí)">🗑 Eliminar</button>
                            @endif
                            <button type="button" wire:click="$toggle('verImagenes')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50"
                                    title="Las imágenes remotas pueden avisar al remitente de que has abierto el correo">{{ $verImagenes ? '🚫 Ocultar imágenes' : '🖼 Mostrar imágenes' }}</button>
                        </div>
                        <div class="text-xs text-gray-500">Para: {{ $m['para'] ?: '—' }}@if ($m['cc']) · CC: {{ $m['cc'] }}@endif</div>
                        @if ($adjuntos)
                            <div class="flex flex-wrap gap-1 mt-2">
                                @foreach ($adjuntos as $a)
                                    @php $bajar = route('correo.adjunto.descargar', ['m' => $sel, 'a' => $a['id']]); @endphp
                                    <span class="inline-flex items-center gap-0.5" wire:key="grupo-{{ md5($a['id']) }}">
                                    @if (str_starts_with($a['tipo'], 'image/'))
                                        <button type="button" wire:key="adj-{{ md5($a['id']) }}" wire:click="verAdjunto('{{ $a['id'] }}')" title="Ver la imagen" class="px-2 py-0.5 text-xs {{ $verAdj === $a['id'] ? 'bg-indigo-100 border-indigo-300' : 'bg-gray-100' }} border rounded hover:bg-indigo-50">🖼 {{ $a['nombre'] }}</button>
                                    @elseif ($a['tipo'] === 'application/pdf' || str_ends_with(mb_strtolower($a['nombre']), '.pdf'))
                                        <button type="button" wire:key="adj-{{ md5($a['id']) }}" wire:click="verAdjunto('{{ $a['id'] }}')" title="Ver el PDF aquí" class="px-2 py-0.5 text-xs {{ $verAdj === $a['id'] ? 'bg-indigo-100 border-indigo-300' : 'bg-gray-100' }} border rounded hover:bg-indigo-50">📄 {{ $a['nombre'] }} <span class="text-gray-400">{{ $a['tamano'] >= 1048576 ? round($a['tamano'] / 1048576, 1).' MB' : max(1, round($a['tamano'] / 1024)).' KB' }}</span></button>
                                    @else
                                        <a href="{{ $bajar }}" download class="px-2 py-0.5 text-xs bg-gray-100 border rounded hover:bg-indigo-50" title="Descargar">📎 {{ $a['nombre'] }} <span class="text-gray-400">{{ $a['tamano'] >= 1048576 ? round($a['tamano'] / 1048576, 1).' MB' : max(1, round($a['tamano'] / 1024)).' KB' }}</span></a>
                                    @endif
                                    <a href="{{ $bajar }}" download data-nombre="{{ $a['nombre'] }}" class="bajar-adj px-1 py-0.5 text-xs border rounded hover:bg-indigo-50" title="Descargar «{{ $a['nombre'] }}»" aria-label="Descargar">⬇</a>
                                    </span>
                                @endforeach
                                @if (count($adjuntos) > 1)
                                    <button type="button" class="btn-bajar-todos px-2 py-0.5 text-xs text-indigo-700 border border-indigo-300 rounded hover:bg-indigo-50">⬇ Descargar todos</button>
                                @endif
                            </div>
                        @endif
                        @if ($vistaAdj)
                            <div class="p-2 mt-2 text-center bg-gray-50 border rounded">
                                <img src="{{ $vistaAdj }}" alt="Vista previa" style="max-width:100%; max-height:45vh; margin:0 auto">
                                <button type="button" wire:click="verAdjunto(null)" class="mt-1 text-xs text-gray-500 underline">Cerrar vista previa</button>
                            </div>
                        @endif
                        @if ($verAdj && collect($adjuntos)->contains(fn ($a) => $a['id'] === $verAdj && ($a['tipo'] === 'application/pdf' || str_ends_with(mb_strtolower($a['nombre']), '.pdf'))))
                            <div class="p-2 mt-2 bg-gray-50 border rounded" wire:key="pdf-{{ md5($verAdj) }}">
                                <iframe src="{{ route('correo.adjunto', ['m' => $sel, 'a' => $verAdj]) }}" style="width:100%; height:60vh; border:0; background:#fff" title="Vista previa del PDF"></iframe>
                                <div class="mt-1 text-center"><a href="{{ route('correo.adjunto', ['m' => $sel, 'a' => $verAdj]) }}" target="_blank" class="text-xs text-indigo-600 underline">Abrir en otra pestaña</a> · <button type="button" wire:click="verAdjunto(null)" class="text-xs text-gray-500 underline">Cerrar vista previa</button></div>
                            </div>
                        @endif
                    </div>
                    @if ($respondiendo)
                        @include('livewire._correo_responder')
                    @endif
                    @unless ($respondiendo && $rModo === 'borrador')
                        <iframe wire:key="msg-{{ md5($sel) }}" sandbox="" referrerpolicy="no-referrer" srcdoc="{{ $seguro }}" style="flex:1; width:100%; border:0"></iframe>
                    @endunless
                @else
                    @if ($respondiendo && $rModo === 'nuevo')
                        @include('livewire._correo_responder')
                    @endif
                    <div class="p-6 text-sm text-gray-400">Elige un correo de la lista.</div>
                @endif
            </div>

            <div class="col-res" data-var="--w4" data-sign="-1" style="cursor:col-resize; display:flex; justify-content:center" title="Arrastra para cambiar el ancho (doble clic: restablecer)"><div style="width:3px; height:100%; background:#e5e7eb; border-radius:2px"></div></div>
            {{-- ============ Derecha: qué hacer con él ============ --}}
            <div class="bg-white border rounded shadow-sm" style="min-width:0; overflow-y:auto; overflow-x:hidden; overflow-wrap:anywhere; height:calc(100vh - 13.5rem); min-height:22rem">
                <div class="p-3">
                    <div class="mb-2 text-sm font-semibold text-gray-700">🤖 Qué hacer con este correo</div>
                    @if ($m && $sel && in_array($sel, $idsConversacion, true))
                        <label class="flex items-center gap-2 p-2 mb-2 text-sm border rounded cursor-pointer {{ in_array($sel, $cerradas, true) ? 'bg-green-100 border-green-300' : 'bg-gray-50' }}">
                            <input type="checkbox" wire:key="chk-cerrada-{{ md5($sel) }}-{{ in_array($sel, $cerradas, true) ? 1 : 0 }}" wire:click="alternarCerrada('{{ $sel }}')" @checked(in_array($sel, $cerradas, true)) class="border-gray-300 rounded">
                            Conversación cerrada
                        </label>
                    @endif
                    @if (! $m)
                        <div class="text-sm text-gray-400">Primero elige un correo.</div>
                    @elseif (! $doc || $doc->estado === 'error')
                        @if ($doc && $doc->estado === 'error')
                            <div class="p-2 mb-2 text-xs text-red-800 bg-red-100 border border-red-300 rounded">No se pudo anonimizar: {{ $doc->error ?: 'error desconocido' }}</div>
                        @endif
                        <label class="block text-xs text-gray-600">¿Qué quieres que haga Claude con este correo?</label>
                        <div class="flex flex-wrap gap-1 mt-1">
                            <button type="button" wire:click="$set('instruccion', 'Resume este correo en pocas líneas y dime qué me piden y si hay algún plazo.')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50">Resumir y plazos</button>
                            <button type="button" wire:click="$set('instruccion', 'Redacta una respuesta a este correo, breve y profesional, en español.')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50">Redactar respuesta</button>
                            <button type="button" wire:click="$set('instruccion', 'Dime qué tengo que hacer a partir de este correo, paso a paso.')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50">¿Qué tengo que hacer?</button>
                        </div>
                        <div class="relative">
                            <textarea id="instr-nuevo" wire:model="instruccion" rows="4" class="w-full mt-1 text-sm border-gray-300 rounded" style="padding-right:3rem" placeholder="Escribe o dicta aquí lo que quieres hacer con este correo…"></textarea>
                            <span wire:ignore><button type="button" class="btn-dictar" data-dictar="instr-nuevo" title="Dictar con el micrófono (clic para empezar y otra vez para parar)" style="position:absolute; right:.5rem; top:.7rem; z-index:5; width:2rem; height:2rem; font-size:1.1rem; line-height:1; background:#fff; border:1px solid #d1d5db; border-radius:9999px; cursor:pointer">🎤</button></span>
                        </div>
                        <p class="mt-1 mb-2 text-xs text-gray-500">Anonimizar = los datos personales pasan a ser etiquetas (<b>Persona1, Empresa1, Mail1…</b>) en el correo, los adjuntos y tu texto.</p>
                        <label class="block text-xs text-gray-600">Perfil
                            <select wire:model="perfil" class="w-full mt-0.5 text-sm border-gray-300 rounded">
                                <option value="estricto">Estricto (extractos, personas y empresas)</option>
                                <option value="contable">Contable (deja los CIF de empresa)</option>
                                <option value="mercantil">Sociedad (CIF, nombre y domicilio visibles)</option>
                            </select>
                        </label>
                        <details class="mt-2 text-xs text-gray-600">
                            <summary class="cursor-pointer">Ocultar además estos nombres (opcional)</summary>
                            <textarea wire:model="nombres" rows="2" class="w-full mt-1 text-xs border-gray-300 rounded" placeholder="Personas, una por línea"></textarea>
                            <textarea wire:model="empresas" rows="2" class="w-full mt-1 text-xs border-gray-300 rounded" placeholder="Empresas, una por línea"></textarea>
                        </details>
                        @error('instruccion') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                        <button type="button" wire:click="preparar(true)" wire:loading.attr="disabled" wire:target="preparar" class="w-full px-3 py-2 mt-3 text-sm text-white bg-indigo-600 rounded hover:bg-indigo-700">🔒 Anonimizar y enviar a Claude</button>
                        <p class="mt-1 text-xs text-gray-500">Se anonimiza en segundo plano y se envía solo, sin esperar a que lo revises. Ojo: en <b>tu texto</b> solo se ocultan los datos que se detectan igual que en el correo; un nombre que escribas y no esté en el correo puede ir a la vista (puedes ponerlo en «Ocultar además estos nombres»).</p>
                        <button type="button" wire:click="preparar(false)" wire:loading.attr="disabled" wire:target="preparar" class="block mx-auto mt-2 text-xs text-gray-500 underline hover:text-indigo-700">Solo anonimizar para revisarlo antes de enviar</button>
                        <span wire:loading wire:target="preparar" class="text-xs text-amber-700">⏳ Trayendo el correo…</span>
                        <div class="pt-3 mt-3 text-center border-t">
                            <button type="button" wire:click="sinAnonimizar" wire:loading.attr="disabled" wire:target="sinAnonimizar"
                                    wire:confirm="¿Estás seguro? Mira que el correo y sus adjuntos (PDF, imágenes y texto) saldrán EN CLARO hacia Anthropic, con todos los datos personales que contengan. Es decisión tuya y se hace."
                                    class="text-xs text-gray-500 underline hover:text-red-700">Enviar a Claude SIN anonimizar{{ trim($instruccion) !== '' ? ' (y enviar ya)' : '' }}…</button>
                            <span wire:loading wire:target="sinAnonimizar" class="text-xs text-amber-700">⏳</span>
                        </div>
                    @elseif ($doc->estado === 'procesando')
                        <div class="p-2 text-sm text-amber-800 bg-yellow-100 border border-yellow-300 rounded">⏳ Anonimizando…
                            @if (! empty($progreso['de']) && $progreso['de'] > 1) adjunto {{ $progreso['doc'] ?? 1 }} de {{ $progreso['de'] }}@endif
                            @if (! empty($progreso['total'])) · página {{ $progreso['pagina'] ?? 1 }} de {{ $progreso['total'] }}@endif
                            @if ($auto)<div class="mt-1 text-xs">Se enviará a Claude solo al terminar; puedes cerrar la pantalla.</div>@endif
                        </div>
                    @else
                        <div class="mb-2 text-xs text-gray-500">
                            @if ($claro)
                                <span class="px-1.5 py-0.5 font-semibold text-red-800 bg-red-100 border border-red-300 rounded">⚠ SIN ANONIMIZAR: Claude recibe el correo tal cual</span>
                            @else
                                Estado: <b>{{ $doc->estado === 'borrador' ? 'por revisar' : 'listo' }}</b> ·
                                @can('confidencialidad.ver')
                                    <a href="{{ route('confidencialidad', ['doc' => $doc->id]) }}" class="text-indigo-700 underline" target="_blank">abrir en Confidencialidad</a>
                                    @if ($doc->estado === 'borrador') (para ver el original al lado y ocultar más)@endif
                                @endcan
                            @endif
                        </div>
                        <details {{ $doc->estado === 'borrador' ? 'open' : '' }} class="mb-2">
                            <summary class="text-sm text-gray-700 cursor-pointer">{{ $claro ? 'Lo que recibe Claude (en claro)' : 'Lo que verá Claude (anonimizado)' }}</summary>
                            @if ($texto)
                                <pre class="p-2 mt-1 overflow-auto text-xs bg-gray-50 border rounded" style="max-height:30vh; white-space:pre-wrap">{{ $texto }}</pre>
                            @endif
                            @foreach ($imagenes as $n)
                                @if ($claro)
                                    <div class="text-xs text-gray-600">📎 {{ basename($doc->archivos[$n]) }}</div>
                                @else
                                <a href="{{ route('confidencialidad.archivo', ['id' => $doc->id, 'n' => $n]) }}" target="_blank" class="block text-xs text-indigo-700 underline">Adjunto escaneado {{ $n + 1 }} (anonimizado)</a>
                                @endif
                            @endforeach
                        </details>

                        @if ($doc->estado === 'borrador')
                            <p class="text-xs text-gray-500">Revisa que no quede nada sensible. Si falta algo, ábrelo en Confidencialidad para taparlo; si está bien, dalo por bueno.</p>
                            <div class="flex flex-wrap gap-2 mt-2">
                                <button type="button" wire:click="darPorBueno" wire:confirm="¿Dar por bueno? Se borra el original del servidor y ya no podrás afinar qué ocultar."
                                        class="px-3 py-1 text-sm text-white bg-green-600 rounded hover:bg-green-700">✔ Dar por bueno (borra el original)</button>
                                <button type="button" wire:click="descartar" wire:confirm="¿Descartar y empezar de nuevo?" class="px-3 py-1 text-sm border rounded hover:bg-gray-50">Descartar</button>
                            </div>
                        @else
                            <div class="mb-1 text-sm font-semibold text-gray-700">💬 Conversación con Claude <span class="font-normal text-gray-400">{{ $claro ? '(recibe el correo sin anonimizar)' : '(solo ve lo anonimizado; aquí se ve con los datos reales)' }}</span></div>
                            @foreach ($conversacion as $r)
                                <div class="p-2 mt-1 text-sm rounded border {{ $r['quien'] === 'yo' ? 'bg-gray-50 border-gray-200 ml-6' : 'bg-indigo-50 border-indigo-200 mr-6' }}" style="white-space:pre-wrap"><div class="text-xs text-gray-400">{{ $r['quien'] === 'yo' ? 'Tú' : 'Claude' }} · {{ $r['fecha'] }}</div>{{ $r['texto'] }}</div>
                            @endforeach
                            @if ($esperaClaude)
                                <div class="mt-1 text-sm text-gray-400">⏳ Claude está en ello (suele tardar menos de un minuto; esto se actualiza solo).</div>
                            @endif
                            @if ($borradorAuto)
                                <div class="p-2 mt-2 text-sm text-green-800 bg-green-50 border border-green-200 rounded">✔ Borrador creado en tu Outlook (Borradores) a las {{ $borradorAuto['hora'] }}{{ match ($borradorAuto['modo'] ?? '') { 'nuevo' => ' como correo nuevo', 'reenviar' => ' como reenvío de este correo', default => ' como respuesta a este correo' } }}. No se ha enviado nada.
                                    @if (! empty($borradorAuto['adjuntados']))<br>📎 Adjuntados solos: {{ implode(', ', $borradorAuto['adjuntados']) }}.@endif
                                    @if (! empty($borradorAuto['adjuntos_error']))<br>⚠ {{ $borradorAuto['adjuntos_error'] }}@endif
                                    <button type="button" wire:click="verBorrador" class="font-semibold underline">Verlo aquí</button> · <a href="https://outlook.office.com/mail/drafts" target="_blank" class="underline">Abrir Borradores en Outlook</a></div>
                                @include('livewire._correo_adjuntos', ['modo' => 'despues'])
                            @endif
                            @if ($hayRespuesta && $bTexto === '')
                                <button type="button" wire:click="usarRespuesta" class="mt-2 text-xs text-indigo-700 underline">📝 Usar la respuesta de Claude como borrador de correo…</button>
                            @endif
                            @if ($bTexto !== '')
                                <div class="p-2 mt-3 bg-green-50 border border-green-200 rounded" wire:key="borrador-{{ $bHash }}">
                                    <div class="text-sm font-semibold text-gray-700">📝 Borrador de correo <span class="font-normal text-gray-400">(edítalo antes de crearlo)</span></div>
                                    <div class="flex flex-wrap items-center mt-1 text-xs text-gray-600 gap-x-3">
                                        <label><input type="radio" wire:model.live="bModo" value="respuesta"> Respuesta a este correo</label>
                                        <label><input type="radio" wire:model.live="bModo" value="nuevo"> Correo nuevo</label>
                                        @if ($bModo === 'respuesta')<label><input type="checkbox" wire:model="bTodos"> a todos</label>@endif
                                    </div>
                                    @if ($bModo === 'nuevo')
                                        <input type="text" wire:model="bPara" placeholder="Para: (direcciones separadas por coma; puedes dejarlo vacío)" class="w-full mt-1 text-xs border-gray-300 rounded">
                                        <input type="text" wire:model="bAsunto" placeholder="Asunto" class="w-full mt-1 text-xs border-gray-300 rounded">
                                    @endif
                                    <textarea wire:model="bTexto" rows="8" class="w-full mt-1 text-sm border-gray-300 rounded"></textarea>
                                    @error('bTexto') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                                    @include('livewire._correo_adjuntos', ['modo' => $bBorradorId !== '' ? 'despues' : 'antes'])
                                    <div class="flex flex-wrap items-center gap-2 mt-1">
                                        <button type="button" wire:click="crearBorrador" wire:loading.attr="disabled" wire:target="crearBorrador" class="px-3 py-1 text-sm text-white bg-green-600 rounded hover:bg-green-700">📝 Crear borrador en Outlook</button>
                                        <span wire:loading wire:target="crearBorrador" class="text-xs text-amber-700">⏳</span>
                                        <span class="text-xs text-gray-500">Se guarda en Borradores con tu firma; no se envía nada.</span>
                                    </div>
                                    @if ($bHecho)<div class="mt-1 text-xs text-green-800">✔ {{ $bHecho }} <a href="https://outlook.office.com/mail/drafts" target="_blank" class="underline">Abrir Borradores</a></div>@endif
                                </div>
                            @endif
                            @if (! $doc->tarea_id)
                                <div class="flex flex-wrap gap-1 mt-2">
                                    <button type="button" wire:click="$set('instruccion', 'Resume este correo en pocas líneas y dime qué me piden y si hay algún plazo.')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50">Resumir y plazos</button>
                                    <button type="button" wire:click="$set('instruccion', 'Redacta una respuesta a este correo, breve y profesional, en español.')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50">Redactar respuesta</button>
                                    <button type="button" wire:click="$set('instruccion', 'Dime qué tengo que hacer a partir de este correo, paso a paso.')" class="px-2 py-0.5 text-xs border rounded hover:bg-gray-50">¿Qué tengo que hacer?</button>
                                </div>
                            @endif
                            <div class="relative">
                            <textarea id="instr-chat" wire:model="instruccion" rows="4" class="w-full mt-2 text-sm border-gray-300 rounded" style="padding-right:3rem"
                                      placeholder="{{ $doc->tarea_id ? 'Escribe tu siguiente mensaje…' : '¿Qué quieres que haga Claude con este correo? Se anonimiza igual que el correo (mismas etiquetas).' }}"></textarea>
                            <span wire:ignore><button type="button" class="btn-dictar" data-dictar="instr-chat" title="Dictar con el micrófono (clic para empezar y otra vez para parar)" style="position:absolute; right:.5rem; top:.7rem; z-index:5; width:2rem; height:2rem; font-size:1.1rem; line-height:1; background:#fff; border:1px solid #d1d5db; border-radius:9999px; cursor:pointer">🎤</button></span>
                        </div>
                            @error('instruccion') <div class="text-xs text-red-600">{{ $message }}</div> @enderror
                            @if($claro ?? false)
                                <div class="mt-1 text-xs text-gray-500">📋 Pega una captura con Ctrl+V en el cuadro de texto.
                                    <span wire:loading wire:target="captura" class="text-amber-700">⏳ subiendo captura…</span>
                                    @if($capturasPendientes)<span class="font-semibold text-green-700">🖼 {{ count($capturasPendientes) }} captura(s) irán con el próximo mensaje</span>@endif
                                </div>
                            @endif
                            <div class="flex items-center gap-3 mt-1">
                                <button type="button" wire:click="pedir" wire:loading.attr="disabled" wire:target="pedir" class="px-3 py-1 text-sm text-white bg-indigo-600 rounded hover:bg-indigo-700">Enviar</button>
                                <span wire:loading wire:target="pedir" class="text-xs text-amber-700">⏳</span>
                                <button type="button" wire:click="descartar" wire:confirm="¿Borrar el documento anonimizado y su mapa? La conversación se queda con etiquetas, sin poder recuperar los datos reales." class="ml-auto text-xs text-gray-500 underline">Borrar</button>
                            </div>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    </div>

<style>.sin-voz .btn-dictar { display: none !important; }</style>
<script>
    (function () {
        if (!window.__pegaCaptura) window.__pegaCaptura = true, document.addEventListener('paste', (ev) => {
            const t = ev.target; if (!t || t.id !== 'instr-chat') return;
            const it = Array.from((ev.clipboardData || {}).items || []).find(i => i.kind === 'file' && i.type.startsWith('image/'));
            if (!it) return;
            ev.preventDefault();
            const f = it.getAsFile(); if (!f) return;
            const w = window.Livewire && Livewire.find(t.closest('[wire\\:id]').getAttribute('wire:id'));
            if (w) w.upload('captura', f, () => {}, () => alert('No se ha podido subir la captura.'));
        });
        const rejilla = document.getElementById('correo-grid');
        if (!rejilla) return;
        const guardarAnchos = () => { try { const o = {}; ['--w1', '--w2', '--w4'].forEach(v => { const x = rejilla.style.getPropertyValue(v); if (x) o[v] = x; }); localStorage.setItem('correoCols2', JSON.stringify(o)); } catch (e) {} };
        try { const g = JSON.parse(localStorage.getItem('correoCols2') || '{}'); Object.keys(g).forEach(v => rejilla.style.setProperty(v, g[v])); } catch (e) {}
        if (window.__correoPantalla) return;          // los escuchadores se ponen una sola vez; Livewire repinta la pantalla pero no los quita
        window.__correoPantalla = true;
        const grid = () => document.getElementById('correo-grid');
        document.addEventListener('mousedown', (ev) => {
            const t = ev.target.closest && ev.target.closest('#correo-grid .col-res'); if (!t) return;
            ev.preventDefault();
            const g = grid(), v = t.dataset.var, signo = parseInt(t.dataset.sign, 10), x0 = ev.clientX;
            const col = signo > 0 ? t.previousElementSibling : t.nextElementSibling;
            const w0 = col.getBoundingClientRect().width;
            const marcos = g.querySelectorAll('iframe'); marcos.forEach(f => f.style.pointerEvents = 'none'); document.body.style.userSelect = 'none';
            const mover = (e) => g.style.setProperty(v, Math.max(120, Math.min(900, w0 + signo * (e.clientX - x0))) + 'px');
            const soltar = () => { window.removeEventListener('mousemove', mover); window.removeEventListener('mouseup', soltar); marcos.forEach(f => f.style.pointerEvents = ''); document.body.style.userSelect = ''; guardarAnchos(); };
            window.addEventListener('mousemove', mover); window.addEventListener('mouseup', soltar);
        });
        document.addEventListener('dblclick', (ev) => { const t = ev.target.closest && ev.target.closest('#correo-grid .col-res'); if (!t) return; grid().style.removeProperty(t.dataset.var); guardarAnchos(); });
        document.addEventListener('dragstart', (ev) => { const f = ev.target.closest && ev.target.closest('#correo-grid [data-correo]'); if (f) { ev.dataTransfer.setData('text/plain', f.dataset.correo); ev.dataTransfer.effectAllowed = 'move'; } });
        document.addEventListener('dragover', (ev) => { const c = ev.target.closest && ev.target.closest('#correo-grid [data-carpeta]'); if (c) { ev.preventDefault(); c.classList.add('bg-green-100'); } });
        document.addEventListener('dragleave', (ev) => { const c = ev.target.closest && ev.target.closest('#correo-grid [data-carpeta]'); if (c) c.classList.remove('bg-green-100'); });
        document.addEventListener('drop', (ev) => {
            const c = ev.target.closest && ev.target.closest('#correo-grid [data-carpeta]'); if (!c) return;
            ev.preventDefault(); c.classList.remove('bg-green-100');
            const id = ev.dataTransfer.getData('text/plain'); if (!id) return;
            const raiz = c.closest('[wire\\:id]'); if (raiz && window.Livewire) window.Livewire.find(raiz.getAttribute('wire:id')).soltar(c.dataset.carpeta, id);
        });

        // Flechas arriba/abajo: correo anterior o siguiente (salvo escribiendo en un cuadro o eligiendo en un desplegable)
        document.addEventListener('keydown', (ev) => {
            if ((ev.key !== 'ArrowUp' && ev.key !== 'ArrowDown' && ev.key !== 'Delete') || ev.ctrlKey || ev.altKey || ev.metaKey || ev.shiftKey) return;
            const g = grid(); if (!g || !window.Livewire) return;
            const t = ev.target;
            if (t && (t.isContentEditable || /^(TEXTAREA|SELECT)$/.test(t.tagName) || (t.tagName === 'INPUT' && t.type !== 'checkbox'))) return;
            ev.preventDefault();
            const w = window.Livewire.find(g.closest('[wire\\:id]').getAttribute('wire:id'));
            if (ev.key === 'Delete') { if (!ev.repeat) w.supr(); } else w.paso(ev.key === 'ArrowUp' ? -1 : 1);
        });
        window.addEventListener('correo-sel', () => setTimeout(() => { const f = document.querySelector('#correo-grid [data-correo].bg-indigo-100'); if (f) f.scrollIntoView({ block: 'nearest' }); }, 60));

        // «Descargar todos»: la carpeta se pide UNA sola vez (se recuerda en este navegador) y los adjuntos se guardan ahí sin más preguntas.
        // Sin soporte (Firefox/Safari) o si se cancela, vuelve al modo anterior: descargas una tras otra.
        const bd = () => new Promise((ok, ko) => { const r = indexedDB.open('appmos-correo', 1); r.onupgradeneeded = () => r.result.createObjectStore('k'); r.onsuccess = () => ok(r.result); r.onerror = () => ko(r.error); });
        const bdGet = async () => { const d = await bd(); return new Promise((ok) => { const q = d.transaction('k').objectStore('k').get('carpetaAdjuntos'); q.onsuccess = () => ok(q.result); q.onerror = () => ok(null); }); };
        const bdSet = async (h) => { const d = await bd(); d.transaction('k', 'readwrite').objectStore('k').put(h, 'carpetaAdjuntos'); };
        const carpetaAdjuntos = async () => {
            let h = await bdGet().catch(() => null);
            if (h && (await h.queryPermission({ mode: 'readwrite' })) !== 'granted' && (await h.requestPermission({ mode: 'readwrite' })) !== 'granted') h = null;
            if (!h) { h = await window.showDirectoryPicker({ id: 'adjuntos-correo', mode: 'readwrite' }); await bdSet(h).catch(() => {}); }
            return h;
        };
        const nombreLibre = async (dir, nombre) => {
            const i = nombre.lastIndexOf('.'), base = i > 0 ? nombre.slice(0, i) : nombre, ext = i > 0 ? nombre.slice(i) : '';
            for (let n = 0; ; n++) {
                const c = n ? `${base} (${n})${ext}` : nombre;
                try { await dir.getFileHandle(c); } catch (e) { return c; }
            }
        };
        document.addEventListener('click', async (ev) => {
            if (!ev.target.closest || !ev.target.closest('#correo-grid .btn-bajar-todos')) return;
            const enlaces = [...document.querySelectorAll('#correo-grid .bajar-adj')];
            const aparte = () => enlaces.forEach((a, i) => setTimeout(() => a.click(), i * 600));
            if (!window.showDirectoryPicker || !window.indexedDB) return aparte();
            try {
                const dir = await carpetaAdjuntos();
                for (const a of enlaces) {
                    const r = await fetch(a.href, { credentials: 'same-origin' }); if (!r.ok) throw new Error('HTTP ' + r.status);
                    const fh = await dir.getFileHandle(await nombreLibre(dir, a.dataset.nombre || 'adjunto'), { create: true });
                    const w = await fh.createWritable(); await w.write(await r.blob()); await w.close();
                }
            } catch (e) { if (e && e.name !== 'AbortError') aparte(); }
        });

        // Ctrl+clic y Mayús+clic en la lista: marcar varios (se atiende antes que el clic normal)
        window.addEventListener('click', (ev) => {
            if (!(ev.ctrlKey || ev.metaKey || ev.shiftKey) || !ev.target.closest) return;
            const f = ev.target.closest('#correo-grid [data-correo]'); if (!f || ev.target.closest('button,input')) return;
            ev.preventDefault(); ev.stopImmediatePropagation();
            const w = window.Livewire.find(f.closest('[wire\\:id]').getAttribute('wire:id'));
            ev.shiftKey ? w.marcarRango(f.dataset.correo) : w.marcarCtrl(f.dataset.correo);
        }, true);

        // Editor con formato de las respuestas: barra, imágenes pegadas (se reducen) y copia al componente sin recargar
        // Borradores: se editan en un marco aislado (sin scripts) que se lee desde aquí
        const leerBorrador = (f) => {
            const d = f.contentDocument; if (!d || !d.body || !d.body.isContentEditable) return null;
            const c = d.body.cloneNode(true); c.querySelectorAll('img[data-cid]').forEach(i => { if ((i.getAttribute('src') || '').startsWith('data:')) i.setAttribute('src', 'cid:' + i.getAttribute('data-cid')); });
            return c.innerHTML;
        };
        const sincroBorradores = () => document.querySelectorAll('#correo-grid iframe.editor-borrador').forEach((f) => {
            const h = leerBorrador(f); if (h === null || f.contentDocument.readyState !== 'complete') return;
            if (f.__ult === undefined) { f.__ult = h; return; }
            if (h === f.__ult) return;
            f.__ult = h;
            const w = window.Livewire.find(f.closest('[wire\\:id]').getAttribute('wire:id')); w.set('rHtml', h, false);
        });
        document.addEventListener('load', (ev) => { const f = ev.target; if (f && f.matches && f.matches('iframe.editor-borrador')) { const h = leerBorrador(f); if (h !== null) f.__ult = h; } }, true);
        setInterval(sincroBorradores, 700);
        window.addEventListener('click', sincroBorradores, true);      // antes de «Enviar…» o «Guardar», lo último escrito
        window.addEventListener('mouseover', (ev) => { if (ev.target.closest && ev.target.closest('#correo-grid')) sincroBorradores(); });
        const sincro = (ed) => { const w = window.Livewire.find(ed.closest('[wire\\:id]').getAttribute('wire:id')); const vacio = !ed.innerText.trim() && !ed.querySelector('img'); w.set('rTexto', vacio ? '' : ed.innerText, false); w.set('rHtml', vacio ? '' : ed.innerHTML, false); };
        document.addEventListener('input', (ev) => { const ed = ev.target.closest && ev.target.closest('.editor-correo'); if (ed) sincro(ed); });
        document.addEventListener('mousedown', (ev) => { if (ev.target.closest && ev.target.closest('.barra-editor button')) ev.preventDefault(); });
        document.addEventListener('click', (ev) => {
            const b = ev.target.closest && ev.target.closest('.barra-editor button'); if (!b) return;
            const caja = b.closest('.caja-editor'), marco = caja.querySelector('iframe.editor-borrador'), ed = caja.querySelector('.editor-correo');
            let v = null; if (b.dataset.cmd === 'createLink') { v = prompt('Dirección del enlace (https://…)'); if (!v) return; }
            if (marco) { marco.contentWindow.focus(); marco.contentDocument.execCommand(b.dataset.cmd, false, v); sincroBorradores(); return; }
            ed.focus(); document.execCommand(b.dataset.cmd, false, v); sincro(ed);
        });
        document.addEventListener('paste', (ev) => {
            const ed = ev.target.closest && ev.target.closest('.editor-correo'); if (!ed || !ev.clipboardData) return;
            const f = Array.from(ev.clipboardData.items || []).find(i => i.type.startsWith('image/'));
            if (!f || ev.clipboardData.types.includes('text/plain')) return;
            ev.preventDefault();
            const url = URL.createObjectURL(f.getAsFile()), img = new Image();
            img.onload = () => {
                const k = Math.min(1, 1100 / img.width), c = document.createElement('canvas'); c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
                const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
                let d = c.toDataURL('image/png'); if (d.length > 700000) d = c.toDataURL('image/jpeg', 0.85);
                ed.focus(); document.execCommand('insertImage', false, d); sincro(ed);
            };
            img.src = url;
        });

        // Dictado por voz (reconocimiento del navegador; Chrome/Edge): un botón 🎤 junto a cada cuadro de texto
        const Reco = window.SpeechRecognition || window.webkitSpeechRecognition;
        let reco = null, botonActivo = null;
        if (!Reco) document.documentElement.classList.add('sin-voz');      // sin reconocimiento de voz en este navegador: se ocultan los 🎤 (por CSS, no depende de que Livewire repinte)
        const parar = () => { if (reco) { try { reco.stop(); } catch (e) {} } };
        document.addEventListener('click', (ev) => {
            const b = ev.target.closest && ev.target.closest('.btn-dictar'); if (!b || !Reco) return;
            ev.preventDefault();
            if (botonActivo === b) { parar(); return; }
            parar();
            const caja = document.getElementById(b.dataset.dictar); if (!caja) return;
            reco = new Reco(); reco.lang = 'es-ES'; reco.continuous = true; reco.interimResults = false;
            botonActivo = b; b.textContent = '⏹'; b.style.color = '#dc2626'; b.title = 'Escuchando… clic para parar';
            reco.onresult = (e) => {
                let t = ''; for (let i = e.resultIndex; i < e.results.length; i++) { if (e.results[i].isFinal) t += e.results[i][0].transcript; }
                if (!t) return;
                caja.value = (caja.value && !/\s$/.test(caja.value) ? caja.value + ' ' : caja.value) + t.trim();
                caja.dispatchEvent(new Event('input', { bubbles: true }));
            };
            const fin = () => { if (botonActivo === b) { b.textContent = '🎤'; b.style.color = ''; b.title = 'Dictar con el micrófono (clic para empezar y otra vez para parar)'; botonActivo = null; } };
            reco.onend = fin; reco.onerror = fin;
            try { reco.start(); } catch (e) { fin(); }
        });
    })();
</script>
</div>
