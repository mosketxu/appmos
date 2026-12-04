<div>
    @livewire('menu',['entidad'=>$entidad,'ruta'=>'entidad.fichas','iconos'=>false],key('menu-'.$entidad->id))
    <div class="p-1 mx-2">
        <div class="flex flex-wrap items-center" style="column-gap:1.5rem; row-gap:.25rem">
            <h1 class="text-2xl font-semibold text-gray-900">Fichas de {{ $entidad->entidad }}</h1>
            <x-buscador-entidad :entidad="$entidad" ruta="entidad.fichas"/>
        </div>
        <div class="flex flex-wrap items-center gap-3 mt-2">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Buscar en las fichas…" class="py-1 text-sm border-gray-300 rounded-md" style="min-width:18rem">
            @if ($editar && $editId === null)
                <x-button.secondary wire:click="nueva">+ Nueva ficha</x-button.secondary>
            @endif
            <a href="{{ route('entidad.ficha-plantillas') }}" class="text-sm text-indigo-600 underline">Plantillas</a>
            <a href="{{ route('entidad.cambios', $entidad->id) }}" class="text-sm text-indigo-600 underline">Registro de cambios</a>
        </div>
    </div>
    @php $input = 'w-full py-1 text-sm border-gray-300 rounded-md'; @endphp

    @if ($editId !== null)
        <form wire:submit.prevent="guardar" class="p-3 mx-2 my-2 space-y-3 border border-indigo-200 rounded-lg bg-indigo-50" wire:key="edicion-{{ $editId }}">
            <div class="flex flex-wrap gap-3">
                <label class="text-xs text-gray-600" style="flex:0 1 16rem">Tipo de ficha
                    <select wire:model.live="plantillaId" class="{{ $input }}" @disabled($editId > 0)>
                        <option value="">Elige…</option>
                        @foreach ($plantillas as $p) <option value="{{ $p->id }}">{{ $p->nombre }}</option> @endforeach
                        @if ($plantilla && ! $plantillas->contains('id', $plantilla->id)) <option value="{{ $plantilla->id }}">{{ $plantilla->nombre }}</option> @endif
                    </select>
                </label>
                <label class="text-xs text-gray-600" style="flex:1 1 20rem">Título
                    <input type="text" wire:model="titulo" class="{{ $input }}" maxlength="255" placeholder="Por ejemplo: Local planta baja">
                </label>
            </div>
            @error('plantillaId') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            @error('titulo') <p class="text-sm text-red-600">{{ $message }}</p> @enderror

            @foreach (($plantilla->secciones ?? []) as $s)
                <fieldset class="p-2 bg-white border border-gray-200 rounded-md" wire:key="sec-{{ $s['clave'] }}">
                    <legend class="px-1 text-sm font-semibold text-gray-800">{{ $s['nombre'] }}</legend>
                    @foreach (($sec[$s['clave']] ?? []) as $i => $fila)
                        <div class="pb-2 mb-2 {{ $s['repetible'] ? 'border-b border-gray-100' : '' }}" wire:key="fila-{{ $s['clave'] }}-{{ $i }}">
                            <div class="grid gap-2" style="grid-template-columns:repeat(auto-fill,minmax(14rem,1fr))">
                                @foreach ($s['campos'] as $c)
                                    @php $m = 'sec.'.$s['clave'].'.'.$i.'.'.$c['clave']; @endphp
                                    <label class="text-xs text-gray-600" @if ($c['tipo'] === 'texto_largo') style="grid-column:1/-1" @endif>{{ $c['etiqueta'] }}
                                        @if ($c['tipo'] === 'texto_largo')
                                            <textarea wire:model="{{ $m }}" rows="3" class="{{ $input }}"></textarea>
                                        @elseif (in_array($c['tipo'], ['lista', 'sino']))
                                            @php $ops = $c['tipo'] === 'sino' ? ['Sí', 'No'] : array_values(array_filter(array_map('trim', explode(',', $c['opciones'])))); $actual = $fila[$c['clave']] ?? ''; @endphp
                                            <select wire:model="{{ $m }}" class="{{ $input }}">
                                                <option value=""></option>
                                                @foreach ($ops as $o) <option value="{{ $o }}">{{ $o }}</option> @endforeach
                                                @if ($actual !== '' && ! in_array($actual, $ops)) <option value="{{ $actual }}">{{ $actual }}</option> @endif
                                            </select>
                                        @else
                                            <input type="{{ ['fecha' => 'date', 'email' => 'text', 'telefono' => 'tel'][$c['tipo']] ?? 'text' }}" wire:model="{{ $m }}" class="{{ $input }}">
                                        @endif
                                    </label>
                                @endforeach
                            </div>
                            @if ($s['repetible'] && count($sec[$s['clave']]) > 1)
                                <button type="button" wire:click="quitarFila('{{ $s['clave'] }}', {{ $i }})" class="mt-1 text-xs text-red-600">Quitar este</button>
                            @endif
                        </div>
                    @endforeach
                    @if ($s['repetible'])
                        <button type="button" wire:click="anadirFila('{{ $s['clave'] }}')" class="text-xs font-semibold text-indigo-600">+ Añadir otro en {{ $s['nombre'] }}</button>
                    @endif
                </fieldset>
            @endforeach

            @if ($plantilla)
                <fieldset class="p-2 bg-white border border-gray-200 rounded-md">
                    <legend class="px-1 text-sm font-semibold text-gray-800">Campos sueltos de esta ficha</legend>
                    @foreach ($extra as $i => $e)
                        <div class="flex gap-2 mb-1" wire:key="extra-{{ $i }}">
                            <input type="text" wire:model="extra.{{ $i }}.etiqueta" placeholder="Nombre del campo" class="py-1 text-sm border-gray-300 rounded-md" style="width:16rem">
                            <input type="text" wire:model="extra.{{ $i }}.valor" placeholder="Valor" class="{{ $input }}">
                            <button type="button" wire:click="quitarExtra({{ $i }})" class="text-red-600" title="Quitar">✕</button>
                        </div>
                    @endforeach
                    <button type="button" wire:click="anadirExtra" class="text-xs font-semibold text-indigo-600">+ Añadir campo</button>
                </fieldset>
                @php $otras = $todas->where('id', '!=', $editId); @endphp
                @if ($otras->count())
                    <fieldset class="p-2 bg-white border border-gray-200 rounded-md">
                        <legend class="px-1 text-sm font-semibold text-gray-800">Enlazada con</legend>
                        <div class="flex flex-wrap" style="column-gap:1rem; row-gap:.25rem">
                            @foreach ($otras as $o)
                                <label class="text-xs text-gray-700" wire:key="enl-{{ $o->id }}"><input type="checkbox" wire:model="enlaces" value="{{ $o->id }}" class="rounded"> {{ $o->plantilla?->nombre }}: {{ $o->titulo }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                <label class="block text-xs text-gray-600">Notas
                    <textarea wire:model="notas" rows="3" class="{{ $input }}"></textarea>
                </label>
                <div class="text-xs text-gray-600">
                    Adjuntos (máx. 20 MB cada uno): <input type="file" wire:model="subidas" multiple class="text-xs">
                    <span wire:loading wire:target="subidas">Subiendo…</span>
                    @error('subidas.*') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    @foreach ($adjuntosEdicion as $a)
                        <div wire:key="adj-{{ $a->id }}">📎 {{ $a->nombre }} <button type="button" wire:click="quitarAdjunto({{ $a->id }})" wire:confirm="¿Quitar {{ $a->nombre }}?" class="text-red-600">✕</button></div>
                    @endforeach
                </div>
            @endif
            <div class="flex flex-wrap items-center gap-3">
                <x-button.button type="submit" color="blue" wire:loading.attr="disabled">Guardar ficha</x-button.button>
                <button type="button" wire:click="cancelar" class="text-sm text-gray-600 underline">Cancelar</button>
                @if ($editId > 0)
                    <button type="button" wire:click="borrar({{ $editId }})" wire:confirm="¿Borrar esta ficha? Se puede recuperar desde el registro de cambios." class="text-sm text-red-600" style="margin-left:auto">Borrar ficha</button>
                @endif
            </div>
        </form>
    @endif

    <div class="mx-2 mb-4 space-y-3">
        @forelse ($grupos as $nombre => $fichas)
            <div wire:key="grupo-{{ md5($nombre) }}">
                <h2 class="mt-2 text-sm font-semibold text-gray-500 uppercase">{{ $nombre }} ({{ $fichas->count() }})</h2>
                @foreach ($fichas as $f)
                    @php $abierta = in_array($f->id, $abiertas) || trim($search) !== ''; $d = $f->datos ?? []; @endphp
                    <div class="mb-1 border border-gray-200 rounded-md" wire:key="ficha-{{ $f->id }}">
                        <div class="flex items-center gap-2 px-2 py-1 bg-gray-50">
                            <button type="button" wire:click="alternar({{ $f->id }})" class="font-semibold text-left text-gray-800" style="flex:1">{{ $abierta ? '▾' : '▸' }} {{ $f->titulo }}</button>
                            @if ($f->adjuntos->count()) <span class="text-xs text-gray-500">📎 {{ $f->adjuntos->count() }}</span> @endif
                            @if ($editar) <button type="button" wire:click="editar({{ $f->id }})" class="text-sm text-indigo-600">✎ Editar</button> @endif
                        </div>
                        @if ($abierta)
                            <div class="px-3 py-2 space-y-2 text-sm">
                                @foreach (($f->plantilla->secciones ?? []) as $s)
                                    @continue(empty($d['sec'][$s['clave']]))
                                    <div>
                                        <h3 class="font-semibold text-gray-700">{{ $s['nombre'] }}</h3>
                                        @foreach ($d['sec'][$s['clave']] as $fila)
                                            <dl class="grid gap-x-4 gap-y-1 pb-1 mb-1 {{ $loop->last ? '' : 'border-b border-gray-100' }}" style="grid-template-columns:repeat(auto-fill,minmax(16rem,1fr))">
                                                @foreach ($s['campos'] as $c)
                                                    @php $v = $fila[$c['clave']] ?? ''; @endphp
                                                    @continue($v === '')
                                                    <div @if ($c['tipo'] === 'texto_largo') style="grid-column:1/-1" @endif>
                                                        <dt class="text-xs text-gray-400">{{ $c['etiqueta'] }}</dt>
                                                        <dd class="text-gray-900" style="white-space:pre-line; overflow-wrap:anywhere">{{ $c['tipo'] === 'fecha' && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v, $x) ? "$x[3]/$x[2]/$x[1]" : $v }}</dd>
                                                    </div>
                                                @endforeach
                                            </dl>
                                        @endforeach
                                    </div>
                                @endforeach
                                @if (! empty($d['extra']))
                                    <div><h3 class="font-semibold text-gray-700">Otros</h3>
                                        @foreach ($d['extra'] as $e) <div><span class="text-gray-400">{{ $e['etiqueta'] }}:</span> {{ $e['valor'] }}</div> @endforeach
                                    </div>
                                @endif
                                @if (($d['notas'] ?? '') !== '')
                                    <div class="p-2 rounded-md bg-yellow-50" style="white-space:pre-line">{{ $d['notas'] }}</div>
                                @endif
                                @php
                                    $rel = collect($d['enlaces'] ?? [])->merge($todas->filter(fn ($o) => in_array($f->id, $o->datos['enlaces'] ?? []))->keys())->unique()->map(fn ($i) => $todas[$i] ?? null)->filter();
                                @endphp
                                @if ($rel->count())
                                    <div class="text-xs"><span class="text-gray-400">Enlazada con:</span>
                                        @foreach ($rel as $o) <button type="button" wire:click="alternar({{ $o->id }})" class="px-2 py-0.5 mr-1 text-indigo-700 border border-indigo-200 rounded">{{ $o->titulo }}</button> @endforeach
                                    </div>
                                @endif
                                @foreach ($f->adjuntos as $a)
                                    <div><a href="{{ route('entidad.ficha.adjunto', $a->id) }}" class="text-indigo-600 underline">📎 {{ $a->nombre }}</a></div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <p class="py-4 text-sm italic text-gray-400">{{ trim($search) === '' ? 'Todavía no hay fichas.' : 'Nada coincide con la búsqueda.' }}</p>
        @endforelse
    </div>
</div>
