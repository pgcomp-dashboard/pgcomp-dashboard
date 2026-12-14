<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro dos itens de prêmio do Lattes por pessoa (docs/adr/0002-importacao-de-premios-do-lattes.md).
 *
 * Um item é identificado pelo currículo, pelo ano e pelo nome do prêmio normalizado
 * (title_key guarda o hash do nome normalizado, para caber no índice único). É o que
 * torna o reenvio e a carga inicial idempotentes: um item registrado nunca é reimportado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lattes_award_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('lattes_id', 32);
            $table->unsignedSmallInteger('year');
            $table->char('title_key', 64);
            $table->string('title');
            $table->foreignId('award_id')->nullable()->constrained('awards')->nullOnDelete();
            $table->string('status', 20)->default('in_award');
            $table->timestamps();

            $table->unique(['user_id', 'lattes_id', 'year', 'title_key'], 'lattes_award_items_item_unique');
        });

        Schema::create('award_inclusion_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('award_id')->constrained('awards')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'award_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('award_inclusion_notices');
        Schema::dropIfExists('lattes_award_items');
    }
};
