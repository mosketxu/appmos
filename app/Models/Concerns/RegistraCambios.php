<?php

namespace App\Models\Concerns;

use App\Support\Cambios;

/** Deja en el registro de cambios cada alta, modificación y borrado del modelo. Las escrituras con DB::table no pasan por aquí: usar Cambios::actualizarEntidad. */
trait RegistraCambios
{
    public static function bootRegistraCambios(): void
    {
        static::created(fn ($m) => Cambios::anotar($m, 'creado', null, $m->getAttributes()));
        static::updated(function ($m) {
            $nuevos = array_diff_key($m->getChanges(), array_flip(['updated_at', 'created_at']));
            if (! $nuevos) {
                return;
            }
            $antes = [];
            foreach (array_keys($nuevos) as $campo) {
                $antes[$campo] = $m->getRawOriginal($campo);
            }
            Cambios::anotar($m, 'modificado', $antes, $nuevos);
        });
        static::deleted(fn ($m) => Cambios::anotar($m, 'borrado', $m->getRawOriginal() ?: $m->getAttributes(), null));
    }
}
