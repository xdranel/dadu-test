<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sidang_ta_periods', 'graduation_periods'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreignId('academic_period_id')->nullable()->index()->constrained()->restrictOnDelete();
            });
        }

        // Existing schedules already identify their source semester explicitly.
        DB::table('sidang_ta_execution_settings')->select(['id', 'sidang_ta_period_id', 'academic_period_id'])
            ->whereNotNull('academic_period_id')
            ->chunkById(100, function ($settings) {
                foreach ($settings as $setting) {
                    DB::table('sidang_ta_periods')->where('id', $setting->sidang_ta_period_id)
                        ->whereNull('academic_period_id')->update(['academic_period_id' => $setting->academic_period_id]);
                }
            });
    }

    public function down(): void
    {
        foreach (['sidang_ta_periods', 'graduation_periods'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['academic_period_id']);
                $blueprint->dropIndex(['academic_period_id']);
                $blueprint->dropColumn('academic_period_id');
            });
        }
    }
};
