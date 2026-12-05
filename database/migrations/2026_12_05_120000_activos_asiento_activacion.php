<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Asiento de activación (5-dic-2026): cuenta del Haber (730… en nóminas) por cuenta de inmovilizado y, si hace falta, por activo. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['activo_cuentas', 'activos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->string('cuenta_activacion', 20)->nullable()->after('cuenta_amort'));
        }
    }

    public function down(): void
    {
        foreach (['activo_cuentas', 'activos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('cuenta_activacion'));
        }
    }
};
