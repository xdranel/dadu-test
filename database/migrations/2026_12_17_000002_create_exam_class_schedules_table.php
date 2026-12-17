<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_class_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_period_id')->constrained()->restrictOnDelete();
            $table->string('course_code');
            $table->string('course_class');
            $table->string('course_name')->nullable();
            $table->dateTime('proposed_starts_at')->nullable();
            $table->dateTime('proposed_ends_at')->nullable();
            $table->unsignedInteger('preview_participants');
            $table->json('import_data');
            $table->timestamps();

            $table->unique(['exam_period_id', 'course_code', 'course_class'], 'exam_class_schedules_identity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_class_schedules');
    }
};
