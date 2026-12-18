<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_class_schedules', function (Blueprint $table) {
            $table->json('admin_input')->nullable();
        });
        Permission::findOrCreate('exams_create', 'web');
        Role::findOrCreate('admin', 'web')->givePermissionTo('exams_create');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'exams_create')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::table('exam_class_schedules', function (Blueprint $table) {
            $table->dropColumn('admin_input');
        });
    }
};
