<?php

namespace App\Http\Controllers;

use App\Models\Facturacion;
use Illuminate\Support\Facades\Storage;

/**
 * PDF de las facturas emitidas (storage/app/public/facturas). Hasta el 5-dic-2026 Apache los servía sin sesión; ahora public/.htaccess
 * manda /storage/facturas/… aquí: con sesión, permiso de ver facturas y solo las de las entidades de cada uno.
 */
class FacturaPdfController extends Controller
{
    public function ver(string $ruta)
    {
        $ruta = 'facturas/'.$ruta;
        abort_if(str_contains($ruta, '..') || ! str_ends_with(strtolower($ruta), '.pdf'), 404);
        // el scope de Facturacion deja solo las de entidades permitidas; un PDF sin factura en la BD solo lo ve quien ve todas
        $suya = Facturacion::where('ruta', dirname($ruta))->where('fichero', basename($ruta))->exists();
        abort_unless($suya || auth()->user()->can('entidades.todas'), 404);
        abort_unless(Storage::disk('public')->exists($ruta), 404);

        return response()->file(Storage::disk('public')->path($ruta), [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
