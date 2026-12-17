<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_period_id')->constrained()->restrictOnDelete();
            $table->string('type', 3);
            $table->dateTime('plotting_starts_at');
            $table->dateTime('plotting_ends_at');
            $table->dateTime('exam_starts_at');
            $table->dateTime('exam_ends_at');
            $table->dateTime('published_at')->nullable();
            $table->timestamps();

            $table->unique(['academic_period_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_periods');
    }
};
