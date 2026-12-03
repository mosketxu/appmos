<div>
    @livewire('menu', ['entidad' => new \App\Models\Entidad, 'ruta' => 'contabilidad.cambio'])
    @include('livewire.contabilidad._subnav', ['activa' => 'contabilidad.cambio'])

    @php
        $n = fn ($v, $d = 2) => number_format((float) $v, $d, ',', '.');
        $fch = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
        $lbl = 'display:block; font-size:.75rem; font-weight:600; color:#4b5563; margin-bottom:.2rem';
    @endphp

    <div class="p-4 space-y-4">
        <h1 class="flex flex-wrap items-center text-2xl font-semibold text-gray-900 gap-x-3"><span>Cambio</span></h1>

        <div class="p-4 space-y-4 bg-white border rounded-lg shadow" style="max-width:46rem">
            <div>
                <label style="{{ $lbl }}" for="cambio-fecha">Fecha</label>
                <input id="cambio-fecha" type="date" wire:model.live.debounce.600ms="fecha" min="{{ \App\Support\Cambio::DESDE }}" class="text-base border-gray-300 rounded-md">
            </div>

            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <span style="{{ $lbl }}">Moneda origen</span>
                    <x-buscador-select model="origen" :valor="$origen" :opciones="$monedas" ancho="17rem" clase="text-base" />
                </div>
                <div>
                    <label style="{{ $lbl }}" for="cambio-importe">Importe en {{ $origen }}</label>
                    <input id="cambio-importe" type="text" inputmode="decimal" autocomplete="off" wire:model.live.debounce.300ms="importe" placeholder="0,00" class="text-base text-right border-gray-300 rounded-md" style="width:12rem">
                </div>
            </div>

            <div>
                <button type="button" wire:click="invertir" class="px-3 py-1 text-sm font-semibold text-gray-700 bg-white border border-gray-300 rounded-full hover:bg-gray-50" title="Intercambiar las dos monedas">⇅ Invertir</button>
            </div>

            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <span style="{{ $lbl }}">Moneda destino</span>
                    <x-buscador-select model="destino" :valor="$destino" :opciones="$monedas" ancho="17rem" clase="text-base" />
                </div>
                <div>
                    <span style="{{ $lbl }}">Importe en {{ $destino }}</span>
                    <div class="px-3 py-2 text-xl font-bold text-right border rounded-md" style="width:12rem; min-height:2.75rem; background:#ecfdf5; border-color:#6ee7b7; color:#065f46">
                        <span wire:loading.remove>{{ $resultado === null || $error ? '—' : $n($resultado) }}</span><span wire:loading>⏳</span>
                    </div>
                </div>
            </div>

            @if ($error)
                <div style="padding:.4rem .6rem; background:#fee2e2; border:1px solid #dc2626; border-radius:.4rem; color:#7f1d1d; font-size:.85rem">⚠️ {{ $error }}</div>
            @elseif ($r)
                <div class="text-sm text-gray-700">
                    <div><b>1 {{ $origen }} = {{ $n($r['tipo'], 6) }} {{ $destino }}</b> · 1 {{ $destino }} = {{ $n(1 / $r['tipo'], 6) }} {{ $origen }}</div>
                    <div class="text-xs text-gray-500">Tipo del {{ $fch($r['fecha']) }} · {{ $r['fuente'] }}</div>
                </div>
                @if ($r['fecha'] !== $fecha)
                    <div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">
                        ⚠️ Para el {{ $fch($fecha) }} {{ $futura ? 'todavía no hay tipo (es una fecha futura)' : 'no hay tipo publicado' }}: se usa el último anterior, el del <b>{{ $fch($r['fecha']) }}</b>.
                    </div>
                @endif
                @unless ($r['oficial'])
                    <div style="padding:.4rem .6rem; background:#fef3c7; border:1px solid #d97706; border-radius:.4rem; color:#78350f; font-size:.85rem">⚠️ El BCE no cotiza alguna de estas monedas: este tipo es orientativo, no es el oficial.</div>
                @endunless
            @endif
        </div>
    </div>
</div>
