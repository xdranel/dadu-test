<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_class_schedules', function (Blueprint $table) {
            $table->json('lecturer_input')->nullable();
        });

        Permission::findOrCreate('exams_plot_lecturer', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'exams_plot_lecturer')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::table('exam_class_schedules', function (Blueprint $table) {
            $table->dropColumn('lecturer_input');
        });
    }
};
