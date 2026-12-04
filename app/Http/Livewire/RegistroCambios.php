<?php

namespace App\Http\Livewire;

use App\Models\Cambio;
use App\Models\Entidad;
use App\Models\User;
use App\Support\Cambios;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Quién ha cambiado qué (de una entidad, o de todas) y botón «Deshacer». */
class RegistroCambios extends Component
{
    #[Locked]
    public ?int $entidadId = null;
    public $usuario = '';
    public string $tipo = '';
    public int $limite = 50;
    /** Cambio que necesita confirmación porque algo se volvió a tocar después. */
    public ?int $confirmar = null;
    public array $tocados = [];
    public string $error = '';

    public function mount(?Entidad $entidad = null): void
    {
        $this->entidadId = $entidad?->id;
    }

    protected function consulta()
    {
        $q = Cambio::query();
        if ($this->entidadId) {
            abort_unless(Entidad::whereKey($this->entidadId)->exists(), 403);
            $q->where('entidad_id', $this->entidadId);
        } else {
            abort_unless(auth()->user()?->can('entidades.todas'), 403);
        }

        return $q;
    }

    public function deshacer(int $id, bool $seguro = false): void
    {
        $this->error = '';
        $c = $this->consulta()->findOrFail($id);
        if (! $seguro && ! Cambios::impedimento($c) && ($t = Cambios::tocadosDespues($c))) {
            $this->confirmar = $id;
            $this->tocados = $t;

            return;
        }
        $this->confirmar = null;
        $this->error = (string) Cambios::deshacer($c);
        if ($this->error === '') {
            $this->dispatch('notify', 'Cambio deshecho');
        }
    }

    public function noDeshacer(): void
    {
        $this->confirmar = null;
    }

    public function mas(): void
    {
        $this->limite += 50;
    }

    public function render()
    {
        $cambios = $this->consulta()
            ->when($this->usuario !== '', fn ($q) => $q->where('user_id', (int) $this->usuario))
            ->when($this->tipo !== '', fn ($q) => $q->where('tipo', $this->tipo))
            ->with('user')->orderByDesc('id')->limit($this->limite + 1)->get();

        return view('livewire.registro-cambios', [
            'cambios' => $cambios->take($this->limite),
            'hayMas' => $cambios->count() > $this->limite,
            'usuarios' => User::whereIn('id', $this->consulta()->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('name')->get(['id', 'name']),
            'entidad' => $this->entidadId ? Entidad::find($this->entidadId) : null,
            'nombres' => $this->entidadId ? collect() : Entidad::whereIn('id', $cambios->pluck('entidad_id')->filter()->unique())->pluck('entidad', 'id'),
        ]);
    }
}
