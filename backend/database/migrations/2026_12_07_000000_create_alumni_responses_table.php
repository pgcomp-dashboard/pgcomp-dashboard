<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Respostas do formulário de egressos. Todas as respostas ficam em JSON, conforme o schema
     * de App\Domain\Alumni\AlumniSurveyForm (`schema_version` diz com qual versão foram gravadas).
     * As colunas soltas repetem o que a listagem da coordenação mostra e ordena.
     *
     * O formulário é aberto (sem login). O mesmo egresso pode responder de novo anos depois:
     * cada envio é uma linha, e a mais recente por `ufba_email` é a que conta nos indicadores.
     */
    public function up(): void
    {
        Schema::create('alumni_responses', function (Blueprint $table) {
            $table->id();
            // Quem respondeu. Fica nulo se a conta for excluída: a resposta continua valendo.
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('full_name');
            $table->string('ufba_email')->index();
            $table->string('course', 20);
            $table->unsignedSmallInteger('end_year');
            $table->json('data');
            $table->unsignedSmallInteger('schema_version');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alumni_responses');
    }
};
