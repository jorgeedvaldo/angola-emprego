<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A pontuação que o JEV dá a uma candidatura — 0 a 1, a mesma escala do
 * `cv_vector`, que esta coluna não substitui e com quem não interfere.
 *
 * O ranking de candidaturas das empresas (CompanyController::applications)
 * ficava sempre nos vectores, nunca passava pelo JEV. Esta coluna é o que
 * falta para também seguir o interruptor CV_ANALYZER_ENGINE: com o JEV
 * activo, a análise de uma candidatura grava aqui em vez de em cv_vector; ao
 * voltar para "vectores", esta coluna fica parada e a análise volta a gravar
 * só em cv_vector, como sempre fez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->float('jev_score')->nullable()->after('cv_vector_model');
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $table) {
            $table->dropColumn('jev_score');
        });
    }
};
