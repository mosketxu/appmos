<?php

namespace App\Support;

use App\Models\TodoAviso;
use App\Models\TodoTarea;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Avisa a Alex (tarea del TO-DO + campana) cuando la sesión de Claude Code de un PC trabajador va a caducar o ya ha caducado
 * (7-dic-2026: miniServ se quedó sin sesión y las tareas de Claude fallaban). Cada PC manda su estado cada 10 minutos;
 * la tarea se borra sola cuando se vuelve a iniciar sesión.
 */
class SesionClaude
{
    public const DIAS_AVISO = 5;

    public static function informar(string $pc, bool $conectado, ?string $expira): void
    {
        $alex = User::whereIn('email', config('contabilidad.claude_todo_gestores', []))->orderBy('id')->first();
        if (! $alex) {
            return;
        }
        $fecha = $expira ? Carbon::parse($expira)->setTimezone('Europe/Madrid') : null;
        $caducada = ! $conectado || ($fecha && $fecha->isPast());
        $pronto = ! $caducada && $fecha && $fecha->lt(now()->addDays(self::DIAS_AVISO));

        $marca = '[claude-sesion-'.$pc.']';
        $abierta = TodoTarea::where('descripcion', 'like', $marca.'%')->whereNotIn('estado', TodoTarea::CERRADOS)->first();

        if (! $caducada && ! $pronto) {
            $abierta?->delete();

            return;
        }
        $titulo = $caducada
            ? 'La sesión de Claude en '.$pc.' ha caducado'
            : 'La sesión de Claude en '.$pc.' caduca el '.$fecha->format('d/m H:i');
        if ($abierta && $abierta->titulo === $titulo) {
            return;      // ya avisado
        }
        $descripcion = $marca."\nPara renovarla: en ".$pc.", abre la terminal de Ubuntu (WSL), escribe claude y dentro /login.\n\n"
            .'Con la sesión caducada, ese PC no puede hacer tareas de Claude. Esta tarea se borra sola cuando la renueves.';
        if ($abierta) {
            $abierta->update(['titulo' => $titulo, 'descripcion' => $descripcion]);
        } else {
            $abierta = TodoTarea::create(['titulo' => $titulo, 'descripcion' => $descripcion, 'creador_id' => $alex->id, 'estado' => 'pendiente', 'prioridad' => 'alta']);
            $abierta->asignados()->attach($alex->id, ['orden' => TodoTarea::siguienteOrden($alex->id)]);
        }
        TodoAviso::create(['user_id' => $alex->id, 'tarea_id' => $abierta->id, 'origen_id' => null, 'texto' => '⚠ '.$titulo]);
    }
}
