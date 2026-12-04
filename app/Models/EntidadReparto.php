<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** % de la facturación de un cliente que lleva una persona (tabla relacionada; las personas son datos: RepartoPersona). */
class EntidadReparto extends Model
{
    use \App\Models\Concerns\RegistraCambios;
    protected $table = 'entidad_repartos';
    protected $fillable = ['entidad_id', 'persona_id', 'porcentaje'];
    protected $casts = ['porcentaje' => 'float'];

    public function entidad() { return $this->belongsTo(Entidad::class); }
    public function persona() { return $this->belongsTo(RepartoPersona::class, 'persona_id'); }
}
