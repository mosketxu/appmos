<?php

namespace App\Http\Livewire\Concerns;

use App\Support\GraphMail;
use Illuminate\Support\Facades\Cache;

/**
 * «Archivar enviados» (7-dic-2026): lleva cada correo de Elementos enviados a la carpeta donde está el resto de su conversación.
 * Solo los evidentes: toda la conversación en UNA carpeta y nada en la Bandeja de entrada (lo que está en la entrada es un tema pendiente).
 */
trait ArchivarEnviados
{
    /** null = panel cerrado. */
    public ?array $archivo = null;

    public array $archivoNo = [];

    public function prepararArchivo(): void
    {
        $b = $this->buzon();
        $rutas = array_column($this->todasLasCarpetas(), 'ruta', 'id');
        $fuera = array_filter(array_map(fn ($n) => GraphMail::carpetaConocida($b, $n), ['sentitems', 'drafts', 'deleteditems', 'junkemail']));
        $entrada = GraphMail::carpetaConocida($b, 'inbox');
        $enviados = GraphMail::enviados($b, 200);
        $hilos = GraphMail::carpetasDeConversaciones($b, array_values(array_unique(array_column($enviados, 'conversacion'))));
        $mover = [];
        $resto = ['pendientes' => 0, 'sin' => 0, 'varias' => 0];
        foreach ($enviados as $m) {
            $c = array_values(array_diff($hilos[$m['conversacion']] ?? [], $fuera));
            if (in_array($entrada, $c, true)) {
                $resto['pendientes']++;
            } elseif (count($c) > 1) {
                $resto['varias']++;
            } elseif (! $c || ! isset($rutas[$c[0]])) {
                $resto['sin']++;
            } else {
                $mover[] = ['id' => $m['id'], 'asunto' => $m['asunto'], 'para' => $m['para'], 'fecha' => $m['fecha'], 'destino' => $c[0], 'ruta' => $rutas[$c[0]]];
            }
        }
        $this->archivo = ['mover' => $mover, 'resto' => $resto];
        $this->archivoNo = [];
    }

    public function archivar(): void
    {
        $n = $fallos = 0;
        foreach ($this->archivo['mover'] ?? [] as $m) {
            if (in_array($m['id'], $this->archivoNo, true)) {
                continue;
            }
            try {
                GraphMail::mover($this->buzon(), $m['id'], $m['destino']);
                $n++;
            } catch (\RuntimeException $e) {
                $fallos++;
            }
        }
        $this->cerrarArchivo();
        $this->limpiarMarcas();
        $this->revisarSel = true;
        Cache::forever('correo_claude_v', $this->v() + 1);
        $this->aviso = "$n ".($n === 1 ? 'correo enviado archivado' : 'correos enviados archivados').($fallos ? " ($fallos no se han podido mover)" : '').'.';
    }

    public function cerrarArchivo(): void
    {
        $this->archivo = null;
        $this->archivoNo = [];
    }
}
