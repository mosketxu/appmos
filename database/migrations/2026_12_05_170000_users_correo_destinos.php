<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ✉ Correo (5-dic-2026): últimas 20 carpetas a las que ha movido correo cada usuario (solo ids de carpeta). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'correo_destinos')) {
            Schema::table('users', fn (Blueprint $t) => $t->text('correo_destinos')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('correo_destinos'));
    }
};
