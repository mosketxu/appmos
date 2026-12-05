<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Botón propio de ✉ Correo (como un «paso rápido» de Outlook). */
class CorreoBoton extends Model
{
    protected $table = 'correo_botones';

    protected $fillable = ['user_id', 'nombre', 'orden', 'marcar_leido', 'carpeta_id', 'carpeta', 'tipo', 'para', 'asunto'];

    protected $casts = ['marcar_leido' => 'boolean'];
}
