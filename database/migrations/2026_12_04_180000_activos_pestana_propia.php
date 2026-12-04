<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** 4-dic-2026: «Activos» pasa a pestaña propia de Contabilidad (Admin y Suma; al resto, desde el panel de control) y sale de Proc.Mensuales. */
return new class extends Migration
{
    public function up(): void
    {
        $p = Permission::findOrCreate('contabilidad.activos', 'web');
        foreach (['Admin', 'Suma'] as $rol) {
            if ($r = Role::where('name', $rol)->where('guard_name', 'web')->first()) {
                $r->givePermissionTo($p);
            }
        }
        Permission::where('name', 'proceso.pm.activos')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if (Schema::hasTable('seguimiento_procesos')) {
            DB::table('seguimiento_procesos')->where('clave', 'activos')->update(['activo' => false]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'contabilidad.activos')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if (Schema::hasTable('seguimiento_procesos')) {
            DB::table('seguimiento_procesos')->where('clave', 'activos')->update(['activo' => true]);
        }
    }
};
