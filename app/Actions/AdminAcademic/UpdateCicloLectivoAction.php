<?php

namespace App\Actions\AdminAcademic;

use App\Enums\EstadoCiclo;
use App\Models\Academico\CicloLectivo;
use App\Rules\ActualizarCicloLectivoRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateCicloLectivoAction
{
    /**
     * Actualiza un ciclo lectivo existente.
     *
     * @throws ValidationException
     */
    public function execute(CicloLectivo $ciclo, array $data): CicloLectivo
    {
        return DB::transaction(function () use ($ciclo, $data) {
            $ciclo = CicloLectivo::lockForUpdate()->findOrFail($ciclo->getKey());
            $validator = ActualizarCicloLectivoRules::validate($ciclo, $data);
            if ($validator->fails()) {
                throw new ValidationException($validator);
            }

            $cerrar = $data['estado'] === EstadoCiclo::CERRADO->value && $ciclo->estado !== EstadoCiclo::CERRADO;
            $ciclo->fill([
                'nombre_ciclo' => $data['nombre_ciclo'],
                'fecha_inicio' => $data['fecha_inicio'],
                'fecha_fin'    => $data['fecha_fin'],
                'numero_ciclo' => $data['numero_ciclo'],
            ]);
            if (!$cerrar) {
                $ciclo->estado = $data['estado'];
            }
            $ciclo->save();
            if ($cerrar) {
                $ciclo->cerrar();
            }

            return $ciclo->refresh();
        });
    }
}