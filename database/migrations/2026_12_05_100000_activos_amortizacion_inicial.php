<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Activos: amortización ya hecha antes del cuadro, y primer mes que se contabiliza cuando la factura llega tarde (5-dic-2026). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activos', function (Blueprint $t) {
            $t->decimal('amort_inicial', 14, 2)->default(0)->after('valor_residual');
            $t->string('primer_mes', 7)->nullable()->after('fecha_inicio');
        });
    }

    public function down(): void
    {
        Schema::table('activos', fn (Blueprint $t) => $t->dropColumn(['amort_inicial', 'primer_mes']));
    }
};
