<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('kerja_praktik_document_review_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_review_id')->constrained('kerja_praktik_document_reviews')->cascadeOnDelete();
            $table->string('event_type', 40);
            $table->string('file_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            // Explicit name: the generated one exceeds MySQL's 64-char identifier limit.
            $table->index(['document_review_id', 'created_at'], 'kp_doc_review_events_review_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kerja_praktik_document_review_events');
    }
};
