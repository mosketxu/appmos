<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fichas por entidad (temas con subapartados, según plantillas) y registro de cambios con vuelta atrás (4-dic-2026, Alex).
 * Permisos: todos los que ven sus entidades pasan a poder modificarlas; crear/borrar entidades, responsables y reparto
 * quedan en el permiso nuevo entidades.altas (Admin y Suma).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cambios', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('entidad_id')->nullable()->index();   // sin FK: el registro sobrevive a la entidad
            $t->string('tipo', 40);
            $t->unsignedBigInteger('registro_id');
            $t->string('accion', 12);                                    // creado | modificado | borrado
            $t->longText('antes')->nullable();                           // cifrados
            $t->longText('despues')->nullable();
            $t->string('nombre', 255)->nullable();
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->uuid('lote')->index();
            $t->unsignedBigInteger('deshace_id')->nullable();
            $t->timestamp('deshecho_en')->nullable();
            $t->unsignedBigInteger('deshecho_por')->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::create('ficha_plantillas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre', 120);
            $t->string('descripcion', 500)->nullable();
            $t->json('secciones');
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('fichas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entidad_id')->constrained('entidades')->cascadeOnDelete();
            $t->foreignId('plantilla_id')->constrained('ficha_plantillas');
            $t->string('titulo', 255);
            $t->longText('datos')->nullable();                           // cifrado (lleva IBAN, NIF…)
            $t->softDeletes();
            $t->timestamps();
        });

        Schema::create('ficha_adjuntos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ficha_id')->constrained('fichas')->cascadeOnDelete();
            $t->string('nombre', 255);
            $t->string('ruta', 255);
            $t->unsignedBigInteger('tamano')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });

        if (Schema::hasTable('permissions') && Role::where('name', 'Admin')->exists()) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $altas = Permission::findOrCreate('entidades.altas', 'web');
            $editar = Permission::findOrCreate('entidades.editar', 'web');
            foreach (Role::all() as $rol) {
                if ($rol->hasPermissionTo($editar)) {
                    $rol->givePermissionTo($altas);       // quien ya editaba sigue pudiendo todo
                }
            }
            foreach (Role::all() as $rol) {
                if ($rol->hasPermissionTo('entidades.ver')) {
                    $rol->givePermissionTo($editar);
                }
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        foreach (['ficha_adjuntos', 'fichas', 'ficha_plantillas', 'cambios'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
