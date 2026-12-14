<?php

namespace App\Http\Livewire;

use App\Support\ColaTareas;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Días de cortesía de la AEAT (14-dic-2026), dentro de Impuestos → Seguimiento. Cada usuario ve SUS clientes (responsable:
 * entidades.suma_id → sumas.user_id), marca a cuáles, elige las fechas (las mismas para todos) y lo ejecuta un PC trabajador
 * (tarea pc.cortesia → Contabilidad/Cortesia/lanzar.py, con el certificado de cada cliente instalado en ese PC).
 * El estado del certificado sale del escaneo de «Certificados por caducar» (certificados_escaneos).
 */
class DiasCortesia extends Component
{
    private const MAXIMO = 30;

    public bool $abierto = false;

    public int $anio;

    /** @var array<int|string> ids de entidad marcados */
    public array $sel = [];

    /** @var array<string> días 'Ymd' */
    public array $dias = [];

    public string $desde = '';

    public string $hasta = '';

    public string $suelto = '';

    public string $pc = '';

    public bool $confirmando = false;

    public bool $entiendo = false;

    public string $mensaje = '';

    public function mount(): void
    {
        $this->anio = (int) now()->year + (now()->month >= 11 ? 1 : 0);
    }

    public function abrir(): void
    {
        $this->abierto = true;
        $this->confirmando = false;
        $this->mensaje = '';
        if ($this->pc === '') {
            $pcs = $this->pcsConectados();
            $elegido = ColaTareas::pcElegido();
            $this->pc = in_array($elegido, $pcs, true) ? $elegido : ($pcs[0] ?? '');
        }
    }

    public function cerrar(): void
    {
        $this->abierto = false;
        $this->confirmando = false;
    }

    public function updatedAnio(): void
    {
        $this->dias = [];
        $this->confirmando = false;
    }

    public function updatedSel(): void
    {
        $this->confirmando = false;
    }

    public function updatedPc(): void
    {
        $this->confirmando = false;
    }

    public function anadirRango(): void
    {
        $this->anadir($this->desde, $this->hasta ?: $this->desde);
        $this->desde = $this->hasta = '';
    }

    public function anadirDia(): void
    {
        $this->anadir($this->suelto, $this->suelto);
        $this->suelto = '';
    }

    private function anadir(string $desde, string $hasta): void
    {
        $this->mensaje = '';
        $this->confirmando = false;
        if (! preg_match('/^\d{4}-\d\d-\d\d$/', $desde) || ! preg_match('/^\d{4}-\d\d-\d\d$/', $hasta)) {
            $this->mensaje = 'Elige la fecha.';

            return;
        }
        $d = CarbonImmutable::parse($desde);
        $h = CarbonImmutable::parse($hasta);
        if ($h->lt($d) || $d->year !== $this->anio || $h->year !== $this->anio) {
            $this->mensaje = "Las fechas tienen que ser de {$this->anio} y en orden.";

            return;
        }
        if ($d->diffInDays($h) >= self::MAXIMO) {
            $this->mensaje = 'El rango pasa de '.self::MAXIMO.' días, que es el máximo de un año.';

            return;
        }
        $nuevos = [];
        for (; $d->lte($h); $d = $d->addDay()) {
            $nuevos[] = $d->format('Ymd');
        }
        $todos = array_values(array_unique(array_merge($this->dias, $nuevos)));
        if (count($todos) > self::MAXIMO) {
            $this->mensaje = 'Serían '.count($todos).' días y el máximo por año es '.self::MAXIMO.'.';

            return;
        }
        sort($todos);
        $this->dias = $todos;
    }

    public function quitar(string $dia): void
    {
        $this->dias = array_values(array_diff($this->dias, [$dia]));
        $this->confirmando = false;
    }

    public function vaciar(): void
    {
        $this->dias = [];
        $this->confirmando = false;
    }

    public function marcarTodos(bool $si): void
    {
        $this->sel = $si ? $this->clientes()->where('ok', true)->pluck('id')->map(fn ($i) => (string) $i)->values()->all() : [];
        $this->confirmando = false;
    }

    /** Primer paso: enseña lo que se va a hacer (y el aviso de «sin probar»). */
    public function confirmar(): void
    {
        $this->mensaje = '';
        $this->entiendo = false;
        if (! $this->sel || ! $this->dias || $this->pc === '') {
            $this->mensaje = 'Marca al menos un cliente, añade algún día y elige el PC.';

            return;
        }
        $this->confirmando = true;
    }

    public function ejecutar(): void
    {
        if (! $this->confirmando) {
            return;
        }
        if (! $this->probado() && count($this->sel) > 1 && ! $this->entiendo) {
            $this->mensaje = 'Esto está sin probar: hazlo primero con un solo cliente, o marca la casilla si aun así quieres seguir.';

            return;
        }
        if (DB::table('tareas')->where('proceso', 'pc.cortesia')->whereIn('estado', ['pendiente', 'en_curso'])->exists()) {
            $this->mensaje = 'Ya hay una petición de días de cortesía en marcha: espera a que termine.';

            return;
        }
        // solo clientes del propio usuario y con certificado válido en el PC elegido
        $clientes = $this->clientes()->where('ok', true)->whereIn('id', array_map('intval', $this->sel))
            ->map(fn ($c) => ['id' => $c['id'], 'nombre' => $c['nombre'], 'nif' => $c['nif']])->values()->all();
        if (! $clientes) {
            $this->mensaje = 'Ninguno de los marcados tiene certificado válido en '.$this->pc.'.';

            return;
        }
        $id = ColaTareas::crear('pc.cortesia', ['anio' => $this->anio, 'dias' => $this->dias, 'clientes' => $clientes], $this->pc, auth()->id());
        $this->confirmando = false;
        $this->mensaje = "Pedido a {$this->pc} (tarea #{$id}). Deja ese PC desbloqueado y sin usarlo; en el primer cliente pulsa tú «Firmar y Enviar».";
    }

    /** Pide al PC elegido que vuelva a leer sus certificados (misma tarea que en «Certificados»). */
    public function actualizarCertificados(): void
    {
        if ($this->pc === '') {
            return;
        }
        if (! DB::table('tareas')->where('proceso', 'certificados.escanear')->where('destino', $this->pc)->whereIn('estado', ['pendiente', 'en_curso'])->exists()) {
            ColaTareas::crear('certificados.escanear', [], $this->pc, auth()->id());
        }
        $this->mensaje = "Pedido a {$this->pc} que lea sus certificados; en un momento se actualizan los iconos.";
    }

    private function pcsConectados(): array
    {
        return DB::table('trabajadores')->where('activo', true)->where('ultimo_latido', '>=', now()->subSeconds(ColaTareas::LATIDO_MAX))
            ->orderBy('nombre')->pluck('nombre')->all();
    }

    private static function nif(?string $n): string
    {
        $n = preg_replace('/[^0-9A-Z]/', '', mb_strtoupper((string) $n));

        return str_starts_with($n, 'ES') && strlen($n) === 11 ? substr($n, 2) : $n;
    }

    /** Clientes del usuario con el estado de su certificado en el PC elegido. */
    private function clientes()
    {
        $certs = [];   // nif => [PC => última caducidad]
        foreach (DB::table('certificados_escaneos')->get(['pc', 'certs']) as $e) {
            foreach (json_decode((string) $e->certs, true) ?: [] as $c) {
                $nif = self::nif(substr((string) ($c['clave'] ?? ''), 4));
                if ($nif !== '') {
                    $certs[$nif][$e->pc] = max($certs[$nif][$e->pc] ?? '', (string) ($c['caduca'] ?? ''));
                }
            }
        }
        $hoy = now()->toDateString();
        $pronto = now()->addDays(30)->toDateString();
        $pc = mb_strtoupper($this->pc);
        $ultimas = [];
        foreach (DB::table('tareas')->where('proceso', 'pc.cortesia')->whereNotNull('resultado')->orderBy('id')->get(['resultado', 'terminada_at']) as $t) {
            $r = json_decode((string) $t->resultado, true) ?: [];
            foreach ($r['clientes'] ?? [] as $c) {
                $ultimas[$c['id']] = ($c['ok'] ? '✔ ' : '✖ ').$c['estado'].' · '.($r['anio'] ?? '').' · '.substr((string) $t->terminada_at, 0, 10);
            }
        }

        return DB::table('entidades')->join('sumas', 'sumas.id', '=', 'entidades.suma_id')
            ->where('sumas.user_id', auth()->id())->where('entidades.estado', 1)->where('entidades.cliente', 1)->whereNull('entidades.deleted_at')
            ->orderBy('entidades.entidad')->get(['entidades.id', 'entidades.entidad', 'entidades.nif'])
            ->map(function ($e) use ($certs, $hoy, $pronto, $pc, $ultimas) {
                $nif = self::nif($e->nif);
                $suyos = $nif === '' ? [] : ($certs[$nif] ?? []);
                $aqui = $suyos[$pc] ?? null;
                $otros = array_keys(array_filter($suyos, fn ($c) => $c >= $hoy));
                [$icono, $detalle, $ok] = match (true) {
                    $nif === '' => ['❓', 'Sin NIF en Appmos', false],
                    $aqui !== null && $aqui >= $pronto => ['✅', 'Certificado OK (caduca '.date('d/m/Y', strtotime($aqui)).')', true],
                    $aqui !== null && $aqui >= $hoy => ['⚠️', 'Caduca pronto: '.date('d/m/Y', strtotime($aqui)), true],
                    $otros !== [] => ['❌', 'No está en este PC (sí en '.implode(', ', $otros).')', false],
                    $suyos !== [] => ['❌', 'Certificado caducado', false],
                    default => ['❌', 'Falta el certificado', false],
                };

                return ['id' => (int) $e->id, 'nombre' => $e->entidad, 'nif' => $nif, 'icono' => $icono, 'detalle' => $detalle, 'ok' => $ok, 'ultima' => $ultimas[$e->id] ?? ''];
            });
    }

    /** ¿Se ha presentado alguna vez con este procedimiento? Mientras no, se avisa de que está sin probar. */
    private function probado(): bool
    {
        return DB::table('tareas')->where('proceso', 'pc.cortesia')->where('resultado', 'like', '%"estado":"presentado"%')->exists();
    }

    public function render()
    {
        if (! $this->abierto) {
            return view('livewire.dias-cortesia', ['clientes' => collect(), 'pcs' => [], 'tarea' => null, 'probado' => true, 'escaneado' => null]);
        }
        $tarea = DB::table('tareas')->where('proceso', 'pc.cortesia')->where('user_id', auth()->id())->orderByDesc('id')->first();

        return view('livewire.dias-cortesia', [
            'clientes' => $this->clientes(),
            'pcs' => $this->pcsConectados(),
            'tarea' => $tarea,
            'probado' => $this->probado(),
            'escaneado' => DB::table('certificados_escaneos')->where('pc', mb_strtoupper($this->pc))->value('escaneado'),
        ]);
    }
}
