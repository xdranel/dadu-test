<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    private array $permissions = ['kerja_praktik_create', 'kerja_praktik_read', 'kerja_praktik_review'];
    public function up(): void
    {
        foreach ($this->permissions as $name) Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        foreach (['mahasiswa' => ['kerja_praktik_create','kerja_praktik_read'], 'admin' => ['kerja_praktik_read','kerja_praktik_review'], 'Akademik' => ['kerja_praktik_read','kerja_praktik_review']] as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) $role->givePermissionTo($permissions);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    public function down(): void
    {
        foreach ($this->permissions as $name) { $permission = Permission::where('name', $name)->where('guard_name', 'web')->first(); if ($permission) { foreach (Role::where('guard_name','web')->get() as $role) $role->revokePermissionTo($permission); $permission->delete(); } }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
