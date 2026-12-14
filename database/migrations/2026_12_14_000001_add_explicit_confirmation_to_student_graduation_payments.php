<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_graduation_payments', function (Blueprint $table) {
            $table->timestamp('explicitly_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_graduation_payments', function (Blueprint $table) {
            $table->dropColumn('explicitly_confirmed_at');
        });
    }
};
