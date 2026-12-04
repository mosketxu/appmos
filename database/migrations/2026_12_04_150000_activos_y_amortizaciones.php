<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Activos y amortizaciones por cliente (4-dic-2026): proceso mensual de Proc.Mensuales; la base es el «Amortizacion» de Durcal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activo_cuentas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('entidad_id')->index();
            $t->string('cuenta', 12);                    // inmovilizado (20x / 21x)
            $t->string('nombre')->nullable();
            $t->decimal('anios', 5, 2)->default(3);
            $t->string('cuenta_gasto', 12)->nullable();  // 680x / 681x
            $t->string('cuenta_amort', 12)->nullable();  // amortización acumulada 280x / 281x
            $t->timestamps();
            $t->unique(['entidad_id', 'cuenta']);
        });

        Schema::create('activos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('entidad_id')->index();
            $t->string('origen', 12)->default('factura');   // factura | nomina | importado
            $t->unsignedInteger('codigo')->nullable();      // sID: uno por factura o por empleado y mes
            $t->string('cuenta', 12);
            $t->string('cuenta_nombre')->nullable();
            $t->string('cuenta_gasto', 12)->nullable();
            $t->string('cuenta_amort', 12)->nullable();
            $t->string('proveedor')->nullable();
            $t->string('num_factura', 60)->nullable();
            $t->string('descripcion')->nullable();
            $t->string('empleado')->nullable();
            $t->date('fecha_adquisicion');
            $t->date('fecha_inicio');
            $t->decimal('importe', 14, 2);
            $t->decimal('valor_residual', 14, 2)->default(0);
            $t->unsignedSmallInteger('meses');
            $t->string('nomina_periodo', 7)->nullable();
            $t->decimal('bruto', 14, 2)->nullable();
            $t->decimal('ssocial', 14, 2)->nullable();
            $t->decimal('porcentaje', 6, 2)->nullable();
            $t->date('fecha_baja')->nullable();
            $t->string('motivo_baja')->nullable();
            $t->text('observaciones')->nullable();
            $t->json('cuotas')->nullable();                 // cuotas literales {AAAA-MM: importe} (histórico importado)
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('activo_empleados', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('entidad_id')->index();
            $t->string('codigo', 12)->nullable();
            $t->string('nombre');
            $t->boolean('activar')->default(true);
            $t->json('reparto');                            // {cuenta: %}
            $t->timestamps();
        });

        if (Schema::hasTable('seguimiento_procesos') && ! DB::table('seguimiento_procesos')->where('clave', 'activos')->exists()) {
            DB::table('seguimiento_procesos')->insert([
                'clave' => 'activos', 'nombre' => 'Activos y amortizaciones', 'ambito' => 'cliente', 'ejecucion' => 'web',
                'detalle' => 'Por cliente: alta de activos desde facturas o desde las nóminas y cuadro de amortización mensual.',
                'orden' => (int) DB::table('seguimiento_procesos')->max('orden') + 1, 'activo' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activos');
        Schema::dropIfExists('activo_cuentas');
        Schema::dropIfExists('activo_empleados');
        if (Schema::hasTable('seguimiento_procesos')) {
            DB::table('seguimiento_procesos')->where('clave', 'activos')->delete();
        }
    }
};
