{{-- Desplegable de «Mover a…»: las últimas 20 carpetas usadas y, debajo, el resto (o el resultado de la búsqueda). $accion = mover | moverVarios --}}
<input type="text" wire:model.live.debounce.300ms="filtroCarpeta" placeholder="Buscar carpeta…" class="w-full text-sm border-0 border-b">
<div style="max-height:calc(100vh - 17rem); overflow-y:auto; text-align:left">
    @if ($recientes)
        <div class="px-3 py-1 text-xs font-semibold text-gray-500 bg-gray-50">Últimas usadas</div>
        @foreach ($recientes as $d)
            <button type="button" wire:key="r-{{ $accion }}-{{ md5($d['id']) }}" wire:click="{{ $accion }}('{{ $d['id'] }}')" class="block w-full px-3 py-1 text-xs text-left border-b border-gray-50 hover:bg-indigo-50">🕘 @include('livewire._correo_ruta')</button>
        @endforeach
        <div class="px-3 py-1 text-xs font-semibold text-gray-500 bg-gray-50">Todas las carpetas</div>
    @endif
    @forelse ($destinos as $d)
        <button type="button" wire:key="d-{{ $accion }}-{{ md5($d['id']) }}" wire:click="{{ $accion }}('{{ $d['id'] }}')" class="block w-full px-3 py-1 text-xs text-left border-b border-gray-50 hover:bg-indigo-50">@include('livewire._correo_ruta')</button>
    @empty
        <div class="p-2 text-xs text-gray-400">Sin resultados.</div>
    @endforelse
</div>
