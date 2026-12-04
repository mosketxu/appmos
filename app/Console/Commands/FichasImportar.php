<?php

namespace App\Console\Commands;

use App\Models\Entidad;
use App\Models\Ficha;
use App\Models\FichaAdjunto;
use App\Models\FichaPlantilla;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Carga fichas desde un JSON (con datos del cliente: el JSON no va a git y se borra después).
 * {entidad_id, plantillas:[{nombre, descripcion, secciones:[{nombre, repetible, campos:[[etiqueta, tipo, opciones?]]}]}],
 *  fichas:[{plantilla, titulo, sec:{subapartado:[{etiqueta:valor}]}, extra:[{etiqueta,valor}], notas, enlaces:[títulos], adjuntos:[rutas]}]}
 * No repite: una ficha con la misma plantilla y título en esa entidad se deja como está.
 */
class FichasImportar extends Command
{
    protected $signature = 'fichas:importar {json}';
    protected $description = 'Crea plantillas y fichas de una entidad desde un JSON';

    public function handle(): int
    {
        $d = json_decode((string) file_get_contents($this->argument('json')), true);
        $entidad = $d ? Entidad::find($d['entidad_id'] ?? 0) : null;
        if (! $entidad) {
            $this->error('JSON ilegible o entidad inexistente.');

            return self::FAILURE;
        }
        $plantillas = [];
        foreach ($d['plantillas'] as $p) {
            $secciones = array_map(fn ($s) => [
                'nombre' => $s['nombre'], 'repetible' => $s['repetible'] ?? false,
                'campos' => array_map(fn ($c) => ['etiqueta' => $c[0], 'tipo' => $c[1] ?? 'texto', 'opciones' => $c[2] ?? ''], $s['campos']),
            ], $p['secciones']);
            $plantillas[$p['nombre']] = FichaPlantilla::firstWhere('nombre', $p['nombre'])
                ?? FichaPlantilla::create(['nombre' => $p['nombre'], 'descripcion' => $p['descripcion'] ?? null, 'secciones' => FichaPlantilla::normalizar($secciones)]);
        }

        $nuevas = [];
        foreach ($d['fichas'] as $f) {
            $p = $plantillas[$f['plantilla']];
            if (Ficha::where('entidad_id', $entidad->id)->where('plantilla_id', $p->id)->where('titulo', $f['titulo'])->exists()) {
                $this->line("ya estaba: {$f['titulo']}");

                continue;
            }
            $sec = [];
            foreach ($f['sec'] ?? [] as $nombre => $filas) {
                $s = collect($p->secciones)->firstWhere('nombre', $nombre) ?? throw new \RuntimeException("Subapartado desconocido: {$nombre}");
                $claves = array_column($s['campos'], 'clave', 'etiqueta');
                foreach ($filas as $fila) {
                    $r = [];
                    foreach ($fila as $etiqueta => $valor) {
                        if (trim((string) $valor) !== '') {
                            $r[$claves[$etiqueta] ?? throw new \RuntimeException("Campo desconocido: {$nombre} › {$etiqueta}")] = trim((string) $valor);
                        }
                    }
                    if ($r) {
                        $sec[$s['clave']][] = $r;
                    }
                }
            }
            $ficha = Ficha::create(['entidad_id' => $entidad->id, 'plantilla_id' => $p->id, 'titulo' => $f['titulo'],
                'datos' => ['sec' => $sec, 'extra' => $f['extra'] ?? [], 'notas' => $f['notas'] ?? '', 'enlaces' => []]]);
            foreach ($f['adjuntos'] ?? [] as $ruta) {
                $nombre = basename($ruta);
                $destino = 'fichas/'.$entidad->id.'/'.Str::random(32).'.'.pathinfo($nombre, PATHINFO_EXTENSION);
                Storage::disk('local')->put($destino, file_get_contents($ruta));
                FichaAdjunto::create(['ficha_id' => $ficha->id, 'nombre' => $nombre, 'ruta' => $destino, 'tamano' => filesize($ruta)]);
            }
            $nuevas[$f['titulo']] = [$ficha, $f['enlaces'] ?? []];
        }
        foreach ($nuevas as [$ficha, $titulos]) {
            if ($titulos) {
                $ids = Ficha::where('entidad_id', $entidad->id)->whereIn('titulo', $titulos)->pluck('id')->all();
                $ficha->datos = array_merge($ficha->datos, ['enlaces' => $ids]);
                $ficha->saveQuietly();
            }
        }
        $this->info(count($nuevas)." ficha(s) creada(s) en {$entidad->entidad}.");

        return self::SUCCESS;
    }
}
