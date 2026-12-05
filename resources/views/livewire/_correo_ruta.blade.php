{{-- Nombre de la carpeta en grande y, detrás, dónde está; nunca recortado. --}}
@php $trozos = explode(' / ', $d['ruta']); $hoja = array_pop($trozos); @endphp
<b class="font-semibold text-gray-800">{{ $hoja }}</b>@if ($trozos) <span class="text-gray-400">— {{ implode(' / ', $trozos) }}</span>@endif
