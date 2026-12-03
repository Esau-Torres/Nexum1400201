<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notas - {{ $seccion->materia->nombre }} | NEXUM</title>
    <style>
        @page {
            size: letter landscape;
            margin: 1.2cm 1.5cm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #e5e7eb;
            font-family: Georgia, "Times New Roman", Times, serif;
            color: #111;
        }

        .hoja {
            width: 27.9cm;
            min-height: 21.6cm;
            margin: 28px auto;
            padding: 1.2cm 1.4cm;
            background: #ffffff;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.18);
        }

        /* MEMBRETE */
        .doc-header {
            display: flex;
            align-items: center;
            gap: 18px;
            border-bottom: 3px double #111;
            padding-bottom: 14px;
            margin-bottom: 18px;
        }

        .doc-header img {
            height: 80px;
            width: auto;
        }

        .doc-header .uni-info {
            flex: 1;
            text-align: center;
        }

        .uni-nombre {
            font-size: 1.2rem;
            font-weight: bold;
            letter-spacing: 1px;
            margin: 0;
        }

        .uni-lema {
            font-size: 0.7rem;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin: 2px 0 0;
        }

        .uni-dep {
            font-size: 0.8rem;
            margin: 5px 0 0;
        }

        .doc-codigo {
            font-size: 0.7rem;
            text-align: right;
            line-height: 1.5;
            color: #333;
        }

        /* TÍTULO */
        .doc-titulo {
            text-align: center;
            font-size: 1.1rem;
            font-weight: bold;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin: 18px 0 8px;
        }

        /* DATOS DE LA SECCIÓN */
        .doc-meta {
            border: 1px solid #111;
            padding: 10px 12px;
            margin-bottom: 16px;
            font-size: 0.85rem;
        }

        .doc-meta table {
            width: 100%;
            border-collapse: collapse;
        }

        .doc-meta td {
            padding: 3px 4px;
            vertical-align: top;
        }

        .doc-meta td.etiqueta {
            width: 22%;
            font-weight: bold;
        }

        /* TABLA DE NOTAS */
        .tabla-notas {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.72rem;
            margin-bottom: 16px;
        }

        .tabla-notas th,
        .tabla-notas td {
            border: 1px solid #333;
            padding: 4px 6px;
            text-align: center;
            vertical-align: middle;
        }

        .tabla-notas th {
            background-color: #f3f4f6;
            font-weight: bold;
        }

        .tabla-notas th.nombre-col {
            text-align: left;
            min-width: 180px;
        }

        .tabla-notas td.nombre-col {
            text-align: left;
            font-weight: 500;
        }

        .tabla-notas tr:nth-child(even) td {
            background-color: #f9fafb;
        }

        .tabla-notas .nota-aprobada {
            color: #16a34a;
            font-weight: bold;
        }

        .tabla-notas .nota-reprobada {
            color: #dc3545;
            font-weight: bold;
        }

        /* RESUMEN */
        .resumen-box {
            border: 1px solid #333;
            padding: 10px 14px;
            margin-bottom: 16px;
            display: flex;
            justify-content: space-around;
            font-size: 0.85rem;
        }

        .resumen-item {
            text-align: center;
        }

        .resumen-item .label {
            font-size: 0.7rem;
            color: #555;
        }

        .resumen-item .valor {
            font-size: 1.1rem;
            font-weight: bold;
        }

        /* FIRMAS */
        .firmas {
            display: flex;
            gap: 80px;
            margin-top: 50px;
        }

        .firma {
            flex: 1;
            text-align: center;
            font-size: 0.85rem;
        }

        .firma-linea {
            border-top: 1px solid #111;
            padding-top: 6px;
            font-weight: bold;
        }

        .firma-rol {
            font-size: 0.75rem;
            color: #333;
            margin-top: 2px;
        }

        /* PIE */
        .doc-footer {
            margin-top: 20px;
            border-top: 1px solid #999;
            padding-top: 6px;
            font-size: 0.65rem;
            color: #555;
            display: flex;
            justify-content: space-between;
        }

        /* BOTONES DE PANTALLA */
        .no-print {
            position: fixed;
            top: 18px;
            right: 18px;
            display: flex;
            gap: 10px;
            z-index: 10;
        }

        .no-print button {
            border: none;
            border-radius: 8px;
            padding: 10px 18px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            font-family: system-ui, sans-serif;
        }

        .btn-imprimir {
            background: #dc3545;
            color: #ffffff;
        }

        .btn-imprimir:hover {
            background: #b02a37;
        }

        .btn-cerrar {
            background: #ffffff;
            color: #333;
            border: 1px solid #ccc !important;
        }

        @media print {
            body {
                background: #ffffff;
            }

            .hoja {
                width: auto;
                min-height: auto;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>

<body>

    <div class="no-print">
        <button type="button" class="btn-imprimir" onclick="window.print()">
            🖨️ Imprimir / Guardar como PDF
        </button>
        <button type="button" class="btn-cerrar" onclick="window.close()">
            Cerrar
        </button>
    </div>

    <div class="hoja">

        <!-- MEMBRETE -->
        <header class="doc-header">
            <img src="{{ asset('images/uma_santa_ana.png') }}" alt="Logo UMA">
            <div class="uni-info">
                <p class="uni-nombre">UNIVERSIDAD MODULAR ABIERTA</p>
                <p class="uni-lema">Modular · Abierta · Accesible</p>
                <p class="uni-dep">Vicerrectoría Académica — Departamento de Registro y Control de Calificaciones</p>
                <p class="uni-dep">Santa Ana, El Salvador</p>
            </div>
            <div class="doc-codigo">
                Reporte de Calificaciones<br>
                Generado: {{ $fechaGeneracion }}<br>
                Sistema NEXUM
            </div>
        </header>

        <!-- TÍTULO -->
        <h1 class="doc-titulo">Registro de Calificaciones — {{ $seccion->materia->nombre }}</h1>

        <!-- DATOS DE LA SECCIÓN -->
        <div class="doc-meta">
            <table>
                <tr>
                    <td class="etiqueta">Materia:</td>
                    <td>{{ $seccion->materia->nombre }} ({{ $seccion->materia->codigo_materia }})</td>
                    <td class="etiqueta">Grupo / Sección:</td>
                    <td>{{ $seccion->nombre_grupo }}</td>
                </tr>
                <tr>
                    <td class="etiqueta">Ciclo lectivo:</td>
                    <td>{{ $seccion->cicloLectivo->nombre_ciclo ?? '—' }}</td>
                    <td class="etiqueta">Docente responsable:</td>
                    <td>{{ $docenteNombre }} ({{ $docenteCodigo }})</td>
                </tr>
                <tr>
                    <td class="etiqueta">Total de estudiantes:</td>
                    <td>{{ count($estudiantes) }}</td>
                    <td class="etiqueta">Fecha de generación:</td>
                    <td>{{ $fechaGeneracion }}</td>
                </tr>
            </table>
        </div>

        <!-- TABLA DE NOTAS -->
        <table class="tabla-notas">
            <thead>
                <tr>
                    <th class="nombre-col">Estudiante</th>
                    <th>Código</th>
                    @foreach($evaluacionesPorPeriodo as $periodoId => $periodoData)
                    @foreach($periodoData['categorias'] as $categoria)
                    @foreach($categoria->evaluaciones as $evaluacion)
                    <th title="{{ $categoria->tipo_categoria }} · P{{ $periodoData['periodo']->numero_periodo }}">
                        {{ $evaluacion->nombre_evaluacion }}
                    </th>
                    @endforeach
                    @endforeach
                    @endforeach
                    <th>Promedio</th>
                    <th>Nota Final</th>
                </tr>
            </thead>
            <tbody>
                @forelse($estudiantes as $estudiante)
                @php
                // Calcular promedio_raw al vuelo usando la misma lógica que el JS
                $promedioRaw = null;
                $tieneNotas = false;

                // Ordenar evaluaciones por período y categoría para replicar el cálculo
                $notasOrdenadas = [];
                foreach($evaluacionesPorPeriodo as $pId => $pData) {
                foreach($pData['categorias'] as $cat) {
                foreach($cat->evaluaciones as $eval) {
                $notaVal = $estudiante->notas[$eval->evaluacion_id] ?? null;
                $notasOrdenadas[] = [
                'periodo' => (float) $pData['periodo']->porcentaje_periodo,
                'categoria' => (float) $cat->porcentaje_categoria,
                'actividad' => (float) $eval->porcentaje_actividad,
                'nota' => $notaVal !== null ? (float) $notaVal : null,
                ];
                if ($notaVal !== null) $tieneNotas = true;
                }
                }
                }

                if ($tieneNotas && count($notasOrdenadas) === 6) {
                // Asumiendo estructura: Lab1, Par1, Lab2, Par2, Lab3, Par3
                $p1 = ($notasOrdenadas[0]['nota'] ?? 0) * $notasOrdenadas[0]['actividad'] / 100 * $notasOrdenadas[0]['categoria'] / 100 * $notasOrdenadas[0]['periodo'] / 100;
                $p2 = ($notasOrdenadas[1]['nota'] ?? 0) * $notasOrdenadas[1]['actividad'] / 100 * $notasOrdenadas[1]['categoria'] / 100 * $notasOrdenadas[1]['periodo'] / 100;
                $p3 = ($notasOrdenadas[2]['nota'] ?? 0) * $notasOrdenadas[2]['actividad'] / 100 * $notasOrdenadas[2]['categoria'] / 100 * $notasOrdenadas[2]['periodo'] / 100;
                $p4 = ($notasOrdenadas[3]['nota'] ?? 0) * $notasOrdenadas[3]['actividad'] / 100 * $notasOrdenadas[3]['categoria'] / 100 * $notasOrdenadas[3]['periodo'] / 100;
                $p5 = ($notasOrdenadas[4]['nota'] ?? 0) * $notasOrdenadas[4]['actividad'] / 100 * $notasOrdenadas[4]['categoria'] / 100 * $notasOrdenadas[4]['periodo'] / 100;
                $p6 = ($notasOrdenadas[5]['nota'] ?? 0) * $notasOrdenadas[5]['actividad'] / 100 * $notasOrdenadas[5]['categoria'] / 100 * $notasOrdenadas[5]['periodo'] / 100;
                $promedioRaw = $p1 + $p2 + $p3 + $p4 + $p5 + $p6;
                }

                $notaFinal = $estudiante->nota_oficial;
                $notaMinima = $estudiante->nota_minima ?? 6;
                $esAprobada = $notaFinal !== null ? $notaFinal >= $notaMinima : false;
                @endphp
                <tr>
                    <td class="nombre-col">{{ $estudiante->nombre }}</td>
                    <td>{{ $estudiante->codigo }}</td>
                    @foreach($evaluacionesPorPeriodo as $periodoId => $periodoData)
                    @foreach($periodoData['categorias'] as $categoria)
                    @foreach($categoria->evaluaciones as $evaluacion)
                    @php
                    $nota = $estudiante->notas[$evaluacion->evaluacion_id] ?? null;
                    @endphp
                    <td>{{ $nota !== null ? number_format((float) $nota, 1) : '—' }}</td>
                    @endforeach
                    @endforeach
                    @endforeach
                    <td>{{ $promedioRaw !== null ? number_format($promedioRaw, 3) : '—' }}</td>
                    <td class="{{ $notaFinal !== null ? ($esAprobada ? 'nota-aprobada' : 'nota-reprobada') : '' }}">
                        {{ $notaFinal !== null ? number_format((float) $notaFinal, 1) : '—' }}
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="100" style="text-align: center; padding: 20px;">
                        No hay estudiantes inscritos en esta sección.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>

        <!-- RESUMEN -->
        <div class="resumen-box">
            <div class="resumen-item">
                <div class="label">Total de estudiantes</div>
                <div class="valor">{{ count($estudiantes) }}</div>
            </div>
            <div class="resumen-item">
                <div class="label">Aprobados (≥ 6.0)</div>
                <div class="valor" style="color: #16a34a;">{{ $totalAprobados ?? 0 }}</div>
            </div>
            <div class="resumen-item">
                <div class="label">Reprobados (&lt; 6.0)</div>
                <div class="valor" style="color: #dc3545;">{{ $totalReprobados ?? 0 }}</div>
            </div>
            <div class="resumen-item">
                <div class="label">Promedio general</div>
                <div class="valor">{{ $promedioGeneral ?? '—' }}</div>
            </div>
        </div>

        <!-- FIRMAS -->
        <div class="firmas">
            <div class="firma">
                <div class="firma-linea">{{ $docenteNombre }}</div>
                <div class="firma-rol">Firma del docente responsable · Cód. {{ $docenteCodigo }}</div>
            </div>
            <div class="firma">
                <div class="firma-linea">&nbsp;</div>
                <div class="firma-rol">Vo.Bo. Coordinación Académica</div>
            </div>
        </div>

        <!-- PIE -->
        <footer class="doc-footer">
            <span>Documento generado por el sistema NEXUM el {{ $fechaGeneracion }}</span>
            <span>Válido únicamente como respaldo informativo · No sustituye actas oficiales</span>
        </footer>

    </div>

</body>

</html>