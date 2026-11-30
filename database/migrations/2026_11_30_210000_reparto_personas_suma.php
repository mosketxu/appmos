<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Las personas del reparto son el equipo de Suma (tabla sumas): reparto_personas.suma_id (30-nov-2026, orden de Alex). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reparto_personas', function (Blueprint $t) {
            $t->unsignedBigInteger('suma_id')->nullable()->unique()->after('clave');
        });
        // Marta, Susana y Júlia de antes → su ficha del equipo (por nombre, si existe)
        foreach (['marta' => 'Marta Ruiz', 'susana' => 'Susana Martinez', 'julia' => 'Julia Ortiz'] as $clave => $nombre) {
            $id = DB::table('sumas')->where('nombre', $nombre)->value('id');
            if ($id) {
                DB::table('reparto_personas')->where('clave', $clave)->update(['suma_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('reparto_personas', fn (Blueprint $t) => $t->dropColumn('suma_id'));
    }
};
