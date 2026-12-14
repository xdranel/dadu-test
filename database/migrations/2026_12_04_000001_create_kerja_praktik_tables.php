<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('kerja_praktik_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('student_number', 30)->index();
            $table->string('student_name');
            $table->string('study_program')->nullable();
            $table->string('phone', 30);
            $table->string('advisor_name')->nullable();
            $table->string('company_name');
            $table->text('company_address');
            $table->date('planned_start');
            $table->date('planned_end');
            $table->string('proposal_title');
            $table->json('members')->nullable();
            $table->json('documents');
            $table->string('status', 40)->default('diajukan')->index();
            $table->text('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('letter_issued_at')->nullable();
            $table->timestamps();
        });

        Schema::create('kerja_praktik_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('kerja_praktik_applications')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('actual_start');
            $table->date('actual_end');
            $table->unsignedInteger('total_days');
            $table->date('presentation_date');
            $table->json('documents');
            $table->string('status', 40)->default('selesai');
            $table->timestamps();
        });

        Schema::create('kerja_praktik_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('kerja_praktik_applications')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kerja_praktik_status_histories');
        Schema::dropIfExists('kerja_praktik_reports');
        Schema::dropIfExists('kerja_praktik_applications');
    }
};
