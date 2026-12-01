<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            if (! Schema::hasColumn('courses', 'is_resit')) {
                $table->boolean('is_resit')->default(false)->after('is_retake');
            }
            if (! Schema::hasColumn('courses', 'ca_score')) {
                $table->decimal('ca_score', 5, 2)->nullable()->after('ca_weight');
            }
            if (! Schema::hasColumn('courses', 'ca_max')) {
                $table->unsignedInteger('ca_max')->default(40)->after('ca_score');
            }
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $drop = [];
            if (Schema::hasColumn('courses', 'is_resit')) {
                $drop[] = 'is_resit';
            }
            if (Schema::hasColumn('courses', 'ca_max')) {
                $drop[] = 'ca_max';
            }
            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });
    }
};
