<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Guarded so a previously half-applied run (MySQL DDL is non-transactional) can be retried.
        if (! Schema::hasTable('kerja_praktik_periods')) {
        Schema::create('kerja_praktik_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->timestamp('application_open_at');
            $table->timestamp('application_close_at');
            $table->timestamp('krs_at');
            $table->timestamp('verification_open_at');
            $table->timestamp('verification_close_at');
            $table->boolean('application_enabled')->default(true);
            $table->boolean('verification_enabled')->default(true);
            $table->boolean('is_active')->default(false)->index();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        }

        if (! Schema::hasColumn('kerja_praktik_applications', 'kerja_praktik_period_id')) {
            Schema::table('kerja_praktik_applications', function (Blueprint $table) {
                $table->foreignId('kerja_praktik_period_id')->nullable()->after('user_id')
                    ->constrained('kerja_praktik_periods')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('kerja_praktik_applications', 'advisor_code')) {
            Schema::table('kerja_praktik_applications', function (Blueprint $table) {
                $table->string('advisor_code', 50)->nullable()->after('advisor_name');
            });
        }

        // A failed earlier run may have left this (new, empty) table without its unique index.
        Schema::dropIfExists('kerja_praktik_document_reviews');
        Schema::create('kerja_praktik_document_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('kerja_praktik_applications')->cascadeOnDelete();
            $table->string('document_key', 40);
            $table->string('status', 20)->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            // Explicit name: the generated one exceeds MySQL's 64-char identifier limit.
            $table->unique(['application_id', 'document_key'], 'kp_doc_reviews_application_document_unique');
            $table->index(['status', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kerja_praktik_document_reviews');
        Schema::table('kerja_praktik_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('kerja_praktik_period_id');
            $table->dropColumn('advisor_code');
        });
        Schema::dropIfExists('kerja_praktik_periods');
    }
};
