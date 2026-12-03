<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** 3-dic-2026: pestaña Saldos (Admin y Suma; al resto, desde el panel de control) e «Informes de Balerga» fuera de Proc.Mensuales (está en la pestaña Balerga). */
return new class extends Migration
{
    public function up(): void
    {
        $p = Permission::findOrCreate('contabilidad.saldos', 'web');
        foreach (['Admin', 'Suma'] as $rol) {
            if ($r = Role::where('name', $rol)->where('guard_name', 'web')->first()) {
                $r->givePermissionTo($p);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if (Schema::hasTable('seguimiento_procesos')) {
            DB::table('seguimiento_procesos')->where('clave', 'informes_balerga')->update(['activo' => false]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'contabilidad.saldos')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        if (Schema::hasTable('seguimiento_procesos')) {
            DB::table('seguimiento_procesos')->where('clave', 'informes_balerga')->update(['activo' => true]);
        }
    }
};
