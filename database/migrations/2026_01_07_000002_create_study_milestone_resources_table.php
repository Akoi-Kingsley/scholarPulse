<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_milestone_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_milestone_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_resource_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['study_milestone_id', 'course_resource_id'], 'smr_milestone_resource_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_milestone_resources');
    }
};
