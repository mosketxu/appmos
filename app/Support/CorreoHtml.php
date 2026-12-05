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

    /** Un borrador completo partido en: lo anterior al interior de <body>, el interior y lo posterior. */
    private static function partes(string $html): array
    {
        if (preg_match('/<body\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $ini = $m[0][1] + strlen($m[0][0]);
            $fin = strripos($html, '</body>');
            $fin = $fin === false || $fin < $ini ? strlen($html) : $fin;

            return [substr($html, 0, $ini), substr($html, $ini, $fin - $ini), substr($html, $fin)];
        }

        return ['<html><body>', $html, '</body></html>'];
    }

    /**
     * Para editar un borrador conservando su formato (firma, cita, tablas): solo se quita lo peligroso. Devuelve el interior y, en $imagenes, las pegadas nuevas.
     *
     * @param  array<string, string>|null  $cids  al enseñarlo: contentId (minúsculas) => data:… ; null al guardarlo (se vuelve a cid:)
     */
    private static function depurar(string $inner, ?array $cids, array &$imagenes): string
    {
        $d = new DOMDocument;
        $antes = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="UTF-8"><html><body><div id="raiz-editor">'.$inner.'</div></body></html>', LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($antes);
        $body = $d->getElementsByTagName('body')->item(0);
        if (! $body) {
            return '';
        }
        $marca = 'pegada'.bin2hex(random_bytes(4));
        foreach (iterator_to_array($body->getElementsByTagName('*')) as $el) {
            $t = strtolower($el->nodeName);
            if (in_array($t, ['script', 'iframe', 'object', 'embed', 'form', 'base', 'meta', 'link', 'template', 'svg'], true)) {
                $el->parentNode?->removeChild($el);

                continue;
            }
            foreach (iterator_to_array($el->attributes) as $a) {
                $n = strtolower($a->nodeName);
                if (str_starts_with($n, 'on') || $n === 'contenteditable' || (in_array($n, ['href', 'src', 'action', 'xlink:href'], true) && preg_match('/^[\s\x00-\x20]*(javascript|vbscript):/i', $a->value))) {
                    $el->removeAttribute($a->nodeName);
                }
            }
            if ($t !== 'img') {
                continue;
            }
            $src = $el->getAttribute('src');
            if ($cids !== null) {
                if (stripos($src, 'cid:') === 0 && isset($cids[$k = strtolower(trim(substr($src, 4), '<>'))])) {
                    $el->setAttribute('data-cid', substr($src, 4));
                    $el->setAttribute('src', $cids[$k]);
                }
            } elseif ($el->hasAttribute('data-cid')) {
                if (str_starts_with($src, 'data:')) {
                    $el->setAttribute('src', 'cid:'.$el->getAttribute('data-cid'));
                }
                $el->removeAttribute('data-cid');
            } elseif (preg_match('#^data:image/(png|jpeg|gif);base64,([A-Za-z0-9+/=\s]+)$#', $src, $m)) {
                $cid = $marca.(count($imagenes) + 1);
                $imagenes[] = ['cid' => $cid, 'tipo' => 'image/'.$m[1], 'base64' => preg_replace('/\s+/', '', $m[2])];
                $el->setAttribute('src', 'cid:'.$cid);
            }
        }
        $out = '';
        foreach ($body->childNodes as $h) {
            if ($h instanceof DOMElement && $h->getAttribute('id') === 'raiz-editor') {
                foreach ($h->childNodes as $x) {
                    $out .= $d->saveHTML($x);
                }
            } else {
                $out .= $d->saveHTML($h);        // lo que el analizador haya sacado de la raíz (HTML mal cerrado) no se pierde
            }
        }

        return $out;
    }

    /** Documento para el marco de edición (aislado, sin scripts) de un borrador. */
    public static function documentoBorrador(string $original, array $cids = []): string
    {
        [$antes, $inner] = self::partes($original);
        preg_match_all('#<style\b[^>]*>.*?</style>#is', $antes, $estilos);
        $x = [];

        return '<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'; img-src data:">'
            .'<style>body{font:14px/1.45 Calibri,Arial,sans-serif;margin:12px;color:#222}img{max-width:100%}</style>'.implode('', $estilos[0]).'</head><body contenteditable="true">'
            .self::depurar($inner, $cids, $x).'</body></html>';
    }

    /** El borrador original con su interior sustituido por lo editado. @return array{html: string, imagenes: array} */
    public static function reconstruir(string $original, string $editado): array
    {
        [$antes, , $despues] = self::partes($original);
        $imagenes = [];
        $inner = self::depurar($editado, null, $imagenes);

        return ['html' => $antes.$inner.$despues, 'imagenes' => $imagenes];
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
