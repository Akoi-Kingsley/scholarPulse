<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_materials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('normalized_course_code', 64)->index();
            $table->string('institution');
            $table->string('academic_year', 32);
            $table->string('material_type', 40); // past_question, marking_scheme, lecture_notes, summary_sheet
            $table->string('title');
            $table->string('file_path');
            $table->integer('file_size_kb');
            $table->integer('downloads_count')->default(0);
            $table->integer('upvotes')->default(0);
            $table->timestamps();

            $table->index(['normalized_course_code', 'material_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_materials');
    }
};
