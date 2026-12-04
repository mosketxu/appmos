{{-- Sub-navegación de la pestaña Contabilidad, con aspecto de pestañas de hoja de Excel:
     Proc.Mensuales / Saldos / Bancos / Facturas OCR / Acciones PDF / Cambio / WhatsApp y después los clientes.
     Son pantallas independientes (rutas y componentes Livewire distintos).
     $activa (opcional): ruta de la pestaña activa, para que siga marcada cuando
     Livewire re-renderiza (en esas peticiones request()->routeIs() ya no vale).
     Estilos propios en un bloque style porque el app.css de Tailwind 2 está compilado y
     purgado (no hay node_modules para regenerarlo). --}}
@php
    // [permiso, ruta, texto, url de la web si se usa desde allí]
    // 3-dic-2026: primero lo que sirve para cualquier cliente; WhatsApp justo antes del primer cliente y después los clientes
    $pestanas = [
        ['contabilidad.procesosmensuales', 'contabilidad.procesos-mensuales', 'Proc.Mensuales', config('contabilidad.procesosmensuales_url')],
        ['contabilidad.saldos', 'contabilidad.saldos', 'Saldos', null],
        ['contabilidad.activos', 'contabilidad.activos', 'Activos', null],
        ['contabilidad.bancos', 'contabilidad.bancos', 'Bancos', config('contabilidad.bancos_url')],
        ['contabilidad.facturasocr', 'contabilidad.facturas-ocr', 'Facturas OCR', null],
        ['contabilidad.facturacionpdf', 'contabilidad.facturacion-pdf', 'Acciones PDF', null],
        ['contabilidad.cambio', 'contabilidad.cambio', 'Cambio', null],
        ['contabilidad.whatsapp', 'contabilidad.whatsapp', 'WhatsApp', null],
        ['contabilidad.procesos', 'contabilidad.procesos', 'Fashion IQ', null],
        ['contabilidad.facturacionpdf', 'contabilidad.suma', 'Suma', null],
        ['contabilidad.durcal', 'contabilidad.durcal', 'Durcal', null],
        ['contabilidad.neteges', 'contabilidad.neteges', 'Neteges', null],
        ['contabilidad.facturacionpdf', 'contabilidad.balerga', 'Balerga', null],
        ['contabilidad.leoybra', 'contabilidad.leoybra', 'LeoyBra', null],
    ];
@endphp
<style>
    .hojas { display:flex; align-items:flex-end; gap:2px; padding:10px 16px 0; background:#e5e7eb; border-bottom:1px solid #9ca3af; flex-wrap:wrap; }
    .hojas a { display:block; white-space:nowrap; padding:7px 18px 6px; font-size:.875rem; font-weight:500;
               color:#4b5563; background:#f3f4f6; border:1px solid #c4c8cf; border-bottom:0; border-radius:6px 6px 0 0; }
    .hojas a:hover { background:#fff; color:#111827; }
    .hojas a.activa { margin-bottom:-1px; padding-bottom:7px; background:#f9fafb; color:#047857; font-weight:700;
                      border-color:#9ca3af; box-shadow:inset 0 3px 0 #059669; }
    .hojas-movil { display:none; }
    @media (max-width:767px) {
        .hojas { display:none; }
        .hojas-movil { display:block; position:relative; padding:8px 16px; background:#e5e7eb; border-bottom:1px solid #9ca3af; }
        .hojas-movil button { width:100%; display:flex; justify-content:space-between; align-items:center; padding:8px 12px; font-size:.9rem; font-weight:600;
                              color:#047857; background:#fff; border:1px solid #9ca3af; border-radius:6px; }
        .hojas-movil .lista { position:absolute; left:16px; right:16px; top:calc(100% - 4px); z-index:50; background:#fff; border:1px solid #9ca3af; border-radius:6px; box-shadow:0 6px 20px rgba(0,0,0,.2); max-height:70vh; overflow-y:auto; }
        .hojas-movil .lista a { display:block; padding:10px 14px; font-size:.9rem; color:#374151; border-bottom:1px solid #f3f4f6; }
        .hojas-movil .lista a.activa { color:#047857; font-weight:700; background:#ecfdf5; }
    }
</style>
<script>
    function avisoOtraPestana(texto) {
        var d = document.createElement('div');
        d.textContent = '🌐 ' + texto + ' se usa desde la web: te lo abro en otra pestaña.';
        d.style.cssText = 'position:fixed;top:1rem;left:50%;transform:translateX(-50%);z-index:100;background:#312e81;color:#fff;'
            + 'padding:.75rem 1.25rem;border-radius:.5rem;font-weight:600;box-shadow:0 6px 20px rgba(0,0,0,.3)';
        document.body.appendChild(d);
        setTimeout(function () { d.remove(); }, 5000);
    }
</script>
{{-- Móvil (<768 px): las pestañas pasan a un desplegable para no ocupar media pantalla --}}
@php
    $visibles = collect($pestanas)->filter(fn ($t) => auth()->user()->can($t[0]));
    $actual = $visibles->first(fn ($t) => ($activa ?? null) === $t[1] || request()->routeIs($t[1]));
@endphp
<div class="hojas-movil" x-data="{ abierto: false }" x-on:click.outside="abierto = false">
    <button type="button" x-on:click="abierto = !abierto"><span>{{ $actual[2] ?? 'Contabilidad' }}</span><span x-text="abierto ? '▲' : '▼'">▼</span></button>
    <div class="lista" x-show="abierto" x-cloak style="display:none">
        @foreach ($visibles as [$permiso, $ruta, $texto, $url])
            <a href="{{ $url ?: route($ruta) }}" @if ($url) target="_blank" rel="noopener" @endif
               class="{{ (($activa ?? null) === $ruta || request()->routeIs($ruta)) ? 'activa' : '' }}">{{ $texto }}{{ $url ? ' ↗' : '' }}</a>
        @endforeach
    </div>
</div>
<nav class="hojas">
    @foreach ($pestanas as [$permiso, $ruta, $texto, $url])
        @can($permiso)
            {{-- Las que se usan desde la web (Bancos, IS, Proc.Mensuales) se abren en otra pestaña, con aviso (pedido 2026-09-29) --}}
            <a href="{{ $url ?: route($ruta) }}"
               @if ($url) target="_blank" rel="noopener" onclick="avisoOtraPestana('{{ $texto }}')" @endif
               class="{{ (($activa ?? null) === $ruta || request()->routeIs($ruta)) ? 'activa' : '' }}">{{ $texto }}{{ $url ? ' ↗' : '' }}</a>
        @endcan
    @endforeach
</nav>

{{-- Fuera de los PCs autorizados (VPS) Contabilidad no ejecuta nada: tira de
     OneDrive y no se abre a internet. Marca de agua para que se vea claro. --}}
@php
    $enBancos = ($activa ?? null) === 'contabilidad.bancos' || request()->routeIs('contabilidad.bancos');
    $enIs = ($activa ?? null) === 'contabilidad.is' || request()->routeIs('contabilidad.is');
    $enPm = ($activa ?? null) === 'contabilidad.procesos-mensuales' || request()->routeIs('contabilidad.procesos-mensuales');
    // Bancos, IS y Proc.Mensuales van por su cuenta: operativos en la web aunque el resto esté bloqueado
    $web = $enBancos ? ['Bancos', 'bancos'] : ($enIs ? ['IS', 'is'] : ($enPm ? ['Proc.Mensuales', 'procesosmensuales'] : null));
    // 4-oct-2026: todas las pantallas de Contabilidad funcionan ya desde la web (los PCs trabajadores ejecutan por la cola de tareas): no hay bloqueo ni marca de agua
    $bloqueado = false;
@endphp
@if ($web && ! config("contabilidad.{$web[1]}_ejecucion") && config("contabilidad.{$web[1]}_url"))
    <div class="px-4 py-3 mx-4 mt-3 text-sm font-semibold text-center text-indigo-900 border border-indigo-300 rounded-md bg-indigo-50">
        🌐 {{ $web[0] }} se usa desde la web:
        <a href="{{ config("contabilidad.{$web[1]}_url") }}" class="underline">{{ config("contabilidad.{$web[1]}_url") }}</a>
        (aquí no se ejecuta para no tener dos copias distintas de los datos).
    </div>
    <div class="fixed inset-0 z-40 flex items-center justify-center overflow-hidden pointer-events-none select-none" aria-hidden="true">
        <div class="text-5xl font-black leading-tight text-center text-indigo-600 uppercase md:text-7xl opacity-10 whitespace-nowrap" style="transform:rotate(-30deg)">
            Hazlo desde la web
        </div>
    </div>
@elseif ($bloqueado)
    <div class="px-4 py-2 mx-4 mt-3 text-sm font-semibold text-center text-red-800 border border-red-300 rounded-md bg-red-50">
        🔒 NO OPERATIVO DESDE LA WEB POR SEGURIDAD — solo se ejecuta desde los PCs autorizados.
    </div>
    <div class="fixed inset-0 z-40 flex items-center justify-center overflow-hidden pointer-events-none select-none" aria-hidden="true">
        <div class="text-5xl font-black leading-tight text-center text-red-600 uppercase md:text-7xl opacity-10 whitespace-nowrap" style="transform:rotate(-30deg)">
            No operativo desde la web<br>por seguridad
        </div>
    </div>
@endif
