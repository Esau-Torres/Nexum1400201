<?php

namespace App\Http\Controllers\Docente;

use App\Http\Controllers\Controller;
use App\Enums\EstadoCiclo;
use App\Models\Academico\ConfiguracionAcademica;
use App\Models\Academico\CategoriaEvaluacion;
use App\Models\Academico\PeriodoEvaluacion;
use App\Models\CoordinadorFacultad\Seccion;
use App\Models\Estudiante\DetalleInscripcion;
use App\Actions\Teacher\StoreCalificacionesAction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotasMateriaController extends Controller
{
    /**
     * Muestra la vista de calificaciones para una sección específica.
     */
    public function index(int $seccionId)
    {
        $user = Auth::user();
        $docente = $user->docente;

        if (!$docente) {
            abort(403, 'No tienes un perfil de docente asociado.');
        }

        $datos = $this->cargarDatosNotas($seccionId, $docente->docente_id);

        return view('docente.notas_materia', [
            'materia' => $datos['materia'],
            'cerrado' => $datos['cerrado'],
            'seccionId' => $seccionId,
            'evaluacionesPorPeriodo' => $datos['evaluacionesPorPeriodo'],
            'estudiantes' => $datos['estudiantes'],
            'periodos' => $datos['periodos'],
        ]);
    }

    /**
     * Guarda las calificaciones de múltiples evaluaciones.
     */
    public function store(Request $request, int $seccionId)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'evaluaciones' => ['required', 'array', 'min:1'],
            'evaluaciones.*.evaluacion_id' => ['required', 'integer', 'exists:evaluaciones,evaluacion_id'],
            'evaluaciones.*.calificaciones' => ['required', 'array', 'min:1'],
            'evaluaciones.*.calificaciones.*.detalle_inscripcion_id' => ['required', 'integer', 'exists:detalle_inscripcion,detalle_inscripcion_id'],
            'evaluaciones.*.calificaciones.*.nota' => ['required', 'numeric', 'min:0', 'max:10'],
        ], [
            'evaluaciones.required' => 'Debe enviar las evaluaciones a guardar.',
            'evaluaciones.array' => 'Las evaluaciones deben enviarse como array.',
            'evaluaciones.min' => 'Debe enviar al menos una evaluación.',
            'evaluaciones.*.evaluacion_id.required' => 'Cada evaluación debe tener un ID.',
            'evaluaciones.*.evaluacion_id.exists' => 'La evaluación seleccionada no existe.',
            'evaluaciones.*.calificaciones.required' => 'Cada evaluación debe tener calificaciones.',
            'evaluaciones.*.calificaciones.array' => 'Las calificaciones deben enviarse como array.',
            'evaluaciones.*.calificaciones.*.detalle_inscripcion_id.required' => 'Cada calificación debe tener un detalle de inscripción.',
            'evaluaciones.*.calificaciones.*.nota.required' => 'La nota es obligatoria.',
            'evaluaciones.*.calificaciones.*.nota.numeric' => 'La nota debe ser un número.',
            'evaluaciones.*.calificaciones.*.nota.min' => 'La nota mínima es 0.',
            'evaluaciones.*.calificaciones.*.nota.max' => 'La nota máxima es 10.',
        ]);

        $action = new StoreCalificacionesAction();
        $totalCreated = 0;
        $totalUpdated = 0;
        $errores = [];

        foreach ($validated['evaluaciones'] as $evaluacionData) {
            $resultado = $action->handle(
                $seccionId,
                (int) $evaluacionData['evaluacion_id'],
                $evaluacionData['calificaciones'],
                $user->id
            );

            if (!$resultado['success']) {
                $errores[] = $resultado['message'];
                continue;
            }

            $totalCreated += $resultado['created'];
            $totalUpdated += $resultado['updated'];
        }

        if (empty($errores)) {
            return response()->json([
                'success' => true,
                'message' => "Calificaciones guardadas correctamente. {$totalCreated} nuevas, {$totalUpdated} actualizadas.",
                'created' => $totalCreated,
                'updated' => $totalUpdated,
            ], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'Errores al guardar: ' . implode(', ', $errores),
            'created' => $totalCreated,
            'updated' => $totalUpdated,
        ], 422);
    }

    /**
     * Muestra la vista imprimible de todas las notas de la sección.
     */
    public function descargarPdf(int $seccionId)
    {
        $user = Auth::user();
        $docente = $user->docente;

        if (!$docente) {
            abort(403, 'No tienes un perfil de docente asociado.');
        }

        $datos = $this->cargarDatosNotas($seccionId, $docente->docente_id);

        return view('docente.notas_pdf', [
            'seccion' => $datos['seccion'],
            'docenteNombre' => $user->name,
            'docenteCodigo' => $docente->codigo_empleado ?? 'S/C',
            'evaluacionesPorPeriodo' => $datos['evaluacionesPorPeriodo'],
            'estudiantes' => $datos['estudiantes'],
            'fechaGeneracion' => now()->format('d/m/Y H:i'),
            'totalAprobados' => $datos['totalAprobados'],
            'totalReprobados' => $datos['totalReprobados'],
            'promedioGeneral' => $datos['promedioGeneral'],
        ]);
    }

    /**
     * Muestra el formulario imprimible de solicitud de cambio de calificación bloqueada.
     */
    public function solicitudCambio(int $seccionId)
    {
        $user = Auth::user();
        $docente = $user->docente;

        if (!$docente) {
            abort(403, 'No tienes un perfil de docente asociado.');
        }

        $seccion = Seccion::with(['materia', 'cicloLectivo'])
            ->where('seccion_id', $seccionId)
            ->where('id_docente', $docente->docente_id)
            ->firstOrFail();

        return view('docente.solicitud_cambio_nota', [
            'seccion' => $seccion,
            'docenteNombre' => $user->name,
            'docenteCodigo' => $docente->codigo_empleado ?? 'S/C',
            'fechaGeneracion' => now()->format('d/m/Y H:i'),
        ]);
    }

    /**
     * Método privado que carga todos los datos necesarios para las vistas de notas.
     * Reutilizado por index() y descargarPdf() para evitar duplicar código.
     */
    private function cargarDatosNotas(int $seccionId, int $docenteId): array
    {
        // 1. Obtener la sección con sus relaciones
        $seccion = Seccion::with(['materia', 'cicloLectivo'])
            ->where('seccion_id', $seccionId)
            ->where('id_docente', $docenteId)
            ->first();

        if (!$seccion) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $cerrado = $seccion->cicloLectivo?->estado === EstadoCiclo::CERRADO;

        // 2. Obtener períodos del ciclo de esta sección (ordenados)
        $periodos = PeriodoEvaluacion::where('id_ciclo_lectivo', $seccion->id_ciclo_lectivo)
            ->when(!$cerrado, fn($q) => $q->where('estado', 'ACTIVO'))
            ->orderBy('numero_periodo')
            ->get();

        // 3. Obtener categorías de la sección, con sus evaluaciones
        $categorias = CategoriaEvaluacion::with(['evaluaciones' => function ($query) {
            $query->orderBy('evaluacion_id');
        }])
            ->where('id_seccion', $seccionId)
            ->whereIn('id_periodo_evaluacion', $periodos->pluck('periodo_evaluacion_id'))
            ->get()
            ->groupBy('id_periodo_evaluacion');

        // 4. Obtener estudiantes inscritos con sus calificaciones
        $detalleInscripciones = DetalleInscripcion::with([
            'inscripcion.alumno.usuario',
            'calificaciones' => function ($query) use ($seccionId) {
                $query->whereHas('evaluacion.categoria', function ($q) use ($seccionId) {
                    $q->where('id_seccion', $seccionId);
                });
            },
        ])
            ->where('id_seccion', $seccionId)
            ->whereIn('estado_materia', $cerrado ? ['APROBADA', 'REPROBADA'] : ['CURSANDO'])
            ->get()
            ->sortBy(fn($d) => optional(optional(optional($d->inscripcion)->alumno)->usuario)->name ?? '');

        // 5. Armar array de evaluaciones agrupadas por período para la vista
        $evaluacionesPorPeriodo = [];
        foreach ($periodos as $periodo) {
            $cats = $categorias->get($periodo->periodo_evaluacion_id, collect());
            $evaluacionesPorPeriodo[$periodo->periodo_evaluacion_id] = [
                'periodo' => $periodo,
                'categorias' => $cats,
            ];
        }

        // 5b. Mapa de porcentajes por evaluación (para calcular nota final en PHP)
        //     Misma fórmula que el JS: nota * %act * %cat * %per / 1,000,000
        $porcentajesPorEvaluacion = [];
        foreach ($evaluacionesPorPeriodo as $periodoData) {
            foreach ($periodoData['categorias'] as $categoria) {
                foreach ($categoria->evaluaciones as $evaluacion) {
                    $porcentajesPorEvaluacion[$evaluacion->evaluacion_id] = [
                        'actividad' => (float) $evaluacion->porcentaje_actividad,
                        'categoria' => (float) $categoria->porcentaje_categoria,
                        'periodo'   => (float) $periodoData['periodo']->porcentaje_periodo,
                    ];
                }
            }
        }

        // 6. Preparar datos de estudiantes con notas mapeadas por evaluación
        $minimas = ConfiguracionAcademica::whereIn('id_carrera', $detalleInscripciones->pluck('inscripcion.alumno.id_carrera')->unique())
            ->pluck('nota_minima_aprobatoria', 'id_carrera');

        $estudiantes = $detalleInscripciones->map(function ($detalle) use ($minimas) {
            $alumno = $detalle->inscripcion?->alumno;
            $usuario = $alumno?->usuario;

            $notas = [];
            foreach ($detalle->calificaciones as $calif) {
                $notas[$calif->id_evaluacion] = $calif->nota;
            }

            return (object) [
                'detalle_inscripcion_id' => $detalle->detalle_inscripcion_id,
                'nombre' => $usuario?->name ?? 'Sin nombre',
                'nota_oficial' => $detalle->promedio_final, // null mientras el ciclo está abierto
                'estado_materia' => $detalle->estado_materia,
                'nota_minima' => $minimas->get($alumno?->id_carrera, 6),
                'codigo' => $alumno?->codigo_estudiante ?? 'S/C',
                'notas' => $notas,
            ];
        })->values();

        // 7. Calcular estadísticas para el PDF
        //    Como nota_oficial es null con el ciclo abierto, recalculamos la nota
        //    final desde las notas usando la misma fórmula del frontend.
        $totalAprobados = 0;
        $totalReprobados = 0;
        $sumaPromedios = 0;
        $totalCalificados = 0;

        foreach ($estudiantes as $est) {
            // Nota final: oficial si existe; si no, calcular desde las notas
            $notaFinal = $est->nota_oficial;

            if ($notaFinal === null && !empty($est->notas)) {
                $total = 0;
                $tieneNotas = false;

                foreach ($est->notas as $evaluacionId => $notaVal) {
                    if ($notaVal === null) {
                        continue;
                    }
                    $p = $porcentajesPorEvaluacion[$evaluacionId] ?? null;
                    if ($p === null) {
                        continue;
                    }
                    $tieneNotas = true;
                    $total += (float) $notaVal
                        * $p['actividad']
                        * $p['categoria']
                        * $p['periodo'];
                }

                if ($tieneNotas) {
                    $promedioRaw = $total / 1000000;
                    // Truncar a 1 decimal (igual que el JS: Math.floor(x * 10) / 10)
                    $notaFinal = floor($promedioRaw * 10) / 10;
                }
            }

            if ($notaFinal !== null) {
                $totalCalificados++;
                $sumaPromedios += (float) $notaFinal;
                if ($notaFinal >= ($est->nota_minima ?? 6)) {
                    $totalAprobados++;
                } else {
                    $totalReprobados++;
                }
            }
        }

        // Promedio general: truncado a 1 decimal (igual que redondearEspecial del JS)
        $promedioGeneral = $totalCalificados > 0
            ? floor(($sumaPromedios / $totalCalificados) * 10) / 10
            : null;

        // 8. Preparar datos de la materia para la vista
        $materia = [
            'nombre' => $seccion->materia->nombre ?? 'Sin nombre',
            'codigo' => $seccion->materia->codigo_materia ?? 'S/C',
            'grupo' => $seccion->nombre_grupo,
            'ciclo' => $seccion->cicloLectivo?->nombre_ciclo ?? '',
            'total_estudiantes' => $estudiantes->count(),
        ];

        return [
            'seccion' => $seccion,
            'materia' => $materia,
            'cerrado' => $cerrado,
            'periodos' => $periodos,
            'evaluacionesPorPeriodo' => $evaluacionesPorPeriodo,
            'estudiantes' => $estudiantes,
            'totalAprobados' => $totalAprobados,
            'totalReprobados' => $totalReprobados,
            'promedioGeneral' => $promedioGeneral !== null ? number_format($promedioGeneral, 1) : '—',
        ];
    }
}
