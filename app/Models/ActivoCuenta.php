<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActivoCuenta extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['anios' => 'float'];
}
