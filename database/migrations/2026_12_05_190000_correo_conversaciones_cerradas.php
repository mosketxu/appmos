<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ✉ Correo (5-dic-2026): conversaciones con Claude marcadas como cerradas, y qué quiere ver cada usuario (pendientes, cerradas o todas). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('confidencialidad_docs', 'cerrada')) {
            Schema::table('confidencialidad_docs', fn (Blueprint $t) => $t->boolean('cerrada')->default(false));
        }
        if (! Schema::hasColumn('users', 'correo_conv_ver')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('correo_conv_ver', 10)->default('pendientes'));
        }
    }

    public function down(): void
    {
        Schema::table('confidencialidad_docs', fn (Blueprint $t) => $t->dropColumn('cerrada'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('correo_conv_ver'));
    }
};
