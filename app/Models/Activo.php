<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Activo amortizable de un cliente (4-dic-2026). El cálculo de las cuotas está en App\Support\Amortizacion. */
class Activo extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['fecha_adquisicion' => 'date', 'fecha_inicio' => 'date', 'fecha_baja' => 'date', 'cuotas' => 'array',
        'importe' => 'float', 'valor_residual' => 'float', 'amort_inicial' => 'float', 'bruto' => 'float', 'ssocial' => 'float', 'porcentaje' => 'float'];
}
