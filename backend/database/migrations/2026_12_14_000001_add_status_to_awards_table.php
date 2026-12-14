<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Estado do prêmio (docs/spec-premios-lattes.md, decisões de implementação).
 *
 * Os prêmios existentes ficam todos confirmados. Categoria e abrangência passam a
 * aceitar vazio, o que só acontece em prêmios a revisar trazidos do Lattes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('awards', function (Blueprint $table) {
            $table->string('status', 20)->default('confirmed')->after('user_id')->index();
            $table->unsignedBigInteger('award_category_id')->nullable()->change();
            $table->string('scope')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Prêmios a revisar não têm categoria nem abrangência: não cabem no esquema anterior.
        DB::table('awards')->where('status', 'to_review')->delete();

        Schema::table('awards', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
            $table->unsignedBigInteger('award_category_id')->nullable(false)->change();
            $table->string('scope')->nullable(false)->change();
        });
    }
};
