<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_published_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('exam_class_schedule_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_booking_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('participant_group', 4);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->json('details');
            $table->unique(['exam_class_schedule_id', 'participant_group'], 'exam_public_session_group');
        });

        Schema::create('exam_published_participants', function (Blueprint $table) {
            $table->foreignId('exam_published_session_id')->constrained()->cascadeOnDelete();
            $table->string('student_number', 64);
            $table->primary(['exam_published_session_id', 'student_number'], 'exam_public_participant_key');
            $table->index('student_number');
        });

        Permission::findOrCreate('exams_view_student', 'web');
        Role::findOrCreate('mahasiswa', 'web')->givePermissionTo('exams_view_student');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'exams_view_student')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::dropIfExists('exam_published_participants');
        Schema::dropIfExists('exam_published_sessions');
    }
};
