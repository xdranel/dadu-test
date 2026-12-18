<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_proctor_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_period_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            foreach (['identity_number', 'phone', 'bank', 'account_number', 'account_holder', 'photo_path'] as $field) {
                $table->text($field);
            }
            $table->timestamps();
            $table->unique(['exam_period_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_proctor_profiles');
    }
};
