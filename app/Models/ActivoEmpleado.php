<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivoEmpleado extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reparto' => 'array', 'activar' => 'boolean'];
}
