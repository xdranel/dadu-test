<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sidang_ta_registrations', function (Blueprint $table) {
            $table->date('graduation_payment_date')->nullable()->change();
        });
        Schema::table('sidang_ta_registration_documents', function (Blueprint $table) {
            $table->timestamp('payment_deferred_at')->nullable();
        });
        Schema::table('student_graduation_payments', function (Blueprint $table) {
            $table->timestamp('manually_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_graduation_payments', function (Blueprint $table) {
            $table->dropColumn('manually_confirmed_at');
        });
        Schema::table('sidang_ta_registration_documents', function (Blueprint $table) {
            $table->dropColumn('payment_deferred_at');
        });
        // Keep dates nullable to preserve records submitted with a deferral letter.
    }
};
