<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_resources', function (Blueprint $table) {
            $table->string('youtube_video_id', 32)->nullable()->after('url');
            $table->string('thumbnail_url', 512)->nullable()->after('youtube_video_id');
        });
    }

    public function down(): void
    {
        Schema::table('course_resources', function (Blueprint $table) {
            $table->dropColumn(['youtube_video_id', 'thumbnail_url']);
        });
    }
};
