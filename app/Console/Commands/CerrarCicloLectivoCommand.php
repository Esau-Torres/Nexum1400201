<?php

namespace App\Console\Commands;

use App\Services\CicloLectivo\CierreAcademicoService;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CerrarCicloLectivoCommand extends Command
{
    protected $signature = 'ciclo:cerrar {ciclo_lectivo_id : ID del ciclo} {--dry-run : Simula el cierre sin guardar cambios}';

    protected $description = 'Calcula el resultado académico y cierra las inscripciones, secciones y grupos del ciclo.';

    public function handle(CierreAcademicoService $cierre): int
    {
        $id = (int) $this->argument('ciclo_lectivo_id');
        $simular = (bool) $this->option('dry-run');
        try {
            $r = $cierre->cerrar($id, $simular);
        } catch (ModelNotFoundException) {
            $this->error("Ciclo {$id} no encontrado.");
            return self::FAILURE;
        } catch (DomainException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        if ($r['ya_cerrado']) {
            $this->info("El ciclo {$id} ya está cerrado.");
            return self::SUCCESS;
        }
        $this->info(($simular ? 'Simulación del ciclo ' : 'Cierre completado del ciclo ').$id);
        $this->line("Materias aprobadas: {$r['aprobadas']}. Reprobadas: {$r['reprobadas']}. Evaluaciones pendientes computadas como cero: {$r['notas_pendientes']}.");
        $this->line("Inscripciones: {$r['inscripciones']}. Secciones: {$r['secciones']}. Grupos: {$r['grupos']}.");
        if ($r['limite_reprobaciones']) {
            $this->warn("Materias que alcanzan el límite de reprobaciones: {$r['limite_reprobaciones']}.");
        }
        return self::SUCCESS;
    }
}
