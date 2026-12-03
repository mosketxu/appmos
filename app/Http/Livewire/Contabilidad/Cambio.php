<?php

namespace App\Http\Livewire\Contabilidad;

use App\Support\Cambio as Motor;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Cambio (3-dic-2026): importe de una moneda a otra con el tipo del día elegido; se recalcula solo según se escribe. */
class Cambio extends Component
{
    #[Url]
    public string $fecha = '';

    #[Url]
    public string $origen = 'USD';

    #[Url]
    public string $destino = 'EUR';

    public string $importe = '';

    public function mount(): void
    {
        $this->fecha = $this->fecha ?: now()->toDateString();
    }

    public function invertir(): void
    {
        [$this->origen, $this->destino] = [$this->destino, $this->origen];
    }

    public function render()
    {
        $r = null;
        $error = null;
        $valida = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $this->fecha, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if ($valida) {
            try {
                $r = Motor::tipo($this->origen, $this->destino, $this->fecha);
            } catch (\RuntimeException $e) {
                $error = $e->getMessage();
            }
        } else {
            $error = 'Pon una fecha.';
        }
        $valor = trim($this->importe) === '' ? null : Motor::importe($this->importe);
        if (trim($this->importe) !== '' && $valor === null) {
            $error = 'El importe no es un número.';
        }

        return view('livewire.contabilidad.cambio', [
            'monedas' => Motor::monedas(),
            'r' => $r,
            'error' => $error,
            'resultado' => $r && $valor !== null ? round($valor * $r['tipo'], 2) : null,
            'valor' => $valor,
            'futura' => $valida && $this->fecha > now()->toDateString(),
        ]);
    }
}
