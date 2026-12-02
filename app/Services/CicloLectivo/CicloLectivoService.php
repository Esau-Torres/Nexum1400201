<?php

namespace App\Services\CicloLectivo;

use App\Models\Academico\CicloLectivo;
use App\Enums\EstadoCiclo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class CicloLectivoService
{
    /**
     * Cierra automáticamente todos los ciclos ACTIVOS cuya fecha_fin ya pasó.
     * Retorna la cantidad de ciclos cerrados.
     */
    public function cerrarCiclosVencidos(): int
    {
        $ciclosVencidos = CicloLectivo::where('estado', EstadoCiclo::ACTIVO)
            ->whereDate('fecha_fin', '<', now()->toDateString())
            ->get();

        $cerrados = 0;

        foreach ($ciclosVencidos as $ciclo) {
            try {
                $cerrado = DB::transaction(function () use ($ciclo) {
                    $vigente = CicloLectivo::lockForUpdate()->find($ciclo->getKey());
                    if (!$vigente || $vigente->estado !== EstadoCiclo::ACTIVO || !$vigente->fecha_fin->lt(today())) {
                        return false;
                    }
                    $vigente->cerrar();
                    return true;
                });
                if (!$cerrado) {
                    continue;
                }
                $cerrados++;
                Log::info("[CicloLectivoService] Ciclo cerrado automáticamente: {$ciclo->nombre_completo}");
            } catch (\Exception $e) {
                Log::error("[CicloLectivoService] Error al cerrar ciclo {$ciclo->ciclo_lectivo_id}: {$e->getMessage()}");
            }
        }

        return $cerrados;
    }

    /**
     * Verifica si un ciclo puede ser modificado según su estado.
     * Un ciclo CERRADO no permite modificaciones.
     */
    public function puedeSerModificado(CicloLectivo $ciclo): bool
    {
        return $ciclo->estado !== EstadoCiclo::CERRADO;
    }
}
