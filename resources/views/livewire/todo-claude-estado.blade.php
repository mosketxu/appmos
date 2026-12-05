<div wire:poll.30s>
    @if ($ec)
        @php
            $p = $ec['plan'];
            $corto = ['miniServ' => 'Serv', 'AlexMiniPC' => 'Alex', 'PortalExomen' => 'Port'];
            $orden = array_flip(['miniServ', 'AlexMiniPC', 'PortalExomen']);
            $pcs = collect($ec['trabajadores'])->sortBy(fn ($w) => $orden[$w['nombre']] ?? 99)->values();
            $hoverClaude = 'Tareas del TO-DO que Claude hace solo desde los PCs.';
            if ($p) {
                $hoverClaude .= ' Uso real de tu plan de Claude, leído con /usage en '.$p['pc'].' hace '.$p['hace_min'].' min. Si sube del '.$ec['freno'].' % Claude no empieza tareas solo.'
                    .' Hoy Claude ha hecho '.$ec['hoy'].' tareas por su cuenta ('.number_format($ec['coste'], 2).' $ estimados; red de seguridad: máx. '.$ec['limite'].' al día).'
                    .' La sesión se reinicia '.($p['sesion_reinicia'] ?? '?').' y la semana '.($p['semana_reinicia'] ?? '?').'.'
                    .($ec['en_curso'] ? ' Haciendo ahora: '.implode(' · ', $ec['en_curso']) : '');
            } else {
                $hoverClaude .= ' Todavía ningún PC ha leído el uso del plan (lo hace cada pocos minutos).';
            }
            $color = fn ($v) => $v === null ? 'text-gray-500' : ($v >= $ec['freno'] ? 'text-red-600' : ($v >= 60 ? 'text-amber-600' : 'text-gray-800'));
        @endphp
        @php
            // Naranja si algo va mal; un PC marcado «apagado a propósito» no cuenta
            $mal = $pcs->filter(fn ($w) => ! $w['en_linea'] && ! ($w['apagado'] ?? false))->map(fn ($w) => $w['nombre'].' sin señal')->values()->all();
            if (! $pcs->contains('en_linea', true)) { $mal[] = 'ningún PC en línea'; }
            if ($ec['pausado']) { $mal[] = 'Claude en pausa'; } elseif ($ec['agotado']) { $mal[] = 'FRENO por uso del plan (más del '.$ec['freno'].' %)'; }
            if (! $p) { $mal[] = 'sin datos del uso del plan'; }
            $estilo = $mal ? 'background:#ffedd5; border:1px solid #f97316; color:#9a3412' : 'background:#dcfce7; border:1px solid #16a34a; color:#166534';
        @endphp
        {{-- Desplegable (5-dic-2026): en la barra solo «Workers», para que quepa todo en una línea --}}
        <div class="relative" x-data="{ abierto: false }" x-on:click.outside="abierto = false" x-on:keydown.escape.window="abierto = false">
            <button type="button" x-on:click="abierto = ! abierto" data-sin-tema class="inline-flex items-center text-sm font-semibold rounded-md whitespace-nowrap"
                    style="{{ $estilo }}; padding:.15rem .6rem; gap:.35rem" title="{{ $mal ? 'Revisar: '.implode(' · ', $mal) : 'Todo en orden' }}">
                Workers @if ($ec['en_curso'])<span style="font-size:.7rem">▶</span>@endif <span style="font-size:.6rem">▾</span>
            </button>
            <div x-show="abierto" x-cloak class="absolute right-0 p-3 text-xs bg-white border border-gray-200 rounded-md shadow-lg" style="display:none; top:2.1rem; z-index:60; width:19rem; line-height:1.5">
                @if ($mal)<div class="mb-2 font-semibold" style="color:#c2410c">⚠️ {{ implode(' · ', $mal) }}</div>@endif
                <div class="font-semibold text-gray-700" title="{{ $hoverClaude }}">🤖 Claude automático</div>
                @foreach ($pcs as $w)
                    <div class="flex items-center" style="gap:.4rem">
                        <span style="display:inline-block;width:.55rem;height:.55rem;border-radius:9999px;background:{{ $w['en_linea'] ? '#16a34a' : (($w['apagado'] ?? false) ? '#9ca3af' : '#f97316') }}"></span>
                        <span class="{{ $w['principal'] ? 'font-semibold' : '' }} text-gray-800">{{ $w['nombre'] }}</span>
                        <span class="text-gray-500">{{ $w['en_linea'] ? 'en línea' : (($w['apagado'] ?? false) ? 'apagado a propósito' : 'sin señal') }}{{ $w['principal'] ? ' · principal' : '' }}</span>
                    </div>
                @endforeach
                <div class="pt-2 mt-2 border-t border-gray-200" title="{{ $hoverClaude }}">
                    @if ($p)
                        <div>Uso de sesión <b class="{{ $color($p['sesion']) }}">{{ $p['sesion'] ?? '?' }} %</b><span class="text-gray-500"> (↻ {{ preg_match('/\d{1,2}:\d{2}\s*$/', (string) ($p['sesion_reinicia'] ?? ''), $hm) ? $hm[0] : ($p['sesion_reinicia'] ?? '?') }})</span></div>
                        <div>Uso semana <b class="{{ $color($p['semana']) }}">{{ $p['semana'] ?? '?' }} %</b><span class="text-gray-500"> (↻ {{ $p['semana_reinicia'] ?? '?' }})</span></div>
                    @else
                        <div class="text-gray-400">Uso del plan: sin datos</div>
                    @endif
                    <div class="text-gray-500">Tareas hechas hoy por su cuenta: {{ $ec['hoy'] }} (máx. {{ $ec['limite'] }})</div>
                    @if ($ec['en_curso'])<div class="text-indigo-600">▶ {{ implode(' · ', $ec['en_curso']) }}</div>@endif
                </div>
                <div class="pt-2 mt-2 border-t border-gray-200">
                    @if ($ec['pausado'])
                        <button type="button" wire:click="pausar(false)" class="w-full px-2 py-1 text-white bg-green-600 rounded hover:bg-green-700">▶ Reanudar</button>
                    @else
                        <button type="button" wire:click="pausar(true)" wire:confirm="¿Pausar TODOS los desarrollos automáticos de Claude? (lo que esté en curso termina; nada nuevo empieza)" class="w-full px-2 py-1 text-white bg-red-600 rounded hover:bg-red-700">■ Pausar todos los desarrollos automáticos</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
