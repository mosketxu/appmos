<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Líneas «fuera» del reparto de facturación (fondo común, compensaciones…): se editan en Acciones PDF → Suma y se añaden al Excel
 * de reparto bajo el TOTAL (1-dic-2026, orden de Alex: «si son cosas a añadir todos los meses las quiero poder controlar»).
 * importes = {clave de reparto_personas: base en €}; meses = «AAAA-MM» separados por comas (vacío = todos los meses).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reparto_ajustes')) {
            return;
        }
        Schema::create('reparto_ajustes', function (Blueprint $t) {
            $t->id();
            $t->string('concepto');
            $t->json('importes');
            $t->string('meses')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        $ahora = now();
        DB::table('reparto_ajustes')->insert([
            ['concepto' => 'Fondo común Suma', 'importes' => json_encode(['marta' => -300, 'susana' => -300]), 'meses' => null, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['concepto' => 'Compensación Vulpellac (Jacinto)', 'importes' => json_encode(['marta' => -100, 'susana' => 100]), 'meses' => null, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('reparto_ajustes');
    }
};
