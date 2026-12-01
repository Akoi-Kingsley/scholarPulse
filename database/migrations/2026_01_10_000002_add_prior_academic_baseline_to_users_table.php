<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('prior_credits')->nullable()->after('target_score');
            $table->decimal('prior_cumulative_score', 6, 2)->nullable()->after('prior_credits');
            $table->decimal('level_100_gpa', 6, 2)->nullable()->after('prior_cumulative_score');
            $table->unsignedInteger('level_100_credits')->nullable()->after('level_100_gpa');
            $table->decimal('level_200_gpa', 6, 2)->nullable()->after('level_100_credits');
            $table->unsignedInteger('level_200_credits')->nullable()->after('level_200_gpa');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'prior_credits',
                'prior_cumulative_score',
                'level_100_gpa',
                'level_100_credits',
                'level_200_gpa',
                'level_200_credits',
            ]);
        });
    }
};
