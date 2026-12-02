<?php

namespace App\Http\Controllers\AdminAcademico;

use App\Actions\AdminAcademic\RegistrarEgresoAction;
use App\Actions\AdminAcademic\ValidarEgresoAction;
use App\Actions\AdminAcademic\GestionarHorasSocialesAction;
use App\Actions\AdminAcademic\GestionarPasantiaAction;
use App\Actions\AdminAcademic\MarcarSolvenciaFinancieraAction;
use App\Http\Controllers\Controller;
use App\Rules\Egreso\HorasSocialesRequest;
use App\Rules\Egreso\PasantiaRequest;
use App\Rules\Egreso\UvMinimasHorasSocialesRule;
use App\Rules\Egreso\UvMinimasPasantiaRule;
use App\Models\Estudiante\Alumnos;
use App\Models\Estudiante\RequisitosEgreso;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class RequisitosEgresoController extends Controller
{
    public function index(Request $request, ValidarEgresoAction $validarAction)
    {
        $alumnos = Alumnos::with(['usuario', 'carrera.facultad', 'carrera.nivel'])
            ->where('estado_carrera', 'ACTIVO')
            ->orderBy('codigo_estudiante')
            ->get();

        if ($alumnos->isEmpty()) {
            return view('adminacademico.requsitos_egreso', ['registros' => collect()]);
        }

        $alumnoIds = $alumnos->pluck('alumno_id');

        // ─────────────────────────────────────────────────────────
        // 1. NIVEL ACADÉMICO POR CARRERA (cacheado 24h, no cambia)
        // ─────────────────────────────────────────────────────────
        $nivelesPorCarrera = Cache::remember('niveles_por_carrera', 86400, function () {
            return DB::table('carreras as c')
                ->join('niveles_academicos as na', 'c.id_nivel_academico', '=', 'na.nivel_academico_id')
                ->pluck('na.codigo', 'c.carrera_id')
                ->toArray();
        });

        // ─────────────────────────────────────────────────────────
        // 2. UV GANADAS POR ALUMNO (1 sola query para todos)
        // ─────────────────────────────────────────────────────────
        $uvGanadasPorAlumno = DB::table('detalle_inscripcion as di')
            ->join('inscripciones as i', 'di.id_inscripcion', '=', 'i.inscripcion_id')
            ->join('seccion as s', 'di.id_seccion', '=', 's.seccion_id')
            ->join('materias as m', 's.id_materia', '=', 'm.materia_id')
            ->whereIn('i.id_alumno', $alumnoIds)
            ->where('di.estado_materia', 'APROBADA')
            ->groupBy('i.id_alumno')
            ->selectRaw('i.id_alumno, SUM(m.unidades_valorativas) as uv')
            ->pluck('uv', 'id_alumno');

        // ─────────────────────────────────────────────────────────
        // 3. ARANCEL SS PAGADO POR ALUMNO (1 sola query para todos)
        // ─────────────────────────────────────────────────────────
        $arancelSSPorAlumno = DB::table('pago as p')
            ->join('detalle_pago as dp', 'p.pago_id', '=', 'dp.id_pago')
            ->join('concepto_pago as cp', 'dp.id_concepto', '=', 'cp.concepto_pago_id')
            ->whereIn('p.id_alumno', $alumnoIds)
            ->where('cp.codigo_concepto', 'TRA-014')
            ->distinct()
            ->pluck('p.id_alumno')
            ->flip();

        // ─────────────────────────────────────────────────────────
        // 4. MAP con datos precalculados
        // ─────────────────────────────────────────────────────────
        $data = $alumnos->map(function ($alumno) use (
            $validarAction,
            $nivelesPorCarrera,
            $uvGanadasPorAlumno,
            $arancelSSPorAlumno
        ) {
            $req        = RequisitosEgreso::paraAlumno($alumno->alumno_id);
            $validacion = $validarAction->execute($alumno);

            $nivelCodigo = $nivelesPorCarrera[$alumno->id_carrera] ?? null;
            $uvGanadas   = (int) ($uvGanadasPorAlumno[$alumno->alumno_id] ?? 0);

            // UV mínimas hardcodeadas por nivel (sin query extra)
            $uvMinimas = match ($nivelCodigo) {
                'LICENCIATURA' => 64,
                'PROFESORADO'  => 32,
                'TECNICO'      => 32,
                'MAESTRIA'     => 16,
                default        => 64,
            };

            $uvMinimasHorasSociales = $uvMinimas;
            $uvMinimasPasantia      = $uvMinimas;

            $tieneArancelSS = isset($arancelSSPorAlumno[$alumno->alumno_id]);

            return [
                'alumno'           => $alumno,
                'req'              => $req,
                'validacion'       => $validacion,
                'uv_ganadas'       => $uvGanadas,
                'nivel'            => $nivelCodigo,
                'uv_minimas_hs'    => $uvMinimasHorasSociales,
                'uv_minimas_pas'   => $uvMinimasPasantia,
                'puede_hs'         => $uvGanadas >= $uvMinimasHorasSociales,
                'puede_pas'        => $uvGanadas >= $uvMinimasPasantia,
                'tiene_arancel_ss' => $tieneArancelSS,
            ];
        });

        return view('adminacademico.requsitos_egreso', [
            'registros' => $data,
        ]);
    }

    public function registrar(Request $request, int $alumnoId, RegistrarEgresoAction $action)
    {
        $alumno = Alumnos::findOrFail($alumnoId);

        try {
            $action->execute($alumno, $request->user());

            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('success', "El alumno {$alumno->codigo_estudiante} ha sido registrado como EGRESADO.");
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('error', collect($e->errors())->flatten()->first());
        }
    }

    public function gestionarHorasSociales(HorasSocialesRequest $request, int $alumnoId, GestionarHorasSocialesAction $action) {
        $alumno = Alumnos::findOrFail($alumnoId);

        $validator = Validator::make(
            ['uv' => true],
            ['uv' => [new UvMinimasHorasSocialesRule($alumno)]]
        );

        if ($validator->fails()) {
            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('error', $validator->errors()->first());
        }

        try {
            $action->execute(
                $alumno,
                (int) $request->horas_sociales_completadas,
                $request->boolean('horas_sociales_aprobadas'),
                $request->file('documento')
            );

            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('success', 'Horas sociales actualizadas correctamente.');
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
    }

    public function gestionarPasantia(PasantiaRequest $request, int $alumnoId, GestionarPasantiaAction $action) {
        $alumno = Alumnos::findOrFail($alumnoId);

        if ($request->boolean('requiere_pasantia')) {
            $validator = Validator::make(
                ['uv' => true],
                ['uv' => [new UvMinimasPasantiaRule($alumno)]]
            );

            if ($validator->fails()) {
                return redirect()
                    ->route('admin-academico.egresos.index')
                    ->with('error', $validator->errors()->first());
            }
        }

        try {
            $action->execute(
                $alumno,
                $request->boolean('requiere_pasantia'),
                $request->boolean('pasantia_aprobada'),
                $request->institucion_pasantia,
                $request->file('documento')
            );

            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('success', 'Pasantía actualizada correctamente.');
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }
    }

    public function descargarDocumento(int $alumnoId, string $tipo)
    {
        $req = RequisitosEgreso::where('id_alumno', $alumnoId)->firstOrFail();

        $path = match ($tipo) {
            'social'    => $req->documento_constancia_social,
            'pasantia'  => $req->documento_pasantia,
            default     => null,
        };

        if (!$path || !\Storage::disk('local')->exists($path)) {
            abort(404, 'Documento no encontrado.');
        }

        return \Storage::disk('local')->download($path);
    }

    public function marcarSolvencia(int $alumnoId, MarcarSolvenciaFinancieraAction $action)
    {
        $alumno = Alumnos::findOrFail($alumnoId);

        try {
            $action->execute($alumno);

            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('success', "Solvencia financiera marcada como APROBADA para {$alumno->codigo_estudiante}.");
        } catch (ValidationException $e) {
            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('error', collect($e->errors())->flatten()->first());
        } catch (\Throwable $e) {
            report($e);
            return redirect()
                ->route('admin-academico.egresos.index')
                ->with('error', 'Error al calcular la solvencia financiera: ' . $e->getMessage());
        }
    }
}