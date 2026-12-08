<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('graduation_execution_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('graduation_period_id')->unique()->constrained()->cascadeOnDelete();
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::table('graduation_registrations', function (Blueprint $table) {
            $table->unsignedInteger('execution_version')->default(0);
            $table->string('execution_result', 16)->default('pending');
            $table->string('execution_pending_reason', 20)->nullable();
            $table->text('execution_notes')->nullable();
            $table->foreignId('execution_period_id')->nullable()->constrained('graduation_periods')->restrictOnDelete();
            $table->foreignId('outcome_academic_period_id')->nullable()->constrained('academic_periods')->restrictOnDelete();
            $table->index(['execution_result', 'execution_pending_reason'], 'grad_execution_pending_idx');
        });
    }

    public function down(): void
    {
        Schema::table('graduation_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('execution_period_id');
            $table->dropConstrainedForeignId('outcome_academic_period_id');
            $table->dropIndex('grad_execution_pending_idx');
            $table->dropColumn(['execution_version', 'execution_result', 'execution_pending_reason', 'execution_notes']);
        });
        Schema::dropIfExists('graduation_execution_settings');
    }
};
