<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campos da produção ajustados à mão, com o último valor vindo do Lattes.
 * O reenvio do XML não sobrescreve esses campos (decisão da coordenação, 15/12/2026).
 *
 * As produções já marcadas como manuais ou por DOI não registram quais campos mudaram:
 * ficam com todos os campos protegidos, para o reenvio não desfazer nenhum ajuste.
 */
return new class extends Migration
{
    private const FIELDS = ['title', 'year', 'doi', 'nature', 'publisher_id', 'publisher_type', 'home_page'];

    public function up(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->json('manual_fields')->nullable()->after('source');
        });

        DB::table('productions')->whereIn('source', ['manual', 'doi'])->orderBy('id')
            ->chunkById(500, function ($productions) {
                foreach ($productions as $production) {
                    $fields = [];
                    foreach (self::FIELDS as $field) {
                        $fields[$field] = $production->{$field};
                    }
                    DB::table('productions')->where('id', $production->id)
                        ->update(['manual_fields' => json_encode($fields)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->dropColumn('manual_fields');
        });
    }
};
