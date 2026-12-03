<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** ✉ Correo recuerda por usuario si la última vez estaba en «solo correos con conversación» (3-dic-2026). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'correo_solo_conv')) {
            Schema::table('users', fn (Blueprint $t) => $t->boolean('correo_solo_conv')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('correo_solo_conv'));
    }
};
