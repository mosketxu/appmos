<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ✉ Correo (5-dic-2026): botones propios de cada usuario, como los «pasos rápidos» de Outlook. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('correo_botones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('nombre', 40);
            $t->unsignedInteger('orden')->default(0);
            $t->boolean('marcar_leido')->default(true);
            $t->string('carpeta_id', 255)->nullable();
            $t->string('carpeta', 255)->nullable();          // ruta, solo para enseñarla
            $t->string('tipo', 10)->nullable();              // null | reenviar | nuevo
            $t->text('para')->nullable();
            $t->string('asunto', 250)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correo_botones');
    }
};
