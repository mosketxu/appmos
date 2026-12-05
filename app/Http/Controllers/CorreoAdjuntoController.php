<?php

namespace App\Http\Controllers;

use App\Support\GraphMail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Vista previa de un PDF adjunto de ✉ Correo: solo del buzón de quien lo pide, solo PDF, nunca se guarda en disco. */
class CorreoAdjuntoController extends Controller
{
    /** Descarga de cualquier adjunto (5-dic-2026), también correos adjuntos. Siempre como fichero a guardar, nunca se abre en la web. */
    public function descargar(Request $r)
    {
        $buzon = mb_strtolower((string) auth()->user()?->email);
        abort_if($buzon === '', 403);
        $m = (string) $r->query('m');
        $a = (string) $r->query('a');
        abort_if($m === '' || $a === '' || strlen($m) > 400 || strlen($a) > 400, 404);
        try {
            $info = collect(GraphMail::adjuntosInfo($buzon, $m))->firstWhere('id', $a);
            abort_unless($info, 404);
            $bytes = GraphMail::adjuntoBytes($buzon, $m, $a);
        } catch (\RuntimeException $e) {
            abort(404, 'No se ha podido bajar ese adjunto (si es un enlace a OneDrive, ábrelo en Outlook).');
        }
        $nombre = trim(preg_replace('#[\x00-\x1f\\\\/:*?"<>|]+#u', '_', $info['nombre']) ?? '', ' ._') ?: 'adjunto';
        if ($info['correo']) {
            $ext = str_starts_with($bytes, 'BEGIN:VCALENDAR') ? '.ics' : '.eml';
            $nombre = str_ends_with(mb_strtolower($nombre), $ext) ? $nombre : $nombre.$ext;
        }
        $ascii = preg_replace('/[^\x20-\x7e]|%/', '_', \Illuminate\Support\Str::ascii($nombre));

        return response($bytes, 200, ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $nombre, $ascii),
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function pdf(Request $r)
    {
        $buzon = mb_strtolower((string) auth()->user()?->email);
        abort_if($buzon === '', 403);
        $m = (string) $r->query('m');
        $a = (string) $r->query('a');
        abort_if($m === '' || $a === '' || strlen($m) > 400 || strlen($a) > 400, 404);
        try {
            $x = GraphMail::adjuntoContenido($buzon, $m, $a);
        } catch (\Throwable $e) {
            abort(404);
        }
        $bytes = base64_decode($x['bytes'], true);
        abort_unless($bytes !== false && str_starts_with($bytes, '%PDF'), 404);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="adjunto.pdf"', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
