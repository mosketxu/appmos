<?php

use App\Support\Impuestos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Modelo 840 (IAE), 18-dic-2026, tarea 208 de Alex: anual, se ve en enero (comunicación de variación con los m² vendidos
 * el año anterior: desfase 1, mes 1). De momento solo Yinmal, desde enero 2027 (m² vendidos en 2026), con el comentario
 * de Marta (correo «RE: M840 (IAE) diciembre 2026…», 17-dic-2026). Las altas/bajas de exención de diciembre no se siguen aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ahora = now();
        $modelo = DB::table('impuesto_modelos')->where('codigo', '840')->first();
        if (! $modelo) {
            DB::table('impuesto_modelos')->insert([
                'codigo' => '840', 'nombre' => 'IAE (alta, baja y variación)', 'periodicidad' => 'A', 'desfase' => 1, 'mes_anual' => 1,
                'automatico' => 0, 'orden' => 127, 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            $modelo = DB::table('impuesto_modelos')->where('codigo', '840')->first();
        }

        $yinmal = DB::table('entidades')->where('entidad', 'like', '%YINMAL%')->whereNull('deleted_at')->value('id');
        if (! $yinmal) {
            return;
        }
        DB::table('entidad_impuestos')->insertOrIgnore([
            'entidad_id' => $yinmal, 'modelo_id' => $modelo->id, 'periodicidad' => 'A', 'alta_ejercicio' => 2027, 'alta_periodo' => 'A',
            'observaciones' => 'Cada enero: M840 de variación (elementos tributarios) con los m² vendidos el año anterior.',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        $oblId = DB::table('entidad_impuestos')->where('entidad_id', $yinmal)->where('modelo_id', $modelo->id)->value('id');
        Impuestos::asegurarEjercicio(2027, $oblId);

        $texto = 'Enero 2027: presentar M840 de variación («Elementos tributarios») con los m² vendidos en 2026. '
            .'Lo confirma Marta (17-dic-2026, correo «RE: M840 (IAE) diciembre 2026»): en diciembre nada; ponte una nota para hacerlo. '
            .'Plantilla: M840 Yinmal2026 m2vendidos2025.pdf (enero-2026: 770,50 m² × 1,869148 = 1.440,18 €).';
        $ya = DB::table('impuesto_comentarios')->where('entidad_impuesto_id', $oblId)->where('ejercicio', 2027)->where('periodo', 'A')->exists();
        if (! $ya) {
            DB::table('impuesto_comentarios')->insert([
                'entidad_impuesto_id' => $oblId, 'ejercicio' => 2027, 'periodo' => 'A', 'texto' => $texto,
                'user_id' => DB::table('users')->where('name', 'Claude')->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
    }

    public function down(): void
    {
        $id = DB::table('impuesto_modelos')->where('codigo', '840')->value('id');
        if ($id) {
            DB::table('entidad_impuestos')->where('modelo_id', $id)->delete();   // cascada a estados y comentarios
            DB::table('impuesto_modelos')->where('id', $id)->delete();
        }
    }
};
