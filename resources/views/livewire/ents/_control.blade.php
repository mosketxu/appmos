{{-- Control del listado de Entidades que se cambia con un clic y se guarda al momento.
     $e = entidad, $c = 'relacion' | 'facturar' | 'ciclo' | 'estado' | 'responsable'. Sin permiso de editar, solo se ve. --}}
@php $puede = auth()->user()->can('entidades.editar'); $tag = $puede ? 'button' : 'span'; @endphp
@if ($c === 'relacion')
    <span class="inline-flex gap-1">
        @foreach (['cliente' => ['Cli', 'Cliente', 'bg-green-100 text-green-800 border-green-300'], 'proveedor' => ['Pro', 'Proveedor', 'bg-blue-100 text-blue-800 border-blue-300'], 'contacto' => ['Con', 'Contacto', 'bg-purple-100 text-purple-800 border-purple-300']] as $campo => [$corto, $largo, $color])
            <{{ $tag }} @if ($puede) type="button" wire:click="alternar({{ $e->id }}, '{{ $campo }}')" @endif
                title="{{ $largo }}: {{ $e->{$campo} ? 'sí' : 'no' }}{{ $puede ? ' (clic para cambiar)' : '' }}"
                class="px-1 text-xs border rounded {{ $e->{$campo} ? $color.' font-semibold' : 'text-gray-300 border-gray-200' }}">{{ $corto }}</{{ $tag }}>
        @endforeach
    </span>
@elseif ($c === 'facturar')
    <{{ $tag }} @if ($puede) type="button" wire:click="alternar({{ $e->id }}, 'facturar')" @endif
        title="Facturar: {{ $e->facturar ? 'sí' : 'no' }}{{ $puede ? ' (clic para cambiar)' : '' }}"
        class="px-1 text-sm font-bold rounded {{ $e->facturar ? 'text-green-600 hover:bg-green-50' : 'text-red-400 hover:bg-red-50' }}">{!! $e->facturar ? '&#10003;' : '&#10007;' !!}</{{ $tag }}>
@elseif ($c === 'ciclo')
    @php $ok = in_array((int) $e->cicloimpuesto_id, [1, 3], true); $nc = $nombresCiclo[(int) $e->cicloimpuesto_id] ?? 'Sin definir'; @endphp
    <{{ $tag }} @if ($puede) type="button" wire:click="siguienteCiclo({{ $e->id }})" @endif
        title="Ciclo de impuestos: {{ $nc }}{{ $puede ? ' (clic: pasa al siguiente)' : '' }}"
        class="px-1 py-0.5 text-xs border rounded-md whitespace-nowrap {{ $ok ? 'text-gray-600 border-gray-300 hover:bg-gray-100' : 'text-yellow-800 border-yellow-400 bg-yellow-50' }}">{{ $nc === 'Sin definir' ? '—' : (mb_strlen($nc) > 5 ? mb_substr($nc, 0, 4).'.' : $nc) }}</{{ $tag }}>
@elseif ($c === 'responsable')
    @php $sr = $sumas->firstWhere('id', $e->suma_id); $puede = auth()->user()->can('entidades.altas'); @endphp
    @if ($puede)
        {{-- Cerrado: solo las iniciales (ahorra espacio); al abrirlo, «Nombre (INI)»; el hover da el nombre entero --}}
        <select wire:change="cambiarResponsable({{ $e->id }}, $event.target.value)" title="{{ $sr ? $sr->nombre : 'Sin responsable' }} (se guarda al momento)"
                x-data="{ f(v) { $el.querySelectorAll('option[data-full]').forEach(o => o.textContent = v ? o.dataset.full : o.dataset.ini) } }"
                x-on:focus="f(true)" x-on:mousedown="f(true)" x-on:blur="f(false)" x-on:change="f(false)"
                style="width:4.25rem" class="py-0.5 pl-1 pr-5 text-xs border-gray-300 rounded-md {{ $e->suma_id ? 'text-gray-600' : 'text-purple-700' }}">
            <option value="" data-full="— sin resp. —" data-ini="—" @selected(! $e->suma_id)>—</option>
            @foreach ($sumas as $s) <option value="{{ $s->id }}" data-full="{{ $s->nombre }} ({{ $s->iniciales }})" data-ini="{{ $s->iniciales }}" @selected($e->suma_id == $s->id)>{{ $s->iniciales }}</option> @endforeach
        </select>
    @else
        <span class="text-xs {{ $e->suma_id ? 'text-gray-600' : 'text-purple-700' }}" title="{{ $sr->nombre ?? 'Sin responsable' }}">{{ $sr->iniciales ?? '—' }}</span>
    @endif
@elseif ($c === 'estado')
    @php
        $est = (int) $e->estado;
        $sig = \App\Models\Entidad::ESTADO_SIGUIENTE[$est] ?? 1;
        $col = [1 => ['#dcfce7', '#86efac', '#166534'], 0 => ['#fee2e2', '#fca5a5', '#991b1b'], 2 => ['#fef3c7', '#fcd34d', '#92400e'], 3 => ['#e5e7eb', '#9ca3af', '#374151']][$est] ?? ['#e5e7eb', '#9ca3af', '#374151'];
    @endphp
    <{{ $tag }} @if ($puede) type="button" wire:click="alternar({{ $e->id }}, 'estado')" @endif
        title="Estado{{ $puede ? ': clic para pasar a «'.\App\Models\Entidad::ESTADOS[$sig].'» (activo → baja → inactivo → liquidada)' : '' }}"
        style="display:inline-block;padding:0 6px;border-radius:9999px;font-size:.7rem;font-weight:600;border:1px solid {{ $col[1] }};background:{{ $col[0] }};color:{{ $col[2] }}">{{ \App\Models\Entidad::ESTADOS[$est] ?? '—' }}</{{ $tag }}>
@endif
