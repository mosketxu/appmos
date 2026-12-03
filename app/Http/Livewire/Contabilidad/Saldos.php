<?php

namespace App\Http\Livewire\Contabilidad;

use App\Models\Entidad;
use App\Support\Accesos;
use App\Support\EntidadActiva;
use App\Support\FicherosBase;
use App\Support\Saldos as Motor;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Saldos (3-dic-2026): por empresa, ficheros base de SAGE arriba y listado de cuentas 400 / 410 / 430 con saldo, solo con las líneas sin puntear,
 * exportable a Excel. El cálculo (App\Support\Saldos) se guarda en storage/app/saldos/<entidad>.json hasta que se suba otro mayor.
 */
class Saldos extends Component
{
    public ?int $entidadId = null;
    public string $grupo = '';
    /** Listado que se ve: clave de Saldos::LISTAS. */
    public string $lista = 'todo';
    public string $buscar = '';
    public bool $verCero = false;
    /** Cuentas desplegadas. */
    public array $abiertas = [];
    public string $error = '';

    public function mount(): void
    {
        $ids = $this->empresas()->pluck('id')->all();
        $this->entidadId = EntidadActiva::entre($ids) ?? ($ids[0] ?? null);
    }

    protected function empresas()
    {
        $permitidas = Accesos::entidadesPermitidas();

        return Entidad::withoutGlobalScopes()->where('cliente', 1)->where('estado', 1)
            ->when($permitidas !== null, fn ($q) => $q->whereIn('id', $permitidas ?: [0]))
            ->orderBy('entidad')->get(['id', 'entidad', 'alias']);
    }

    protected function entidad(): ?Entidad
    {
        return $this->entidadId ? $this->empresas()->firstWhere('id', (int) $this->entidadId) : null;
    }

    public function updatedEntidadId(): void
    {
        abort_unless($this->entidad(), 403);
        EntidadActiva::poner($this->entidadId);
        $this->reset('abiertas', 'error', 'buscar', 'grupo');
    }

    #[On('ficheros-base-cambiados')]
    public function ficherosCambiados(): void
    {
        $this->reset('abiertas', 'error');
    }

    protected function cache(): string
    {
        return storage_path('app/saldos/'.(int) $this->entidadId.'.json');
    }

    protected function guardado(): ?array
    {
        $f = $this->cache();

        return is_file($f) ? (json_decode((string) file_get_contents($f), true) ?: null) : null;
    }

    /** Los tres botones: enseña ese listado, leyendo el mayor solo si no está leído ya. */
    public function calcular(string $lista = 'todo'): void
    {
        abort_unless($this->entidad() && isset(Motor::LISTAS[$lista]), 403);
        $this->error = '';
        $this->abiertas = [];
        $this->lista = $lista;
        if ($lista !== 'todo' && $this->grupo === '430') {
            $this->grupo = '';
        }
        $mayor = FicherosBase::ultimo((int) $this->entidadId, 'mayor');
        if (! $mayor) {
            $this->error = 'Falta el mayor de esta empresa: súbelo arriba.';

            return;
        }
        if (($this->guardado()['sha'] ?? '') === FicherosBase::sha($mayor['ruta'])) {
            return;
        }
        @set_time_limit(300);
        @ini_set('memory_limit', '768M');
        try {
            $r = Motor::calcular($mayor['ruta']);
        } catch (\Throwable $e) {
            $this->error = 'No se ha podido leer el mayor: '.$e->getMessage();

            return;
        }
        @mkdir(dirname($this->cache()), 0775, true);
        file_put_contents($this->cache(), json_encode($r + ['mayor' => $mayor['nombre'], 'sha' => FicherosBase::sha($mayor['ruta']), 'generado' => now()->format('d/m/Y H:i')], JSON_UNESCAPED_UNICODE));
    }

    public function alternar(string $cuenta): void
    {
        $this->abiertas = in_array($cuenta, $this->abiertas, true) ? array_values(array_diff($this->abiertas, [$cuenta])) : [...$this->abiertas, $cuenta];
    }

    /** Las cuentas que se ven (saldo 0 y búsqueda); el grupo se aplica aparte para poder enseñar los totales de los tres. */
    protected function filtradas(?array $r, ?string $lista = null): array
    {
        $lista ??= $this->lista;
        $q = mb_strtolower(trim($this->buscar));

        return array_values(array_filter(Motor::soloLista($r['cuentas'] ?? [], $lista), fn ($c) => ($lista !== 'todo' || $this->verCero || Motor::conSaldo($c))
            && ($q === '' || str_contains(mb_strtolower($c['cuenta'].' '.$c['nombre']), $q))));
    }

    protected function delGrupo(array $cuentas): array
    {
        return $this->grupo === '' ? $cuentas : array_values(array_filter($cuentas, fn ($c) => $c['grupo'] === $this->grupo));
    }

    public function exportar()
    {
        $e = $this->entidad();
        abort_unless($e, 403);
        @ini_set('memory_limit', '768M');
        $r = $this->guardado();
        $listas = [];
        foreach (array_keys(Motor::LISTAS) as $l) {
            $listas[$l] = $this->delGrupo($this->filtradas($r, $l));
        }
        if (! array_filter($listas)) {
            $this->error = 'No hay nada que exportar.';

            return null;
        }
        $nif = (string) Entidad::withoutGlobalScopes()->whereKey($e->id)->value('nif');
        $nif = (string) Entidad::withoutGlobalScopes()->whereKey($e->id)->value('nif');
        $info = array_values(array_filter([$e->entidad, $nif !== '' ? 'NIF: '.$nif : null, ($r['ejercicio'] ?? 0) ? 'Ejercicio: '.$r['ejercicio'] : null,
            'Solo líneas sin puntear'.(($r['hasta'] ?? null) ? ' · apuntes hasta el '.date('d/m/Y', strtotime($r['hasta'])) : '')]));
        $libro = Motor::excel($listas, $info);
        $libro->setActiveSheetIndex((int) array_search($this->lista, array_keys(Motor::LISTAS), true));   // se abre en el listado que se estaba viendo
        $nombre = 'Saldos_'.preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($e->alias ?: $e->entidad)).($this->grupo ? '_'.$this->grupo : '').'_'.($r['hasta'] ?? date('Y-m-d')).'.xlsx';

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save('php://output'), $nombre);
    }

    public function render()
    {
        $empresas = $this->empresas();
        $e = $this->entidad();
        $mayor = $e ? FicherosBase::ultimo((int) $e->id, 'mayor') : null;
        $r = $e ? $this->guardado() : null;
        $viejo = $r && $mayor && ($r['sha'] ?? '') !== FicherosBase::sha($mayor['ruta']);
        $todas = $this->filtradas($r);

        return view('livewire.contabilidad.saldos', [
            'empresas' => $empresas->mapWithKeys(fn ($x) => [$x->id => $x->entidad]),
            'e' => $e, 'mayor' => $mayor, 'r' => $r, 'viejo' => $viejo,
            'todas' => $todas, 'cuentas' => $this->delGrupo($todas),
        ]);
    }
}
