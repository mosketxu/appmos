<?php

namespace App\Http\Controllers;

use App\Models\Ficha;
use App\Models\FichaAdjunto;
use Illuminate\Support\Facades\Storage;

class FichaAdjuntoController extends Controller
{
    /** Descarga de un adjunto: solo si la ficha es de una entidad que el usuario ve (scope de Ficha). */
    public function ver(FichaAdjunto $adjunto)
    {
        abort_unless(Ficha::whereKey($adjunto->ficha_id)->exists(), 404);
        abort_unless(Storage::disk('local')->exists($adjunto->ruta), 404);

        return Storage::disk('local')->download($adjunto->ruta, $adjunto->nombre);
    }
}
