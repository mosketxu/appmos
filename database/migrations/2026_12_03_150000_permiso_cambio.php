<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** 3-dic-2026: pestaña Cambio (conversor de moneda). Admin y Suma; al resto, desde el panel de control. */
return new class extends Migration
{
    public function up(): void
    {
        $p = Permission::findOrCreate('contabilidad.cambio', 'web');
        foreach (['Admin', 'Suma'] as $rol) {
            if ($r = Role::where('name', $rol)->where('guard_name', 'web')->first()) {
                $r->givePermissionTo($p);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'contabilidad.cambio')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
