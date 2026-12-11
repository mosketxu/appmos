<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Suma extends Model
{
    use HasFactory;

    protected $fillable = ['nombre','tfno','email','user_id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function entidades()
    {
        return $this->hasMany(Entidad::class);
    }

    /** Responsable por defecto de una entidad nueva (orden de Alex, 11-dic-2026): él, para que le llame la atención y la reparta a quien corresponda. */
    public static function porDefectoEntidadNueva(): ?int
    {
        $u = \App\Models\User::where('email', 'alex.arregui@sumaempresa.com')->value('id');

        return $u ? static::where('user_id', $u)->value('id') : null;
    }
}
