<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membros externos de banca digitados à mão, para reaproveitar em outras solicitações.
     * Não são usuários (sem login) e não guardam CPF/Passaporte: esse dado fica só na solicitação.
     */
    public function up(): void
    {
        Schema::create('external_members', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('affiliation');
            $table->string('lattes', 500)->nullable();
            // Chaves da deduplicação (App\Domain\DefenseRequests\ExternalMembers).
            $table->string('email')->unique();
            $table->string('orcid', 19)->nullable()->unique();
            // Só quem cadastrou altera.
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_members');
    }
};
