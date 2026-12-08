<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sync_logs', function (Blueprint $table) {
            $table->index('created_at');
            $table->index(['module', 'created_at']);
        });

        Schema::table('room_import_logs', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('sync_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropIndex(['module', 'created_at']);
        });

        Schema::table('room_import_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
