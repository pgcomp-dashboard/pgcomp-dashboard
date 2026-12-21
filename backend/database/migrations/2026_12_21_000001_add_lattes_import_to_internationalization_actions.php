<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internationalization_actions', function (Blueprint $table) {
            $table->unsignedSmallInteger('period_year')->nullable();
            $table->char('lattes_import_key', 64)->nullable();
            $table->unique(['user_id', 'lattes_import_key'], 'intl_actions_user_lattes_unique');
        });
    }

    public function down(): void
    {
        Schema::table('internationalization_actions', function (Blueprint $table) {
            $table->dropUnique('intl_actions_user_lattes_unique');
            $table->dropColumn(['period_year', 'lattes_import_key']);
        });
    }
};
