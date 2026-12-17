<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Como o prêmio foi dado (forma de concessão) e quem ou o que o deu (concedente),
 * antes escritos junto do nome ("Best Paper – SBES 2024").
 *
 * Os prêmios existentes ficam sem os dois: o nome deles não é separado automaticamente,
 * e a chave de duplicata de um prêmio sem concedente continua a mesma.
 */
return new class extends Migration
{
    /** Formas iniciais. Ficam na migration porque o deploy não roda seeders. */
    private const GRANTING_TYPES = ['Evento', 'Votação', 'Título honorífico', 'Edital ou concurso', 'Outro'];

    public function up(): void
    {
        foreach (['award_granting_types', 'award_grantors'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
            });
        }

        $now = now();
        DB::table('award_granting_types')->insert(array_map(
            fn (string $name) => ['name' => $name, 'created_at' => $now, 'updated_at' => $now],
            self::GRANTING_TYPES,
        ));

        Schema::table('awards', function (Blueprint $table) {
            $table->foreignId('granting_type_id')->nullable()->after('title')
                ->constrained('award_granting_types')->restrictOnDelete();
            $table->foreignId('grantor_id')->nullable()->after('granting_type_id')
                ->constrained('award_grantors')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grantor_id');
            $table->dropConstrainedForeignId('granting_type_id');
        });
        Schema::dropIfExists('award_grantors');
        Schema::dropIfExists('award_granting_types');
    }
};
