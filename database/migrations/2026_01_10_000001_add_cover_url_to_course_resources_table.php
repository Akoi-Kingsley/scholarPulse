<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_resources', function (Blueprint $table) {
            $table->string('cover_url', 512)->nullable()->after('thumbnail_url');
        });
    }

    public function down(): void
    {
        Schema::table('course_resources', function (Blueprint $table) {
            $table->dropColumn('cover_url');
        });
    }
};
