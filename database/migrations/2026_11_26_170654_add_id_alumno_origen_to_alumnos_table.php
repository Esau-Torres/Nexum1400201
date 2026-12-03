<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Quitar el unique de id_usuario si existe
        DB::statement('ALTER TABLE alumnos DROP CONSTRAINT IF EXISTS alumnos_id_usuario_unique');

        // 2. Agregar id_alumno_origen (nullable) para trazabilidad
        Schema::table('alumnos', function (Blueprint $table) {
            $table->integer('id_alumno_origen')->nullable()->after('id_usuario');
            $table->foreign('id_alumno_origen')
                ->references('alumno_id')
                ->on('alumnos')
                ->onDelete('set null');
        });

        // 3. Índice para búsquedas por usuario
        Schema::table('alumnos', function (Blueprint $table) {
            $table->index('id_usuario');
        });
    }

    public function down(): void
    {
        Schema::table('alumnos', function (Blueprint $table) {
            $table->dropForeign(['id_alumno_origen']);
            $table->dropColumn('id_alumno_origen');
        });

        // Restaurar unique (solo si no hay duplicados)
        DB::statement('ALTER TABLE alumnos ADD CONSTRAINT alumnos_id_usuario_unique UNIQUE (id_usuario)');
    }
};
