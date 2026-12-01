<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_milestones', function (Blueprint $table) {
            $table->boolean('is_catchup')->default(false)->after('is_completed');
            $table->date('catchup_target_date')->nullable()->after('is_catchup');
        });
    }

    public function down(): void
    {
        Schema::table('study_milestones', function (Blueprint $table) {
            $table->dropColumn(['is_catchup', 'catchup_target_date']);
        });
    }
};
