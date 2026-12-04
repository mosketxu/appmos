<?php

namespace App\Http\Livewire\Contabilidad;

use App\Http\Livewire\Concerns\EjecutaEnPcs;
use App\Models\Entidad;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Support\ColaTareas;
use App\Support\EnvioFacturas;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Pantalla para lanzar, desde Appmos, FacturacionPDFyMail/procesar_facturas.py
 * (parte PDF+correo de Suma y Balerga). Suma y Balerga son procesos
 * independientes: cada uno se procesa y se envía por separado, nunca juntos.
 *
 * Pedido explícito del usuario (2026-09-17): en vez de depender de lo que
 * haya quedado en la carpeta <Cliente>\Entrada (no se sabe a simple vista
 * qué archivo se está procesando), el archivo se SUBE desde el navegador. Y
 * en vez de un único "procesar y enviar", son DOS fases distintas y
 * explícitas: 1) Separar PDFs (sin tocar el correo en absoluto) y 2) Enviar
 * correos (acción aparte, solo disponible tras la fase 1).
 *
 * El propio procesar_facturas.py ARCHIVA (mueve) el fichero de entrada al
 * terminar -- incluso en modo --no-mail -- así que cada fase usa una copia
 * fresca del PDF subido dentro de <Cliente>\Entrada; el original subido se
 * guarda aparte (disco 'local' privado de Appmos) para poder repetirlo en la
 * Fase 2 sin tener que volver a subirlo.
 */
class FacturacionPdf extends Component
{
    use EjecutaEnPcs;
    use WithFileUploads;

    // Web (VPS): Suma/Balerga los hace un PC trabajador con su OneDrive (cola de tareas, trait EjecutaEnPcs, 3-oct-2026).
    protected string $grupoPc = 'facturacion';

    protected bool $ultimoOk = false;

    /** Esta pantalla no guarda estado de PC: no hay nada que recargar cuando llega. */
    protected function recargarEstado(): void
    {
    }

    /** Fichero subido por cliente, mientras está en el formulario (antes de separarPdf). */
    public array $archivo = [];

    /**
     * Estado por cliente: ['fase' => 'vacio'|'separado'|'enviado',
     * 'nombreOriginal' => ..., 'rutaMaster' => ruta absoluta de la copia
     * privada guardada en Appmos].
     */
    public array $estado = [];

    public string $salida = '';

    /**
     * Salida de la última ejecución de cada cliente (Suma/Balerga), que se
     * enseña a la derecha de su tarjeta nada más ejecutar (2026-09-29). La
     * caja "Salida" del final sigue teniendo el historial completo.
     */
    public array $salidaCliente = [];

    /**
     * Carpeta de resultados de la última ejecución de cada cliente, para
     * enseñar el enlace igual que en Procesos FIQ (ver
     * Contabilidad\Procesos::$resultados). Forma:
     * ['Suma' => [['ruta' => 'E:\\...\\2026-09', 'url' => 'file:///E:/...'], ...]].
     */
    public array $resultados = [];

    /** Destinatarios cargados por cliente (ver cargarDestinatarios). */
    public array $destinatarios = [];

    /** Cambios de destinatarios aún sin guardar en el Excel: [cliente => [fila => ['cliente', 'mail'?, 'enviar'?, 'orig']]]. */
    public array $cambios = [];

    /** Envío real armado (2 pasos): [cliente => hora en que se pulsó el primer botón]. El segundo clic, en menos de 2 minutos, envía. */
    public array $envioArmado = [];

    /** Avisos del lote revisados por el usuario: [cliente => carpeta del lote validada]. Sin esto no se puede enviar (1-nov-2026). */
    public array $avisosValidados = [];

    /** Solo los clientes con factura en el último lote separado: [cliente => bool]. */
    public array $soloLote = [];

    /** Enseñar también los clientes con Estado (baja, inactivo, liquidada...): [cliente => bool]. */
    public array $verInactivas = [];

    /** Filtro de la lista de destinatarios por cliente: 'todos' | 'si' | 'no'. */
    public array $filtroEnviar = [];

    /**
     * Separador genérico (separar_generico.py): PDF de facturas de cualquier
     * proveedor, normalmente escaneado/fotografiado (OCR). Sin correo y sin
     * OneDrive, así que también funciona en el VPS (ver
     * config/contabilidad.php 'generico_*'). Fases: 'vacio' -> 'analizado'
     * (tabla editable página -> número/proveedor) -> 'generado' (.zip
     * descargable).
     *
     * 2026-09-29: admite VARIOS ficheros (PDF o imágenes, que se pasan a PDF):
     * sirve tanto para partir un PDF con muchas facturas como para renombrar
     * un montón de facturas sueltas (proveedor + número delante del nombre
     * original). El navegador los sube de uno en uno a $nuevoArchivoGenerico
     * (así no hay tope de tamaño total por petición) y cada uno se guarda al
     * momento en $archivosGenerico.
     */
    public $nuevoArchivoGenerico = null;

    /** Ficheros ya subidos del lote: [['nombre' => original, 'ruta' => absoluta], ...]. */
    #[Locked]
    public array $archivosGenerico = [];

    /** Poner el nombre del archivo original detrás del nuevo nombre (por defecto sí con varios ficheros). */
    public bool $genericoNombreOriginal = false;

    /** Vista previa del nombre final de cada PDF: [pagina => 'Nombre.pdf' | '↑ mismo PDF'] (separar_generico.py nombres, 1-nov-2026). */
    public array $genericoNombres = [];

    /** Genérico → un solo correo con todos los PDF generados (1-nov-2026, Sunbelt). Destinatario por defecto: email de administración de la entidad. */
    public bool $genMailAbierto = false;
    public string $genMailPara = '';
    public string $genMailCc = '';
    public string $genMailAsunto = '';
    public string $genMailTexto = '';
    public int $genMailArmado = 0;
    public string $genMailMsg = '';

    /** Formato del nombre: 'proveedor' (Proveedor Fra 123 - original) | 'numero' (26 00014 nombre original, facturas emitidas). Se recuerda por cliente. */
    public string $genericoFormato = 'proveedor';

    /** «No mover»: en la carpeta del usuario los originales se quedan donde están (no van a «originales»); vale para todos los marcados. */
    public bool $genericoNoMover = false;

    /** Cliente de Facturas OCR al que pasar lo generado (vacío = ninguno). */
    public string $genericoOcr = '';
    public string $avisoOcr = '';

    /** Proceso que se ve en pantalla: 'Suma' | 'Balerga' | 'Generico' (botones junto al título). */
    public string $proceso = 'Suma';

    /** Rutas del PDF subido y del .zip: bloqueado para que el navegador no pueda cambiarlas. */
    #[Locked]
    public array $generico = [];

    /**
     * Genérico: a quién van las facturas ("Nombre (NIF)" de Entidades, o
     * texto libre). Se pasa al script para que nunca lo proponga como
     * proveedor. Se recuerda en la sesión.
     */
    public string $genericoCliente = '';

    /** De dónde ha salido el cliente propuesto solo ("la carpeta «Sunbelt 2026»"); '' si lo ha puesto Alex. */
    public string $genericoClienteOrigen = '';

    /** Tabla editable: una fila por página [pagina, numero, proveedor, tipo Fra|Abo|Pre|Prof, giro 0|90|180|270]. */
    public array $genericoPaginas = [];

    /**
     * 2026-09-20: misma unidad-de-disco variable que en Contabilidad\Procesos
     * (`/mnt/e/Claude` en un PC, `/mnt/f/Claude` en otro). 2026-09-28: el
     * proyecto se movió a Claude/Contabilidad/.
     */
    protected function scriptDir(): string
    {
        foreach (['/mnt/e/Claude/Contabilidad/FacturacionPDFyMail', '/mnt/f/Claude/Contabilidad/FacturacionPDFyMail'] as $dir) {
            if (is_dir($dir)) {
                return $dir;
            }
        }

        return '/mnt/e/Claude/Contabilidad/FacturacionPDFyMail';
    }

    /**
     * El python3 de sistema de esta máquina no trae pip ni paquetes de
     * terceros (openpyxl, pypdf, pdfplumber, pymupdf...), así que el
     * proyecto tiene su propio venv (`.venv`, con `pip install -r
     * requirements.txt` ya hecho, no versionado). Si por lo que sea no
     * existe (otra máquina con Python del sistema completo), se cae al
     * python3 del PATH.
     */
    protected function pythonBin(): string
    {
        $venvPython = $this->scriptDir().'/.venv/bin/python3';
        return is_file($venvPython) ? $venvPython : 'python3';
    }

    protected function clientes(): array
    {
        return [
            'Suma' => [
                'label' => 'Suma',
                'ayuda' => '',
            ],
            'Balerga' => [
                'label' => 'Balerga',
                'ayuda' => 'Factura de renta de plaza, un PDF y un correo por inquilino.',
            ],
        ];
    }

    public function getClientesProperty(): array
    {
        return $this->clientes();
    }

    /** «Suma» / «Balerga» = pantalla propia (/contabilidad/suma, /contabilidad/balerga; 1-dic-2026): solo ese proceso. Vacío = Acciones PDF, que queda solo con el Genérico. */
    public string $solo = '';

    /** Entidad Balerga Digital (para el recuadro de ficheros base de su pantalla); 0 si no se encuentra. */
    public int $balergaEid = 0;

    /** Suma: mes (AAAA-MM) con el que se trabaja; las facturas, el control y el reparto tienen que ser de ese mes (si no, alarma propia). */
    public string $mesSuma = '';

    /** Alarma propia por mes distinto: ['titulo', 'lineas' => [], 'lote' => 'AAAA-MM'] (vacía = sin alarma). */
    public array $alarmaMes = [];

    /** Clientes cuyo mes distinto ya se ha dado por bueno («Enviar igualmente»). */
    public array $mesConfirmado = [];

    public function mount(string $solo = ''): void
    {
        $this->solo = in_array($solo, ['Suma', 'Balerga'], true) ? $solo : '';
        if ($this->solo !== '') {
            $m = (string) session('facturacion-pdf.mes-'.strtolower($this->solo), '');
            $this->mesSuma = preg_match('/^\d{4}-\d{2}$/', $m) ? $m : now()->format('Y-m');
        }
        if ($this->solo === 'Balerga') {
            try {
                $this->balergaEid = (int) (\App\Models\Entidad::where('nif', InformesBalerga::NIF)->value('id') ?? 0);
            } catch (\Throwable $e) {
                $this->balergaEid = 0;
            }
        }
        foreach (array_keys($this->clientes()) as $id) {
            $this->estado[$id] = $this->estadoGuardado($id) ?? ['fase' => 'vacio', 'nombreOriginal' => null, 'rutaMaster' => null];
            $this->filtroEnviar[$id] = 'todos';
        }
        $this->abrirAjustesReparto();   // las líneas fuera del reparto salen desplegadas (se pueden plegar)
        $this->generico = $this->genericoVacio();
        $this->genericoCliente = (string) session('facturacion-pdf.generico-cliente', '');
        $this->cargarFormatoGenerico();
        $proceso = (string) session('facturacion-pdf.proceso', 'Suma');
        $this->proceso = $this->solo !== '' ? $this->solo : 'Generico';
        $this->retomarTareas();
    }

    /**
     * La fase de cada cliente (separado / enviado) se recuerda entre recargas de la página: sin esto, al refrescar
     * desaparecía el botón de la Fase 2 aunque la Fase 1 ya estuviera hecha. Solo se restaura si el PDF subido sigue en Appmos.
     */
    protected function estadoGuardado(string $cliente): ?array
    {
        $e = \Illuminate\Support\Facades\Cache::get("facturacion-pdf.estado.{$cliente}");
        return is_array($e) && ! empty($e['rutaMaster']) && is_file($e['rutaMaster']) ? $e : null;
    }

    protected function guardarEstado(string $cliente): void
    {
        $e = $this->estado[$cliente] ?? null;
        if ($e && ($e['fase'] ?? 'vacio') !== 'vacio') {
            \Illuminate\Support\Facades\Cache::put("facturacion-pdf.estado.{$cliente}", $e, now()->addDays(14));
        } else {
            \Illuminate\Support\Facades\Cache::forget("facturacion-pdf.estado.{$cliente}");
        }
    }

    public function updatedProceso(string $valor): void
    {
        if ($this->solo !== '') {
            $this->proceso = $this->solo;

            return;
        }
        $this->proceso = 'Generico';   // Acciones PDF solo tiene el Genérico
    }

    /** Opciones del combo de cliente del Genérico: "Nombre (NIF)" => [nombre, nif], solo entidades permitidas y no de baja. */
    public function getEntidadesClienteProperty(): array
    {
        $out = [];
        foreach (Entidad::where('estado', 1)->orderBy('entidad')->get(['entidad', 'nif']) as $e) {
            $nombre = trim((string) $e->entidad);
            $nif = trim((string) $e->nif);
            if ($nombre !== '') {
                $out[$nif !== '' ? "{$nombre} ({$nif})" : $nombre] = [$nombre, $nif];
            }
        }
        return $out;
    }

    /**
     * Genérico: propone el cliente por el nombre de la carpeta ("Sunbelt 2026" -> SUNBELT IBERICA...) o, si no
     * hay carpeta o no casa, por el de los ficheros ("Factura 24-000054 SUNBELT IBÉRICA ...pdf": la entidad que
     * sale en la mitad o más). Solo si hay una única candidata; siempre se puede cambiar a mano.
     */
    public function proponerClienteGenerico(string $carpeta, array $ficheros = []): void
    {
        $norm = function (string $s): string {
            $s = strtoupper(Str::ascii(str_replace(['´', "'", '’', '`'], '', $s)));
            $s = preg_replace('/\([^)]*\)|\.PDF$|[^A-Z0-9 ]/', ' ', $s);
            $s = preg_replace('/\b(20\d\d|S ?L ?U?|S ?A ?U?|SLNE|SL|SA|SLU|CLIENTES?|FACTURAS?|FRA|ABO)\b/', ' ', $s);
            return trim(preg_replace('/\s+/', ' ', $s));
        };
        $entidades = [];
        foreach ($this->entidadesCliente as $etiqueta => [$nombre]) {
            if (strlen($n = $norm($nombre)) >= 4) {
                $entidades[$etiqueta] = explode(' ', $n);
            }
        }
        // Palabras iniciales en común ("INVESTMENT" ~ "INVESTMENTS"); la primera, de 4+ letras y, si va sola, no genérica
        $igual = fn (string $x, string $y) => $x === $y
            || (min(strlen($x), strlen($y)) >= 5 && (str_starts_with($x, $y) || str_starts_with($y, $x)));
        $comunes = function (array $a, array $b) use ($igual): int {
            $k = 0;
            while (isset($a[$k], $b[$k]) && $igual($a[$k], $b[$k])) {
                $k++;
            }
            return ($k > 0 && strlen($a[0]) >= 4 && ($k > 1 || ! in_array($a[0], ['GRUPO', 'NUEVA', 'NUEVO', 'CARPETA', 'DOCUMENTOS'], true))) ? $k : 0;
        };
        $elegir = function (array $puntos): ?string {
            arsort($puntos);
            $puntos = array_filter($puntos);
            $top = array_slice($puntos, 0, 2, true);
            if (! $top || (count($top) === 2 && reset($top) === end($top))) {
                return null;   // ninguna o empate: mejor no proponer
            }
            return array_key_first($top);
        };

        $carpetaN = $norm($carpeta);
        if ($carpetaN !== '') {
            // Todas las palabras de la carpeta (o de la entidad) tienen que casar: "Xavier Ramis" no es "Xavier Martin"
            $palabras = explode(' ', $carpetaN);
            $puntos = array_map(function ($e) use ($comunes, $palabras) {
                $k = $comunes($palabras, $e);
                return ($k === count($palabras) || $k === count($e)) ? $k : 0;
            }, $entidades);
            if ($etiqueta = $elegir($puntos)) {
                $this->genericoCliente = $etiqueta;
                $this->genericoClienteOrigen = "la carpeta «{$carpeta}»";
                $this->cargarFormatoGenerico();
                return;
            }
        }
        if ($ficheros) {
            $puntos = [];
            foreach ($entidades as $etiqueta => $palabras) {
                $clave = ' '.implode(' ', array_slice($palabras, 0, 2)).' ';
                if (strlen(trim($clave)) < 5) {
                    continue;
                }
                $veces = count(array_filter($ficheros, fn ($f) => str_contains(' '.$norm((string) $f).' ', $clave)));
                $puntos[$etiqueta] = $veces * 2 >= count($ficheros) ? $veces : 0;
            }
            if ($etiqueta = $elegir($puntos)) {
                $this->genericoCliente = $etiqueta;
                $this->genericoClienteOrigen = 'el nombre de los ficheros';
                $this->cargarFormatoGenerico();
            }
        }
    }

    public function updatedGenericoCliente(): void
    {
        $this->genericoClienteOrigen = '';
        $this->cargarFormatoGenerico();
    }

    private function claveFormatoGenerico(): string
    {
        return 'facturacion-pdf.generico-formato.'.md5(mb_strtolower(trim($this->genericoCliente)));
    }

    /** El formato que se usó la última vez con este cliente (Entidades). */
    private function cargarFormatoGenerico(): void
    {
        if (trim($this->genericoCliente) !== '') {
            $f = \Illuminate\Support\Facades\Cache::get($this->claveFormatoGenerico());
            $this->genericoFormato = in_array($f, ['proveedor', 'numero'], true) ? $f : 'proveedor';
        }
    }

    public function updatedGenericoFormato(): void
    {
        if (! in_array($this->genericoFormato, ['proveedor', 'numero'], true)) {
            $this->genericoFormato = 'proveedor';
        }
        if (trim($this->genericoCliente) !== '') {
            \Illuminate\Support\Facades\Cache::forever($this->claveFormatoGenerico(), $this->genericoFormato);
        }
    }

    public function limpiarSalida(): void
    {
        $this->salida = '';
    }

    // -- Fase 1: separar PDFs -------------------------------------------

    public function separarPdf(string $cliente): void
    {
        if (! isset($this->clientes()[$cliente])) {
            return;
        }
        $this->validate([
            "archivo.{$cliente}" => 'required|file|mimes:pdf|max:51200',
        ]);

        /** @var UploadedFile $subido */
        $subido = $this->archivo[$cliente];
        $nombreOriginal = $subido->getClientOriginalName();

        // Copia privada propia de Appmos (disco 'local', no público): sobrevive
        // a que procesar_facturas.py archive/mueva la copia de trabajo, para
        // poder repetir la Fase 2 sin volver a pedir el archivo.
        $rutaRelativa = $subido->storeAs("facturacion-pdf/{$cliente}", Str::uuid().'.pdf', 'local');
        $rutaMasterAbs = Storage::disk('local')->path($rutaRelativa);

        $this->estado[$cliente] = [
            'fase' => 'vacio',
            'nombreOriginal' => $nombreOriginal,
            'rutaMaster' => $rutaMasterAbs,
        ];
        $this->archivo[$cliente] = null;

        $ok = $this->ejecutarConCopiaFresca($cliente, enviar: false, etiquetaSufijo: 'Fase 1 · Separar PDFs (vista previa, sin correo)');

        if ($ok) {
            $this->estado[$cliente]['fase'] = 'separado';
        }
        $this->guardarEstado($cliente);
    }

    // -- Fase 2: enviar correos ------------------------------------------

    public function enviarCorreos(string $cliente): void
    {
        if (($this->estado[$cliente]['fase'] ?? '') !== 'separado') {
            return;
        }
        if (empty($this->mesConfirmado[$cliente]) && $this->avisarMesDistinto($cliente)) {
            return;
        }
        if (! empty($this->cambios[$cliente])) {
            $this->salida .= "\n\n⚠️ {$cliente}: hay cambios de destinatarios sin guardar. Pulsa «Guardar» (o descártalos) antes de enviar.";
            return;
        }
        if ($this->avisosPendientes($cliente)) {
            $this->salida .= "\n\n[".date('H:i:s')."] ⛔ {$cliente}: hay facturas con AVISOS sin revisar (recuadro rojo encima de los botones). Revísalas y pulsa «He revisado los avisos» antes de enviar.";
            return;
        }
        // Doble paso en el servidor (el confirm() del navegador no basta: wire:click se ejecuta aunque se cancele).
        $armado = (int) ($this->envioArmado[$cliente] ?? 0);
        if ($armado < time() - 120) {
            $this->envioArmado[$cliente] = time();
            $n = count(array_filter($this->destinatarios[$cliente]['filas'] ?? [], fn ($f) => ! empty($f['en_lote']) && $f['enviar']));
            $this->salida .= "\n\n[".date('H:i:s')."] ⚠️ {$cliente}: envío REAL pendiente de confirmar ({$n} cliente(s) con factura y «sí» en la lista cargada). Pulsa «Confirmar envío REAL» para mandarlos, o «Cancelar».";
            return;
        }
        unset($this->envioArmado[$cliente]);
        $ok = $this->ejecutarConCopiaFresca($cliente, enviar: true, etiquetaSufijo: 'Fase 2 · Enviar correos (REAL)');
        if ($ok) {
            $this->estado[$cliente]['fase'] = 'enviado';
        }
        $this->guardarEstado($cliente);
    }

    /** Facturas del último lote con avisos (_log.csv) que aún no se han dado por revisadas. */
    public function avisosPendientes(string $cliente): array
    {
        $lote = $this->destinatarios[$cliente]['lote'] ?? [];
        $inc = $lote['incidencias'] ?? [];
        if (! $inc || ($this->avisosValidados[$cliente] ?? null) === ($lote['dir'] ?? '')) {
            return [];
        }
        return $inc;
    }

    public function validarAvisos(string $cliente): void
    {
        $this->avisosValidados[$cliente] = $this->destinatarios[$cliente]['lote']['dir'] ?? '';
        $this->salida .= "\n\n[".date('H:i:s')."] ✔ {$cliente}: avisos del lote revisados por ".(auth()->user()->name ?? '?').'.';
    }

    public function cancelarEnvio(string $cliente): void
    {
        unset($this->envioArmado[$cliente]);
        $this->salida .= "\n\n[".date('H:i:s')."] Envío real de {$cliente} cancelado.";
    }

    /** PRUEBA de la Fase 2: manda de verdad los 5 primeros correos, todos a la dirección de quien pulsa, con [PRUEBA] en el asunto; sin copiar a OneDrive ni archivar. La fase no avanza. */
    public function enviarPrueba(string $cliente, int $max = 5): void
    {
        if (($this->estado[$cliente]['fase'] ?? '') !== 'separado') {
            return;
        }
        if (! empty($this->cambios[$cliente])) {
            $this->salida .= "\n\n⚠️ {$cliente}: hay cambios de destinatarios sin guardar. Guárdalos o descártalos antes de la prueba.";
            return;
        }
        $correo = (string) auth()->user()?->email;
        if (! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $this->salida .= "\n\n⚠️ No tengo tu correo para la prueba.";
            return;
        }
        $max = max(1, min($max, 20));
        $this->ejecutarConCopiaFresca($cliente, enviar: true, etiquetaSufijo: "PRUEBA · {$max} correos a {$correo}", extra: ['--prueba', $correo, '--max', (string) $max]);
    }

    public function empezarDeNuevo(string $cliente): void
    {
        $ruta = $this->estado[$cliente]['rutaMaster'] ?? null;
        if ($ruta && is_file($ruta)) {
            @unlink($ruta);
        }
        $this->estado[$cliente] = ['fase' => 'vacio', 'nombreOriginal' => null, 'rutaMaster' => null];
        $this->archivo[$cliente] = null;
        $this->resultados[$cliente] = [];
        $this->salidaCliente[$cliente] = '';
        $this->mesConfirmado[$cliente] = false;
        $this->alarmaMes = [];
        $this->guardarEstado($cliente);
    }

    /**
     * Copia la master privada a <Cliente>\Entrada con nombre nuevo (para que
     * procesar_facturas.py la archive sin tocar la master) y lanza el script
     * con esa copia como --input.
     */
    protected function ejecutarConCopiaFresca(string $cliente, bool $enviar, string $etiquetaSufijo, array $extra = []): bool
    {
        $rutaMasterAbs = $this->estado[$cliente]['rutaMaster'] ?? null;
        if (! $rutaMasterAbs || ! is_file($rutaMasterAbs)) {
            $this->salida .= "\n\n⚠️ No encuentro el PDF subido para {$cliente}. Vuelve a subirlo.";
            return false;
        }

        $etiqueta = "Acciones PDF · {$cliente} ({$etiquetaSufijo})";
        $deEntidades = $enviar && self::usaEntidades($cliente) ? $this->ficheroDestinatarios() : null;
        if ($this->remoto()) {
            // El PDF viaja como entrada de la tarea: el PC lo deja en <Cliente>\Entrada con nombre nuevo (el script lo archiva)
            $this->resultados[$cliente] = [];
            $pasos = [[
                'script' => 'procesar_facturas.py', 'args' => array_merge(['--client', $cliente, '--input', '{E0}', $enviar ? '--send' : '--no-mail'], $deEntidades ? ['--destinatarios', '{E1}'] : [], $extra),
                'timeout' => 180, 'etiqueta' => $etiqueta,
            ]];
            // Balerga: tras el envío real, la remesa de adeudos para el Sabadell sale sola (1-dic-2026); el botón «Regenerar remesa» la repite
            if ($cliente === 'Balerga' && $enviar && ! $extra) {
                $pasos[] = $this->pasoRemesa();
            }
            $this->lanzarEnCola($pasos, [
                'entradas' => array_merge([['ruta' => $rutaMasterAbs, 'nombre' => date('Ymd_His').'_'.basename($rutaMasterAbs), 'dir' => "{$cliente}/Entrada"]],
                    $deEntidades ? [['ruta' => $deEntidades, 'nombre' => 'destinatarios.json', 'dir' => "{$cliente}/_tmp"]] : []),
                'resultados' => $cliente, 'post' => 'postProcesarFacturas', 'ctx' => ['cliente' => $cliente, 'enviar' => $enviar && ! $extra],   // con --prueba la fase no avanza
            ]);
            return false;   // la fase avanza cuando el PC termina (postProcesarFacturas)
        }
        if (! config('contabilidad.ejecucion_local')) {
            // Sin acceso real al proyecto en esta máquina no tiene sentido ni
            // intentar copiar/crear nada.
            $this->salida .= "\n\n===== {$etiqueta} =====\n⚠️ Opción no válida. Solo ejecutable desde un terminal autorizado.";
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nOpción no válida. Solo ejecutable desde un terminal autorizado.");
            return false;
        }

        $entradaDir = $this->scriptDir()."/{$cliente}/Entrada";
        if (! is_dir($entradaDir)) {
            @mkdir($entradaDir, 0775, true);
        }

        $rutaCopia = $entradaDir.'/'.date('Ymd_His').'_'.basename($rutaMasterAbs);
        if (! @copy($rutaMasterAbs, $rutaCopia)) {
            $this->salida .= "\n\n⚠️ No he podido copiar el PDF a {$entradaDir}.";
            return false;
        }

        $args = [$this->pythonBin(), 'procesar_facturas.py', '--client', $cliente, '--input', $rutaCopia];
        $args[] = $enviar ? '--send' : '--no-mail';
        $args = array_merge($args, $deEntidades ? ['--destinatarios', $deEntidades] : [], $extra);

        $inicio = strlen($this->salida);
        $this->salida .= "\n\n===== ".date('H:i:s')." {$etiqueta} =====\n";
        $res = $this->ejecutarScript($args, 180, $etiqueta);
        $this->salidaCliente[$cliente] = trim(substr($this->salida, $inicio));
        $this->anexarResultados($cliente, $res['archivos']);
        return $res['ok'];
    }

    /** Fin de una fase en el PC: la fase de la tarjeta avanza solo si fue bien y la salida de la tarjeta se actualiza. */
    protected function postProcesarFacturas(array $ctx, int $desde, array $oks): void
    {
        $this->salidaCliente[$ctx['cliente']] = trim(substr($this->salida, $desde));
        $texto = substr($this->salida, $desde);
        // Un envío real que haya mandado aunque sea 1 correo cuenta como ENVIADO aunque otro fallara (código de salida 2):
        // si no, la pantalla seguía diciendo «sin enviar» y dejaba repetir la Fase 2 (duplicando correos a clientes).
        $salieron = $ctx['enviar'] && preg_match('/(\d+) correo\(s\) enviado\(s\)/', $texto, $m) && (int) $m[1] > 0;
        if (! in_array(false, $oks, true) || $salieron) {
            $this->estado[$ctx['cliente']]['fase'] = $ctx['enviar'] ? 'enviado' : 'separado';
            if (! $ctx['enviar'] && ($ml = $this->mesDeSalida($texto)) !== '') {
                $this->estado[$ctx['cliente']]['mesLote'] = $ml;
                $this->mesConfirmado[$ctx['cliente']] = false;
                $this->avisarMesDistinto($ctx['cliente']);
            }
            $this->estado[$ctx['cliente']]['errores'] = $ctx['enviar'] && (in_array(false, $oks, true) || preg_match('/correo\(s\) fallaron/', $texto) === 1);
            $this->guardarEstado($ctx['cliente']);
        }
    }

    // -- Genérico: cualquier proveedor ------------------------------------

    protected function genericoVacio(): array
    {
        return ['fase' => 'vacio', 'nombreOriginal' => null, 'rutaMaster' => null, 'id' => null,
            'destinatario' => '', 'avisos' => [], 'zip' => null];
    }

    /** Local: la carpeta de FacturacionPDFyMail. VPS: FACTURACION_GENERICO_DIR. */
    protected function genericoDir(): string
    {
        return rtrim(config('contabilidad.generico_dir') ?: $this->scriptDir(), '/');
    }

    protected function genericoPython(): string
    {
        if ($p = config('contabilidad.generico_python')) {
            return $p;
        }
        $venv = $this->genericoDir().'/.venv/bin/python3';
        return is_file($venv) ? $venv : 'python3';
    }

    /** Imágenes p<N>.jpg de cada página del PDF subido (las sirve la ruta contabilidad.facturacion-pdf.miniatura). */
    public static function carpetaMiniaturas(string $id): string
    {
        return Storage::disk('local')->path("facturacion-pdf/Generico/{$id}.mini");
    }

    public function getGenericoPermitidoProperty(): bool
    {
        return (bool) (config('contabilidad.ejecucion_local') || config('contabilidad.generico_ejecucion'));
    }

    /** Bajo Apache falta WSL_INTEROP y powershell.exe (OCR de Windows) falla en silencio: igual que FacturasOcr. */
    protected function entornoWindows(): array
    {
        return getenv('WSL_INTEROP') || ! is_dir('/run/WSL') ? [] : ['WSL_INTEROP' => '/run/WSL/1_interop'];
    }

    /** Cada fichero que sube el navegador (de uno en uno) se guarda al momento y se añade al lote. */
    public function updatedNuevoArchivoGenerico(): void
    {
        $f = $this->nuevoArchivoGenerico;
        $nombre = $f->getClientOriginalName();
        $ext = strtolower($f->getClientOriginalExtension() ?: 'pdf');
        // Por extensión, no por tipo detectado: un PDF guardado de un correo puede llevar cabeceras delante y finfo lo ve como octet-stream (2600245, 12-oct-2026)
        if (! in_array($ext, ['pdf', 'jpg', 'jpeg', 'jfif', 'png', 'tif', 'tiff', 'bmp', 'gif', 'webp'], true)) {
            $this->addError('nuevoArchivoGenerico', "«{$nombre}»: solo PDF o imágenes.");
            $this->nuevoArchivoGenerico = null;
            return;
        }
        $this->validate(['nuevoArchivoGenerico' => 'required|file|max:51200']);
        $rel = $f->storeAs('facturacion-pdf/Generico/lotes/'.Str::uuid(), 'f.'.$ext, 'local');
        if ($ext === 'pdf') {
            // Quita lo que haya antes de «%PDF-» (cabeceras de correo pegadas delante)
            $ruta = Storage::disk('local')->path($rel);
            $ini = (string) @file_get_contents($ruta, false, null, 0, 4096);
            $pos = strpos($ini, '%PDF-');
            if ($pos !== false && $pos > 0) {
                file_put_contents($ruta, substr((string) file_get_contents($ruta), $pos));
            }
        }
        $this->archivosGenerico[] = ['nombre' => $nombre, 'ruta' => Storage::disk('local')->path($rel)];
        $this->nuevoArchivoGenerico = null;
        if (count($this->archivosGenerico) === 2) {
            $this->genericoNombreOriginal = true;  // varios ficheros: por defecto se conserva su nombre detrás
        }
    }

    public function quitarArchivoGenerico(int $i): void
    {
        if (isset($this->archivosGenerico[$i])) {
            @unlink($this->archivosGenerico[$i]['ruta']);
            @rmdir(dirname($this->archivosGenerico[$i]['ruta']));
            array_splice($this->archivosGenerico, $i, 1);
        }
    }

    public function analizarGenerico(): void
    {
        $etiqueta = 'Acciones PDF · Genérico (Analizar)';
        if (! $this->genericoPermitido) {
            $this->salida .= "\n\n===== {$etiqueta} =====\n⚠️ Opción no válida. Solo ejecutable desde un terminal autorizado.";
            return;
        }
        $archivos = array_values(array_filter($this->archivosGenerico, fn ($a) => is_file($a['ruta'])));
        if (! $archivos) {
            $this->addError('nuevoArchivoGenerico', 'Sube al menos un PDF o una imagen.');
            return;
        }

        $nombreOriginal = count($archivos) === 1 ? $archivos[0]['nombre'] : count($archivos).' ficheros';
        $id = (string) Str::uuid();
        // PDF de trabajo: el script junta aquí todos los ficheros (las imágenes pasan a PDF)
        $rutaMaster = Storage::disk('local')->path("facturacion-pdf/Generico/{$id}.pdf");
        $entradas = [];
        foreach ($archivos as $a) {
            // Con el nombre original, que es el que aparece en la tabla y en el nombre final
            $dir = Storage::disk('local')->path("facturacion-pdf/Generico/{$id}.orig");
            @mkdir($dir, 0775, true);
            $destino = $dir.'/'.str_replace(['/', '\\'], '-', $a['nombre']);
            @copy($a['ruta'], $destino);
            $entradas[] = $destino;
        }
        $this->generico = array_merge($this->genericoVacio(), [
            'nombreOriginal' => $nombreOriginal,
            'rutaMaster' => $rutaMaster,
            'id' => $id,
        ]);
        $this->genericoPaginas = [];
        $this->resultados['Generico'] = [];

        $this->genericoCliente = trim($this->genericoCliente);
        session(['facturacion-pdf.generico-cliente' => $this->genericoCliente]);
        [$clienteNombre, $clienteNif] = $this->entidadesCliente[$this->genericoCliente]
            ?? [preg_replace('/\s*\([^)]*\)\s*$/', '', $this->genericoCliente), ''];

        $this->salida .= "\n\n===== {$etiqueta} =====\n📄 ".implode(', ', array_column($archivos, 'nombre'))."\n"
            .($clienteNombre !== '' ? "Cliente: {$clienteNombre}".($clienteNif !== '' ? " ({$clienteNif})" : '')."\n" : '');
        $args = [$this->genericoPython(), 'separar_generico.py', 'analizar'];
        foreach ($entradas as $e) {
            array_push($args, '--input', $e);
        }
        array_push($args, '--combinado', $rutaMaster);
        array_push($args, '--miniaturas', self::carpetaMiniaturas($id), '--cliente', $clienteNombre, '--cliente-nif', $clienteNif);
        try {
            $result = Process::path($this->genericoDir())->timeout(900)->env($this->entornoWindows())
                ->run($args);
            $data = json_decode(trim($result->output()), true);
            if (! $result->successful() || ! is_array($data)) {
                $this->salida .= trim($result->errorOutput()."\n".$result->output())
                    ."\n\n⚠️ El proceso terminó con código de salida ".$result->exitCode().'.';
                $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nTerminó con error. Mira la caja de Salida.");
                return;
            }
        } catch (\Throwable $e) {
            $this->salida .= '⚠️ '.get_class($e).': '.$e->getMessage();
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nExcepción al ejecutar. Mira la caja de Salida.");
            return;
        }

        $this->genericoPaginas = $data['paginas'] ?? [];
        $this->numerarGrupos();
        $this->refrescarNombresGenerico();
        $this->generico['destinatario'] = $data['destinatario'] ?? '';
        $this->generico['avisos'] = $data['avisos'] ?? [];
        $this->generico['fase'] = 'analizado';
        if (trim($result->errorOutput()) !== '') {
            $this->salida .= trim($result->errorOutput())."\n";
        }
        $this->salida .= count($this->genericoPaginas).' página(s) analizadas. Revisa la tabla y pulsa «Generar PDFs».';
        foreach ($this->generico['avisos'] as $a) {
            $this->salida .= "\n⚠️ {$a}";
        }
        $this->dispatch('proceso-terminado', mensaje: "✅ {$etiqueta}\nRevisa número y proveedor de cada página.");
    }

    /** Plan de la tabla tal como lo leen «generar» y «nombres» de separar_generico.py. */
    private function planGenerico(): array
    {
        return array_map(fn ($f) => [
            'pagina' => (int) ($f['pagina'] ?? 0),
            'numero' => trim((string) ($f['numero'] ?? '')),
            'proveedor' => trim((string) ($f['proveedor'] ?? '')),
            // el nombre entero: para ver si el fichero ya empieza por el proveedor (basta una palabra suya)
            'proveedor_completo' => trim((string) ($f['proveedor_completo'] ?? '')),
            'tipo' => in_array($f['tipo'] ?? '', ['Fra', 'Abo', 'Pre', 'Prof'], true) ? $f['tipo'] : 'Fra',
            'giro' => ((int) ($f['giro'] ?? 0)) % 360,
            'grupo' => (int) ($f['grupo'] ?? 0),
            'archivo' => (string) ($f['archivo'] ?? ''),
            'mes' => (string) ($f['mes'] ?? ''),
        ], $this->genericoPaginas);
    }

    private function clienteNombreGenerico(): string
    {
        $c = trim($this->genericoCliente);
        return $this->entidadesCliente[$c][0] ?? preg_replace('/\s*\([^)]*\)\s*$/', '', $c);
    }

    /** Recalcula la columna «Nombre final» (rápido: no abre el PDF). */
    public function refrescarNombresGenerico(): void
    {
        if (! $this->genericoPaginas || ! $this->genericoPermitido) {
            $this->genericoNombres = [];
            return;
        }
        try {
            $ruta = tempnam(sys_get_temp_dir(), 'genplan');
            file_put_contents($ruta, json_encode($this->planGenerico(), JSON_UNESCAPED_UNICODE));
            $r = Process::path($this->genericoDir())->timeout(30)
                ->run([$this->genericoPython(), 'separar_generico.py', 'nombres', '--plan', $ruta, '--cliente', $this->clienteNombreGenerico(),
                    ...($this->genericoNombreOriginal ? ['--nombre-original'] : []),
                    ...($this->genericoFormato === 'numero' ? ['--formato', 'numero-primero'] : [])]);
            @unlink($ruta);
            $this->genericoNombres = $r->successful() ? (json_decode(trim($r->output()), true) ?: []) : [];
        } catch (\Throwable $e) {
            $this->genericoNombres = [];
        }
    }

    /** Cualquier cambio en la tabla, el formato o «nombre original» recalcula la vista previa. */
    public function updated($propiedad): void
    {
        if (str_starts_with($propiedad, 'genericoPaginas') || in_array($propiedad, ['genericoFormato', 'genericoNombreOriginal', 'genericoCliente'], true)) {
            $this->refrescarNombresGenerico();
        }
    }

    /** Gira 90° (sentido horario) una página: se aplica al generar los PDF. */
    public function girarPagina(int $i): void
    {
        if (isset($this->genericoPaginas[$i])) {
            $this->genericoPaginas[$i]['giro'] = (((int) ($this->genericoPaginas[$i]['giro'] ?? 0)) + 90) % 360;
        }
    }

    private function claveFila(array $f): array
    {
        return [trim((string) ($f['numero'] ?? '')), trim((string) ($f['proveedor'] ?? '')), $f['tipo'] ?? 'Fra', $f['archivo'] ?? ''];
    }

    /** Un número de grupo por factura: filas seguidas con mismo número+proveedor+tipo+archivo comparten grupo. */
    private function numerarGrupos(): void
    {
        $g = 0;
        $prev = null;
        foreach ($this->genericoPaginas as $i => $f) {
            $k = $this->claveFila($f);
            if ($prev === null || $prev !== $k || ($k[0] === '' && $k[1] === '')) {
                $g++;
            }
            $this->genericoPaginas[$i]['grupo'] = $g;
            $prev = $k;
        }
    }

    /** Copia número/proveedor/tipo de una fila a la siguiente (para unir una página a la factura anterior). */
    public function igualQueAnterior(int $i): void
    {
        if ($i > 0 && isset($this->genericoPaginas[$i], $this->genericoPaginas[$i - 1])) {
            foreach (['numero', 'proveedor', 'tipo', 'proveedor_completo', 'grupo'] as $k) {
                if (isset($this->genericoPaginas[$i - 1][$k])) {
                    $this->genericoPaginas[$i][$k] = $this->genericoPaginas[$i - 1][$k];
                }
            }
            $this->refrescarNombresGenerico();
        }
    }

    /** Arrastrar una fila a otra posición: el orden de la tabla es el orden de las páginas dentro de cada PDF. */
    public function moverPagina(int $desde, int $hasta): void
    {
        $n = count($this->genericoPaginas);
        if ($desde === $hasta || $desde < 0 || $hasta < 0 || $desde >= $n || $hasta >= $n) {
            return;
        }
        $fila = array_splice($this->genericoPaginas, $desde, 1);
        array_splice($this->genericoPaginas, $hasta, 0, $fila);
        $this->refrescarNombresGenerico();
    }

    /**
     * Cambios en la tabla: si pones a una fila el mismo grupo que otra, copia su tipo/proveedor/número (salen
     * en el mismo PDF); si al editar número/proveedor/tipo una fila queda igual que la anterior o la siguiente,
     * pasa a su grupo (como antes, las seguidas iguales se unen).
     */
    public function updatedGenericoPaginas($valor, $clave): void
    {
        [$i, $campo] = array_pad(explode('.', (string) $clave, 2), 2, null);
        $i = (int) $i;
        if (! isset($this->genericoPaginas[$i])) {
            return;
        }
        if ($campo === 'grupo') {
            $this->genericoPaginas[$i]['grupo'] = max(1, (int) $valor);
            foreach ($this->genericoPaginas as $j => $f) {
                if ($j !== $i && (int) ($f['grupo'] ?? 0) === $this->genericoPaginas[$i]['grupo']) {
                    foreach (['numero', 'proveedor', 'tipo', 'proveedor_completo'] as $k) {
                        if (isset($f[$k])) {
                            $this->genericoPaginas[$i][$k] = $f[$k];
                        }
                    }
                    break;
                }
            }
        } elseif (in_array($campo, ['numero', 'proveedor', 'tipo'], true)) {
            $k = $this->claveFila($this->genericoPaginas[$i]);
            if ($k[0] === '' && $k[1] === '') {
                return;
            }
            foreach ([$i - 1, $i + 1] as $j) {
                if (isset($this->genericoPaginas[$j]) && $this->claveFila($this->genericoPaginas[$j]) === $k) {
                    $this->genericoPaginas[$i]['grupo'] = $this->genericoPaginas[$j]['grupo'] ?? $this->genericoPaginas[$i]['grupo'];
                    return;
                }
            }
        }
    }

    /**
     * Genera los PDF (carpeta + .zip). Devuelve al navegador la lista de lo generado para que, si se
     * eligió una carpeta (File System Access API), los escriba allí: [['fichero', 'archivo', 'intacto',
     * 'url'], ...]. intacto = el PDF de origen sale entero y sin girar: en la carpeta solo se renombra.
     */
    public function generarGenerico(): array
    {
        if (! in_array($this->generico['fase'] ?? '', ['analizado', 'generado'], true) || ! $this->genericoPermitido) {
            return [];
        }
        $master = $this->generico['rutaMaster'] ?? null;
        if (! $master || ! is_file($master)) {
            $this->salida .= "\n\n⚠️ No encuentro el PDF subido (Genérico). Vuelve a subirlo.";
            return [];
        }

        $plan = $this->planGenerico();
        $rutaPlan = $master.'.plan.json';
        file_put_contents($rutaPlan, json_encode($plan, JSON_UNESCAPED_UNICODE));
        $clienteNombre = $this->clienteNombreGenerico();

        $etiqueta = 'Acciones PDF · Genérico (Generar PDFs)';
        $this->salida .= "\n\n===== {$etiqueta} =====\n";
        try {
            $result = Process::path($this->genericoDir())->timeout(300)
                ->run([$this->genericoPython(), 'separar_generico.py', 'generar', '--input', $master, '--plan', $rutaPlan,
                    '--cliente', $clienteNombre,
                    ...($this->genericoNombreOriginal ? ['--nombre-original'] : []),
                    ...($this->genericoFormato === 'numero' ? ['--formato', 'numero-primero'] : [])]);
            $texto = trim($result->output()."\n".$result->errorOutput());
        } catch (\Throwable $e) {
            $this->salida .= '⚠️ '.get_class($e).': '.$e->getMessage();
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nExcepción al ejecutar. Mira la caja de Salida.");
            return [];
        }

        $manifiesto = preg_match('/^RESULT_MANIFEST:\s*(.+?)\s*$/m', $texto, $mj) ? (json_decode($mj[1], true) ?: []) : [];
        $texto = preg_replace('/^RESULT_MANIFEST:.*(\r?\n)?/m', '', $texto);
        $zip = preg_match('/^RESULT_ZIP:\s*(.+?)\s*$/m', $texto, $m) ? $m[1] : null;
        $carpetas = preg_match_all('/^RESULT_FILE:\s*(.+?)\s*$/m', $texto, $mm) ? $mm[1] : [];
        $this->salida .= trim(preg_replace('/^RESULT_(FILE|ZIP):.*(\r?\n)?/m', '', $texto));
        $this->resultados['Generico'] = [];
        if (config('contabilidad.ejecucion_local')) {
            // En local, además del .zip, enlace a la carpeta (en el VPS no sirve de nada)
            $this->anexarResultados('Generico', $carpetas);
        }

        if (! $result->successful()) {
            $this->salida .= "\n\n⚠️ El proceso terminó con código de salida ".$result->exitCode().'.';
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nTerminó con error. Mira la caja de Salida.");
            return [];
        }
        $this->generico['zip'] = $zip && is_file($zip) ? $zip : null;
        $this->generico['fase'] = 'generado';
        $this->dispatch('proceso-terminado', mensaje: "✅ {$etiqueta}\nTerminado correctamente.");

        // Rutas de lo generado, para servir cada PDF al navegador (ruta contabilidad.facturacion-pdf.generado)
        $id = $this->generico['id'];
        file_put_contents(self::rutaGenerados($id), json_encode(array_column($manifiesto, 'ruta'), JSON_UNESCAPED_UNICODE));
        return array_map(fn ($m, $n) => [
            'fichero' => $m['fichero'], 'archivo' => $m['archivo'], 'intacto' => (bool) $m['intacto'],
            'url' => route('contabilidad.facturacion-pdf.generado', [$id, $n]),
        ], $manifiesto, array_keys($manifiesto));
    }

    /** Abre el recuadro del correo con los valores por defecto (destinatario = emailadm de la entidad, si no emailgral). */
    public function abrirCorreoGenerico(): void
    {
        $c = trim($this->genericoCliente);
        [$nombre, $nif] = $this->entidadesCliente[$c] ?? [$this->clienteNombreGenerico(), ''];
        $ent = Entidad::where('estado', 1)->where(fn ($q) => $nif !== '' ? $q->where('nif', $nif) : $q->where('entidad', $nombre))->first();
        $this->genMailPara = trim((string) ($ent?->emailadm ?: $ent?->emailgral ?: ''));
        $this->genMailCc = '';
        $nums = array_values(array_unique(array_filter(array_map(fn ($f) => trim((string) ($f['numero'] ?? '')), $this->genericoPaginas))));
        $meses = array_values(array_unique(array_filter(array_map(fn ($f) => (string) ($f['mes'] ?? ''), $this->genericoPaginas))));
        $this->genMailAsunto = (count($nums) === 1 ? 'Factura ' : 'Facturas ').implode(', ', $nums).($meses ? ' · '.implode(', ', $meses) : '');
        $u = auth()->user();
        $this->genMailTexto = "Buenos días,\n\nOs adjuntamos ".(count($nums) === 1 ? 'la factura' : 'las facturas')
            .($meses ? ' correspondientes a '.mb_strtolower(implode(', ', $meses)) : '').".\n\nUn saludo,\n\n".($u->name ?? '')."\nSuma Apoyo Empresarial SL\nwww.sumaempresa.com";
        $this->genMailArmado = 0;
        $this->genMailMsg = $this->genMailPara === '' ? '⚠️ La entidad no tiene email de administración: escríbelo.' : '';
        $this->genMailAbierto = true;
    }

    /** Envío real en dos pasos (el primer clic arma, el segundo envía; 2 min). Desde el buzón de quien pulsa. */
    public function enviarCorreoGenerico(): void
    {
        $id = $this->generico['id'] ?? null;
        $rutas = $id ? (json_decode((string) @file_get_contents(self::rutaGenerados($id)), true) ?: []) : [];
        $rutas = array_values(array_filter($rutas, 'is_file'));
        $lista = fn ($t) => array_values(array_filter(array_map('trim', preg_split('/[;,\s]+/', (string) $t))));
        $para = $lista($this->genMailPara);
        $cc = $lista($this->genMailCc);
        $malos = array_filter([...$para, ...$cc], fn ($m) => ! filter_var($m, FILTER_VALIDATE_EMAIL));
        if (($this->generico['fase'] ?? '') !== 'generado' || ! $rutas) {
            $this->genMailMsg = '⚠️ Primero genera los PDF.';
            return;
        }
        if (! $para || $malos) {
            $this->genMailMsg = '⚠️ Revisa el destinatario'.($malos ? ': '.implode(', ', $malos) : '').'.';
            return;
        }
        if ($this->genMailArmado < time() - 120) {
            $this->genMailArmado = time();
            $this->genMailMsg = '⚠️ Vas a enviar '.count($rutas).' PDF a '.implode(', ', $para).'. Pulsa «Confirmar envío REAL» para mandarlo.';
            return;
        }
        $this->genMailArmado = 0;
        $de = (string) auth()->user()->email;
        $de = str_ends_with(strtolower($de), '@sumaempresa.com') ? $de : (string) config('contabilidad.graph.sender');
        try {
            \App\Support\GraphMail::enviarHtml($de, $para, $cc, $this->genMailAsunto, \App\Support\GraphMail::html($this->genMailTexto),
                array_map(fn ($r) => ['nombre' => basename($r), 'ruta' => $r], $rutas));
        } catch (\Throwable $e) {
            $this->genMailMsg = '⚠️ No se ha enviado: '.$e->getMessage();
            return;
        }
        $this->genMailMsg = '✔ Enviado desde '.$de.' a '.implode(', ', $para).' con '.count($rutas).' PDF ('.date('H:i').'). Queda en tus Enviados.';
        $this->salida .= "\n\n[".date('H:i:s')."] 📧 Genérico: correo enviado a ".implode(', ', $para).' con '.count($rutas).' PDF: '.implode(', ', array_map('basename', $rutas));
    }

    public static function rutaGenerados(string $id): string
    {
        return Storage::disk('local')->path("facturacion-pdf/Generico/{$id}.generados.json");
    }

    /** Lo que el navegador ha hecho en la carpeta del usuario (renombrar, escribir, mover a originales), a la Salida. */
    /** Clientes de Facturas OCR (carpeta con cliente.json) que el usuario puede ver: [nombre => entidad_id]. */
    public function getClientesOcrProperty(): array
    {
        return config('contabilidad.facturasocr_web') ? \App\Support\FacturasOcrEntrada::clientes() : [];
    }

    /**
     * «Pasar a Facturas OCR»: lo generado (ya renombrado y con las páginas agrupadas) se deja en la Entrada del cliente elegido, sin repetir lo que
     * ya conoce. Se leen al abrir Facturas OCR de ese cliente.
     */
    public function pasarAFacturasOcr(): void
    {
        $this->avisoOcr = '';
        $id = $this->generico['id'] ?? null;
        if (! $id || ($this->generico['fase'] ?? '') !== 'generado') {
            $this->avisoOcr = 'Primero genera los PDF.';

            return;
        }
        if (! array_key_exists($this->genericoOcr, $this->clientesOcr)) {
            $this->avisoOcr = 'Elige el cliente de Facturas OCR.';

            return;
        }
        $rutas = json_decode((string) @file_get_contents(self::rutaGenerados($id)), true) ?: [];
        $r = \App\Support\FacturasOcrEntrada::importar($this->genericoOcr, array_map(fn ($ruta) => ['ruta' => $ruta, 'nombre' => basename($ruta)], $rutas));
        $this->avisoOcr = '✔ '.$this->genericoOcr.': '.\App\Support\FacturasOcrEntrada::resumen($r);
        $this->salida .= "\n\n===== Genérico → Facturas OCR ({$this->genericoOcr}) =====\n".$this->avisoOcr;
    }

    public function anotarCarpeta(string $texto): void
    {
        $this->salida .= "\n\n===== Acciones PDF · Genérico (en tu carpeta) =====\n".mb_substr($texto, 0, 20000);
    }

    /** Antes de subir los ficheros marcados de una carpeta: lote nuevo y nombre original detrás. */
    public function empezarLoteCarpeta(): void
    {
        $this->empezarDeNuevoGenerico();
        $this->genericoNombreOriginal = true;
    }

    public function descargarZipGenerico()
    {
        $zip = $this->generico['zip'] ?? null;
        if (! $zip || ! is_file($zip)) {
            $this->salida .= "\n\n⚠️ El .zip ya no está. Vuelve a pulsar «Generar PDFs».";
            return null;
        }
        $base = pathinfo((string) $this->generico['nombreOriginal'], PATHINFO_FILENAME) ?: 'facturas';
        return response()->download($zip, str_contains($base, 'ficheros') ? 'facturas renombradas.zip' : "{$base} - separado.zip");
    }

    /** Reinicia la pantalla y borra los ficheros subidos del lote (el PDF de trabajo se queda en storage/app/facturacion-pdf/Generico). */
    public function empezarDeNuevoGenerico(): void
    {
        foreach (array_keys($this->archivosGenerico) as $i) {
            @unlink($this->archivosGenerico[$i]['ruta']);
            @rmdir(dirname($this->archivosGenerico[$i]['ruta']));
        }
        $this->archivosGenerico = [];
        $this->genericoNombreOriginal = false;
        $this->avisoOcr = '';
        $this->generico = $this->genericoVacio();
        $this->genericoPaginas = [];
        $this->nuevoArchivoGenerico = null;
        $this->resultados['Generico'] = [];
    }

    // -- Destinatarios (solo lectura) -------------------------------------

    public function cargarDestinatarios(string $cliente): void
    {
        unset($this->cambios[$cliente]);   // la lista vuelve a ser la del Excel
        if (! isset($this->clientes()[$cliente])) {
            return;
        }
        if ($this->remoto()) {
            $this->lanzarEnCola([['script' => 'herramientas/listar_destinatarios.py', 'args' => array_merge(['--client', $cliente], self::usaEntidades($cliente) ? ['--solo-lote'] : []), 'timeout' => 60,
                'etiqueta' => "Acciones PDF · {$cliente} · destinatarios"]],
                ['post' => 'postDestinatarios', 'ctx' => ['cliente' => $cliente, 'ini' => strlen($this->salida)]]);
            return;
        }
        if (! config('contabilidad.ejecucion_local')) {
            $this->destinatarios[$cliente] = ['error' => 'Opción no válida. Solo ejecutable desde un terminal autorizado.'];
            return;
        }

        try {
            $result = Process::path($this->scriptDir())->timeout(60)
                ->run(array_merge([$this->pythonBin(), 'herramientas/listar_destinatarios.py', '--client', $cliente], self::usaEntidades($cliente) ? ['--solo-lote'] : []));

            if (! $result->successful()) {
                $this->destinatarios[$cliente] = ['error' => trim($result->errorOutput()."\n".$result->output())];
                return;
            }

            $data = json_decode(trim($result->output()), true);
            if (! is_array($data) || isset($data['error'])) {
                $this->destinatarios[$cliente] = ['error' => $data['error'] ?? 'Respuesta no reconocida del script.'];
                return;
            }

            $this->destinatarios[$cliente] = $this->listaDestinatarios($cliente, $data);
        } catch (\Throwable $e) {
            $this->destinatarios[$cliente] = ['error' => $e->getMessage()];
        }
    }

    /** Fin de «Cargar lista» en el PC: el JSON de listar_destinatarios.py no se enseña en la Salida, se lee como en local. */
    protected function postDestinatarios(array $ctx, int $desde, array $oks): void
    {
        $cliente = $ctx['cliente'];
        $texto = trim(substr($this->salida, $desde));
        $this->salida = substr($this->salida, 0, $ctx['ini']);
        $ini = strpos($texto, '{');
        $data = $ini === false ? null : json_decode(substr($texto, $ini), true);
        if (! ($oks[0] ?? false) || ! is_array($data) || isset($data['error'])) {
            $this->destinatarios[$cliente] = ['error' => is_array($data) && isset($data['error']) ? $data['error'] : ($texto ?: 'Respuesta no reconocida del PC.')];
            return;
        }
        $this->destinatarios[$cliente] = $this->listaDestinatarios($cliente, $data);
    }

    /** Suma: los destinatarios salen de Entidades (4-dic-2026). Balerga sigue con su Excel. */
    public static function usaEntidades(string $cliente): bool
    {
        return $cliente === 'Suma';
    }

    /** Lo que se enseña en la columna Destinatarios a partir de lo que devuelve listar_destinatarios.py. */
    protected function listaDestinatarios(string $cliente, array $data): array
    {
        if (self::usaEntidades($cliente)) {
            $r = EnvioFacturas::pantalla($data['lote'] ?? null);
            if (! empty($r['lote']['ruta'])) {
                $r['lote']['rutaWindows'] = $this->rutaWindows($r['lote']['ruta']);
            }
            if (! empty($r['lote']['dir'])) {   // de entrada, solo lo que va a salir: con factura en este envío y «enviar = sí»
                $this->soloLote[$cliente] = true;
                $this->filtroEnviar[$cliente] = 'si';
            }

            return $r + ['avisos' => $data['avisos'] ?? [], 'xlsxPathWindows' => '', 'xlsxUrl' => ''];
        }

        return [
            'filas' => $data['filas'] ?? [],
            'xlsxPathWindows' => $this->rutaWindows($data['xlsx_path'] ?? ''),
            'xlsxUrl' => $this->fileUrl($data['xlsx_path'] ?? ''),
            'avisos' => $data['avisos'] ?? [],
            'lote' => $data['lote'] ?? null,
        ];
    }

    /** Fichero con los destinatarios de Entidades que acompaña a la tarea de envío (carpeta privada de Appmos). */
    protected function ficheroDestinatarios(): string
    {
        Storage::disk('local')->put('facturacion-pdf/destinatarios-suma.json', json_encode(['entidades' => EnvioFacturas::paraTarea()], JSON_UNESCAPED_UNICODE));

        return Storage::disk('local')->path('facturacion-pdf/destinatarios-suma.json');
    }

    /**
     * Cambia 'enviar' o 'mail' de una fila SOLO en pantalla y lo apunta en $cambios; no toca el Excel hasta que se pulsa
     * «Guardar en TODO» (guardarCambios), que aplica todos los cambios de golpe en un PC abriendo el Excel una sola vez.
     */
    public function editarDestinatario(string $cliente, int $fila, string $campo, ?string $valor = ''): void
    {
        if (! isset($this->clientes()[$cliente]) || ! in_array($campo, ['enviar', 'mail', 'estado', 'idioma'], true)) {
            return;
        }
        $valor = trim((string) $valor);   // Laravel convierte '' en null en las peticiones
        foreach (($this->destinatarios[$cliente]['filas'] ?? []) as $i => $f) {
            if ((int) $f['fila'] !== $fila) {
                continue;
            }
            $c = $this->cambios[$cliente][$fila] ?? ['cliente' => $f['cliente'], 'orig' => ['mail' => $f['mail'], 'enviar' => $f['enviar'] ? '1' : '', 'estado' => $f['estado'] ?? '', 'idioma' => $f['idioma'] ?? '']];
            if (in_array($campo, ['mail', 'estado', 'idioma'], true)) {
                $this->destinatarios[$cliente]['filas'][$i][$campo] = $valor;
            } else {
                $this->destinatarios[$cliente]['filas'][$i]['enviar'] = $valor === '1';
                $this->destinatarios[$cliente]['filas'][$i]['enviar_raw'] = $valor;
            }
            if ($valor === $c['orig'][$campo]) {
                unset($c[$campo]);   // vuelve a lo que había: ya no es un cambio
            } else {
                $c[$campo] = $valor;
            }
            if (isset($c['mail']) || isset($c['enviar']) || isset($c['estado']) || isset($c['idioma'])) {
                $this->cambios[$cliente][$fila] = $c;
            } else {
                unset($this->cambios[$cliente][$fila]);
            }
            return;
        }
    }

    /** Cambia el Estado de un cliente (activo, baja, inactivo, liquidada; nunca vacío). Si deja de estar activo, Enviar pasa a no. */
    public function cambiarEstado(string $cliente, int $fila, string $estado): void
    {
        if (! in_array($estado, ['activo', 'baja', 'inactivo', 'liquidada'], true)) {
            return;
        }
        $this->editarDestinatario($cliente, $fila, 'estado', $estado);
        if ($estado !== 'activo') {
            $this->editarDestinatario($cliente, $fila, 'enviar', '');
        }
    }

    public function descartarCambios(string $cliente): void
    {
        unset($this->cambios[$cliente]);
        $this->cargarDestinatarios($cliente);
    }

    /** Un solo trabajo en un PC: abre el Excel (ToDO Alex), aplica todos los cambios apuntados y guarda. */
    public function guardarCambios(string $cliente): void
    {
        $lista = [];
        foreach (($this->cambios[$cliente] ?? []) as $fila => $c) {
            $lista[] = ['fila' => (int) $fila, 'cliente' => $c['cliente']] + array_intersect_key($c, ['mail' => 1, 'enviar' => 1, 'estado' => 1, 'idioma' => 1]);
        }
        if (! isset($this->clientes()[$cliente]) || ! $lista) {
            return;
        }
        if (self::usaEntidades($cliente)) {
            $n = EnvioFacturas::guardar($this->cambios[$cliente]);
            unset($this->cambios[$cliente]);
            $this->salida .= "\n\n[".date('H:i:s')."] ✔ {$cliente}: guardado en Entidades ({$n} entidad(es)).";
            return;
        }
        $args = ['--client', $cliente, '--cambios', json_encode($lista, JSON_UNESCAPED_UNICODE)];
        $etiqueta = "Acciones PDF · {$cliente} · guardar ".count($lista).' cambio(s) en TODO';
        if ($this->remoto()) {
            $this->lanzarEnCola([['script' => 'herramientas/editar_destinatario.py', 'args' => $args, 'timeout' => 170, 'etiqueta' => $etiqueta]],
                ['post' => 'postGuardarCambios', 'ctx' => ['cliente' => $cliente, 'enviados' => $this->cambios[$cliente]]]);
            return;
        }
        if (! config('contabilidad.ejecucion_local')) {
            return;
        }
        $result = Process::path($this->scriptDir())->timeout(170)->run([$this->pythonBin(), 'herramientas/editar_destinatario.py', ...$args]);
        if ($result->successful()) {
            unset($this->cambios[$cliente]);
        } else {
            $this->salida .= "\n\n⚠️ ".trim($result->output()."\n".$result->errorOutput());
        }
    }

    /** Fin de guardarCambios en el PC: si fue bien se quitan los cambios guardados (los hechos mientras tanto se conservan); si no, quedan apuntados y el motivo está en la Salida. */
    protected function postGuardarCambios(array $ctx, int $desde, array $oks): void
    {
        if (! ($oks[0] ?? false)) {
            return;
        }
        $cliente = $ctx['cliente'];
        foreach ($ctx['enviados'] as $fila => $c) {
            if (($this->cambios[$cliente][$fila] ?? null) === $c) {
                unset($this->cambios[$cliente][$fila]);
            }
        }
        if (empty($this->cambios[$cliente])) {
            unset($this->cambios[$cliente]);
        }
    }

    /** Filas que se enseñan por cliente: solo las activas (Estado vacío) + las que tienen un cambio sin guardar + todas si se marca «ver inactivas». */
    public function getDestinatariosVisiblesProperty(): array
    {
        $out = [];
        foreach (array_keys($this->clientes()) as $id) {
            $d = $this->destinatarios[$id] ?? null;
            $filas = (! $d || isset($d['error'])) ? [] : $d['filas'];
            if (empty($this->verInactivas[$id])) {
                $filas = array_values(array_filter($filas, fn ($f) => in_array(mb_strtolower(trim($f['estado'] ?? '')), ['', 'activo', 'activa'], true) || isset($this->cambios[$id][$f['fila']])));
            }
            if (! empty($this->soloLote[$id])) {
                $filas = array_values(array_filter($filas, fn ($f) => ! empty($f['en_lote'])));
            }
            $out[$id] = $filas;
        }
        return $out;
    }

    public function getDestinatariosFiltradosProperty(): array
    {
        $out = [];
        foreach ($this->destinatariosVisibles as $id => $filas) {
            $filtro = $this->filtroEnviar[$id] ?? 'todos';
            if ($filtro === 'si') {
                $filas = array_values(array_filter($filas, fn ($f) => $f['enviar']));
            } elseif ($filtro === 'no') {
                $filas = array_values(array_filter($filas, fn ($f) => ! $f['enviar']));
            }
            $out[$id] = $filas;
        }
        return $out;
    }

    /** /mnt/e/Foo/Bar  ->  E:\Foo\Bar */
    protected function rutaWindows(string $p): string
    {
        if (preg_match('#^/mnt/([a-z])/(.*)$#i', $p, $m)) {
            return strtoupper($m[1]).':\\'.str_replace('/', '\\', $m[2]);
        }
        return $p;
    }

    /** /mnt/e/Foo/Bar  ->  file:///E:/Foo/Bar */
    protected function fileUrl(string $p): string
    {
        if (preg_match('#^/mnt/([a-z])/(.*)$#i', $p, $m)) {
            return 'file:///'.strtoupper($m[1]).':/'.str_replace('%2F', '/', rawurlencode($m[2]));
        }
        return 'file://'.$p;
    }

    /**
     * Igual que Contabilidad\Procesos::ejecutarScript: cualquier fallo (el
     * proceso, el propio report() si el log tampoco fuera escribible, o
     * cualquier otra excepción) se convierte en un aviso en pantalla, nunca
     * en un error que rompa la página.
     */
    /**
     * Devuelve ['ok' => bool, 'archivos' => rutas absolutas marcadas por el
     * script con líneas "RESULT_FILE: <ruta>" (no se muestran en la caja de
     * Salida; se enseñan como enlace aparte -- mismo mecanismo que
     * Contabilidad\Procesos).
     */
    protected function ejecutarScript(array $args, int $timeout, string $etiqueta): array
    {
        if (! config('contabilidad.ejecucion_local')) {
            $this->salida .= '⚠️ Opción no válida. Solo ejecutable desde un terminal autorizado.';
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nOpción no válida. Solo ejecutable desde un terminal autorizado.");
            return ['ok' => false, 'archivos' => []];
        }

        try {
            $result = Process::path($this->scriptDir())->timeout($timeout)->run($args);
            $texto = trim($result->output()."\n".$result->errorOutput());
            $archivos = [];
            if (preg_match_all('/^RESULT_FILE:\s*(.+?)\s*$/m', $texto, $m)) {
                $archivos = array_map('trim', $m[1]);
                $texto = trim(preg_replace('/^RESULT_FILE:.*(\r?\n)?/m', '', $texto));
            }
            $this->salida .= $texto;
            if ($result->successful()) {
                $this->dispatch('proceso-terminado', mensaje: "✅ {$etiqueta}\nTerminado correctamente.");
                return ['ok' => true, 'archivos' => $archivos];
            }
            $this->salida .= "\n\n⚠️ El proceso terminó con código de salida ".$result->exitCode().'.';
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nTerminó con error (código ".$result->exitCode().'). Mira la caja de Salida para el detalle.');
            return ['ok' => false, 'archivos' => $archivos];
        } catch (\Throwable $e) {
            $this->salida .= "\n\n⚠️ EXCEPCIÓN AL EJECUTAR (cópialo tal cual):\n"
                .get_class($e).': '.$e->getMessage()."\n"
                .'en '.$e->getFile().':'.$e->getLine()."\n"
                .'comando: '.implode(' ', array_map(fn ($a) => "'".$a."'", $args))."\n"
                ."traza:\n".implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 8));
            $this->dispatch('proceso-terminado', mensaje: "⚠️ {$etiqueta}\nExcepción al ejecutar. Mira la caja de Salida para el detalle.");
            try {
                report($e);
            } catch (\Throwable $ignored) {
                // Si ni siquiera se puede registrar el error, no debe romper la pantalla por eso.
            }
            return ['ok' => false, 'archivos' => []];
        }
    }

    /** Añade rutas RESULT_FILE a $resultados[$cliente] (ruta Windows + copiar), sin duplicar. */
    protected function anexarResultados(string $cliente, array $rutas): void
    {
        $yaEstan = array_column($this->resultados[$cliente] ?? [], 'ruta');
        foreach ($rutas as $ruta) {
            $win = $this->rutaWindows($ruta);
            if (in_array($win, $yaEstan, true)) {
                continue;
            }
            $yaEstan[] = $win;
            $this->resultados[$cliente][] = ['ruta' => $win, 'url' => $this->fileUrl($ruta)];
        }
    }

    // ---- Remesa de Balerga para el Banco Sabadell (1-dic-2026) -----------------------------------------------------------
    /** Fecha de cobro (AAAA-MM-DD); vacío = el día hábil siguiente a la fecha de las facturas. */
    public string $remesaCobro = '';

    protected function pasoRemesa(): array
    {
        $args = ['generar'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->remesaCobro)) {
            $args = array_merge($args, ['--cobro', $this->remesaCobro]);
        }

        return ['script' => 'remesa_balerga.py', 'args' => $args, 'timeout' => 60, 'etiqueta' => 'Remesa Balerga (Banco Sabadell)'];
    }

    /** «Regenerar remesa»: la rehace desde el último lote de facturas de Balerga (sin tocar el correo). */
    public function regenerarRemesa(): void
    {
        if (! $this->remoto()) {
            $this->salida .= "\n\n⚠️ La remesa se genera desde la web (un PC trabajador la prepara).";

            return;
        }
        $this->resultados['Balerga'] = [];
        $this->lanzarEnCola([$this->pasoRemesa()], ['resultados' => 'Balerga']);
    }

    /** Última remesa generada: resumen y enlace firmado del fichero (persiste aunque se recargue la página). */
    public function remesaEstado(): array
    {
        $vacio = ['enCurso' => false, 'texto' => '', 'nombre' => '', 'enlace' => null, 'fecha' => '', 'ok' => null];
        if (! Schema::hasTable('tareas')) {
            return $vacio;
        }
        $t = DB::table('tareas')->where('proceso', 'pc.script')->where('parametros', 'like', '%remesa_balerga.py%')->orderByDesc('id')->first(['id', 'estado', 'resultado', 'created_at']);
        if (! $t) {
            return $vacio;
        }
        $vacio['enCurso'] = in_array($t->estado, ['pendiente', 'en_curso', 'preparando'], true);
        $vacio['fecha'] = date('d/m/Y H:i', strtotime((string) $t->created_at));
        foreach ((json_decode((string) $t->resultado, true) ?: [])['pasos'] ?? [] as $p) {
            if (($p['script'] ?? '') !== 'remesa_balerga.py') {
                continue;
            }
            $vacio['ok'] = ! empty($p['ok']);
            $vacio['texto'] = trim(preg_replace('/^RESULT_FILE:.*$/m', '', (string) ($p['salida'] ?? '')));
            foreach ($p['ficheros'] ?? [] as $f) {
                if (! empty($f['subido'])) {
                    $vacio['nombre'] = (string) $f['nombre'];
                    $vacio['enlace'] = URL::temporarySignedRoute('contabilidad.tarea-fichero', now()->addHours(2), ['id' => $t->id, 'nombre' => $vacio['nombre']]);
                }
            }
        }

        return $vacio;
    }

    // ---- Control de facturación (3-nov-2026, pestaña Suma) -------------------------------------------------------------
    /** Excel «ResumenCliente_*.xlsx» de SAGE subido para montar el «control facturacion AAAA MM.xlsx» en OneDrive. */
    public $controlExcel = null;

    public string $controlAviso = '';

    /** Estado del proceso: última tarea, si hay una en curso y el enlace de descarga del resultado. */
    public function controlEstado(): array   // método y no propiedad calculada: Livewire cachea estas últimas por petición y el estado cambia al lanzar la tarea
    {
        $vacio = ['ultima' => null, 'enCurso' => false, 'enlace' => null];
        if (! Schema::hasTable('tareas')) {
            return $vacio;
        }
        $t = DB::table('tareas')->where('proceso', 'pc.control_facturacion')->orderByDesc('id')->first(['id', 'estado', 'resultado', 'created_at']);
        if (! $t) {
            return $vacio;
        }
        $t->r = $t->resultado ? (json_decode($t->resultado, true) ?: []) : [];
        $enlace = $t->estado === 'ok' && ! empty($t->r['ficheros'][0])
            ? URL::temporarySignedRoute('contabilidad.tarea-fichero', now()->addHours(2), ['id' => $t->id, 'nombre' => $t->r['ficheros'][0]]) : null;

        return ['ultima' => $t, 'enCurso' => in_array($t->estado, ['pendiente', 'en_curso', 'preparando'], true), 'enlace' => $enlace];
    }

    /** Código de cliente (SAGE) → modo de pago y día de cobro, de Entidades. Un cliente puede llevar varios códigos («430084/430229»). */
    protected function entidadesControl(): array
    {
        $mapa = [];
        foreach (Entidad::whereNotNull('codigo_cliente')->where('codigo_cliente', '<>', '')->with(['metodopago', 'repartos'])->get() as $e) {
            $corto = (string) ($e->metodopago->metodopagocorto ?? '');
            $modo = ['Recibo' => 'Dom', 'Transferencia' => 'Transf'][$corto] ?? ($corto !== '' && ! in_array($corto, ['No.Def', 'No Aplica'], true) ? $corto : null);
            preg_match_all('/\d+/', (string) $e->codigo_cliente, $m);
            foreach ($m[0] as $cod) {
                $mapa[(int) $cod] ??= ['modo' => $modo, 'dia' => $e->diavencimiento ?: null, 'aviso' => (bool) preg_match('/marta\s+avisa/i', (string) $e->observaciones),
                    'reparto' => $e->repartoMapa()];
            }
        }

        return $mapa;
    }

    /** Personas del reparto (tabla reparto_personas) para el script: clave, nombre y % de retención de IRPF. */
    protected function personasReparto(): array
    {
        return \App\Models\RepartoPersona::orderBy('id')->get(['clave', 'nombre', 'iniciales', 'retencion'])->map(fn ($p) => ['clave' => $p->clave, 'nombre' => $p->nombre, 'iniciales' => $p->iniciales, 'retencion' => (float) $p->retencion])->all();
    }

    /** Paso de confirmación de «Enviar a Susana» (el envío real va en dos clics). */
    public bool $confirmarEnvioControl = false;

    /** Sin Excel, el control sale de las facturas en PDF del mes (4-dic-2026) y se envía a Susana; con Excel de SAGE, de él. */
    public function generarControl(): void
    {
        $this->controlAviso = '';
        $this->confirmarEnvioControl = false;
        if ($this->controlExcel) {
            $this->validate(['controlExcel' => 'file|max:20480|mimes:xlsx']);
        }
        if (! $this->puedeLanzarControl()) {
            return;
        }
        $params = ['entidades' => ['archivo' => 'entidades.json'], 'personas' => $this->personasReparto(), 'ajustes' => $this->ajustesParaTarea(), 'periodo' => $this->mesSuma];
        if ($this->controlExcel) {
            $params['entrada'] = ['archivo' => 'export.xlsx', 'nombre' => basename(str_replace('\\', '/', $this->controlExcel->getClientOriginalName()))];
        } else {
            $params['clientes'] = ['archivo' => 'clientes.json'];
            $lote = $this->destinatarios['Suma']['lote'] ?? [];
            $params['esperadas'] = ($lote['dir'] ?? '') === $this->mesSuma ? array_values(array_filter(array_column($lote['facturas'] ?? [], 'factura'))) : [];
        }
        $id = ColaTareas::crear('pc.control_facturacion', $params, ColaTareas::pcElegido() ?: null, auth()->id(), null, null, 'preparando');
        $dir = ColaTareas::carpetaEntradas($id);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if ($this->controlExcel) {
            copy($this->controlExcel->getRealPath(), $dir.'/export.xlsx');
        } else {
            file_put_contents($dir.'/clientes.json', json_encode(DB::table('entidades')->whereNull('deleted_at')->orderBy('id')->get(['entidad', 'alias', 'nif', 'codigo_cliente']), JSON_UNESCAPED_UNICODE));
        }
        file_put_contents($dir.'/entidades.json', json_encode($this->entidadesControl(), JSON_UNESCAPED_UNICODE));
        ColaTareas::liberar($id);
        $this->controlExcel = null;
    }

    /** «Enviar a Susana»: el control que ya está en OneDrive (porque no salió solo o hay que repetirlo). Dos clics. */
    public function enviarControl(): void
    {
        $this->controlAviso = '';
        if (! $this->confirmarEnvioControl) {
            $this->confirmarEnvioControl = true;

            return;
        }
        $this->confirmarEnvioControl = false;
        if (! $this->puedeLanzarControl()) {
            return;
        }
        ColaTareas::crear('pc.control_facturacion', ['accion' => 'enviar', 'periodo' => $this->mesSuma], ColaTareas::pcElegido() ?: null, auth()->id());
    }

    protected function puedeLanzarControl(): bool
    {
        if ($this->controlEstado()['enCurso']) {
            $this->controlAviso = 'Ya hay un control de facturación en marcha.';

            return false;
        }
        if (DB::table('trabajadores')->where('activo', true)->where('ultimo_latido', '>=', now()->subSeconds(ColaTareas::LATIDO_MAX))->count() === 0) {
            $this->controlAviso = '⚠️ No hay ningún PC trabajador conectado ahora mismo (mira la barra de arriba).';

            return false;
        }

        return true;
    }

    /** Última tarea de «Regenerar reparto» (Marta/Susana) y enlace del Excel. */
    public function repartoEstado(): array
    {
        $vacio = ['ultima' => null, 'enCurso' => false, 'enlace' => null, 'error' => null, 'nombre' => null];
        if (! Schema::hasTable('tareas')) {
            return $vacio;
        }
        $t = DB::table('tareas')->whereIn('proceso', ['pc.reparto_susana', 'pc.control_facturacion'])->orderByDesc('id')->first(['id', 'proceso', 'estado', 'resultado']);
        if (! $t) {
            return $vacio;
        }
        $t->r = $t->resultado ? (json_decode($t->resultado, true) ?: []) : [];
        $enCurso = $t->proceso === 'pc.reparto_susana' && in_array($t->estado, ['pendiente', 'en_curso', 'preparando'], true);
        // el último reparto = última tarea (control o regeneración) que dejó uno
        $u = DB::table('tareas')->whereIn('proceso', ['pc.reparto_susana', 'pc.control_facturacion'])->where('estado', 'ok')->orderByDesc('id')->limit(10)->get(['id', 'proceso', 'resultado'])
            ->first(function ($x) {
                $r = json_decode($x->resultado ?: '[]', true) ?: [];
                foreach ($r['ficheros'] ?? [] as $f) {
                    if (str_starts_with($f, 'reparto ')) {
                        return true;
                    }
                }

                return false;
            });
        $r = $u ? (json_decode($u->resultado, true) ?: []) : [];
        $nombre = collect($r['ficheros'] ?? [])->first(fn ($f) => str_starts_with($f, 'reparto '));

        return ['ultima' => $u ? (object) ['r' => $r, 'estado' => 'ok'] : null, 'enCurso' => $enCurso, 'error' => $t->proceso === 'pc.reparto_susana' && $t->estado !== 'ok' && ! $enCurso ? ($t->r['error'] ?? 'falló') : null,
            'enlace' => $u && $nombre ? URL::temporarySignedRoute('contabilidad.tarea-fichero', now()->addHours(2), ['id' => $u->id, 'nombre' => $nombre]) : null, 'nombre' => $nombre];
    }

    /** Líneas «fuera» del reparto (tabla reparto_ajustes), editables en la tarjeta Suma (1-dic-2026). */
    public array $ajustesReparto = [];

    public bool $ajustesAbiertos = false;

    public string $ajustesAviso = '';

    public function abrirAjustesReparto(): void
    {
        $this->ajustesAviso = '';
        $this->ajustesReparto = Schema::hasTable('reparto_ajustes')
            ? DB::table('reparto_ajustes')->orderBy('id')->get()->map(fn ($a) => ['concepto' => $a->concepto, 'importes' => json_decode($a->importes, true) ?: [],
                'meses' => (string) $a->meses, 'activo' => (bool) $a->activo])->all()
            : [];
        // Columnas (personas) de la tabla: las que ya llevan algún importe + las añadidas a mano en esta sesión
        $conImporte = collect($this->ajustesReparto)->flatMap(fn ($a) => collect($a['importes'])->filter(fn ($v) => $v !== null && $v !== '' && (float) $v != 0)->keys())->all();
        // la primera vez salen todas las personas de reparto (se pueden quitar); después, las que ya había + las con importe
        $base = $this->columnasAjuste ?: (\Illuminate\Support\Facades\Schema::hasTable('reparto_personas') ? \App\Models\RepartoPersona::orderBy('id')->pluck('clave')->all() : []);
        $this->columnasAjuste = array_values(array_unique(array_merge($base, $conImporte)));
        $this->ajustesAbiertos = true;
    }

    /** Claves de las personas que son columna en las líneas fuera del reparto. */
    public array $columnasAjuste = [];

    /** Quita una columna (y los importes de esa persona en las líneas, hasta que se guarde). No borra a la persona. */
    public function quitarColumnaAjuste(string $clave): void
    {
        $this->columnasAjuste = array_values(array_diff($this->columnasAjuste, [$clave]));
        foreach ($this->ajustesReparto as $i => $a) {
            unset($this->ajustesReparto[$i]['importes'][$clave]);
        }
    }

    /** Pliega/despliega la zona de líneas fuera del reparto sin perder lo que se esté editando. */
    public function plegarAjustesReparto(): void
    {
        $this->ajustesAbiertos = ! $this->ajustesAbiertos;
    }

    /** Persona del equipo de Suma que se quiere añadir como columna de las líneas fuera del reparto. */
    public string $personaAjuste = '';

    /** Añade una columna (persona) a las líneas fuera del reparto: cualquiera del equipo de Suma; se crea su ficha de reparto si no la tenía. */
    public function updatedPersonaAjuste(): void
    {
        $this->anadirPersonaAjuste();
    }

    public function anadirPersonaAjuste(): void
    {
        if ($this->personaAjuste !== '' && ($suma = \App\Models\Suma::find((int) $this->personaAjuste))) {
            $this->columnasAjuste = array_values(array_unique(array_merge($this->columnasAjuste, [\App\Models\RepartoPersona::deSuma($suma)->clave])));
        }
        $this->personaAjuste = '';
    }

    public function anadirAjusteReparto(): void
    {
        $this->ajustesReparto[] = ['concepto' => '', 'importes' => [], 'meses' => '', 'activo' => true];
    }

    public function quitarAjusteReparto(int $i): void
    {
        unset($this->ajustesReparto[$i]);
        $this->ajustesReparto = array_values($this->ajustesReparto);
    }

    public function guardarAjustesReparto(): void
    {
        $this->ajustesAviso = '';
        $filas = [];
        foreach ($this->ajustesReparto as $k => $a) {
            $concepto = trim((string) ($a['concepto'] ?? ''));
            $importes = collect($a['importes'] ?? [])->map(fn ($v) => is_numeric(str_replace(',', '.', (string) $v)) ? round((float) str_replace(',', '.', (string) $v), 2) : 0)
                ->filter(fn ($v) => $v != 0)->all();
            if ($concepto === '' && ! $importes) {
                continue;
            }
            $meses = collect(preg_split('/[\s,;]+/', (string) ($a['meses'] ?? ''), -1, PREG_SPLIT_NO_EMPTY));
            if ($concepto === '' || $meses->contains(fn ($m) => ! preg_match('/^\d{4}-\d{2}$/', $m))) {
                $this->ajustesAviso = '⚠️ Línea '.($k + 1).': falta el concepto o algún mes no es AAAA-MM (ej. 2026-11). No se ha guardado nada.';

                return;
            }
            $filas[] = ['concepto' => $concepto, 'importes' => json_encode($importes), 'meses' => $meses->implode(',') ?: null, 'activo' => (bool) ($a['activo'] ?? true),
                'created_at' => now(), 'updated_at' => now()];
        }
        DB::transaction(function () use ($filas) {
            DB::table('reparto_ajustes')->delete();
            if ($filas) {
                DB::table('reparto_ajustes')->insert($filas);
            }
        });
        $this->abrirAjustesReparto();
        $this->ajustesAviso = '✓ Guardado. Pulsa «🔄 Regenerar reparto» para rehacer el Excel con estas líneas.';
    }

    /** Lo que se manda al PC: [{concepto, <clave persona>: importe, meses: [...]}] (solo las activas). */
    protected function ajustesParaTarea(): array
    {
        if (! Schema::hasTable('reparto_ajustes')) {
            return [];
        }

        return DB::table('reparto_ajustes')->where('activo', true)->orderBy('id')->get()
            ->map(fn ($a) => ['concepto' => $a->concepto] + (json_decode($a->importes, true) ?: []) + ['meses' => $a->meses ? explode(',', $a->meses) : []])->all();
    }

    public function regenerarReparto(): void
    {
        $this->controlAviso = '';
        if ($this->repartoEstado()['enCurso']) {
            $this->controlAviso = 'Ya se está regenerando el reparto.';

            return;
        }
        if (DB::table('trabajadores')->where('activo', true)->where('ultimo_latido', '>=', now()->subSeconds(ColaTareas::LATIDO_MAX))->count() === 0) {
            $this->controlAviso = '⚠️ No hay ningún PC trabajador conectado ahora mismo (mira la barra de arriba).';

            return;
        }
        $id = ColaTareas::crear('pc.reparto_susana', ['entidades' => ['archivo' => 'entidades.json'], 'personas' => $this->personasReparto(), 'ajustes' => $this->ajustesParaTarea(), 'periodo' => $this->mesSuma], ColaTareas::pcElegido() ?: null, auth()->id(), null, null, 'preparando');
        $dir = ColaTareas::carpetaEntradas($id);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir.'/entidades.json', json_encode($this->entidadesControl(), JSON_UNESCAPED_UNICODE));
        ColaTareas::liberar($id);
    }

    public function updatedMesSuma(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->mesSuma)) {
            $this->mesSuma = now()->format('Y-m');
        }
        session(['facturacion-pdf.mes-'.strtolower($this->solo) => $this->mesSuma]);
        $this->mesConfirmado = [];
        $this->alarmaMes = [];
    }

    /** «Mes MM/AAAA» para los textos. */
    public function etiquetaMes(string $ym): string
    {
        return preg_match('/^(\d{4})-(\d{2})$/', $ym, $m) ? $m[2].'/'.$m[1] : $ym;
    }

    /** Mes (AAAA-MM) de las facturas separadas, sacado de la carpeta del lote («…/Salida/2026-12») que dice la salida; '' si no se ve. */
    protected function mesDeSalida(string $texto): string
    {
        return preg_match('#Salida[/\\\\](\d{4})-(\d{2})#', $texto, $m) ? $m[1].'-'.$m[2] : '';
    }

    /** Si el lote separado no es del mes elegido, abre la alarma propia (no la del navegador). Devuelve true si hay diferencia. */
    protected function avisarMesDistinto(string $cliente): bool
    {
        $lote = (string) ($this->estado[$cliente]['mesLote'] ?? '');
        if ($this->solo === '' || $lote === '' || $lote === $this->mesSuma) {
            return false;
        }
        $this->alarmaMes = ['titulo' => 'Las facturas no son del mes elegido', 'lote' => $lote, 'lineas' => [
            'Has elegido trabajar el mes '.$this->etiquetaMes($this->mesSuma).', pero las facturas del PDF son de '.$this->etiquetaMes($lote).'.',
            'Si es el PDF equivocado, empieza de nuevo con el del mes correcto; si el mes elegido es el que falla, cámbialo.',
        ]];

        return true;
    }

    public function cerrarAlarmaMes(): void
    {
        $this->alarmaMes = [];
    }

    /** «Usar el mes de las facturas»: cambia el combo al mes del lote. */
    public function usarMesDelLote(): void
    {
        $lote = (string) ($this->alarmaMes['lote'] ?? '');
        if (preg_match('/^\d{4}-\d{2}$/', $lote)) {
            $this->mesSuma = $lote;
            $this->updatedMesSuma();
        }
        $this->alarmaMes = [];
    }

    /** «Enviar igualmente»: se da por bueno el mes distinto y se sigue con el envío. */
    public function enviarMesIgualmente(): void
    {
        $this->mesConfirmado[$this->solo] = true;
        $this->alarmaMes = [];
        $this->enviarCorreos($this->solo);
    }

    /** «· mes 12/2026» según la carpeta del último lote (…/Salida/2026-12) que se ve en la salida o en los destinatarios; vacío si no se ve. */
    public function mesLote(string $cliente): string
    {
        if ($this->solo !== '' && $this->mesSuma !== '') {
            return '· mes '.$this->etiquetaMes($this->mesSuma);
        }
        $texto = ($this->salidaCliente[$cliente] ?? '').' '.($this->destinatarios[$cliente]['lote']['dir'] ?? '');

        return preg_match('#Salida[/\\\\](\d{4})-(\d{2})#', $texto, $m) ? '· mes '.$m[2].'/'.$m[1] : '';
    }

    public function render()
    {
        return view('livewire.contabilidad.facturacion-pdf');
    }
}
