<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('documents', 'document_type')) {
            try {
                Schema::table('documents', function (Blueprint $table) {
                    $table->dropIndex('documents_document_type_index');
                });
            } catch (\Throwable $e) {
                // Index may not exist in some environments
            }

            Schema::table('documents', function (Blueprint $table) {
                $table->dropColumn('document_type');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasColumn('documents', 'document_type')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->string('document_type')->nullable()->after('visibility');
                $table->index('document_type', 'documents_document_type_index');
            });
        }
    }
};
