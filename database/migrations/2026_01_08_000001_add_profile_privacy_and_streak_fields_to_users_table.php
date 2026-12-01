<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bio', 200)->nullable()->after('program_of_study');
            $table->boolean('is_admin')->default(false)->after('onboarding_completed');
            $table->boolean('show_level_publicly')->default(true)->after('is_admin');
            $table->boolean('share_progress_with_peers')->default(false)->after('show_level_publicly');
            $table->integer('study_streak_days')->default(0)->after('share_progress_with_peers');
            $table->date('last_studied_date')->nullable()->after('study_streak_days');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'bio',
                'is_admin',
                'show_level_publicly',
                'share_progress_with_peers',
                'study_streak_days',
                'last_studied_date',
            ]);
        });
    }
};
