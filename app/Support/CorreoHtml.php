<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/** Limpia el texto con formato de las respuestas de ✉ Correo: solo un puñado de etiquetas, sin estilos ni scripts; las imágenes pegadas pasan a ser adjuntos incrustados. */
class CorreoHtml
{
    private const PERMITIDAS = ['p', 'br', 'div', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'a', 'img'];

    private const FUERA = ['script', 'style', 'iframe', 'object', 'embed', 'head', 'title', 'meta', 'link', 'template', 'svg', 'form'];

    /**
     * @return array{html: string, imagenes: array<int, array{cid: string, tipo: string, base64: string}>}
     *               Con $incrustar las imágenes se cambian por cid:…; sin él se quedan como data: (para enseñarlas en el editor).
     */
    public static function limpiar(string $html, bool $incrustar = true): array
    {
        $imagenes = [];
        if (trim($html) === '') {
            return ['html' => '', 'imagenes' => []];
        }
        $d = new DOMDocument;
        $antes = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($antes);
        $body = $d->getElementsByTagName('body')->item(0);
        $out = $body ? self::hijos($body, $incrustar, $imagenes) : '';

        return ['html' => $out, 'imagenes' => $imagenes];
    }

    private static function hijos(DOMNode $n, bool $incrustar, array &$imagenes): string
    {
        $out = '';
        foreach ($n->childNodes as $h) {
            if ($h instanceof DOMText) {
                $out .= htmlspecialchars($h->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                continue;
            }
            if (! $h instanceof DOMElement) {
                continue;
            }
            $t = strtolower($h->nodeName);
            if (in_array($t, self::FUERA, true)) {
                continue;
            }
            if (! in_array($t, self::PERMITIDAS, true)) {
                $out .= self::hijos($h, $incrustar, $imagenes);      // etiqueta no permitida: se queda solo su contenido

                continue;
            }
            if ($t === 'br') {
                $out .= '<br>';
            } elseif ($t === 'img') {
                if (! preg_match('#^data:image/(png|jpeg|gif);base64,([A-Za-z0-9+/=\s]+)$#', $h->getAttribute('src'), $m)) {
                    continue;                                          // solo imágenes pegadas; nada remoto
                }
                $b64 = preg_replace('/\s+/', '', $m[2]);
                if ($incrustar) {
                    $cid = 'pegada'.(count($imagenes) + 1);
                    $imagenes[] = ['cid' => $cid, 'tipo' => 'image/'.$m[1], 'base64' => $b64];
                    $src = 'cid:'.$cid;
                } else {
                    $src = 'data:image/'.$m[1].';base64,'.$b64;
                }
                $ancho = (int) $h->getAttribute('width');
                $out .= '<img src="'.$src.'"'.($ancho > 0 && $ancho <= 2000 ? ' width="'.$ancho.'"' : '').' style="max-width:100%">';
            } elseif ($t === 'a') {
                $url = trim($h->getAttribute('href'));
                $dentro = self::hijos($h, $incrustar, $imagenes);
                $out .= preg_match('#^(https?://|mailto:)#i', $url) ? '<a href="'.htmlspecialchars($url, ENT_QUOTES, 'UTF-8').'">'.$dentro.'</a>' : $dentro;
            } else {
                $estilo = in_array($t, ['p'], true) ? ' style="margin:0"' : '';
                $out .= "<{$t}{$estilo}>".self::hijos($h, $incrustar, $imagenes)."</{$t}>";
            }
        }

        return $out;
    }
}
