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
        Schema::create('exam_proctor_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_booking_request_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->timestamps();
        });

        foreach (['exams_assign_proctor', 'employee_read'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('admin', 'web')->givePermissionTo(['exams_assign_proctor', 'employee_read']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_proctor_assignments');
        Permission::where('guard_name', 'web')->whereIn('name', ['exams_assign_proctor', 'employee_read'])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
