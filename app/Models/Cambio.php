<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una línea del registro de cambios (quién, cuándo, qué había antes y qué quedó). Ver App\Support\Cambios. */
class Cambio extends Model
{
    public const UPDATED_AT = null;
    protected $guarded = [];
    protected $casts = ['antes' => 'encrypted:array', 'despues' => 'encrypted:array', 'deshecho_en' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
    public function entidad() { return $this->belongsTo(Entidad::class); }
}
