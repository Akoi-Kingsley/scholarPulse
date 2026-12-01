<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_tutor_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic_title');
            $table->string('mode', 20)->default('tutor');
            $table->longText('messages_json')->nullable();
            $table->unsignedTinyInteger('last_quiz_score')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'mode', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_tutor_sessions');
    }
};
