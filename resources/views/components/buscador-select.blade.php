{{--
    Desplegable con buscador: se escribe y la lista se va filtrando (sin acentos, por palabras en cualquier orden). La lista es flotante (position:fixed, se abre hacia arriba si abajo no cabe) para que no la recorte una tabla con scroll. Esc con la lista abierta solo la cierra (no cierra el modal de alrededor). Teclado: escribir filtra, flechas mueven (la primera coincidencia queda marcada), Intro o Tab eligen, Esc cierra. Props opcionales: placeholder, clase (tamaño de texto), max (tope de filas). Con :nuevo="true" se puede usar lo escrito aunque no esté en la lista (id = texto). Es el modelo por defecto
    cuando hay muchas opciones (decisión de Alex, 10-oct-2026). Uso:
        <x-buscador-select model="entidadId" :valor="$entidadId" :opciones="$empresas" ancho="22rem" />
    $opciones = [id => texto]. Al elegir, se escribe el id en la propiedad Livewire $model (con petición inmediata, como wire:model.live).
--}}
@props(['model', 'valor' => '', 'opciones' => [], 'ancho' => '22rem', 'vacio' => 'Sin resultados', 'placeholder' => 'Escribe para buscar…', 'clase' => 'text-sm', 'max' => 0, 'nuevo' => false])
@php $lista = collect($opciones)->map(fn ($n, $id) => ['id' => (string) $id, 'n' => (string) $n])->values(); @endphp
<div wire:key="bs-{{ $model }}-{{ md5($lista->toJson()) }}-{{ $valor }}" style="position:relative; display:inline-block; width:{{ $ancho }}; max-width:100%"
    x-data="{
        abierto: false, q: '', i: 0, pos: {}, ops: @js($lista), sel: @js((string) $valor),
        norm(t) { return (t || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase() },
        get filtradas() { const p = this.norm(this.q).split(/\s+/).filter(Boolean); let r = this.ops.filter(o => p.every(w => this.norm(o.n).includes(w))); r = {{ (int) $max }} ? r.slice(0, {{ (int) $max }}) : r;
            const t = this.q.trim(); if ({{ $nuevo ? 'true' : 'false' }} && t && !this.ops.some(o => this.norm(o.n) === this.norm(t))) r = r.concat([{ id: t, n: '➕ Usar «' + t + '»' }]); return r },
        get actual() { const o = this.ops.find(o => o.id === this.sel); return o ? o.n : '' },
        colocar() { const r = this.$refs.q.getBoundingClientRect(); const abajo = innerHeight - r.bottom; const arriba = abajo < 290 && r.top > abajo;
            this.pos = arriba ? { left: r.left + 'px', width: r.width + 'px', top: 'auto', bottom: (innerHeight - r.top + 2) + 'px', maxHeight: Math.min(288, r.top - 8) + 'px' }
                              : { left: r.left + 'px', width: r.width + 'px', bottom: 'auto', top: (r.bottom + 2) + 'px', maxHeight: Math.min(288, Math.max(120, abajo - 8)) + 'px' } },
        abrir() { this.colocar(); this.abierto = true; this.q = ''; this.i = Math.max(0, this.filtradas.findIndex(o => o.id === this.sel)); this.$nextTick(() => this.$refs.q.select()) },
        elegir(o) { if (!o) return; this.abierto = false; this.q = ''; if (o.id !== this.sel) { this.sel = o.id; $wire.set('{{ $model }}', o.id) } },
        mover(d) { const n = this.filtradas.length; if (n) { this.i = (this.i + d + n) % n; this.$nextTick(() => this.$refs.lista?.children[this.i]?.scrollIntoView({ block: 'nearest' })) } },
    }"
    x-on:click.outside="abierto = false" x-on:scroll.window.passive="if (abierto) colocar()" x-on:resize.window="if (abierto) colocar()" x-on:keydown.escape="if (abierto) { abierto = false; $event.stopPropagation() }">
    <input type="text" x-ref="q" autocomplete="off" placeholder="{{ $placeholder }}" class="border-gray-300 rounded-md {{ $clase }}" style="width:100%; padding-right:1.75rem"
        :value="abierto ? q : actual" x-on:focus="abrir()" x-on:click="if (!abierto) abrir()"
        x-on:input="q = $event.target.value; i = 0; abierto = true"
        x-on:keydown.arrow-down.prevent="abierto ? mover(1) : abrir()" x-on:keydown.arrow-up.prevent="mover(-1)"
        x-on:keydown.enter.prevent.stop="elegir(filtradas[i])" x-on:keydown.tab="if (abierto && q) elegir(filtradas[i]); abierto = false">
    <span style="position:absolute; right:.6rem; top:50%; transform:translateY(-50%); pointer-events:none; color:#6b7280; font-size:.7rem">▼</span>
    <div x-show="abierto" x-cloak :style="pos" style="position:fixed; z-index:60; overflow:auto; background:#fff; border:1px solid #d1d5db; border-radius:6px; box-shadow:0 8px 20px rgba(0,0,0,.15)">
        <div x-ref="lista">
            <template x-for="(o, k) in filtradas" :key="o.id">
                <div x-on:click="elegir(o)" x-on:mouseenter="i = k" x-text="o.n" class="text-sm"
                    :style="'padding:5px 10px; cursor:pointer;' + (k === i ? 'background:#eef2ff;' : '') + (o.id === sel ? 'font-weight:700;' : '')"></div>
            </template>
        </div>
        <div x-show="!filtradas.length" class="text-sm" style="padding:6px 10px; color:#6b7280">{{ $vacio }}</div>
    </div>
</div>
