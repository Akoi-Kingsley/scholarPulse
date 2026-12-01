<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_resources', function (Blueprint $table) {
            $table->id();
            $table->string('normalized_course_code', 64)->index();
            $table->string('course_title');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('resource_type', 32); // pdf, video, textbook, article
            $table->string('url', 1000);
            $table->string('source');
            $table->boolean('is_open_access')->default(true);
            $table->integer('upvotes')->default(0);
            $table->timestamps();

            $table->index(['normalized_course_code', 'resource_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_resources');
    }
};
