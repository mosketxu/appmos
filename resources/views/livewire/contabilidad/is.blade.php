<div class=""
    x-data="{ avisos: [] }"
    x-on:proceso-terminado.window="avisos.push({ id: Date.now() + '-' + Math.random(), mensaje: $event.detail.mensaje })"
>
    <div class="fixed top-4 right-4 z-50 flex w-96 max-w-[calc(100vw-2rem)] flex-col gap-2">
        <template x-for="aviso in avisos" :key="aviso.id">
            <div x-on:click="avisos = avisos.filter(a => a.id !== aviso.id)" title="Clic para cerrar" class="cursor-pointer flex items-start gap-2 p-3 bg-white border border-gray-300 rounded-lg shadow-lg">
                <pre class="flex-1 font-sans text-sm text-gray-800 whitespace-pre-wrap" x-text="aviso.mensaje"></pre>
                <button type="button" class="text-lg leading-none text-gray-400 shrink-0 hover:text-gray-700"
                        x-on:click="avisos = avisos.filter(a => a.id !== aviso.id)">&times;</button>
            </div>
        </template>
    </div>

    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'contabilidad.is'])
    @include('livewire._subnav_impuestos', ['activa' => 'is'])

    @php
        $nombrePagina = function ($p) {
            $p = (string) $p;   // '12000' llega como clave entera
            $sufijos = ['B' => ' bis', 'C' => ' ter', 'D' => ' quater', 'E' => ' quinquies', 'F' => ' sexies', 'G' => ' septies'];
            if ($p === 'DID00') return 'Documento de ingreso / devolución';
            return 'Página '.ltrim(substr($p, 0, 2), '0').($sufijos[$p[2]] ?? '');
        };
        $euros = fn ($v) => is_float($v) || is_int($v) ? number_format($v, 2, ',', '.') : $v;
        $res = $revision['resumen'] ?? null;
    @endphp

    <div class="p-4 space-y-4">

    <h1 class="flex flex-wrap items-center text-2xl font-semibold text-gray-900 gap-x-3 gap-y-2">
        <span>Impuesto sobre Sociedades (modelo 200) —</span>
        <select wire:model.live="entidadId" class="text-base font-normal border-gray-300 rounded-md shadow-sm">
            @forelse ($entidades as $e)
                <option value="{{ $e->id }}">{{ $e->entidad }} · {{ $e->nif }}</option>
            @empty
                <option value="">(no hay entidades con NIF)</option>
            @endforelse
        </select>
        <span class="text-base font-normal text-gray-600">ejercicio</span>
        <input type="number" wire:model.live.debounce.600ms="ejercicio" min="2024" max="2099" class="w-24 text-base font-normal border-gray-300 rounded-md shadow-sm">
    </h1>

    @include('livewire._ficheros_base', ['eid' => (int) $entidadId, 'clave' => 'is', 'periodo' => ((int) $ejercicio).'-12'])

    <div x-data="{ ayuda: false }" x-on:keydown.escape.window="ayuda = false">
        <div class="flex flex-wrap items-center gap-3 px-3 py-2 text-sm border rounded-md text-amber-900 border-amber-300 bg-amber-50">
            <span>🧪 <b>En pruebas.</b> Solo sociedades con balance y PyG <b>PYMES</b>; las de modelo <b>abreviado</b> o <b>normal</b> todavía no.
                Genera el fichero para <b>importar en Sociedades WEB</b>: aquí no se presenta nada.</span>
            <button type="button" x-on:click="ayuda = true" class="font-semibold text-indigo-700 underline hover:text-indigo-900">📘 Instrucciones y limitaciones</button>
            @if ($carpeta)<span class="ml-auto text-xs text-gray-400">Carpeta: IS/{{ $carpeta }}</span>@endif
        </div>

        <div x-show="ayuda" x-cloak class="fixed inset-0 z-50 flex items-start justify-center p-4 overflow-y-auto bg-black/40" x-on:click.self="ayuda = false">
            <div class="w-full max-w-3xl mt-8 bg-white rounded-lg shadow-xl">
                <div class="flex items-center justify-between px-5 py-3 border-b">
                    <h2 class="text-lg font-semibold text-gray-900">Modelo 200: cómo se usa</h2>
                    <button type="button" x-on:click="ayuda = false" class="text-2xl leading-none text-gray-400 hover:text-gray-700">&times;</button>
                </div>
                <div class="px-5 py-4 space-y-4 text-sm text-gray-700">
                    <div>
                        <h3 class="font-semibold text-gray-900">Qué hace</h3>
                        <p>Con la contabilidad de SAGE, los datos fiscales de la AEAT y el 200 del año anterior prepara el fichero
                            <code>.200</code> que se importa en <b>Sociedades WEB</b>. No presenta nada ni usa certificados: la
                            declaración la importas, la revisas y la presentas tú desde tu navegador, como siempre.</p>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900">Pasos</h3>
                        <ol class="ml-5 space-y-1 list-decimal">
                            <li>Elige el <b>cliente</b> (entidad con NIF) y el <b>ejercicio</b>.</li>
                            <li>Sube los ficheros, uno en cada casilla:
                                <ul class="ml-5 list-disc">
                                    <li><b>Sumas y saldos</b> de SAGE a 31/12, <b>sin el asiento de cierre</b> (con los grupos 6 y 7), en Excel.</li>
                                    <li><b>Datos fiscales</b> del IS: Sede de la AEAT → Sociedades → Datos fiscales del ejercicio, en PDF.</li>
                                    <li><b>200 del año anterior</b> (PDF de la declaración presentada): administradores, socios, titular real,
                                        representantes y la cifra de negocios que decide el tipo impositivo.</li>
                                    <li>Opcionales: el <b>mayor</b> (para ver el detalle de las cuentas que suelen llevar ajustes, como las multas en la 678)
                                        y el <b>200 ya presentado</b> de este ejercicio (compara casilla a casilla).</li>
                                </ul>
                            </li>
                            <li>Revisa los <b>criterios y ajustes</b>:
                                <ul class="ml-5 list-disc">
                                    <li><b>Criterios del cliente</b>: si una cuenta debe ir a otra casilla (p. ej. 649 → 00263). Se guardan para los años siguientes.</li>
                                    <li><b>Correcciones</b> al resultado contable: multas (01815), donativos (00339)… Los totales y el detalle se rellenan solos.</li>
                                    <li>Forma de pago, IBAN y teléfono (salen de la ficha de la entidad).</li>
                                    <li><b>Rectificativa</b> si ya hay un 200 presentado de ese ejercicio (Sociedades WEB no deja importar otro si no).</li>
                                    <li><b>Valores fijados a mano</b> para lo que no esté automatizado: <code>página.casilla = valor</code>, p. ej. <code>14000.00547 = 1.000,00</code>.</li>
                                </ul>
                            </li>
                            <li><b>Guardar y calcular</b>. Mira el resumen, los <span class="text-red-700">errores</span> (no deja descargar) y los
                                <span class="text-amber-700">avisos</span>, y repasa las casillas: cada una dice de dónde sale.</li>
                            <li><b>Descarga el .200</b> e impórtalo en Sociedades WEB. Revisa allí sus errores y avisos antes de presentar.</li>
                        </ol>
                    </div>
                    <div>
                        <h3 class="font-semibold text-gray-900">Limitaciones (versión en pruebas)</h3>
                        <ul class="ml-5 space-y-1 list-disc">
                            <li>Solo <b>balance y PyG PYMES</b>. Las sociedades de modelo <b>abreviado</b> o <b>normal</b> dan error y hay que hacerlas en Sociedades WEB como siempre.</li>
                            <li>Solo período impositivo = <b>año natural</b>, y el diseño de registro de <b>2025</b> (para 2026 hay que cargar el nuevo cuando lo publique la AEAT).</li>
                            <li>No calcula solo: compensación de <b>bases imponibles negativas</b>, <b>deducciones</b>, <b>retenciones</b> soportadas, reserva de capitalización o nivelación,
                                ni los ajustes por <b>gastos financieros</b> por encima del límite. Si los detecta, avisa; se ponen con valores fijados a mano o en Sociedades WEB.</li>
                            <li>Las <b>correcciones</b> se tratan como permanentes del ejercicio. Las temporarias (amortizaciones, provisiones…) hay que revisarlas en Sociedades WEB.</li>
                            <li>La <b>aplicación del resultado</b> va toda a reservas. Si hay pérdidas o dividendos, rellénala a mano.</li>
                            <li>Tipo de gravamen según la cifra de negocios del año anterior: micro (&lt; 1 M), reducida dimensión (&lt; 10 M) o general. No contempla entidades patrimoniales, de nueva creación ni otros regímenes especiales.</li>
                            <li>Los datos de las páginas 2 y 2 bis se copian del 200 anterior: si ha cambiado algo (socios, administradores…), corrígelo en Sociedades WEB.</li>
                        </ul>
                    </div>
                </div>
                <div class="px-5 py-3 text-right border-t">
                    <x-button.secondary x-on:click="ayuda = false">Cerrar</x-button.secondary>
                </div>
            </div>
        </div>
    </div>

    @if ($carpeta)
    {{-- 1. Ficheros --}}
    {{-- Apartados 1 y 2 plegables (5-dic-2026): clic en el título; se recuerda en el navegador --}}
    @php $faltan = collect($fuentes)->filter(fn ($f, $k) => $f[2] && ! $estado[$k])->count(); @endphp
    <div class="overflow-hidden bg-white border rounded-lg shadow" x-data="{ abierto: localStorage.getItem('is.seccion1') !== '0' }" x-init="$watch('abierto', v => localStorage.setItem('is.seccion1', v ? '1' : '0'))">
        <div class="p-4 border-b border-gray-200 cursor-pointer select-none bg-gray-50 hover:bg-gray-100" x-on:click="abierto = ! abierto" title="Pulsa para plegar o desplegar">
            <h2 class="text-sm font-semibold text-gray-700"><span x-text="abierto ? '▼' : '▶'" class="inline-block w-4 text-gray-500"></span>1. Ficheros del ejercicio {{ $ejercicio }}
                @if ($faltan)<span class="ml-2 text-xs font-normal text-amber-700">faltan {{ $faltan }} obligatorios</span>@else<span class="ml-2 text-xs font-normal text-green-700">✔ completos</span>@endif</h2>
            <p class="text-xs text-gray-500" x-show="abierto">Uno por casilla. Si subes otra vez uno, el anterior se guarda aparte.</p>
        </div>
        <div class="divide-y divide-gray-100" x-show="abierto">
            {{-- 5-dic-2026: el sumas y saldos y el mayor no se piden aquí: se suben en «📂 Ficheros base» (arriba) y se traen solos; aquí solo una línea de estado --}}
            <div class="px-4 py-2 text-xs text-gray-600 bg-gray-50">
                De «📂 Ficheros base» (arriba):
                @foreach (['sumas_saldos' => 'Sumas y saldos a 31/12/'.$ejercicio, 'mayor' => 'Mayor '.$ejercicio] as $clave => $t)
                    @if (! $loop->first) · @endif
                    @if ($estado[$clave])
                        <span class="text-green-700" title="{{ $estado[$clave]['nombre'] }} · {{ $estado[$clave]['fecha'] }}">✔ {{ $t }}</span>
                    @elseif ($clave === 'sumas_saldos')
                        <span class="font-semibold text-amber-700">falta el {{ $t }} (súbelo arriba con mes 12/{{ $ejercicio }})</span>
                    @else
                        <span class="text-gray-400">{{ $t }}: no hay (opcional)</span>
                    @endif
                @endforeach
            </div>
            @foreach ($fuentes as $clave => [$titulo, $exts, $obligatorio, $ayuda])
                @continue(in_array($clave, ['sumas_saldos', 'mayor'], true))
                <div class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <div class="flex-1 min-w-[16rem]">
                        <div class="text-sm font-medium text-gray-800">
                            {{ $titulo }}
                            @if ($obligatorio)<span class="text-red-600">*</span>@else<span class="text-xs font-normal text-gray-400">(opcional)</span>@endif
                        </div>
                        <div class="text-xs text-gray-500">{{ $ayuda }}</div>
                        @if ($estado[$clave])
                            <div class="mt-1 text-xs text-green-700">✔ {{ $estado[$clave]['nombre'] }} · {{ $estado[$clave]['fecha'] }}</div>
                        @elseif ($obligatorio)
                            <div class="mt-1 text-xs text-amber-700">Falta</div>
                        @endif
                        @error('subida.'.$clave)<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
                    </div>
                    <x-boton-subir como="label" :vacio="! $estado[$clave] && $obligatorio" target="subida.{{ $clave }}">
                        <input type="file" class="hidden" wire:model="subida.{{ $clave }}" accept="{{ collect($exts)->map(fn ($x) => '.'.$x)->implode(',') }}">
                        {{ $estado[$clave] ? 'Cambiar' : 'Subir' }} ({{ implode(' / ', $exts) }})
                    </x-boton-subir>
                    <div wire:loading wire:target="subida.{{ $clave }}" class="text-xs text-yellow-600">⏳ Subiendo…</div>
                </div>
            @endforeach
        </div>
    </div>

    @endif

    @if ($carpeta)
    {{-- 2. Criterios y ajustes --}}
    <div class="overflow-hidden bg-white border rounded-lg shadow" x-data="{ abierto: localStorage.getItem('is.seccion2') !== '0' }" x-init="$watch('abierto', v => localStorage.setItem('is.seccion2', v ? '1' : '0'))">
        <div class="p-4 border-b border-gray-200 cursor-pointer select-none bg-gray-50 hover:bg-gray-100" x-on:click="abierto = ! abierto" title="Pulsa para plegar o desplegar">
            <h2 class="text-sm font-semibold text-gray-700"><span x-text="abierto ? '▼' : '▶'" class="inline-block w-4 text-gray-500"></span>2. Criterios y ajustes</h2>
        </div>
        <div class="grid gap-6 p-4 lg:grid-cols-2" x-show="abierto">
            <div>
                <h3 class="text-xs font-semibold text-gray-700">Criterios del cliente (todos los años): cuenta → casilla</h3>
                <p class="mb-2 text-xs text-gray-500">Para llevar una cuenta (o todas las que empiezan así) a otra casilla del balance o la PyG. P. ej. 649 → 00263 (formación como trabajos de otras empresas).</p>
                @foreach ($criterios as $i => $c)
                    <div class="flex items-center gap-2 mb-1" wire:key="crit-{{ $i }}">
                        <input type="text" wire:model="criterios.{{ $i }}.prefijo" placeholder="cuenta" class="w-24 py-1 text-sm font-mono border-gray-300 rounded">
                        <span class="text-gray-400">→</span>
                        <input type="text" wire:model="criterios.{{ $i }}.casilla" placeholder="casilla" class="w-24 py-1 text-sm font-mono border-gray-300 rounded">
                        <button type="button" wire:click="quitarCriterio({{ $i }})" class="text-xs text-red-600 hover:underline">quitar</button>
                    </div>
                @endforeach
                <button type="button" wire:click="anadirCriterio" class="text-xs text-blue-700 hover:underline">+ añadir criterio</button>
                @error('criterios')<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror

                <h3 class="mt-5 text-xs font-semibold text-gray-700">Correcciones al resultado contable (páginas 12-13)</h3>
                <p class="mb-2 text-xs text-gray-500">Casilla de aumento o disminución e importe. P. ej. multas: 01815; donativos: 00339. El detalle de las páginas 26 y los totales se rellenan solos.</p>
                @foreach ($correcciones as $i => $c)
                    <div class="flex items-center gap-2 mb-1" wire:key="corr-{{ $i }}">
                        <input type="text" wire:model="correcciones.{{ $i }}.casilla" placeholder="casilla" class="w-20 py-1 text-sm font-mono border-gray-300 rounded">
                        <input type="text" wire:model="correcciones.{{ $i }}.importe" placeholder="importe" class="py-1 text-sm text-right border-gray-300 rounded w-28">
                        <input type="text" wire:model="correcciones.{{ $i }}.texto" placeholder="qué es" class="flex-1 py-1 text-sm border-gray-300 rounded">
                        <button type="button" wire:click="quitarCorreccion({{ $i }})" class="text-xs text-red-600 hover:underline">quitar</button>
                    </div>
                @endforeach
                <button type="button" wire:click="anadirCorreccion" class="text-xs text-blue-700 hover:underline">+ añadir corrección</button>
                @error('correcciones')<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
            </div>

            <div class="space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <label class="text-xs text-gray-600">Forma de pago si sale a ingresar
                        <select wire:model="formaPago" class="block w-full py-1 mt-1 text-sm border-gray-300 rounded">
                            <option value="">Automática (domiciliación si hay IBAN)</option>
                            <option value="U">Domiciliación</option>
                            <option value="I">Ingreso (NRC / cargo en cuenta)</option>
                        </select>
                    </label>
                    <label class="text-xs text-gray-600">Teléfono
                        <input type="text" wire:model="telefono" class="block w-full py-1 mt-1 text-sm border-gray-300 rounded">
                    </label>
                </div>
                <label class="block text-xs text-gray-600">IBAN (domiciliación o devolución)
                    <input type="text" wire:model="iban" class="block w-full py-1 mt-1 font-mono text-sm border-gray-300 rounded">
                </label>
                <div>
                    <label class="inline-flex items-center gap-2 text-xs text-gray-700">
                        <input type="checkbox" wire:model.live="rectificativa" class="border-gray-300 rounded">
                        Autoliquidación rectificativa (ya hay un 200 presentado de este ejercicio)
                    </label>
                    @if ($rectificativa)
                        <div class="grid grid-cols-2 gap-3 mt-1">
                            <label class="text-xs text-gray-600">Justificante de la anterior
                                <input type="text" wire:model="justificanteAnterior" class="block w-full py-1 mt-1 font-mono text-sm border-gray-300 rounded">
                            </label>
                            <label class="text-xs text-gray-600">Importe ingresado con ella
                                <input type="text" wire:model="ingresadoAnterior" class="block w-full py-1 mt-1 text-sm text-right border-gray-300 rounded">
                            </label>
                        </div>
                    @endif
                    @error('rectificativa')<div class="mt-1 text-xs text-red-600">{{ $message }}</div>@enderror
                </div>
                <label class="block text-xs text-gray-600">Valores fijados a mano (uno por línea: página.casilla = valor; <code>null</code> lo borra)
                    <textarea wire:model="fijos" rows="3" placeholder="14000.00558 = 2122&#10;01000.#20 = 600000000" class="block w-full mt-1 font-mono text-xs border-gray-300 rounded"></textarea>
                </label>
                @error('fijos')<div class="text-xs text-red-600">{{ $message }}</div>@enderror
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-3 px-4 py-3 border-t border-gray-200 bg-gray-50">
            <x-button.primary wire:click="calcular" wire:loading.attr="disabled" wire:target="calcular">Guardar y calcular</x-button.primary>
            <span wire:loading wire:target="calcular" class="text-xs text-yellow-600">⏳ Calculando…</span>
            @if ($hay200)
                <button type="button" wire:click="descargar('200')" class="text-sm font-semibold text-blue-700 underline hover:text-blue-900">⬇ Descargar {{ basename($carpeta) }} .200</button>
                <button type="button" wire:click="descargar('datos')" class="text-xs text-gray-500 underline hover:text-gray-700">datos.json</button>
            @endif
            @error('calcular')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
        </div>
    </div>

    {{-- 3. Resultado --}}
    @if ($revision)
        <div class="overflow-hidden bg-white border rounded-lg shadow">
            <div class="p-4 border-b border-gray-200 bg-gray-50">
                <h2 class="text-sm font-semibold text-gray-700">3. Resultado y revisión</h2>
            </div>
            <div class="p-4 space-y-4">
                <div class="px-3 py-2 text-xs border rounded text-amber-900 border-amber-300 bg-amber-50">
                    🧪 En pruebas: revisa el fichero en Sociedades WEB antes de presentar. Solo PYMES; sin BIN, deducciones, retenciones ni correcciones temporarias automáticas.
                </div>
                @if ($res)
                    <div class="grid grid-cols-2 gap-3 text-sm md:grid-cols-5">
                        @foreach (['resultado_contable' => 'Resultado contable', 'base_imponible' => 'Base imponible', 'cuota' => 'Cuota íntegra', 'a_ingresar' => 'Resultado autoliquidación'] as $k => $t)
                            <div class="p-2 border rounded"><div class="text-xs text-gray-500">{{ $t }}</div><div class="font-semibold text-right">{{ $euros($res[$k]) }}</div></div>
                        @endforeach
                        <div class="p-2 border rounded"><div class="text-xs text-gray-500">Tipo de declaración</div>
                            <div class="font-semibold text-right">{{ ['U' => 'Domiciliación', 'I' => 'Ingreso', 'D' => 'Devolución', 'N' => 'Resultado cero'][$res['tipo_declaracion']] ?? $res['tipo_declaracion'] }}</div></div>
                    </div>
                @endif

                @foreach ($revision['errores'] ?? [] as $e)
                    <div class="px-3 py-2 text-sm text-red-800 border border-red-200 rounded bg-red-50">❌ {{ $e }}</div>
                @endforeach
                @foreach ($revision['avisos'] ?? [] as $a)
                    <div class="px-3 py-2 text-sm border rounded text-amber-800 border-amber-200 bg-amber-50">⚠️ {{ $a }}</div>
                @endforeach

                @if (! empty($revision['revisar']))
                    <div>
                        <h3 class="mb-1 text-xs font-semibold text-gray-700">Cuentas que suelen llevar ajustes (del mayor)</h3>
                        @foreach ($revision['revisar'] as $cuenta => $movs)
                            <details class="mb-1 text-xs">
                                <summary class="cursor-pointer">{{ $cuenta }} — {{ count($movs) }} apuntes, {{ $euros(round(array_sum(array_column($movs, 'debe')) - array_sum(array_column($movs, 'haber')), 2)) }}
                                    @if (str_starts_with($cuenta, '678'))
                                        <button type="button" class="ml-2 text-blue-700 hover:underline"
                                                wire:click="proponerCorreccion('01815', @js(number_format(array_sum(array_column($movs, 'debe')) - array_sum(array_column($movs, 'haber')), 2, ',', '.')), @js('multas y sanciones ('.$cuenta.')'))">→ añadir como multas (01815)</button>
                                    @endif
                                </summary>
                                <table class="w-full mt-1 ml-4">
                                    @foreach ($movs as $mv)
                                        <tr><td class="pr-2">{{ $mv['fecha'] }}</td><td class="pr-2">{{ $mv['comentario'] }}</td>
                                            <td class="text-right">{{ $euros($mv['debe'] - $mv['haber']) }}</td></tr>
                                    @endforeach
                                </table>
                            </details>
                        @endforeach
                    </div>
                @endif

                @if (! empty($revision['comparacion']))
                    @php $cmp = $revision['comparacion']; @endphp
                    <div>
                        <h3 class="mb-1 text-xs font-semibold text-gray-700">Comparación con el 200 presentado: {{ $cmp['iguales'] }} casillas iguales, {{ count($cmp['diferencias']) }} distintas</h3>
                        <p class="mb-1 text-xs text-gray-400">{{ $cmp['nota'] }}</p>
                        <table class="w-full text-xs">
                            <tr class="text-left text-gray-500"><th>Casilla</th><th>Descripción</th><th class="text-right">Generado</th><th class="text-right">Presentado</th></tr>
                            @foreach ($cmp['diferencias'] as $d)
                                <tr class="border-t"><td class="font-mono">{{ $d['casilla'] }}</td><td>{{ \Illuminate\Support\Str::limit($d['descripcion'], 90) }}</td>
                                    <td class="text-right">{{ is_null($d['generado']) ? 'no está' : $euros($d['generado']) }}</td>
                                    <td class="text-right">{{ is_null($d['presentado']) ? 'no está' : $euros($d['presentado']) }}</td></tr>
                            @endforeach
                        </table>
                    </div>
                @endif

                <div>
                    <h3 class="mb-1 text-xs font-semibold text-gray-700">Casillas del fichero</h3>
                    @foreach ($paginas as $pg => $filas)
                        <details class="mb-1" @if (in_array($pg, ['14000', '14B00'])) open @endif>
                            <summary class="text-sm cursor-pointer">{{ $nombrePagina($pg) }} <span class="text-xs text-gray-400">({{ count($filas) }})</span></summary>
                            <table class="w-full mt-1 text-xs">
                                @foreach ($filas as $f)
                                    <tr class="align-top border-t">
                                        <td class="pr-2 font-mono whitespace-nowrap">{{ $f['casilla'] }}</td>
                                        <td class="pr-2">{{ \Illuminate\Support\Str::limit($f['descripcion'], 110) }}</td>
                                        <td class="pr-2 font-semibold text-right whitespace-nowrap">{{ $euros($f['valor']) }}</td>
                                        <td class="text-gray-500">{{ $f['origen'] }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        </details>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
    @endif


    @include('livewire.contabilidad._salida', ['cargando' => false])
    </div>
</div>
