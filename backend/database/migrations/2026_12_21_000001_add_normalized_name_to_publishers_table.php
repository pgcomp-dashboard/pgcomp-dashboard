<?php

use App\Domain\Qualis\ConferenceNameNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nome do veículo sem edição e ano, para casar "25th International Conference on X"
 * com "International Conference on X". Preenchido aqui porque o deploy não roda seeders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publishers', function (Blueprint $table) {
            $table->string('normalized_name')->nullable()->after('name')->index();
        });

        DB::table('publishers')->select(['id', 'name'])->orderBy('id')->chunkById(500, function ($publishers) {
            foreach ($publishers as $publisher) {
                DB::table('publishers')->where('id', $publisher->id)
                    ->update(['normalized_name' => ConferenceNameNormalizer::normalize($publisher->name)]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('publishers', function (Blueprint $table) {
            $table->dropIndex(['normalized_name']);
            $table->dropColumn('normalized_name');
        });
    }
};
