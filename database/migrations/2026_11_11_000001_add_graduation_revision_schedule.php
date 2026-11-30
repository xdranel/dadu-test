<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('graduation_periods', function (Blueprint $table) {
            $table->dateTime('revision_open_at')->nullable();
            $table->dateTime('revision_close_at')->nullable();
            $table->boolean('is_revision_active')->default(true);
            $table->boolean('show_to_students')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('graduation_periods', fn (Blueprint $table) => $table->dropColumn(['revision_open_at', 'revision_close_at', 'is_revision_active', 'show_to_students']));
    }
};
