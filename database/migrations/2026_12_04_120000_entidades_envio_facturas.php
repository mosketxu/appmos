<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Datos de envío de las facturas de Suma (antes en el Excel «ToDO Alex»); no tocan emailadm/emailgral ni la casilla «enviar» antigua. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('entidades', function (Blueprint $t) {
            $t->boolean('enviar_factura')->default(false);
            $t->string('factura_mail', 500)->nullable();
            $t->string('factura_cc', 500)->nullable();
            $t->string('factura_bcc', 500)->nullable();
            $t->string('factura_contacto', 150)->nullable();
            $t->string('factura_sexo', 1)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('entidades', function (Blueprint $t) {
            $t->dropColumn(['enviar_factura', 'factura_mail', 'factura_cc', 'factura_bcc', 'factura_contacto', 'factura_sexo']);
        });
    }
};
