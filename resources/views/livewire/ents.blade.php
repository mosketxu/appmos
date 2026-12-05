<div class="">
<style>
    .ent-toggle { display:none }
    /* 5-dic-2026 (Alex): en portátil los iconos de acciones se salían por la derecha; en pantalla grande la columna tiene ancho fijo y no se encoge */
    /* 5-dic-2026 (Alex): por debajo de pantalla grande los iconos saltaban de línea: se ocultan Fichas y Ficheros base y no se parte la fila */
    @media (max-width: 1023px) {
        .ent-opc { display:none !important }
        .ent-acc > div { flex-wrap:nowrap !important; column-gap:.25rem !important }
    }
    @media (min-width: 1024px) {
        .ent-acc-col { width:17.5rem !important; flex:none !important; padding-left:.75rem }
        /* cada icono ya trae mr-2: sin hueco extra, alineados a la izquierda para no pisar la columna Estado */
        .ent-acc-col > div { column-gap:.25rem !important; justify-content:flex-start !important }
    }
    @media (max-width: 767px) {
        /* Móvil: el nombre de la entidad y los botones PU y Editar */
        .ent-fila { flex-wrap:wrap }
        /* 26-oct-2026 (Alex): en móvil solo el buscador; sin filtros ni «Nueva Entidad» */
        .ent-filtro, .ent-nueva { display:none !important }
        .ent-buscar { width:100%; flex:1 1 100% }
        .ent-nombre { flex:1 1 0; width:auto !important; min-width:0 }
        /* 26-oct-2026 (Alex): en móvil, sin botón ⋯ ni controles: el nombre y, siempre a la vista, solo PU y Editar */
        .ent-toggle, .ent-controles, .ent-solo-pc { display:none !important }
        .ent-acc { display:block !important; width:auto !important; flex:none }
    }
</style>

    {{-- @livewire('navigation-menu')  --}}
    @livewire('menu',['entidad'=>$entidad,'ruta'=>$ruta],key($entidad->id))

    <div class="p-1 mx-2">

        <h1 class="text-2xl font-semibold text-gray-900">Entidades</h1>

        <div class="py-1">
            @if (session()->has('message'))
                <div id="alert" class="relative px-6 py-2 mb-2 text-white bg-red-200 border-red-500 rounded border-1">
                    <span class="inline-block mx-8 align-middle">
                        {{ session('message') }}
                    </span>
                    <button class="absolute top-0 right-0 mt-2 mr-6 text-2xl font-semibold leading-none bg-transparent outline-none focus:outline-none" onclick="document.getElementById('alert').remove();">
                        <span>×</span>
                    </button>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <input type="text" wire:model.live.debounce.1000ms="search" class="py-1 border border-blue-100 rounded-lg ent-buscar" placeholder="Búsqueda..." autofocus/>
                    <div class="px-1 text-xs ent-filtro">
                        <label class="px-1 text-gray-600">Clientes</label>
                        <select wire:model.live="filtrocliente" class="py-2 text-xs text-gray-600 bg-white border-blue-300 rounded-md shadow-sm appearance-none hover:border-gray-400 focus:outline-none">
                            <option value="1">Activo</option>
                            <option value="0">Baja</option>
                            <option value="2">Inactivo</option>
                            <option value="3">Liquidada</option>
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div class="px-1 text-xs ent-filtro">
                        <label class="px-1 text-gray-600">Estado</label>
                        <select wire:model.live="filtroactivo" class="py-2 text-xs text-gray-600 bg-white border-blue-300 rounded-md shadow-sm appearance-none hover:border-gray-400 focus:outline-none">
                            <option value="0">No</option>
                            <option value="1">Sí</option>
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div class="px-1 text-xs ent-filtro">
                        <label class="px-1 text-gray-600">Facturar</label>
                        <select wire:model.live="filtrofacturar" class="py-2 text-xs text-gray-600 bg-white border-blue-300 rounded-md shadow-sm appearance-none hover:border-gray-400 focus:outline-none">
                            <option value="0">No</option>
                            <option value="1">Sí</option>
                            <option value="">Todos</option>
                        </select>
                    </div>
                    <div class="px-1 text-xs ent-filtro">
                        <label class="px-1 text-gray-600">Responsable</label>
                        <select wire:model.live="filtroresponsable" class="py-2 text-xs text-gray-600 bg-white border-blue-300 rounded-md shadow-sm appearance-none hover:border-gray-400 focus:outline-none">
                            <option value="">Todos</option>
                            <option value="0">— sin responsable —</option>
                            @foreach ($sumas as $s) <option value="{{ $s->id }}">{{ $s->nombre }}</option> @endforeach
                        </select>
                    </div>
                </div>
                @can('entidades.altas') <div class="ent-nueva"><x-button.button  onclick="location.href = '{{ route('entidad.nueva',$ruta) }}'" color="blue"><x-icon.plus/>{{ __('Nueva Entidad') }}</x-button.button></div> @endcan
            </div>
            {{-- tabla entidades: en móvil, nombre + acciones y debajo los controles; en pantalla grande, columnas --}}
            <div class="flex w-full mt-1 space-x-1 text-sm bg-blue-100 rounded-t-md">
                <div class="hidden pl-2 lg:w-10 lg:flex">{{ __('Fav') }} </div>
                <div class="w-7/12 pl-2 md:w-4/12 lg:w-3/12 xl:w-2/12" style="flex-grow:1">{{ __('Entidad') }}</div>
                <div class="hidden xl:block xl:w-1/12">{{ __('Nif') }} </div>
                <div class="hidden md:flex md:w-2/12 lg:w-1/12">{{ __('Responsable') }}</div>
                <div class="hidden md:flex md:w-2/12 lg:w-1/12">{{ __('Otro Resp.') }}</div>
                <div class="hidden lg:flex" style="width:5.75rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(59,130,246,.08)" title="Cliente / Proveedor / Contacto (clic para cambiar)">{{ __('Relación') }}</div>
                <div class="hidden lg:flex" style="width:2.75rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(148,163,184,.16)" title="Facturar">{{ __('Fact.') }}</div>
                <div class="hidden lg:flex" style="width:4rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(59,130,246,.08)" title="Ciclo de impuestos">{{ __('C.Imp.') }}</div>
                <div class="hidden lg:flex" style="width:3.5rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(148,163,184,.16)" title="Ciclo de facturación">{{ __('C.Fact.') }}</div>
                <div class="hidden lg:flex" style="width:4.5rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(59,130,246,.08)">{{ __('Estado') }}</div>
                <div class="w-5/12 md:w-4/12 ent-acc-col"></div>
            </div>
            @forelse ($entidades as $entidad)
            <div class="w-full py-0 text-sm font-thin text-gray-500 border-b border-gray-100 lg:border-0 hover:bg-blue-50" x-data="{ abierta: false }" :class="abierta ? 'ent-abierta' : ''" wire:key="ent-{{ $entidad->id }}" wire:loading.class.delay="opacity-50">
            <div class="flex items-center w-full space-x-1 ent-fila">
                <div class="items-center hidden ml-2 text-xs text-gray-200 lg:w-10 lg:flex">
                    @if ($entidad->favorito)
                        <x-icon.star-solid class="text-yellow-500"></x-icon.star-solid>
                    @else
                        <x-icon.star class="text-gray-500 "></x-icon.star>
                    @endif
                </div>
                {{-- Nombre y NIF: clic = editar la ficha; arrastrar selecciona sin abrirla; doble clic copia el campo (x-celda-ficha) --}}
                <x-celda-ficha :href="route('entidad.edit',$entidad)" :texto="$entidad->entidad" class="block py-2 pl-3 pr-2 truncate w-7/12 md:w-4/12 lg:w-3/12 xl:w-2/12 ent-nombre hover:text-indigo-700" style="flex-grow:1; cursor:pointer; user-select:text" />
                <x-celda-ficha :href="route('entidad.edit',$entidad)" :texto="$entidad->nif" class="hidden py-2 pr-2 truncate xl:block xl:w-1/12 hover:text-indigo-700" style="margin-left:0" />
                {{-- Responsable: solo en pantalla media o grande --}}
                <div class="items-center hidden gap-1 md:flex md:w-2/12 lg:w-1/12">
                    @include('livewire.ents._control', ['e' => $entidad, 'c' => 'responsable'])
                    @can('entidades.altas')
                        <button type="button" wire:click="abrirCoResp({{ $entidad->id }})" title="Añadir o quitar otros responsables" class="px-1.5 text-sm font-bold text-indigo-600 border border-indigo-200 rounded hover:bg-indigo-50">+</button>
                    @endcan
                </div>
                <div class="items-center hidden md:flex md:w-2/12 lg:w-1/12">@include('livewire.ents._coresp', ['e' => $entidad, 'modo' => 'etiquetas'])</div>
                <div class="items-center hidden lg:flex" style="width:5.75rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(59,130,246,.08)">@include('livewire.ents._control', ['e' => $entidad, 'c' => 'relacion'])</div>
                <div class="items-center hidden lg:flex" style="width:2.75rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(148,163,184,.16)">@include('livewire.ents._control', ['e' => $entidad, 'c' => 'facturar'])</div>
                <div class="items-center hidden lg:flex" style="width:4rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(59,130,246,.08)">@include('livewire.ents._control', ['e' => $entidad, 'c' => 'ciclo'])</div>
                <div class="hidden lg:flex" style="width:3.5rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(148,163,184,.16)">
                    @php $cf = $entidad->ciclofac->ciclo ?? '-'; @endphp
                    <span class="text-xs text-gray-500" title="Ciclo de facturación: {{ $cf }}">{{ in_array($cf, ['No Def', '-', ''], true) ? '–' : $cf }}</span>
                </div>
                <div class="items-center hidden lg:flex" style="width:4.5rem;flex:none;justify-content:center;text-align:center;align-self:stretch;align-items:center;background:rgba(59,130,246,.08)">@include('livewire.ents._control', ['e' => $entidad, 'c' => 'estado'])</div>
                <button type="button" class="ent-toggle" x-on:click="abierta = ! abierta" x-bind:aria-expanded="abierta" title="Acciones y estado">⋯</button>
                <div class="w-5/12 md:w-4/12 ent-acc ent-acc-col">
                    <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 lg:flex-nowrap">
                        <x-icon.key href="{{ route('entidad.pu',$entidad) }}" title="Pus"/>
                        <a href="{{ route('entidad.fichas',$entidad) }}" title="Fichas" class="text-lg leading-none ent-opc">🗂</a>
                        <x-icon.usergroup href="{{ route('entidad.contacto',$entidad) }}"  title="Contactos" class="ent-solo-pc"/>
                        <x-icon.clock-a href="{{ route('entidad.historial',$entidad) }}"  title="Historial" class="ent-solo-pc"/>
                        <x-icon.impuestos href="{{ route('entidad.impuestos',$entidad) }}" title="Impuestos" class="hidden sm:inline-block ent-solo-pc"/>
                        <button type="button" wire:click="abrirFicherosBase({{ $entidad->id }})" title="Ficheros base de SAGE (plan, clientes, proveedores, mayor, sumas y saldos)" class="text-lg leading-none transform hover:scale-125 ent-opc">📂</button>
                        <x-icon.edit-a href="{{ route('entidad.edit',$entidad) }}"  title="Editar"/>
                        {{-- Ocultos a petición: botones Prefactura y Factura
                        <x-icon.ruble-sign-a href="{{ route('facturacion.prefacturasentidad',$entidad)}}"  title="Pre-Facturas"/>
                        <x-icon.euro-a href="{{ route('facturacion.show',$entidad)}}"  title="Facturas"/>
                        --}}
                        @can('entidades.altas') <x-icon.delete-a wire:click.prevent="delete({{ $entidad->id }})" wire:confirm="¿Estás seguro?" class="pl-1 ent-solo-pc"/> @endcan
                    </div>
                </div>
            </div>
            {{-- 22-nov-2026 (Alex): en pantallas medianas/pequeñas ya no salen los controles debajo del nombre (Cli/Pro/Con, Fact., ciclo, estado); se cambian en la ficha --}}
            <div class="hidden ent-controles">
                @include('livewire.ents._control', ['e' => $entidad, 'c' => 'relacion'])
                <span class="text-xs text-gray-400">Fact.</span>@include('livewire.ents._control', ['e' => $entidad, 'c' => 'facturar'])
                @include('livewire.ents._control', ['e' => $entidad, 'c' => 'ciclo'])
                @include('livewire.ents._control', ['e' => $entidad, 'c' => 'estado'])
            </div>
            </div>
            @empty
            <div class="flex items-center justify-center">
                <x-icon.inbox class="w-8 h-8 text-gray-300"/>
                <span class="py-5 text-xl font-medium text-gray-500">
                    No se han encontrado entidades...
                </span>
            </div>
            @endforelse
            @if ($hayMas)
                {{-- Centinela: al entrar en pantalla pide el siguiente lote --}}
                <div wire:key="ent-mas-{{ $entidades->count() }}" class="py-4 text-sm text-center text-gray-400"
                     x-data x-init="new IntersectionObserver((es, o) => { if (es[0].isIntersecting) { o.disconnect(); $wire.cargarMas(); } }, { rootMargin: '300px' }).observe($el)">
                    Cargando más entidades…
                </div>
            @endif
            @include('livewire.ents._coresp', ['modo' => 'modal'])
            @include('livewire.ents._cambio_estado')
            @if ($ficherosBaseDe && ($entFb = \App\Models\Entidad::find($ficherosBaseDe)))
                <div class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background:rgba(0,0,0,.4)" wire:click.self="cerrarFicherosBase">
                    <div class="w-full max-w-3xl p-4 overflow-y-auto bg-white rounded-lg shadow-xl" style="max-height:90vh">
                        <div class="flex items-start justify-between gap-2 mb-2">
                            <h3 class="font-semibold text-gray-900">Ficheros base · {{ $entFb->entidad }}</h3>
                            <button type="button" wire:click="cerrarFicherosBase" class="text-xl leading-none text-gray-400 hover:text-gray-700">&times;</button>
                        </div>
                        @livewire('ficheros-base-subida', ['entidadId' => (int) $entFb->id, 'abierto' => true], key('fb-ents-'.$entFb->id))
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
