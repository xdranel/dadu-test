<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_booking_requests', function (Blueprint $table) {
            $table->foreignId('exam_class_schedule_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('exam_participant_group', 4)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('room_booking_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exam_class_schedule_id');
            $table->dropColumn('exam_participant_group');
        });
    }
};
