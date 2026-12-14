<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nome do prêmio, origem e chave de duplicata (docs/adr/0001-chave-de-duplicata-de-premios.md).
 *
 * Os prêmios existentes ficam sem nome e, portanto, com chave NULL: o índice único
 * aceita vários NULL, então duplicatas antigas não quebram esta migration. Todos
 * recebem a origem "manual", porque não dá para saber a origem real deles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->string('title')->nullable()->after('user_id');
            $table->string('source')->default('manual')->after('attachment_name');
            $table->string('source_reference', 2048)->nullable()->after('source');
            $table->char('duplicate_key', 64)->nullable()->unique()->after('source_reference');
            $table->foreignId('possible_duplicate_of')
                ->nullable()
                ->after('duplicate_key')
                ->constrained('awards')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('possible_duplicate_of');
            $table->dropUnique(['duplicate_key']);
            $table->dropColumn(['title', 'source', 'source_reference', 'duplicate_key']);
        });
    }
};
