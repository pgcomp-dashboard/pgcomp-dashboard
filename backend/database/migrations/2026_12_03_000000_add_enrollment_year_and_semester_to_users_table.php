<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('enrollment_year')->nullable()->after('registration');
            $table->enum('enrollment_semester', [1, 2])->nullable()->after('enrollment_year');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['enrollment_year', 'enrollment_semester']);
        });
    }
};
