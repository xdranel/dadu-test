<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('kerja_praktik_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('kerja_praktik_applications')->cascadeOnDelete();
            $table->string('student_number', 30);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('student_name');
            $table->string('study_program')->nullable();
            $table->string('participant_role', 20);
            $table->string('active_lock_key', 30)->nullable()->unique();
            $table->timestamps();
            $table->unique(['application_id', 'student_number']);
            $table->index('student_number');
        });

        Schema::create('kerja_praktik_form_guides', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 40)->index();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->string('link_label')->nullable();
            $table->string('url', 2048)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->softDeletes();
            $table->timestamps();
        });

        $activeStatuses = ['diajukan', 'diproses_akademik', 'surat_diterbitkan'];
        foreach (DB::table('kerja_praktik_applications')->orderBy('id')->get() as $application) {
            $members = is_array($application->members) ? $application->members : (json_decode($application->members ?: '[]', true) ?: []);
            $entries = [[
                'student_number' => $application->student_number,
                'name' => $application->student_name,
                'study_program' => $application->study_program,
                'participant_role' => 'ketua',
            ]];
            foreach ($members as $member) {
                if (! empty($member['student_number'])) $entries[] = [
                    'student_number' => (string) $member['student_number'],
                    'name' => $member['name'] ?? (string) $member['student_number'],
                    'study_program' => $member['study_program'] ?? null,
                    'participant_role' => 'anggota',
                ];
            }
            $seen = [];
            foreach ($entries as $entry) {
                $nim = $entry['student_number'];
                if (isset($seen[$nim])) continue;
                $seen[$nim] = true;
                $isActive = in_array($application->status, $activeStatuses, true);
                $lockKey = $isActive && ! DB::table('kerja_praktik_participants')->where('active_lock_key', $nim)->exists() ? $nim : null;
                $studentUser = DB::table('users')->where('employee_id', $nim)->orWhere('username', $nim)->first();
                DB::table('kerja_praktik_participants')->insert([
                    'application_id' => $application->id,
                    'student_number' => $nim,
                    'user_id' => $studentUser?->id,
                    'student_name' => $entry['name'],
                    'study_program' => $entry['study_program'],
                    'participant_role' => $entry['participant_role'],
                    'active_lock_key' => $lockKey,
                    'created_at' => $application->created_at ?? now(),
                    'updated_at' => $application->updated_at ?? now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('kerja_praktik_form_guides');
        Schema::dropIfExists('kerja_praktik_participants');
    }
};
