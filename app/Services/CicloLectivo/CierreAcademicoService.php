<?php

namespace App\Services\CicloLectivo;

use App\Enums\EstadoCiclo;
use App\Enums\EstadoSeccion;
use App\Models\Academico\CicloLectivo;
use App\Models\Academico\ConfiguracionAcademica;
use App\Models\CoordinadorFacultad\Grupo;
use App\Models\CoordinadorFacultad\Seccion;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CierreAcademicoService
{
    public function cerrar(int $cicloId, bool $simular = false): array
    {
        return DB::transaction(function () use ($cicloId, $simular) {
            $ciclo = CicloLectivo::lockForUpdate()->findOrFail($cicloId);
            $resumen = [
                'ya_cerrado' => $ciclo->estado === EstadoCiclo::CERRADO,
                'aprobadas' => 0, 'reprobadas' => 0, 'notas_pendientes' => 0,
                'limite_reprobaciones' => 0, 'inscripciones' => 0, 'secciones' => 0, 'grupos' => 0,
            ];
            if ($resumen['ya_cerrado']) {
                return $resumen;
            }
            if (!in_array($ciclo->estado, [EstadoCiclo::MATRICULA_ABIERTA, EstadoCiclo::ACTIVO], true)) {
                throw new DomainException('Solo se puede cerrar un ciclo activo o con matrícula abierta.');
            }

            $reglas = [];
            $lotes = [];
            $auditoria = [];
            foreach ($this->resultadosPorMateria($cicloId) as $fila) {
                if ($fila->estructura_valida != 1) {
                    throw new DomainException("Revisa la sección {$fila->id_seccion}: la materia debe pertenecer al ciclo, tener evaluaciones y sumar 100 % en cada nivel de ponderación.");
                }
                $regla = $reglas[$fila->id_carrera] ??= ConfiguracionAcademica::paraCarrera($fila->id_carrera);
                $aprobo = $fila->promedio >= $regla->nota_minima_aprobatoria;
                $estado = $aprobo ? 'APROBADA' : 'REPROBADA';
                $resumen[$aprobo ? 'aprobadas' : 'reprobadas']++;
                $resumen['notas_pendientes'] += $fila->pendientes;
                $limiteAlcanzado = !$aprobo && $fila->reprobaciones_previas + 1 >= $regla->max_reprobaciones_materia;
                if ($limiteAlcanzado) {
                    $resumen['limite_reprobaciones']++;
                }
                if (!$simular) {
                    $auditoria[] = [
                        'detalle_inscripcion_id' => $fila->detalle_inscripcion_id, 'alumno_id' => $fila->alumno_id,
                        'materia_id' => $fila->id_materia, 'promedio' => $fila->promedio,
                        'estado_anterior' => 'CURSANDO', 'estado_nuevo' => $estado,
                        'ciclo_lectivo_id' => $cicloId, 'limite_reprobaciones_alcanzado' => $limiteAlcanzado,
                    ];
                }
                $lotes[$estado][(string) $fila->promedio][] = $fila->detalle_inscripcion_id;
            }

            $inscripciones = DB::table('inscripciones')->where('id_ciclo_lectivo', $cicloId)->where('estado_inscripcion', 'ACTIVA');
            $secciones = Seccion::where('id_ciclo_lectivo', $cicloId)->where('estado', EstadoSeccion::ACTIVA->value);
            $grupos = Grupo::where('id_ciclo_lectivo', $cicloId)->where('activo', true);
            if ($simular) {
                $resumen['inscripciones'] = $inscripciones->count();
                $resumen['secciones'] = $secciones->count();
                $resumen['grupos'] = $grupos->count();
                return $resumen;
            }

            foreach ($lotes as $estado => $porNota) {
                foreach ($porNota as $nota => $ids) {
                    DB::table('detalle_inscripcion')->whereIntegerInRaw('detalle_inscripcion_id', $ids)
                        ->update(['promedio_final' => $nota, 'estado_materia' => $estado]);
                }
            }
            $resumen['inscripciones'] = $inscripciones->update(['estado_inscripcion' => 'COMPLETADA']);
            $resumen['secciones'] = $secciones->update(['estado' => EstadoSeccion::CERRADA->value]);
            $resumen['grupos'] = $grupos->update(['activo' => false]);
            $ciclo->estado = EstadoCiclo::CERRADO;
            $ciclo->save();
            DB::afterCommit(static function () use ($auditoria) {
                foreach ($auditoria as $materia) {
                    Log::info('Cierre de ciclo · Materia actualizada', $materia);
                }
            });
            return $resumen;
        }, 3);
    }

    private function resultadosPorMateria(int $cicloId): array
    {
        // Los porcentajes se agregan por nivel para no repetir el peso de un período
        // o de una categoría con varias actividades. PostgreSQL mantiene precisión decimal.
        return DB::select(<<<'SQL'
            WITH detalles AS (
                SELECT d.detalle_inscripcion_id, d.id_seccion, a.alumno_id, a.id_carrera, s.id_materia,
                       i.id_ciclo_lectivo, s.id_ciclo_lectivo = i.id_ciclo_lectivo AS mismo_ciclo
                FROM inscripciones i
                JOIN alumnos a ON a.alumno_id = i.id_alumno
                JOIN detalle_inscripcion d ON d.id_inscripcion = i.inscripcion_id
                JOIN seccion s ON s.seccion_id = d.id_seccion
                WHERE i.id_ciclo_lectivo = ? AND i.estado_inscripcion = 'ACTIVA' AND d.estado_materia = 'CURSANDO'
            ), por_categoria AS (
                SELECT d.detalle_inscripcion_id, p.periodo_evaluacion_id, p.porcentaje_periodo,
                       c.categoria_id, c.porcentaje_categoria,
                       sum(coalesce(n.nota, 0) * e.porcentaje_actividad / 100) AS nota,
                       count(e.evaluacion_id) - count(n.nota) AS pendientes,
                       count(e.evaluacion_id) > 0 AND sum(e.porcentaje_actividad) = 100
                          AND min(e.porcentaje_actividad) >= 0
                          AND bool_and(n.nota IS NULL OR n.nota BETWEEN 0 AND 10) AS valida
                FROM detalles d
                LEFT JOIN periodo_evaluacion p ON p.id_ciclo_lectivo = d.id_ciclo_lectivo
                LEFT JOIN categoria_evaluacion c ON c.id_periodo_evaluacion = p.periodo_evaluacion_id AND c.id_seccion = d.id_seccion
                LEFT JOIN evaluaciones e ON e.id_categoria = c.categoria_id
                LEFT JOIN calificacion n ON n.id_evaluacion = e.evaluacion_id AND n.id_detalle_inscripcion = d.detalle_inscripcion_id
                GROUP BY d.detalle_inscripcion_id, p.periodo_evaluacion_id, p.porcentaje_periodo, c.categoria_id, c.porcentaje_categoria
            ), por_periodo AS (
                SELECT detalle_inscripcion_id, periodo_evaluacion_id, porcentaje_periodo,
                       sum(nota * porcentaje_categoria / 100) AS nota, sum(pendientes) AS pendientes,
                       bool_and(valida) AND sum(porcentaje_categoria) = 100 AND min(porcentaje_categoria) >= 0 AS valido
                FROM por_categoria
                GROUP BY detalle_inscripcion_id, periodo_evaluacion_id, porcentaje_periodo
            ), finales AS (
                SELECT detalle_inscripcion_id, trunc(sum(nota * porcentaje_periodo / 100), 1) AS promedio,
                       sum(pendientes) AS pendientes, bool_and(coalesce(valido, false))
                         AND sum(porcentaje_periodo) = 100 AND min(porcentaje_periodo) >= 0 AS valido
                FROM por_periodo GROUP BY detalle_inscripcion_id
            ), previas AS (
                SELECT i.id_alumno, s.id_materia, count(*) AS cantidad
                FROM detalle_inscripcion h JOIN inscripciones i ON i.inscripcion_id = h.id_inscripcion
                JOIN seccion s ON s.seccion_id = h.id_seccion
                WHERE h.estado_materia = 'REPROBADA' AND i.id_alumno IN (SELECT alumno_id FROM detalles)
                GROUP BY i.id_alumno, s.id_materia
            )
            SELECT d.*, f.promedio, f.pendientes, coalesce(pr.cantidad, 0) AS reprobaciones_previas,
                   CASE WHEN f.valido AND d.mismo_ciclo THEN 1 ELSE 0 END AS estructura_valida
            FROM detalles d JOIN finales f USING (detalle_inscripcion_id)
            LEFT JOIN previas pr ON pr.id_alumno = d.alumno_id AND pr.id_materia = d.id_materia
            ORDER BY d.detalle_inscripcion_id
            SQL, [$cicloId]);
    }
}
