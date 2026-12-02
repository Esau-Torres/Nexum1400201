<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Solo se escribe al crear una tabla nueva. La tabla restaurada conserva sus metadatos.
    private const MARCA_CREACION = 'NEXUM: creada por 2026_09_17_000001_create_docentes_table v2';

    public function up(): void
    {
        $postgres = DB::connection()->getDriverName() === 'pgsql';

        if ($postgres && Schema::hasTable('public.docentes')) {
            $this->comprobarTablaExistente();
            return;
        }

        // Se conserva la definición original para las instalaciones nuevas.
        Schema::create($postgres ? 'public.docentes' : 'docentes', function (Blueprint $table) use ($postgres) {
            $table->id('docente_id');
            $table->foreignId('id_usuario')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('codigo_empleado', 11)->unique();
            $table->string('correo_institucional', 255)->unique();
            $table->string('estado', 20)->default('ACTIVO');
            $table->timestamps();

            if ($postgres) {
                $table->comment(self::MARCA_CREACION);
            }
        });
    }

    private function comprobarTablaExistente(): void
    {
        $columnas = collect(Schema::getColumns('public.docentes'))->keyBy('name');
        $tipos = [
            'docente_id'            => ['integer', 'bigint'],
            'id_usuario'            => ['integer', 'bigint'],
            'codigo_empleado'       => ['character varying(20)', 'character varying(11)'],
            'correo_institucional'  => ['character varying(255)'],
            'estado'                => ['character varying(20)'],
        ];

        foreach ($tipos as $nombre => $permitidos) {
            $columna = $columnas->get($nombre);
            if ($columna === null || $columna['nullable'] || ! in_array($columna['type'], $permitidos, true)) {
                throw new RuntimeException("Revisa la columna obligatoria docentes.{$nombre} y su tipo.");
            }
        }

        $defecto = $columnas['estado']['default'];
        if ($defecto !== "'ACTIVO'::character varying") {
            throw new RuntimeException('Revisa el valor predeterminado de docentes.estado.');
        }

        // Laravel usa nextval para bigserial; el respaldo usa GENERATED ALWAYS AS IDENTITY.
        $id = DB::selectOne(<<<'SQL'
            SELECT is_identity, column_default
            FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name = 'docentes' AND column_name = 'docente_id'
            SQL);
        if ($id === null || ($id->is_identity !== 'YES' && ! str_starts_with($id->column_default ?? '', 'nextval('))) {
            throw new RuntimeException('docentes.docente_id debe generarse al insertar.');
        }

        foreach ($columnas->except(array_keys($tipos)) as $extra) {
            if (! $extra['nullable'] && $extra['default'] === null && $extra['generation'] === null) {
                throw new RuntimeException("La columna adicional docentes.{$extra['name']} exige un valor.");
            }
        }

        // Exige claves de una sola columna. No depende de los nombres dados a las restricciones.
        $claves = DB::select(<<<'SQL'
            SELECT c.contype AS tipo, a.attname AS columna
            FROM pg_catalog.pg_constraint c
            JOIN pg_catalog.pg_attribute a
              ON a.attrelid = c.conrelid AND c.conkey = ARRAY[a.attnum]
            WHERE c.conrelid = 'public.docentes'::regclass AND c.convalidated
              AND COALESCE((to_jsonb(c)->>'conenforced')::boolean, true)
              AND (c.contype IN ('p', 'u') OR (
                  c.contype = 'f' AND c.confrelid = 'public.users'::regclass AND c.confdeltype = 'c'
                  AND c.confkey = ARRAY[(SELECT attnum FROM pg_catalog.pg_attribute
                                        WHERE attrelid = c.confrelid AND attname = 'id' AND NOT attisdropped)]
              ))
            SQL);
        $presentes = array_map(fn ($clave) => $clave->tipo.'.'.$clave->columna, $claves);
        $esperadas = ['p.docente_id', 'u.id_usuario', 'u.codigo_empleado', 'u.correo_institucional', 'f.id_usuario'];
        $faltantes = array_diff($esperadas, $presentes);
        if ($faltantes !== []) {
            throw new RuntimeException('Revisa las restricciones de docentes: '.implode(', ', $faltantes));
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            Schema::dropIfExists('docentes');
            return;
        }

        // Un rollback nunca debe borrar una tabla preexistente ni sus dependencias.
        DB::statement('LOCK TABLE public.docentes IN ACCESS EXCLUSIVE MODE');
        $tabla = DB::selectOne("SELECT obj_description(to_regclass('public.docentes'), 'pg_class') AS marca");
        if ($tabla->marca !== self::MARCA_CREACION) {
            throw new RuntimeException('Rollback detenido: esta migración no creó la tabla docentes o no se puede verificar su origen.');
        }

        if (DB::table('public.docentes')->exists()) {
            throw new RuntimeException('Rollback detenido: la tabla docentes contiene registros.');
        }

        // El DDL con el modo RESTRICT impide eliminar objetos dependientes.
        DB::statement('DROP TABLE public.docentes RESTRICT');
    }
};
