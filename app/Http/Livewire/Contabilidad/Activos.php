<?php

namespace App\Http\Livewire\Contabilidad;

use App\Models\Activo;
use App\Models\ActivoCuenta;
use App\Models\ActivoEmpleado;
use App\Models\Entidad;
use App\Support\Accesos;
use App\Support\ActivosFicheros;
use App\Support\Amortizacion;
use App\Support\Anio;
use App\Support\EntidadActiva;
use App\Support\FicherosBase;
use App\Support\MayorLector;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Activos y amortizaciones por cliente (4-dic-2026), pestaña de Contabilidad. Altas a mano (facturas), desde el mayor (cargos en
 * 20x/21x) o desde la nómina del mes (sueldo + SS de empresa repartidos por proyecto, como en Durcal), importación del «Amortizacion» de
 * Durcal, y cuadro del mes con el asiento resumen. Ver Contabilidad/Activos/PLAN.md.
 * Las nóminas no se guardan: se leen y se borran.
 */
class Activos extends Component
{
    use WithFileUploads;

    public ?int $entidadId = null;
    /** activos | nomina | mayor | mes | ajustes */
    public string $vista = 'activos';
    public string $periodo = '';
    public string $msg = '';
    public string $error = '';

    // Lista
    public string $buscar = '';
    public string $filtroCuenta = '';
    public string $filtroEstado = 'vivos';
    public int $limite = 100;
    public ?int $ver = null;
    /** Vista en horizontal: solo Activo, cuenta, contrapartida, fecha de activación y control. Se recuerda en la sesión */
    #[Session(key: 'activos.comprimida')]
    public bool $comprimida = false;
    /** Años y trimestres («AAAA-T») desplegados; null = el año del mes elegido, con los meses de su trimestre */
    public ?array $aniosAbiertos = null;
    public ?array $trimAbiertos = null;

    // Ficha (alta / edición)
    public bool $editando = false;
    public ?int $editId = null;
    public array $f = [];
    public string $aviso = '';

    // Nómina
    public $ficheroNomina;
    public int $nomMes = 1;
    public array $nomina = [];
    public array $asientoNomina = [];
    public bool $nomConfirmar = false;

    // Importaciones
    public $ficheroAmort;
    public $ficheroPersonal;

    // Mayor
    public array $delMayor = [];
    public bool $mayorLeido = false;

    // Ajustes
    public array $cuentas = [];
    public array $empleados = [];

    public function mount(): void
    {
        abort_unless($this->permitido(), 403);
        $this->nomMes = Anio::mesDefecto();
        $this->periodo = sprintf('%d-%02d', Anio::defecto(), Anio::mesDefecto());
        $ids = $this->empresas()->pluck('id')->all();
        $this->entidadId = EntidadActiva::entre($ids) ?? ($ids[0] ?? null);
        $this->cargarAjustes();
    }

    protected function permitido(): bool
    {
        return (bool) auth()->user()?->can('contabilidad.activos');
    }

    protected function empresas()
    {
        $permitidas = Accesos::entidadesPermitidas();

        return Entidad::withoutGlobalScopes()->where('cliente', 1)->where('estado', 1)
            ->when($permitidas !== null, fn ($q) => $q->whereIn('id', $permitidas ?: [0]))
            ->orderBy('entidad')->get(['id', 'entidad', 'alias']);
    }

    protected function eid(): int
    {
        abort_unless($this->permitido() && $this->entidadId && $this->empresas()->contains('id', (int) $this->entidadId), 403);

        return (int) $this->entidadId;
    }

    public function updatedEntidadId(): void
    {
        $this->eid();
        EntidadActiva::poner($this->entidadId);
        $this->reset('msg', 'error', 'aviso', 'buscar', 'filtroCuenta', 'ver', 'editando', 'editId', 'f', 'nomina', 'nomConfirmar', 'delMayor', 'mayorLeido', 'limite');
        $this->cargarAjustes();
    }

    #[On('ficheros-base-cambiados')]
    public function ficherosCambiados(): void
    {
        $this->reset('delMayor', 'mayorLeido');
    }

    public function ir(string $vista): void
    {
        if (in_array($vista, ['activos', 'nomina', 'mayor', 'mes', 'ajustes'], true)) {
            $this->vista = $vista;
            $this->reset('msg', 'error', 'ver');
            if ($vista === 'ajustes') {
                $this->cargarAjustes();
            }
        }
    }

    public function verCuadro(int $id): void
    {
        $this->ver = $this->ver === $id ? null : $id;
    }

    public function masFilas(): void
    {
        $this->limite += 200;
    }

    // ---------------------------------------------------------------- Columnas por años, trimestres y meses

    protected function abiertos(): array
    {
        [$y, $m] = explode('-', $this->periodoValido());

        return [$this->aniosAbiertos ?? [$y], $this->trimAbiertos ?? [$y.'-'.(int) ceil($m / 3)]];
    }

    /** Columna con la que se empieza a ver la tabla contraída: el trimestre anterior al del mes elegido (o el año anterior). */
    protected function ancla(array $cols): ?int
    {
        [$y, $m] = array_map('intval', explode('-', $this->periodoValido()));
        $q = (int) ceil($m / 3);
        $buscar = function (string $tipo, int $anio, int $trim = 0) use ($cols) {
            foreach ($cols as $i => $c) {
                if ($c['tipo'] === $tipo && $c['anio'] === $anio && $c['q'] === $trim) {
                    return $i;
                }
            }

            return null;
        };

        return ($q > 1 ? $buscar('t', $y, $q - 1) : null) ?? $buscar('a', $y - 1) ?? $buscar('t', $y, 1) ?? $buscar('a', $y);
    }

    /** Vuelve a colocar la tabla en los periodos actuales. */
    protected function centrar(): void
    {
        $this->dispatch('activos-centrar');
    }

    public function updatedComprimida(): void
    {
        $this->centrar();
    }

    public function updatedPeriodo(): void
    {
        $this->centrar();
    }

    public function plegarAnio(int $anio): void
    {
        [$a, $t] = $this->abiertos();
        $k = (string) $anio;
        $this->aniosAbiertos = in_array($k, $a, true) ? array_values(array_diff($a, [$k])) : [...$a, $k];
        $this->trimAbiertos = $t;
    }

    public function plegarTrim(int $anio, int $q): void
    {
        [$a, $t] = $this->abiertos();
        $k = "$anio-$q";
        $this->trimAbiertos = in_array($k, $t, true) ? array_values(array_diff($t, [$k])) : [...$t, $k];
        $this->aniosAbiertos = $a;
    }

    /** Todos los años a la vez: anios | trimestres | meses */
    public function nivel(string $n): void
    {
        $anios = [];
        foreach (Activo::where('entidad_id', $this->eid())->get() as $x) {
            foreach (array_keys(Amortizacion::cuadro($x)) as $k) {
                $anios[substr($k, 0, 4)] = true;
            }
        }
        $anios[substr($this->periodoValido(), 0, 4)] = true;
        $anios = array_map('strval', array_keys($anios));
        $this->aniosAbiertos = $n === 'anios' ? [] : $anios;
        $this->trimAbiertos = $n === 'meses' ? array_merge(...array_map(fn ($y) => array_map(fn ($q) => "$y-$q", range(1, 4)), $anios)) : [];
        $this->centrar();
    }

    /**
     * Columnas de periodos para los activos filtrados, en una sola fila de títulos: los meses y trimestres de lo desplegado van a la izquierda
     * de su total, y se despliega o pliega pulsando en ese total.
     *
     * @return array<int, array> cada columna: tipo (m|t|a), año, trimestre, si está desplegada y los meses que suma
     */
    protected function periodos($filtrados, array $sit): array
    {
        $hay = [substr($this->periodoValido(), 0, 4) => true];
        foreach ($filtrados as $x) {
            foreach (array_keys($sit[$x->id]['cuadro']) as $k) {
                $hay[substr($k, 0, 4)] = true;
            }
        }
        ksort($hay);
        [$abiertos, $trims] = $this->abiertos();
        $cols = [];
        foreach (array_keys($hay) as $y) {
            $y = (int) $y;
            $meses = fn (int $de, int $a) => array_map(fn ($m) => sprintf('%d-%02d', $y, $m), range($de, $a));
            $anio = in_array((string) $y, $abiertos, true);
            for ($q = 1; $anio && $q <= 4; $q++) {
                $ms = $meses($q * 3 - 2, $q * 3);
                $ab = in_array("$y-$q", $trims, true);
                foreach ($ab ? $ms : [] as $m) {
                    $cols[] = ['tipo' => 'm', 'anio' => $y, 'q' => $q, 'abierto' => false, 'meses' => [$m]];
                }
                $cols[] = ['tipo' => 't', 'anio' => $y, 'q' => $q, 'abierto' => $ab, 'meses' => $ms];
            }
            $cols[] = ['tipo' => 'a', 'anio' => $y, 'q' => 0, 'abierto' => $anio, 'meses' => $meses(1, 12)];
        }

        return $cols;
    }

    // ---------------------------------------------------------------- Ficha

    protected function vacia(): array
    {
        return ['cuenta' => '', 'cuenta_nombre' => '', 'cuenta_gasto' => '', 'cuenta_amort' => '', 'cuenta_activacion' => '', 'proveedor' => '', 'num_factura' => '', 'descripcion' => '',
            'empleado' => '', 'fecha_adquisicion' => '', 'fecha_inicio' => '', 'importe' => '', 'valor_residual' => '', 'amort_inicial' => '', 'primer_mes' => '', 'anios' => '', 'meses' => '',
            'fecha_baja' => '', 'motivo_baja' => '', 'observaciones' => ''];
    }

    public function nuevo(): void
    {
        $this->eid();
        $this->f = $this->vacia();
        $this->editId = null;
        $this->editando = true;
        $this->reset('aviso', 'error', 'msg');
    }

    public function editar(int $id): void
    {
        $a = Activo::where('entidad_id', $this->eid())->findOrFail($id);
        $this->f = $this->vacia();
        foreach (array_keys($this->f) as $k) {
            $v = $a->{$k} ?? '';
            $this->f[$k] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (string) $v;
        }
        $this->f['meses'] = (string) $a->meses;
        $this->f['amort_inicial'] = $a->amort_inicial ? (string) $a->amort_inicial : '';
        $this->f['anios'] = (string) round($a->meses / 12, 2);
        $this->editId = $a->id;
        $this->editando = true;
        $this->reset('aviso', 'error', 'msg');
    }

    public function cerrarFicha(): void
    {
        $this->reset('editando', 'editId', 'f', 'aviso', 'error');
    }

    public function updatedF($valor, $clave): void
    {
        if ($clave === 'cuenta' && ($c = ActivoCuenta::where('entidad_id', $this->eid())->where('cuenta', trim((string) $valor))->first())) {
            $this->f['cuenta_nombre'] = (string) $c->nombre;
            $this->f['cuenta_gasto'] = (string) $c->cuenta_gasto;
            $this->f['cuenta_amort'] = (string) $c->cuenta_amort;
            $this->f['anios'] = (string) $c->anios;
            $this->f['meses'] = (string) (int) round($c->anios * 12);
        } elseif ($clave === 'anios') {
            $this->f['meses'] = $this->numero($valor) > 0 ? (string) (int) round($this->numero($valor) * 12) : '';
        } elseif ($clave === 'meses') {
            $this->f['anios'] = (int) $valor > 0 ? (string) round((int) $valor / 12, 2) : '';
        } elseif ($clave === 'fecha_adquisicion' && ($this->f['fecha_inicio'] ?? '') === '') {
            $this->f['fecha_inicio'] = (string) $valor;
        }
        $this->aviso = '';
    }

    protected function numero($v): float
    {
        $v = trim(str_replace([' ', '€'], '', (string) $v));
        if (str_contains($v, ',')) {
            $v = str_replace(',', '.', str_replace('.', '', $v));
        }

        return is_numeric($v) ? (float) $v : 0.0;
    }

    protected function siguienteCodigo(int $eid): int
    {
        return (int) Activo::withTrashed()->where('entidad_id', $eid)->max('codigo') + 1;
    }

    /** Lo que sale en el primer mes del cuadro con lo que hay escrito en la ficha, o '' si aún no se puede calcular. */
    public function previa(): string
    {
        $f = $this->f;
        $importe = $this->numero($f['importe'] ?? '');
        $meses = (int) ($f['meses'] ?? 0);
        if (! $importe || $meses < 1 || $meses > 1200 || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['fecha_inicio'] ?? '')) {
            return '';
        }
        $a = new Activo(['importe' => $importe, 'valor_residual' => $this->numero($f['valor_residual'] ?? ''), 'meses' => $meses, 'fecha_inicio' => $f['fecha_inicio'],
            'amort_inicial' => $this->numero($f['amort_inicial'] ?? ''), 'primer_mes' => ($f['primer_mes'] ?? '') ?: null]);
        $c = Amortizacion::cuadro($a);
        if (! $c) {
            return 'No queda nada por amortizar.';
        }
        $e = fn ($v) => number_format($v, 2, ',', '.').' €';
        $mm = fn ($k) => substr($k, 5).'/'.substr($k, 0, 4);

        return 'Cuota mensual: '.$e(Amortizacion::mensual($a->importe, $a->valor_residual, $meses)).'. Primer mes '.$mm(array_key_first($c)).': '.$e(reset($c))
            .'. Último mes '.$mm(array_key_last($c)).'. El cuadro suma '.$e(array_sum($c)).'.';
    }

    /** Nombres para el combo de empleado: el personal del cliente y los que ya tienen activos. [nombre => nombre] */
    public function empleadosCombo(): array
    {
        $eid = $this->eid();
        $n = ActivoEmpleado::where('entidad_id', $eid)->pluck('nombre')
            ->merge(Activo::where('entidad_id', $eid)->whereNotNull('empleado')->distinct()->pluck('empleado'))
            ->push($this->f['empleado'] ?? '')->filter()->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return ['' => '— No es nómina —'] + $n->combine($n)->all();
    }

    /** Guarda la ficha. Con avisos (posible duplicado…) pide confirmar y no impide. */
    public function guardar(bool $seguro = false): void
    {
        $eid = $this->eid();
        $this->error = '';
        $d = array_map(fn ($v) => trim((string) $v), $this->f);
        $importe = round($this->numero($d['importe']), 2);
        $meses = (int) $d['meses'];
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $falta = array_keys(array_filter(['cuenta' => $d['cuenta'] === '', 'fecha de adquisición' => ! $fecha($d['fecha_adquisicion']),
            'fecha de comienzo' => ! $fecha($d['fecha_inicio']), 'importe' => abs($importe) < 0.005, 'años o meses' => $meses < 1 || $meses > 1200,
            'proveedor o descripción' => $d['proveedor'].$d['descripcion'].$d['empleado'] === '']));
        if ($falta) {
            $this->error = 'Falta o no vale: '.implode(', ', $falta).'.';

            return;
        }
        $a = $this->editId ? Activo::where('entidad_id', $eid)->findOrFail($this->editId) : new Activo(['entidad_id' => $eid, 'origen' => 'factura', 'codigo' => $this->siguienteCodigo($eid)]);
        $datos = ['cuenta' => $d['cuenta'], 'cuenta_nombre' => $d['cuenta_nombre'] ?: null, 'cuenta_gasto' => $d['cuenta_gasto'] ?: null, 'cuenta_amort' => $d['cuenta_amort'] ?: null, 'cuenta_activacion' => $d['cuenta_activacion'] ?: null,
            'proveedor' => $d['proveedor'] ?: null, 'num_factura' => $d['num_factura'] ?: null, 'descripcion' => $d['descripcion'] ?: null, 'empleado' => $d['empleado'] ?: null,
            'fecha_adquisicion' => $d['fecha_adquisicion'], 'fecha_inicio' => $d['fecha_inicio'], 'importe' => $importe,
            'valor_residual' => round($this->numero($d['valor_residual']), 2), 'meses' => $meses,
            'amort_inicial' => round($this->numero($d['amort_inicial']), 2), 'primer_mes' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $d['primer_mes']) ? $d['primer_mes'] : null,
            'fecha_baja' => $fecha($d['fecha_baja']), 'motivo_baja' => $d['motivo_baja'] ?: null, 'observaciones' => $d['observaciones'] ?: null];
        $avisos = [];
        if ($d['fecha_inicio'] < $d['fecha_adquisicion']) {
            $avisos[] = 'empieza a amortizar antes de la fecha de adquisición';
        }
        if ($d['num_factura'] !== '' && Activo::where('entidad_id', $eid)->where('num_factura', $d['num_factura'])->when($a->id, fn ($q) => $q->where('id', '!=', $a->id))->exists()) {
            $avisos[] = 'ya hay un activo con la factura '.$d['num_factura'];
        }
        if (abs($datos['amort_inicial']) > abs($importe - $datos['valor_residual']) + 0.005) {
            $avisos[] = 'la amortización inicial es mayor que lo que hay que amortizar';
        }
        if ($datos['primer_mes'] && $datos['primer_mes'] < substr($d['fecha_inicio'], 0, 7)) {
            $avisos[] = 'el primer mes que se contabiliza es anterior al comienzo (no tendrá efecto)';
        }
        // El histórico importado lleva sus cuotas literales: si cambia lo que las determina, se recalculan
        $recalcula = $a->id && $a->cuotas && (abs($a->importe - $importe) >= 0.005 || $a->meses != $meses
            || $a->fecha_inicio->format('Y-m-d') !== $d['fecha_inicio'] || abs($a->valor_residual - $datos['valor_residual']) >= 0.005
            || abs($a->amort_inicial - $datos['amort_inicial']) >= 0.005);
        if ($recalcula) {
            $avisos[] = 'las cuotas importadas del Excel se sustituirán por las calculadas';
        }
        if ($avisos && ! $seguro) {
            $this->aviso = '¿Estás seguro? Mira que '.implode(' y ', $avisos).'.';

            return;
        }
        if ($recalcula) {
            $datos['cuotas'] = null;
        }
        $a->fill($datos + ['user_id' => auth()->id()])->save();
        $this->recordarCuenta($eid, $datos);
        $this->cerrarFicha();
        $this->msg = '✓ Activo guardado.';
        $this->delMayor = array_values(array_filter($this->delMayor, fn ($l) => ! (abs($l['importe'] - $importe) < 0.005 && $l['cuenta'] === $datos['cuenta'])));
    }

    /** La primera vez que se usa una cuenta queda apuntada con sus años y cuentas, para proponerlos después. */
    protected function recordarCuenta(int $eid, array $d): void
    {
        ActivoCuenta::firstOrCreate(['entidad_id' => $eid, 'cuenta' => $d['cuenta']], ['nombre' => $d['cuenta_nombre'], 'anios' => round($d['meses'] / 12, 2),
            'cuenta_gasto' => $d['cuenta_gasto'], 'cuenta_amort' => $d['cuenta_amort']]);
    }

    public function borrar(int $id): void
    {
        Activo::where('entidad_id', $this->eid())->findOrFail($id)->delete();
        $this->msg = '✓ Activo borrado.';
        $this->ver = null;
    }

    // ---------------------------------------------------------------- Importar histórico y personal

    public function updatedFicheroAmort(): void
    {
        $eid = $this->eid();
        $this->reset('msg', 'error');
        $f = $this->ficheroAmort;
        if (! $f) {
            return;
        }
        try {
            abort_unless(preg_match('/\.xls[xm]$/i', $f->getClientOriginalName()), 422, 'Tiene que ser el Excel de amortización (.xlsx o .xlsm).');
            @set_time_limit(300);
            @ini_set('memory_limit', '768M');
            $filas = ActivosFicheros::amortizacion($f->getRealPath());
            abort_unless($filas, 422, 'No he encontrado ningún activo en la hoja Amortizacion.');
            DB::transaction(function () use ($eid, $filas) {
                Activo::withTrashed()->where('entidad_id', $eid)->where('origen', 'importado')->forceDelete();
                $porCuenta = [];
                foreach ($filas as $x) {
                    Activo::create($x + ['entidad_id' => $eid, 'user_id' => auth()->id()]);
                    $porCuenta[$x['cuenta']] = $x;   // la última fila manda (años actuales)
                }
                foreach ($porCuenta as $cta => $x) {
                    ActivoCuenta::firstOrCreate(['entidad_id' => $eid, 'cuenta' => (string) $cta], ['nombre' => $x['cuenta_nombre'], 'anios' => round($x['meses'] / 12, 2), 'cuenta_gasto' => $x['cuenta_gasto']]);
                }
            });
            $propios = Activo::where('entidad_id', $eid)->where('origen', '!=', 'importado')->count();
            $this->msg = '✓ Importados '.count($filas).' activos del Excel (sustituyen a los importados antes).'
                .($propios ? " Ojo: hay además $propios dados de alta aquí; comprueba que no estén repetidos en el Excel." : '');
            $this->cargarAjustes();
        } catch (\Throwable $e) {
            $this->error = 'No se ha podido importar: '.$e->getMessage();
        } finally {
            @unlink($f->getRealPath());
            $this->ficheroAmort = null;
        }
    }

    public function updatedFicheroPersonal(): void
    {
        $eid = $this->eid();
        $this->reset('msg', 'error');
        $f = $this->ficheroPersonal;
        if (! $f) {
            return;
        }
        try {
            $p = ActivosFicheros::personal($f->getRealPath());
            DB::transaction(function () use ($eid, $p) {
                ActivoEmpleado::where('entidad_id', $eid)->delete();
                foreach ($p['empleados'] as $e) {
                    ActivoEmpleado::create($e + ['entidad_id' => $eid]);
                }
                foreach ($p['cuentas'] as $cta => $nombre) {
                    ActivoCuenta::firstOrCreate(['entidad_id' => $eid, 'cuenta' => (string) $cta], ['nombre' => $nombre, 'anios' => 3, 'cuenta_gasto' => '680001']);
                }
            });
            $this->msg = '✓ Personal cargado: '.count($p['empleados']).' empleados.';
            $this->cargarAjustes();
        } catch (\Throwable $e) {
            $this->error = 'No se ha podido leer: '.$e->getMessage();
        } finally {
            @unlink($f->getRealPath());
            $this->ficheroPersonal = null;
        }
    }

    // ---------------------------------------------------------------- Nómina del mes

    public function updatedNomMes(): void
    {
        $this->reset('nomina', 'nomConfirmar', 'msg', 'error', 'asientoNomina');
    }

    protected function periodoNomina(): string
    {
        $m = max(1, min(12, $this->nomMes));

        return sprintf('%d-%02d', Anio::paraMes($m), $m);
    }

    public function updatedFicheroNomina(): void
    {
        $eid = $this->eid();
        $this->reset('msg', 'error', 'nomina', 'nomConfirmar', 'asientoNomina');
        $f = $this->ficheroNomina;
        if (! $f) {
            return;
        }
        try {
            abort_unless(preg_match('/\.xlsx?$/i', $f->getClientOriginalName()), 422, 'Tiene que ser el Excel de nóminas (.XLS o .xlsx).');
            if (preg_match('/^(0[1-9]|1[0-2])[ _.-]/', $f->getClientOriginalName(), $m) && (int) $m[1] !== $this->nomMes) {
                $this->error = '⚠️ El nombre del fichero empieza por '.$m[1].' y has elegido el mes '.sprintf('%02d', $this->nomMes).': compruébalo antes de dar de alta.';
            }
            $this->nomina = $this->preparar($eid, ActivosFicheros::nomina($f->getRealPath()));
            try {
                $this->asientoNomina = ActivosFicheros::asientoNomina($f->getRealPath(), $this->nomMes, (int) substr($this->periodoNomina(), 0, 4));
            } catch (\Throwable $e) {
                $this->asientoNomina = ['lineas' => [], 'nota' => $e instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $e->getMessage() : 'formato no reconocido'];
            }
        } catch (\Throwable $e) {
            $this->error = 'No se ha podido leer la nómina: '.$e->getMessage();
        } finally {
            @unlink($f->getRealPath());
            $this->ficheroNomina = null;
        }
    }

    protected function preparar(int $eid, array $nom): array
    {
        $cuentas = ActivoCuenta::where('entidad_id', $eid)->get()->keyBy('cuenta');
        $lineas = $sin = [];
        $empleados = ActivoEmpleado::where('entidad_id', $eid)->where('activar', true)->orderBy('id')->get();
        abort_unless($empleados->isNotEmpty(), 422, 'Primero di quién se activa y en qué porcentaje (pestaña «Cuentas y personal»).');
        foreach ($empleados as $e) {
            $n = $nom[ActivosFicheros::norma($e->nombre)] ?? null;
            if (! $n) {
                $sin[] = $e->nombre;
                continue;
            }
            foreach ($e->reparto as $cta => $pct) {
                $c = $cuentas[(string) $cta] ?? null;
                $importe = round($n['devengado'] * $pct / 100 + $n['ssocial'] * $pct / 100, 2);
                if (abs($importe) < 0.005) {
                    continue;
                }
                $meses = (int) round(($c->anios ?? 3) * 12);
                $lineas[] = ['empleado' => $e->nombre, 'cuenta' => (string) $cta, 'cuenta_nombre' => $c->nombre ?? null, 'cuenta_gasto' => ($c->cuenta_gasto ?? null) ?: '680001',
                    'cuenta_amort' => $c->cuenta_amort ?? null, 'porcentaje' => (float) $pct, 'bruto' => $n['devengado'], 'ssocial' => $n['ssocial'], 'importe' => $importe,
                    'meses' => $meses, 'mensual' => Amortizacion::mensual($importe, 0, $meses)];
            }
        }

        return ['periodo' => $this->periodoNomina(), 'lineas' => $lineas, 'sin' => $sin, 'total' => round(array_sum(array_column($lineas, 'importe')), 2),
            'mensual' => round(array_sum(array_column($lineas, 'mensual')), 2), 'en_nomina' => count($nom)];
    }

    protected function yaActivada(int $eid, string $periodo)
    {
        return Activo::where('entidad_id', $eid)->where('nomina_periodo', $periodo);
    }

    /** $modo: '' (pide confirmación si el mes ya está) | 'sustituir' | 'sumar'. */
    public function altaNomina(string $modo = ''): void
    {
        $eid = $this->eid();
        if (empty($this->nomina['lineas'])) {
            return;
        }
        $per = $this->nomina['periodo'];
        if ($modo === '' && $this->yaActivada($eid, $per)->exists()) {
            $this->nomConfirmar = true;

            return;
        }
        $ini = Carbon::parse($per.'-01');
        DB::transaction(function () use ($eid, $per, $ini, $modo) {
            if ($modo === 'sustituir') {
                $this->yaActivada($eid, $per)->get()->each->delete();
            }
            $codigo = $this->siguienteCodigo($eid);
            $codigos = [];
            foreach ($this->nomina['lineas'] as $l) {
                $codigos[$l['empleado']] ??= $codigo++;
                Activo::create(['entidad_id' => $eid, 'origen' => 'nomina', 'codigo' => $codigos[$l['empleado']], 'nomina_periodo' => $per,
                    'fecha_adquisicion' => $ini->copy()->day(28)->toDateString(), 'fecha_inicio' => $ini->copy()->addMonthNoOverflow()->toDateString(),
                    'user_id' => auth()->id()] + collect($l)->except('mensual')->all());
            }
        });
        $this->msg = '✓ Dadas de alta '.count($this->nomina['lineas']).' activaciones de '.Carbon::parse($per.'-01')->format('m/Y').'. Empiezan a amortizar el mes siguiente.';
        $this->reset('nomina', 'nomConfirmar', 'error');
    }

    // ---------------------------------------------------------------- Desde el mayor

    public function leerMayor(): void
    {
        $eid = $this->eid();
        $this->reset('msg', 'error', 'delMayor', 'mayorLeido');
        $mayor = FicherosBase::ultimo($eid, 'mayor');
        if (! $mayor) {
            $this->error = 'Falta el mayor de esta empresa: súbelo arriba.';

            return;
        }
        @set_time_limit(300);
        @ini_set('memory_limit', '768M');
        try {
            $m = MayorLector::porPrefijo($mayor['ruta'], ['20', '21', '40', '41']);
        } catch (\Throwable $e) {
            $this->error = 'No se ha podido leer el mayor: '.$e->getMessage();

            return;
        }
        $nombres = [];
        foreach ($m['filas'] as $f) {
            $nombres[$f['cuenta']] = $f['nombre'];
        }
        $activos = Activo::where('entidad_id', $eid)->get(['cuenta', 'importe', 'fecha_adquisicion']);
        $porMes = [];
        $sueltos = [];
        foreach ($activos as $a) {
            $porMes[$a->cuenta.'|'.$a->fecha_adquisicion->format('Y-m')] = ($porMes[$a->cuenta.'|'.$a->fecha_adquisicion->format('Y-m')] ?? 0) + $a->importe;
            $k = $a->cuenta.'|'.number_format($a->importe, 2, '.', '');
            $sueltos[$k] = ($sueltos[$k] ?? 0) + 1;
        }
        foreach ($m['filas'] as $f) {
            if (! preg_match('/^2[01]/', $f['cuenta']) || $f['debe'] <= 0 || preg_match('/apertura|cierre/iu', $f['comentario'])) {
                continue;
            }
            $k = $f['cuenta'].'|'.number_format($f['debe'], 2, '.', '');
            if (($sueltos[$k] ?? 0) > 0) {
                $sueltos[$k]--;
                continue;
            }
            // El asiento mensual de activación de nóminas va en un solo apunte por cuenta: se compara con la suma del mes
            if (abs(($porMes[$f['cuenta'].'|'.substr((string) $f['fecha'], 0, 7)] ?? 0) - $f['debe']) < 0.05) {
                continue;
            }
            $this->delMayor[] = ['fecha' => $f['fecha'], 'asiento' => $f['asiento'], 'cuenta' => $f['cuenta'], 'cuenta_nombre' => $f['nombre'],
                'proveedor' => $nombres[$f['contra']] ?? '', 'num_factura' => $f['factura'], 'comentario' => $f['comentario'], 'importe' => $f['debe']];
        }
        $this->mayorLeido = true;
    }

    public function activarDelMayor(int $i): void
    {
        $l = $this->delMayor[$i] ?? null;
        if (! $l) {
            return;
        }
        $this->nuevo();
        $this->f['cuenta'] = $l['cuenta'];
        $this->updatedF($l['cuenta'], 'cuenta');
        $this->f['cuenta_nombre'] = $this->f['cuenta_nombre'] ?: (string) $l['cuenta_nombre'];
        foreach (['proveedor' => 'proveedor', 'num_factura' => 'num_factura', 'descripcion' => 'comentario'] as $k => $o) {
            $this->f[$k] = (string) $l[$o];
        }
        $this->f['fecha_adquisicion'] = $this->f['fecha_inicio'] = (string) $l['fecha'];
        $this->f['importe'] = number_format($l['importe'], 2, ',', '');
    }

    // ---------------------------------------------------------------- Cuentas y personal

    protected function cargarAjustes(): void
    {
        if (! $this->entidadId) {
            $this->cuentas = $this->empleados = [];

            return;
        }
        $this->cuentas = ActivoCuenta::where('entidad_id', $this->entidadId)->orderBy('cuenta')->get()
            ->map(fn ($c) => ['id' => $c->id, 'cuenta' => $c->cuenta, 'nombre' => (string) $c->nombre, 'anios' => (string) $c->anios, 'cuenta_gasto' => (string) $c->cuenta_gasto, 'cuenta_amort' => (string) $c->cuenta_amort, 'cuenta_activacion' => (string) $c->cuenta_activacion])->all();
        $this->empleados = ActivoEmpleado::where('entidad_id', $this->entidadId)->orderBy('nombre')->get()
            ->map(fn ($e) => ['id' => $e->id, 'codigo' => (string) $e->codigo, 'nombre' => $e->nombre, 'activar' => $e->activar,
                'reparto' => collect($e->reparto)->mapWithKeys(fn ($v, $k) => ['c'.$k => (string) $v])->all()])->all();
    }

    public function nuevaCuenta(): void
    {
        $this->cuentas[] = ['id' => null, 'cuenta' => '', 'nombre' => '', 'anios' => '3', 'cuenta_gasto' => '', 'cuenta_amort' => '', 'cuenta_activacion' => ''];
    }

    public function nuevoEmpleado(): void
    {
        $this->empleados[] = ['id' => null, 'codigo' => '', 'nombre' => '', 'activar' => true, 'reparto' => []];
    }

    public function quitarFila(string $lista, int $i): void
    {
        if (in_array($lista, ['cuentas', 'empleados'], true)) {
            array_splice($this->{$lista}, $i, 1);
        }
    }

    public function guardarAjustes(): void
    {
        $eid = $this->eid();
        $this->reset('msg', 'error');
        $avisos = [];
        DB::transaction(function () use ($eid, &$avisos) {
            $quedan = [];
            foreach ($this->cuentas as $c) {
                if (trim($c['cuenta']) === '') {
                    continue;
                }
                $m = ActivoCuenta::updateOrCreate(['entidad_id' => $eid, 'cuenta' => trim($c['cuenta'])], ['nombre' => trim($c['nombre']) ?: null,
                    'anios' => $this->numero($c['anios']) ?: 3, 'cuenta_gasto' => trim($c['cuenta_gasto']) ?: null, 'cuenta_amort' => trim($c['cuenta_amort']) ?: null,
                    'cuenta_activacion' => trim($c['cuenta_activacion'] ?? '') ?: null]);
                $quedan[] = $m->id;
                // Las cuentas contables se completan en los activos que aún no las tienen
                foreach (['cuenta_gasto', 'cuenta_amort'] as $k) {
                    if ($m->$k) {
                        Activo::where('entidad_id', $eid)->where('cuenta', $m->cuenta)->whereNull($k)->update([$k => $m->$k]);
                    }
                }
            }
            ActivoCuenta::where('entidad_id', $eid)->whereNotIn('id', $quedan ?: [0])->delete();
            $quedan = [];
            foreach ($this->empleados as $e) {
                if (trim($e['nombre']) === '') {
                    continue;
                }
                $reparto = [];
                foreach ($e['reparto'] ?? [] as $k => $v) {
                    if ($this->numero($v) > 0) {
                        $reparto[ltrim($k, 'c')] = $this->numero($v);
                    }
                }
                if (array_sum($reparto) > 100.001) {
                    $avisos[] = trim($e['nombre']).' suma más del 100 %';
                }
                $m = ($e['id'] ? ActivoEmpleado::where('entidad_id', $eid)->find($e['id']) : null) ?? new ActivoEmpleado(['entidad_id' => $eid]);
                $m->fill(['codigo' => trim($e['codigo']) ?: null, 'nombre' => trim($e['nombre']), 'activar' => (bool) $e['activar'], 'reparto' => $reparto])->save();
                $quedan[] = $m->id;
            }
            ActivoEmpleado::where('entidad_id', $eid)->whereNotIn('id', $quedan ?: [0])->delete();
        });
        $this->cargarAjustes();
        $this->msg = '✓ Guardado.'.($avisos ? ' Ojo: '.implode('; ', $avisos).'.' : '');
    }

    // ---------------------------------------------------------------- Mes y exportación

    protected function periodoValido(): string
    {
        return preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $this->periodo) ? $this->periodo : sprintf('%d-%02d', Anio::defecto(), Anio::mesDefecto());
    }

    /** Dotación del mes por cuenta de inmovilizado, con las cuentas del asiento (gasto al Debe, amortización acumulada al Haber). */
    protected function resumenMes($activos, string $periodo): array
    {
        $out = [];
        $fichas = ActivoCuenta::where('entidad_id', $this->eid())->get()->keyBy('cuenta');
        foreach ($activos as $a) {
            $s = Amortizacion::situacion($a, $periodo);
            if (abs($s['cuota']) < 0.005) {
                continue;
            }
            // Si el activo no trae sus cuentas, valen las de «Cuentas y personal»
            $gasto = $a->cuenta_gasto ?: ($fichas[$a->cuenta]->cuenta_gasto ?? null);
            $amort = $a->cuenta_amort ?: ($fichas[$a->cuenta]->cuenta_amort ?? null);
            $k = $a->cuenta.'|'.$gasto.'|'.$amort;
            $out[$k] ??= ['cuenta' => $a->cuenta, 'nombre' => $a->cuenta_nombre, 'gasto' => $gasto, 'amort' => $amort, 'n' => 0, 'cuota' => 0.0];
            $out[$k]['n']++;
            $out[$k]['cuota'] = round($out[$k]['cuota'] + $s['cuota'], 2);
        }
        ksort($out);

        return array_values($out);
    }

    /** El asiento del mes como se teclea en SAGE: una línea al Debe por cada cuenta de gasto y una al Haber por cada amortización acumulada. */
    protected function asiento(array $resumen): array
    {
        $debe = $haber = [];
        foreach ($resumen as $x) {
            $g = (string) $x['gasto'];
            $debe[$g] ??= ['cuenta' => $g, 'concepto' => 'Dotación a la amortización', 'debe' => 0.0, 'haber' => 0.0];
            $debe[$g]['debe'] = round($debe[$g]['debe'] + $x['cuota'], 2);
            $h = $x['amort'] ?: '?'.$x['cuenta'];
            $haber[$h] ??= ['cuenta' => (string) $x['amort'], 'concepto' => 'Amortización acumulada de '.trim($x['cuenta'].' '.$x['nombre']), 'debe' => 0.0, 'haber' => 0.0];
            $haber[$h]['haber'] = round($haber[$h]['haber'] + $x['cuota'], 2);
        }
        ksort($debe);

        return array_merge(array_values($debe), array_values($haber));
    }

    /**
     * Asiento de activación del mes: lo adquirido ese mes, al Debe en su cuenta de inmovilizado y al Haber en la de activación (730… en
     * las nóminas, por cuenta de inmovilizado; o la que se ponga en el activo). Las facturas sin contrapartida se dan por contabilizadas
     * contra el proveedor y solo se cuentan aparte.
     *
     * @return array{lineas: array, sin: int, sin_importe: float}
     */
    protected function activacion($activos, string $periodo): array
    {
        $fichas = ActivoCuenta::where('entidad_id', $this->eid())->get()->keyBy('cuenta');
        $debe = $haber = [];
        $sin = 0;
        $sinImporte = 0.0;
        foreach ($activos as $a) {
            if ($a->fecha_adquisicion->format('Y-m') !== $periodo) {
                continue;
            }
            $nomina = $a->origen === 'nomina' || $a->empleado;
            $contra = (string) ($a->cuenta_activacion ?: ($nomina ? ($fichas[$a->cuenta]->cuenta_activacion ?? '') : ''));
            if (! $nomina && $contra === '') {
                $sin++;
                $sinImporte = round($sinImporte + $a->importe, 2);
                continue;
            }
            $nombre = trim($a->cuenta.' '.$a->cuenta_nombre);
            $debe[$a->cuenta] ??= ['cuenta' => (string) $a->cuenta, 'concepto' => 'Activación '.($a->cuenta_nombre ?: $a->cuenta), 'debe' => 0.0, 'haber' => 0.0];
            $debe[$a->cuenta]['debe'] = round($debe[$a->cuenta]['debe'] + $a->importe, 2);
            $k = $contra.'|'.$a->cuenta;
            $haber[$k] ??= ['cuenta' => $contra, 'concepto' => 'Activación de '.$nombre, 'debe' => 0.0, 'haber' => 0.0];
            $haber[$k]['haber'] = round($haber[$k]['haber'] + $a->importe, 2);
        }
        ksort($debe);
        ksort($haber);

        return ['lineas' => array_merge(array_values($debe), array_values($haber)), 'sin' => $sin, 'sin_importe' => $sinImporte];
    }

    public function exportar()
    {
        $eid = $this->eid();
        @ini_set('memory_limit', '768M');
        $per = $this->periodoValido();
        $anio = (int) substr($per, 0, 4);
        $activos = Activo::where('entidad_id', $eid)->orderBy('fecha_adquisicion')->orderBy('codigo')->orderBy('id')->get();
        abort_unless($activos->isNotEmpty(), 422, 'No hay activos');
        $meses = array_map(fn ($m) => sprintf('%d-%02d', $anio, $m), range(1, 12));
        $cab = ['sID', 'Origen', 'Proveedor / empleado', 'Nº factura', 'Descripción', 'Cuenta', 'Nombre cuenta', 'Cta. gasto', 'Cta. amort. acum.',
            'Adquisición', 'Comienzo', 'Baja', 'Importe', 'Años', 'Cuota mensual', 'Amort. hasta '.($anio - 1)];
        foreach (['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'] as $n) {
            $cab[] = $n.'-'.substr((string) $anio, 2);
        }
        array_push($cab, 'Total '.$anio, 'Acumulado a 31/12', 'Pendiente a 31/12');
        $filas = [$cab];
        $fx = fn ($d) => $d ? \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel($d->format('Y-m-d')) : null;
        foreach ($activos as $a) {
            $s = Amortizacion::situacion($a, $anio.'-12');
            $antes = round($a->amort_inicial + array_sum(array_filter($s['cuadro'], fn ($k) => $k < $meses[0], ARRAY_FILTER_USE_KEY)), 2);
            $delAnio = array_map(fn ($k) => $s['cuadro'][$k] ?? null, $meses);
            $filas[] = array_merge([$a->codigo, $a->origen, $a->empleado ?: $a->proveedor, $a->num_factura, $a->descripcion, $a->cuenta, $a->cuenta_nombre, $a->cuenta_gasto, $a->cuenta_amort,
                $fx($a->fecha_adquisicion), $fx($a->fecha_inicio), $fx($a->fecha_baja), $a->importe, round($a->meses / 12, 2),
                Amortizacion::mensual($a->importe, $a->valor_residual, $a->meses), $antes], $delAnio, [round(array_sum($delAnio), 2), $s['acumulado'], $s['pendiente']]);
        }
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $h = $libro->getActiveSheet()->setTitle('Amortizacion');
        $h->fromArray($filas, null, 'A1', true);
        $n = count($filas);
        $col = fn (int $i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        $ult = $col(count($cab));
        $h->getStyle("J2:L$n")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $h->getStyle("M2:M$n")->getNumberFormat()->setFormatCode('#,##0.00');
        $h->getStyle("O2:$ult".($n + 1))->getNumberFormat()->setFormatCode('#,##0.00');
        foreach ([13, ...range(16, count($cab))] as $i) {
            $h->setCellValue($col($i).($n + 1), '=SUBTOTAL(9,'.$col($i).'2:'.$col($i)."$n)");
        }
        $h->getStyle("A1:{$ult}1")->getFont()->setBold(true);
        $h->getStyle('A'.($n + 1).":$ult".($n + 1))->getFont()->setBold(true);
        $h->setAutoFilter("A1:$ult$n");
        $h->freezePane('D2');
        foreach (range(1, count($cab)) as $i) {
            $h->getColumnDimension($col($i))->setWidth(in_array($i, [3, 5]) ? 34 : 13);
        }
        $r = $libro->createSheet()->setTitle('Asiento '.substr($per, 5).'-'.$anio);
        $res = [['Cuenta', 'Concepto', 'Debe', 'Haber']];
        foreach ($this->asiento($this->resumenMes($activos, $per)) as $x) {
            $res[] = [$x['cuenta'] ?: 'SIN CUENTA', $x['concepto'], $x['debe'] ?: null, $x['haber'] ?: null];
        }
        $m = count($res);
        $res[] = ['Total', null, "=SUM(C2:C$m)", "=SUM(D2:D$m)"];
        $r->fromArray($res, null, 'A1', true);
        $r->getStyle('A1:D1')->getFont()->setBold(true);
        $r->getStyle('A'.($m + 1).':D'.($m + 1))->getFont()->setBold(true);
        $r->getStyle('C2:D'.($m + 1))->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (['A' => 14, 'B' => 62, 'C' => 16, 'D' => 16] as $c => $w) {
            $r->getColumnDimension($c)->setWidth($w);
        }
        $ac = $libro->createSheet()->setTitle('Activacion '.substr($per, 5).'-'.$anio);
        $res = [['Cuenta', 'Concepto', 'Debe', 'Haber']];
        foreach ($this->activacion($activos, $per)['lineas'] as $x) {
            $res[] = [$x['cuenta'] ?: 'SIN CUENTA', $x['concepto'], $x['debe'] ?: null, $x['haber'] ?: null];
        }
        $m = count($res);
        if ($m > 1) {
            $res[] = ['Total', null, "=SUM(C2:C$m)", "=SUM(D2:D$m)"];
        }
        $ac->fromArray($res, null, 'A1', true);
        $ac->getStyle('A1:D1')->getFont()->setBold(true);
        $ac->getStyle('C2:D'.($m + 1))->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (['A' => 14, 'B' => 62, 'C' => 16, 'D' => 16] as $c => $w) {
            $ac->getColumnDimension($c)->setWidth($w);
        }
        $libro->setActiveSheetIndex(0);
        $e = $this->empresas()->firstWhere('id', $eid);
        $nombre = 'Amortizacion_'.preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($e->alias ?: $e->entidad)).'_'.$per.'.xlsx';

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save('php://output'), $nombre);
    }

    public function render()
    {
        $empresas = $this->empresas();
        $e = $this->entidadId ? $empresas->firstWhere('id', (int) $this->entidadId) : null;
        $per = $this->periodoValido();
        $todos = $e ? Activo::where('entidad_id', $e->id)->orderByDesc('fecha_adquisicion')->orderByDesc('id')->get() : collect();
        $sit = [];
        foreach ($todos as $a) {
            $sit[$a->id] = Amortizacion::situacion($a, $per);
        }
        $q = mb_strtolower(trim($this->buscar));
        $filtrados = $todos->filter(fn ($a) => ($this->filtroCuenta === '' || $a->cuenta === $this->filtroCuenta)
            && match ($this->filtroEstado) {
                'vivos' => ! $a->fecha_baja && ($sit[$a->id]['fin'] ?? '') >= $per,
                'amortizados' => ! $a->fecha_baja && ($sit[$a->id]['fin'] ?? '') < $per,
                'baja' => (bool) $a->fecha_baja,
                default => true,
            }
            && ($q === '' || str_contains(mb_strtolower($a->codigo.' '.$a->proveedor.' '.$a->empleado.' '.$a->num_factura.' '.$a->descripcion.' '.$a->cuenta.' '.$a->cuenta_nombre), $q)))->values();
        $totales = ['importe' => 0.0, 'cuota' => 0.0, 'acumulado' => 0.0, 'pendiente' => 0.0];
        $porMes = [];
        $totales['control'] = 0.0;
        foreach ($filtrados as $a) {
            // Control (como en el Excel): lo del cuadro más la inicial, menos lo que hay que amortizar; 0 = cuadra
            $sit[$a->id]['control'] = $a->fecha_baja ? 0.0 : round($a->amort_inicial + array_sum($sit[$a->id]['cuadro']) - ($a->importe - $a->valor_residual), 2) + 0.0;
            $totales['control'] += $sit[$a->id]['control'];
            foreach ($sit[$a->id]['cuadro'] as $k => $v) {
                $porMes[$k] = ($porMes[$k] ?? 0) + $v;
            }
            $totales['importe'] += $a->importe;
            foreach (['cuota', 'acumulado', 'pendiente'] as $k) {
                $totales[$k] += $sit[$a->id][$k];
            }
        }

        return view('livewire.contabilidad.activos', [
            'periodos' => $cols = $e && $this->vista === 'activos' ? $this->periodos($filtrados, $sit) : [],
            'ancla' => $cols ? $this->ancla($cols) : null,
            'porMes' => $porMes,
            'empresas' => $empresas->mapWithKeys(fn ($x) => [$x->id => $x->entidad]),
            'e' => $e, 'per' => $per, 'sit' => $sit, 'hay' => $todos->count(),
            'filtrados' => $filtrados, 'totales' => $totales,
            'cuentasFiltro' => $todos->pluck('cuenta_nombre', 'cuenta')->sortKeys(),
            'resumen' => $resumen = $this->vista === 'mes' && $e ? $this->resumenMes($todos, $per) : [],
            'asiento' => $this->asiento($resumen),
            'activacion' => $this->vista === 'mes' && $e ? $this->activacion($todos, $per) : ['lineas' => [], 'sin' => 0, 'sin_importe' => 0.0],
            'detalleMes' => $this->vista === 'mes' ? $todos->filter(fn ($a) => abs($sit[$a->id]['cuota']) >= 0.005)->values() : collect(),
            'yaNomina' => $e && ! empty($this->nomina) ? $this->yaActivada($e->id, $this->nomina['periodo'])->count() : 0,
        ]);
    }
}
