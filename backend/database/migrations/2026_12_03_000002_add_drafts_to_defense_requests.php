<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Rascunho no servidor, controle de edição simultânea, histórico pós-envio e e-mail à lista. */
    public function up(): void
    {
        Schema::table('defense_requests', function (Blueprint $table) {
            // Sobe a cada gravação de conteúdo ou de status: quem edita devolve a que abriu (409 se mudou).
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // Versão do formulário em que as confirmações foram marcadas (nulo = schema_version).
            $table->unsignedSmallInteger('confirmations_version')->nullable();
            // Alterações depois do envio: [{user_id, name, role, at, fields}].
            $table->json('edits')->nullable();
            // sending | sent | failed | not_configured; nulo = enviada antes de existir a lista, ou não enviada.
            $table->string('list_notification', 20)->nullable();
            $table->timestamp('list_attempted_at')->nullable();
            $table->timestamp('list_notified_at')->nullable();
        });
    }

    /** O código anterior não conhece "draft": o rascunho vira solicitação arquivada (nada é apagado). */
    public function down(): void
    {
        DB::table('defense_requests')->where('status', 'draft')->update([
            'status' => 'awaiting_advisor',
            'deleted_at' => DB::raw('COALESCE(deleted_at, CURRENT_TIMESTAMP)'),
        ]);
        Schema::table('defense_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by_user_id');
            $table->dropConstrainedForeignId('sent_by_user_id');
            $table->dropColumn(['version', 'confirmations_version', 'edits', 'list_notification', 'list_attempted_at', 'list_notified_at']);
        });
    }
};
