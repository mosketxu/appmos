<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las personas del reparto pasan a ser datos (tabla reparto_personas), no código (config/reparto.php): añadir una persona nueva no toca código.
 * entidad_repartos apunta a ella por persona_id (30-nov-2026, orden de Alex).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reparto_personas')) {
            Schema::create('reparto_personas', function (Blueprint $table) {
                $table->id();
                $table->string('clave', 40)->unique();      // identificador estable para los scripts (marta, susana…)
                $table->string('nombre', 80);
                $table->string('iniciales', 6);
                $table->decimal('retencion', 5, 2)->default(0);   // % de IRPF que se descuenta de la base al repartir
                $table->timestamps();
            });
            foreach ([['marta', 'Marta (RUR)', 'M', 0], ['susana', 'Susana', 'S', 15], ['julia', 'Júlia', 'J', 0]] as [$clave, $nombre, $ini, $ret]) {
                DB::table('reparto_personas')->insert(['clave' => $clave, 'nombre' => $nombre, 'iniciales' => $ini, 'retencion' => $ret, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (! Schema::hasColumn('entidad_repartos', 'persona_id')) {
            Schema::table('entidad_repartos', fn (Blueprint $t) => $t->unsignedBigInteger('persona_id')->nullable()->after('entidad_id'));
        }
        if (Schema::hasColumn('entidad_repartos', 'persona')) {
            foreach (DB::table('reparto_personas')->get(['id', 'clave']) as $p) {
                DB::table('entidad_repartos')->where('persona', $p->clave)->update(['persona_id' => $p->id]);
            }
            DB::table('entidad_repartos')->whereNull('persona_id')->delete();
            // MySQL: la clave foránea de entidad_id usa el índice único; hace falta uno propio antes de quitarlo
            Schema::table('entidad_repartos', fn (Blueprint $t) => $t->index('entidad_id', 'entidad_repartos_entidad_id_idx'));
            Schema::table('entidad_repartos', fn (Blueprint $t) => $t->dropUnique(['entidad_id', 'persona']));
            Schema::table('entidad_repartos', fn (Blueprint $t) => $t->dropColumn('persona'));
        }
        Schema::table('entidad_repartos', function (Blueprint $t) {
            $t->unique(['entidad_id', 'persona_id']);
            $t->foreign('persona_id')->references('id')->on('reparto_personas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('entidad_repartos', function (Blueprint $t) {
            $t->dropForeign(['persona_id']);
            $t->dropUnique(['entidad_id', 'persona_id']);
            $t->string('persona', 30)->nullable();
        });
        foreach (DB::table('reparto_personas')->get(['id', 'clave']) as $p) {
            DB::table('entidad_repartos')->where('persona_id', $p->id)->update(['persona' => $p->clave]);
        }
        Schema::table('entidad_repartos', function (Blueprint $t) {
            $t->dropColumn('persona_id');
            $t->unique(['entidad_id', 'persona']);
        });
        Schema::dropIfExists('reparto_personas');
    }
};
