<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** % de la facturación de un cliente que lleva una persona (config/reparto.php). */
class EntidadReparto extends Model
{
    protected $table = 'entidad_repartos';
    protected $fillable = ['entidad_id', 'persona', 'porcentaje'];
    protected $casts = ['porcentaje' => 'float'];

    public function entidad() { return $this->belongsTo(Entidad::class); }
}
