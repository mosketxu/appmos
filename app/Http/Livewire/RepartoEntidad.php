<?php

namespace App\Http\Livewire;

use App\Models\{Entidad, RepartoPersona, Suma};
use Livewire\Component;

/** Botón «Reparto» de la ficha de Entidades: etiquetas con iniciales y %, y un modal para repartir la facturación entre personas (tabla relacionada). */
class RepartoEntidad extends Component
{
    public int $entidadId;
    public bool $showModal = false;
    /** Filas del modal: ['suma_id' => miembro del equipo de Suma|'', 'porcentaje' => n]. */
    public array $filas = [];
    /** Edición de las personas (iniciales y retención). */
    public array $personas = [];

    public function mount(int $entidadId): void
    {
        $this->entidadId = $entidadId;
    }

    protected function puedeEditar(): bool
    {
        return (bool) auth()->user()?->can('entidades.editar');
    }

    public function abrir(): void
    {
        $this->cargar();
        $this->showModal = true;
    }

    protected function cargar(): void
    {
        $this->filas = Entidad::findOrFail($this->entidadId)->repartos()->with('persona')->orderBy('id')->get()
            ->map(fn ($r) => ['suma_id' => $r->persona->suma_id, 'porcentaje' => $r->porcentaje + 0])->all();
        $this->cargarPersonas();
    }

    protected function cargarPersonas(): void
    {
        $this->personas = RepartoPersona::orderBy('nombre')->get()->mapWithKeys(fn ($p) => [$p->id => ['nombre' => $p->nombre, 'iniciales' => $p->iniciales, 'retencion' => $p->retencion + 0]])->all();
    }

    public function anadirFila(): void
    {
        $this->filas[] = ['suma_id' => '', 'porcentaje' => ''];
    }

    public function quitarFila(int $i): void
    {
        unset($this->filas[$i]);
        $this->filas = array_values($this->filas);
    }

    public function guardar(): void
    {
        if (! $this->puedeEditar()) {
            return;
        }
        $this->validate([
            'filas.*.suma_id' => 'required|exists:sumas,id|distinct',
            'filas.*.porcentaje' => 'required|numeric|min:0|max:100',
        ], [
            'filas.*.suma_id.required' => 'Elige la persona.', 'filas.*.suma_id.distinct' => 'Esa persona está repetida.',
            'filas.*.porcentaje.required' => 'Pon el %.', 'filas.*.porcentaje.numeric' => 'El % tiene que ser un número.',
            'filas.*.porcentaje.max' => 'Máximo 100 %.', 'filas.*.porcentaje.min' => 'El % no puede ser negativo.',
        ]);
        $ent = Entidad::findOrFail($this->entidadId);
        $ids = [];
        foreach ($this->filas as $f) {
            $persona = RepartoPersona::deSuma(Suma::findOrFail((int) $f['suma_id']));
            if ((float) $f['porcentaje'] > 0) {
                $ids[] = $persona->id;
                $ent->repartos()->updateOrCreate(['persona_id' => $persona->id], ['porcentaje' => (float) $f['porcentaje']]);
            }
        }
        $ent->repartos()->whereNotIn('persona_id', $ids)->delete();
        $this->showModal = false;
    }

    /** Guarda iniciales y retención de las personas editadas (el nombre solo se cambia aquí; la clave de los scripts no cambia). */
    public function guardarPersonas(): void
    {
        if (! $this->puedeEditar()) {
            return;
        }
        $this->validate([
            'personas.*.nombre' => 'required|string|max:80', 'personas.*.iniciales' => 'required|string|max:6', 'personas.*.retencion' => 'nullable|numeric|min:0|max:100',
        ]);
        foreach ($this->personas as $id => $d) {
            RepartoPersona::whereKey($id)->update(['nombre' => trim($d['nombre']), 'iniciales' => mb_strtoupper(trim($d['iniciales'])), 'retencion' => (float) ($d['retencion'] ?: 0)]);
        }
    }

    public function render()
    {
        $repartos = Entidad::findOrFail($this->entidadId)->repartos()->with('persona')->where('porcentaje', '>', 0)->orderBy('id')->get();

        return view('livewire.reparto-entidad', [
            'repartos' => $repartos,
            'equipo' => Suma::orderBy('nombre')->get(),
            'retenciones' => RepartoPersona::whereNotNull('suma_id')->pluck('retencion', 'suma_id'),
            'suma' => collect($this->filas)->sum(fn ($f) => is_numeric($f['porcentaje'] ?? null) ? (float) $f['porcentaje'] : 0),
            'editar' => $this->puedeEditar(),
        ]);
    }
}
