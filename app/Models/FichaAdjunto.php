<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Fichero adjunto a una ficha. Al borrarlo el fichero se conserva (se puede deshacer). */
class FichaAdjunto extends Model
{
    use SoftDeletes;
    use Concerns\RegistraCambios;

    protected $fillable = ['ficha_id', 'nombre', 'ruta', 'tamano', 'user_id'];

    public function ficha() { return $this->belongsTo(Ficha::class); }
}
