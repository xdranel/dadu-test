<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_weekly_patterns', function (Blueprint $table) {
            $table->string('course_code')->nullable();
            $table->string('course_class')->nullable();
            $table->index(['academic_period_id', 'course_code', 'course_class'], 'room_weekly_patterns_course');
        });
    }

    public function down(): void
    {
        Schema::table('room_weekly_patterns', function (Blueprint $table) {
            $table->dropIndex('room_weekly_patterns_course');
            $table->dropColumn(['course_code', 'course_class']);
        });
    }
};
