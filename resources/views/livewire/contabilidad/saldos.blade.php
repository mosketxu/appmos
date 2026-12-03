<div>
    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'contabilidad.saldos'])
    @include('livewire.contabilidad._subnav', ['activa' => 'contabilidad.saldos'])

    @php
        $eur = fn ($v) => abs((float) $v) < 0.005 ? '' : number_format((float) $v, 2, ',', '.');
        $fecha = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '';
        $grupos = \App\Support\Saldos::GRUPOS;
        $def = $grupos[$grupo] ?? ($lista === 'todo' ? ['pendiente' => 'Pendiente de pagar / cobrar', 'sin' => 'Pagado / cobrado sin factura'] : ['pendiente' => 'Pendiente de pagar', 'sin' => 'Pagado sin factura']);
        $verPend = $lista !== 'factura';
        $verSin = $lista !== 'pago';
        $cols = 4 + (int) $verPend + (int) $verSin;
        $th = 'padding:.35rem .6rem; text-align:left; font-size:.75rem; color:#374151; background:#f3f4f6; border-bottom:1px solid #d1d5db';
        $td = 'padding:.25rem .6rem; border-bottom:1px solid #f3f4f6';
        $num = $td.'; text-align:right; white-space:nowrap';
    @endphp

    <div class="p-4 space-y-4">
        <h1 class="flex flex-wrap items-center text-2xl font-semibold text-gray-900 gap-x-3 gap-y-2">
            <span>Saldos</span>
            <span class="font-normal" style="display:inline-block"><x-buscador-select model="entidadId" :valor="$entidadId" :opciones="$empresas" ancho="22rem" clase="text-base" placeholder="— elige un cliente —" :max="80" vacio="Ningún cliente coincide" /></span>
        </h1>

        @if (! $e)
            <p class="text-sm text-gray-500">No tienes clientes asignados.</p>
        @else
            @include('livewire._ficheros_base', ['eid' => $e->id, 'clave' => 'saldos'])

            <div class="flex flex-wrap items-center gap-3">
                @foreach (\App\Support\Saldos::LISTAS as $k => $titulo)
                    <button type="button" wire:key="l-{{ $k }}" wire:click="calcular('{{ $k }}')" wire:loading.attr="disabled" wire:target="calcular" @disabled(! $mayor)
                            class="px-4 py-1.5 font-bold border-2 rounded-md" title="{{ ['todo' => 'Proveedores, acreedores y clientes: todo lo sin puntear', 'pago' => 'Proveedores y acreedores: facturas sin puntear', 'factura' => 'Proveedores y acreedores: pagos sin factura'][$k] }}"
                            style="border-color:#047857; {{ $r && $lista === $k ? 'background:#047857; color:#fff' : 'background:#fff; color:#047857' }}{{ $mayor ? '' : '; opacity:.5' }}">▶ {{ $titulo }}</button>
                @endforeach
                <span wire:loading wire:target="calcular" class="text-sm text-amber-700">⏳ Leyendo el mayor…</span>
                @if ($r)
                    <button type="button" wire:click="exportar" wire:loading.attr="disabled" wire:target="exportar" class="px-3 py-1.5 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50">
                        <span wire:loading.remove wire:target="exportar">⬇ Exportar a Excel (los 3 listados)</span><span wire:loading wire:target="exportar">⏳ Preparando…</span>
                    </button>
                    <span class="text-xs text-gray-500">hecho el {{ $r['generado'] }} con «{{ $r['mayor'] }}»@if ($r['hasta']) · apuntes hasta el <b>{{ $fecha($r['hasta']) }}</b>@endif</span>
                @elseif (! $mayor)
                    <span class="text-sm text-red-700">Falta el mayor de esta empresa: súbelo arriba.</span>
                @endif
            </div>

            @if ($viejo)<div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">⚠️ Hay un mayor más nuevo que el del listado: pulsa otra vez el listado que quieras.</div>@endif
            @if ($error)<div style="padding:.4rem .6rem; background:#fee2e2; border:1px solid #dc2626; border-radius:.4rem; color:#7f1d1d; font-size:.85rem">⚠️ {{ $error }}</div>@endif

            @if ($r)
                <div class="flex flex-wrap items-center gap-2">
                    @foreach (['' => 'Todas'] + array_map(fn ($g) => $g['titulo'], $lista === 'todo' ? $grupos : array_diff_key($grupos, ['430' => 1])) as $g => $titulo)
                        @php $del = $g === '' ? $todas : array_filter($todas, fn ($c) => $c['grupo'] === (string) $g); @endphp
                        <button type="button" wire:click="$set('grupo', '{{ $g }}')" class="px-3 py-1 text-sm border rounded-full"
                                style="{{ $grupo === (string) $g ? 'background:#047857; color:#fff; border-color:#047857' : 'background:#fff; color:#374151; border-color:#d1d5db' }}">
                            {{ $titulo }} <b>{{ count($del) }}</b>@if ($g !== '' || $lista !== 'todo') · {{ number_format(array_sum(array_column($del, $lista === 'todo' ? 'saldo' : 'importe')), 2, ',', '.') }} €@endif
                        </button>
                    @endforeach
                    <input type="text" wire:model.live.debounce.400ms="buscar" placeholder="Buscar cuenta o nombre…" class="text-sm border-gray-300 rounded-md" style="min-width:15rem">
                    @if ($lista === 'todo')<label class="flex items-center gap-1 text-xs text-gray-600" title="Cuentas a saldo cero que aún tienen líneas sin puntear (se compensan entre sí)">
                        <input type="checkbox" wire:model.live="verCero"> ver también las de saldo 0 sin puntear
                    </label>@endif
                </div>

                <div class="overflow-x-auto bg-white border rounded-lg shadow">
                    <table class="w-full text-sm">
                        <thead><tr>
                            <th style="{{ $th }}">Cuenta</th><th style="{{ $th }}">Nombre</th>@if ($verPend)<th style="{{ $th }}; text-align:right">{{ $def['pendiente'] }}</th>@endif
                            @if ($verSin)<th style="{{ $th }}; text-align:right">{{ $def['sin'] }}</th>@endif<th style="{{ $th }}; text-align:right" title="Saldo contable de la cuenta. Positivo: queda por pagar (400/410) o por cobrar (430)">Saldo cuenta</th><th style="{{ $th }}; text-align:right">Líneas</th>
                        </tr></thead>
                        <tbody>
                        @forelse ($cuentas as $c)
                            @php $ab = in_array($c['cuenta'], $abiertas, true); @endphp
                            <tr wire:key="c-{{ $c['cuenta'] }}" wire:click="alternar('{{ $c['cuenta'] }}')" class="cursor-pointer hover:bg-indigo-50">
                                <td style="{{ $td }}; white-space:nowrap">{{ $ab ? '▾' : '▸' }} {{ $c['cuenta'] }}</td>
                                <td style="{{ $td }}">{{ $c['nombre'] }}
                                    @if ($c['descuadre'])<span class="px-1 text-xs rounded" style="background:#fef3c7; color:#92400e" title="Las líneas sin puntear suman {{ number_format($c['abierto'], 2, ',', '.') }} y el saldo contable es otro: hay algo mal punteado en SAGE">⚠️ punteo descuadrado {{ number_format($c['descuadre'], 2, ',', '.') }}</span>@endif
                                </td>
                                @if ($verPend)<td style="{{ $num }}">{{ $eur($c['pendiente']) }}</td>@endif
                                @if ($verSin)<td style="{{ $num }}">{{ $eur($c['sin']) }}</td>@endif
                                <td style="{{ $num }}; font-weight:600">{{ number_format($c['saldo'], 2, ',', '.') }}</td>
                                <td style="{{ $num }}">{{ count($c['lineas']) }}</td>
                            </tr>
                            @if ($ab)
                                <tr wire:key="d-{{ $c['cuenta'] }}"><td></td><td colspan="{{ $cols - 1 }}" style="padding:.25rem .6rem .75rem">
                                    <table class="w-full text-xs">
                                        <thead><tr><th style="{{ $th }}">Fecha</th><th style="{{ $th }}">Asiento</th><th style="{{ $th }}">Nº factura</th><th style="{{ $th }}">Concepto</th><th style="{{ $th }}">Vcto.</th>
                                            @if ($verPend)<th style="{{ $th }}; text-align:right">{{ $grupos[$c['grupo']]['pendiente'] }}</th>@endif @if ($verSin)<th style="{{ $th }}; text-align:right">{{ $grupos[$c['grupo']]['sin'] }}</th>@endif</tr></thead>
                                        @forelse ($c['lineas'] as $l)
                                            <tr><td style="{{ $td }}">{{ $fecha($l['fecha']) }}</td><td style="{{ $td }}">{{ $l['asiento'] }}</td><td style="{{ $td }}">{{ $l['factura'] }}</td><td style="{{ $td }}">{{ $l['comentario'] }}</td><td style="{{ $td }}">{{ $fecha($l['vcto']) }}</td>
                                                @if ($verPend)<td style="{{ $num }}">{{ $eur($l['pendiente']) }}</td>@endif @if ($verSin)<td style="{{ $num }}">{{ $eur($l['sin']) }}</td>@endif</tr>
                                        @empty
                                            <tr><td colspan="7" style="{{ $td }}">No hay líneas sin puntear: el saldo viene de líneas punteadas que no cuadran.</td></tr>
                                        @endforelse
                                    </table>
                                </td></tr>
                            @endif
                        @empty
                            <tr><td colspan="{{ $cols }}" style="{{ $td }}; color:#6b7280">No hay nada en este listado.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
        @endif
    </div>
</div>
