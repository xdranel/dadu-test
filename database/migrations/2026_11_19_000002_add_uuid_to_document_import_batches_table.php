<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('document_import_batches') && !Schema::hasColumn('document_import_batches', 'uuid')) {
            Schema::table('document_import_batches', function (Blueprint $table) {
                $table->uuid('uuid')->nullable()->unique()->after('id');
            });

            // Backfill baris lama jika ada
            $batches = DB::table('document_import_batches')->whereNull('uuid')->get(['id']);
            foreach ($batches as $batch) {
                DB::table('document_import_batches')->where('id', $batch->id)->update([
                    'uuid' => (string) Str::uuid(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('document_import_batches') && Schema::hasColumn('document_import_batches', 'uuid')) {
            Schema::table('document_import_batches', function (Blueprint $table) {
                $table->dropColumn('uuid');
            });
        }
    }
};
