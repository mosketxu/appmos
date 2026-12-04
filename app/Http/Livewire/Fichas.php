<?php

namespace App\Http\Livewire;

use App\Models\Entidad;
use App\Models\Ficha;
use App\Models\FichaAdjunto;
use App\Models\FichaPlantilla;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Pestaña «Fichas» de una entidad: temas según plantillas, con subapartados, campos sueltos, notas, enlaces y adjuntos. */
class Fichas extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $entidadId;
    public string $search = '';
    public array $abiertas = [];

    /** null = no se edita; 0 = ficha nueva; >0 = editando esa. */
    public ?int $editId = null;
    public $plantillaId = '';
    public string $titulo = '';
    public array $sec = [];
    public array $extra = [];
    public string $notas = '';
    public array $enlaces = [];
    public $subidas = [];

    public function mount(Entidad $entidad): void
    {
        $this->entidadId = $entidad->id;
    }

    protected function autorizar(): void
    {
        abort_unless(auth()->user()?->can('entidades.editar') && Entidad::whereKey($this->entidadId)->exists(), 403);
    }

    protected function ficha(int $id): Ficha
    {
        return Ficha::where('entidad_id', $this->entidadId)->findOrFail($id);
    }

    public function alternar(int $id): void
    {
        $this->abiertas = in_array($id, $this->abiertas, true) ? array_values(array_diff($this->abiertas, [$id])) : [...$this->abiertas, $id];
    }

    public function nueva(): void
    {
        $this->autorizar();
        $this->reset(['plantillaId', 'titulo', 'sec', 'extra', 'notas', 'enlaces', 'subidas']);
        $this->resetErrorBag();
        $this->editId = 0;
    }

    public function updatedPlantillaId(): void
    {
        if ($this->editId === 0) {
            $this->sec = $this->secEnBlanco(FichaPlantilla::find((int) $this->plantillaId), []);
        }
    }

    /** Una fila en blanco en cada subapartado que no tenga ninguna, para que haya dónde escribir. */
    protected function secEnBlanco(?FichaPlantilla $p, array $sec): array
    {
        foreach ($p->secciones ?? [] as $s) {
            $vacia = array_fill_keys(array_column($s['campos'], 'clave'), '');
            $filas = array_values($sec[$s['clave']] ?? []) ?: [[]];
            $sec[$s['clave']] = array_map(fn ($f) => array_merge($vacia, $f), $filas);
        }

        return $sec;
    }

    public function editar(int $id): void
    {
        $this->autorizar();
        $f = $this->ficha($id);
        $d = $f->datos ?? [];
        $this->reset(['subidas']);
        $this->resetErrorBag();
        $this->editId = $f->id;
        $this->plantillaId = $f->plantilla_id;
        $this->titulo = $f->titulo;
        $this->sec = $this->secEnBlanco($f->plantilla, $d['sec'] ?? []);
        $this->extra = $d['extra'] ?? [];
        $this->notas = $d['notas'] ?? '';
        $this->enlaces = array_map('strval', $d['enlaces'] ?? []);
    }

    public function cancelar(): void
    {
        $this->editId = null;
    }

    public function anadirFila(string $clave): void
    {
        $p = FichaPlantilla::withTrashed()->find((int) $this->plantillaId);
        $s = collect($p->secciones ?? [])->firstWhere('clave', $clave);
        if ($s) {
            $this->sec[$clave][] = array_fill_keys(array_column($s['campos'], 'clave'), '');
        }
    }

    public function quitarFila(string $clave, int $i): void
    {
        unset($this->sec[$clave][$i]);
        $this->sec[$clave] = array_values($this->sec[$clave]);
    }

    public function anadirExtra(): void
    {
        $this->extra[] = ['etiqueta' => '', 'valor' => ''];
    }

    public function quitarExtra(int $i): void
    {
        unset($this->extra[$i]);
        $this->extra = array_values($this->extra);
    }

    public function guardar(): void
    {
        $this->autorizar();
        $this->validate([
            'plantillaId' => 'required|exists:ficha_plantillas,id', 'titulo' => 'required|string|max:255', 'subidas.*' => 'file|max:20480',
        ], ['plantillaId.required' => 'Elige el tipo de ficha.', 'titulo.required' => 'Ponle un título.', 'subidas.*.max' => 'Algún fichero pesa más de 20 MB.']);

        $sec = [];
        foreach ($this->sec as $clave => $filas) {
            $limpias = [];
            foreach ($filas as $fila) {
                $fila = array_filter(array_map(fn ($v) => trim((string) $v), $fila), fn ($v) => $v !== '');
                if ($fila) {
                    $limpias[] = $fila;
                }
            }
            if ($limpias) {
                $sec[$clave] = $limpias;
            }
        }
        $extra = array_values(array_filter($this->extra, fn ($e) => trim(($e['etiqueta'] ?? '').($e['valor'] ?? '')) !== ''));
        $enlaces = Ficha::where('entidad_id', $this->entidadId)->whereIn('id', array_map('intval', $this->enlaces))->where('id', '!=', (int) $this->editId)->orderBy('id')->pluck('id')->all();
        $datos = ['sec' => $sec, 'extra' => $extra, 'notas' => trim($this->notas), 'enlaces' => $enlaces];

        if ($this->editId) {
            $f = $this->ficha($this->editId);
            $f->titulo = trim($this->titulo);
            if (($f->datos ?? []) != $datos) {
                $f->datos = $datos;
            }
            $f->save();
        } else {
            $f = Ficha::create(['entidad_id' => $this->entidadId, 'plantilla_id' => (int) $this->plantillaId, 'titulo' => trim($this->titulo), 'datos' => $datos]);
        }
        foreach ((array) $this->subidas as $s) {
            $nombre = mb_substr(basename(str_replace('\\', '/', (string) $s->getClientOriginalName())), -200) ?: 'fichero';
            $ext = substr(preg_replace('/[^a-z0-9]/', '', strtolower(pathinfo($nombre, PATHINFO_EXTENSION))), 0, 8);
            $ruta = $s->storeAs('fichas/'.$this->entidadId, Str::random(32).($ext !== '' ? '.'.$ext : ''), 'local');
            FichaAdjunto::create(['ficha_id' => $f->id, 'nombre' => $nombre, 'ruta' => $ruta, 'tamano' => $s->getSize(), 'user_id' => auth()->id()]);
        }
        $this->subidas = [];
        $this->editId = null;
        $this->abiertas = array_values(array_unique([...$this->abiertas, $f->id]));
        $this->dispatch('notify', 'Ficha guardada');
    }

    public function quitarAdjunto(int $id): void
    {
        $this->autorizar();
        $a = FichaAdjunto::findOrFail($id);
        $this->ficha($a->ficha_id);
        $a->delete();
    }

    public function borrar(int $id): void
    {
        $this->autorizar();
        $f = $this->ficha($id);
        foreach ($f->adjuntos as $a) {
            $a->delete();
        }
        $f->delete();
        $this->editId = null;
        $this->dispatch('notify', 'Ficha borrada (se recupera desde «Cambios»)');
    }

    public function render()
    {
        $todas = Ficha::where('entidad_id', $this->entidadId)->with(['plantilla', 'adjuntos'])->orderBy('titulo')->get();
        $q = Str::lower(Str::ascii(trim($this->search)));
        $visibles = $q === '' ? $todas : $todas->filter(function ($f) use ($q) {
            $texto = $f->titulo.' '.$f->plantilla?->nombre.' '.implode(' ', Ficha::aplanar($f->datos ?? [], $f->plantilla));

            return str_contains(Str::lower(Str::ascii($texto)), $q);
        });

        return view('livewire.fichas', [
            'entidad' => Entidad::findOrFail($this->entidadId),
            'grupos' => $visibles->groupBy(fn ($f) => $f->plantilla?->nombre ?? '—')->sortKeys(),
            'todas' => $todas->keyBy('id'),
            'plantillas' => FichaPlantilla::orderBy('nombre')->get(),
            'plantilla' => $this->plantillaId ? FichaPlantilla::withTrashed()->find((int) $this->plantillaId) : null,
            'adjuntosEdicion' => $this->editId ? FichaAdjunto::where('ficha_id', $this->editId)->get() : collect(),
            'editar' => auth()->user()->can('entidades.editar'),
        ]);
    }
}
