<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('graduation_registrations', function (Blueprint $table) {
            $table->unsignedTinyInteger('requirements_version')->default(1)->index();
            $table->foreignId('graduation_period_id')->nullable()->constrained('graduation_periods')->restrictOnDelete();
            $table->json('submitted_payload')->nullable();
            $table->json('academic_snapshot')->nullable();
            $table->unsignedBigInteger('lock_version')->default(0);
            $table->decimal('book_plagiarism_percent', 5, 2)->nullable();
            $table->decimal('article_plagiarism_percent', 5, 2)->nullable();
        });
        // Only exact unique legacy names can be associated; unmatched history remains readable.
        foreach (DB::table('graduation_registrations')->select('graduation_period')->distinct()->pluck('graduation_period') as $name) {
            $ids = DB::table('graduation_periods')->where('name', $name)->pluck('id');
            if ($ids->count() === 1) {
                DB::table('graduation_registrations')->whereNull('graduation_period_id')
                    ->where('graduation_period', $name)->update(['graduation_period_id' => $ids->first()]);
            }
        }
        Schema::table('graduation_registration_documents', function (Blueprint $table) {
            $table->string('storage_disk', 20)->default('public');
        });
        Schema::table('graduation_registration_logs', function (Blueprint $table) {
            $table->json('metadata')->nullable();
        });
        Schema::create('graduation_registration_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('student_number', 20)->index();
            $table->foreignId('graduation_period_id')->constrained('graduation_periods')->restrictOnDelete();
            $table->foreignId('source_registration_id')->nullable()->constrained('graduation_registrations')->cascadeOnDelete();
            $table->unsignedBigInteger('source_version')->nullable();
            $table->json('payload')->nullable();
            $table->unsignedBigInteger('version')->default(1);
            $table->unsignedBigInteger('reviewed_version')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->foreignId('submitted_registration_id')->nullable()->constrained('graduation_registrations')->cascadeOnDelete();
            $table->timestamps();
            $table->index(['student_number', 'status']);
        });
        Schema::create('graduation_registration_draft_documents', function (Blueprint $table) {
            $table->id();
            $table->uuid('draft_id');
            $table->foreign('draft_id')->references('id')->on('graduation_registration_drafts')->cascadeOnDelete();
            $table->string('document_type', 80);
            $table->string('file_name');
            $table->string('file_path', 500);
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('file_type', 10)->nullable();
            $table->string('storage_disk', 20)->default('local');
            $table->unsignedBigInteger('source_document_id')->nullable();
            $table->foreign('source_document_id', 'grad_draft_source_doc_fk')->references('id')->on('graduation_registration_documents')->nullOnDelete();
            $table->timestamps();
            $table->unique(['draft_id', 'document_type'], 'grad_draft_doc_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('graduation_registration_draft_documents');
        Schema::dropIfExists('graduation_registration_drafts');
        Schema::table('graduation_registration_logs', fn (Blueprint $table) => $table->dropColumn('metadata'));
        Schema::table('graduation_registration_documents', fn (Blueprint $table) => $table->dropColumn('storage_disk'));
        Schema::table('graduation_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('graduation_period_id');
            $table->dropColumn(['requirements_version', 'submitted_payload', 'academic_snapshot', 'lock_version', 'book_plagiarism_percent', 'article_plagiarism_percent']);
        });
    }
};
