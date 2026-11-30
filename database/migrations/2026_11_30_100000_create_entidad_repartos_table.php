<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reparto por cliente en tabla relacionada (30-nov-2026): sustituye a entidades.porcentajemarta / porcentajesusana (se copian y se quitan). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entidad_repartos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('entidad_id')->constrained('entidades')->cascadeOnDelete();
            $table->string('persona', 30);
            $table->decimal('porcentaje', 5, 2)->default(0);
            $table->timestamps();
            $table->unique(['entidad_id', 'persona']);
        });

        if (Schema::hasColumn('entidades', 'porcentajemarta')) {
            foreach (['marta' => 'porcentajemarta', 'susana' => 'porcentajesusana'] as $persona => $col) {
                foreach (DB::table('entidades')->where($col, '>', 0)->get(['id', $col]) as $e) {
                    DB::table('entidad_repartos')->insert(['entidad_id' => $e->id, 'persona' => $persona, 'porcentaje' => $e->$col,
                        'created_at' => now(), 'updated_at' => now()]);
                }
            }
            Schema::table('entidades', fn (Blueprint $t) => $t->dropColumn(['porcentajemarta', 'porcentajesusana']));
        }
    }

    public function down(): void
    {
        Schema::table('entidades', function (Blueprint $t) {
            $t->double('porcentajemarta', 8, 2)->nullable()->default(0.00);
            $t->double('porcentajesusana', 8, 2)->nullable()->default(0.00);
        });
        foreach (['marta' => 'porcentajemarta', 'susana' => 'porcentajesusana'] as $persona => $col) {
            foreach (DB::table('entidad_repartos')->where('persona', $persona)->get() as $r) {
                DB::table('entidades')->where('id', $r->entidad_id)->update([$col => $r->porcentaje]);
            }
        }
        Schema::dropIfExists('entidad_repartos');
    }
};
