<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            if (! Schema::hasColumn('courses', 'outline_path')) {
                $table->string('outline_path', 512)->nullable()->after('replaces_course_id');
            }
            if (! Schema::hasColumn('courses', 'outline_raw_text')) {
                $table->longText('outline_raw_text')->nullable()->after('outline_path');
            }
            if (! Schema::hasColumn('courses', 'extracted_topics')) {
                $table->json('extracted_topics')->nullable()->after('outline_raw_text');
            }
            if (! Schema::hasColumn('courses', 'recommended_books')) {
                $table->json('recommended_books')->nullable()->after('extracted_topics');
            }
        });

        Schema::table('course_resources', function (Blueprint $table) {
            if (! Schema::hasColumn('course_resources', 'syllabus_match_label')) {
                $table->string('syllabus_match_label', 160)->nullable()->after('source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['outline_path', 'outline_raw_text', 'extracted_topics', 'recommended_books'],
                fn (string $col) => Schema::hasColumn('courses', $col)
            ));
            if (! empty($drop)) {
                $table->dropColumn($drop);
            }
        });

        Schema::table('course_resources', function (Blueprint $table) {
            if (Schema::hasColumn('course_resources', 'syllabus_match_label')) {
                $table->dropColumn('syllabus_match_label');
            }
        });
    }
};
