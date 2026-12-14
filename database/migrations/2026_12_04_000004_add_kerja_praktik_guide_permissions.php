<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration {
    private array $permissions = [
        'kerja_praktik_form_guide_create', 'kerja_praktik_form_guide_read',
        'kerja_praktik_form_guide_update', 'kerja_praktik_form_guide_delete',
    ];

    public function up(): void
    {
        foreach ($this->permissions as $permission) Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        foreach (['admin', 'Akademik'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) $role->givePermissionTo($this->permissions);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ($this->permissions as $name) {
            $permission = Permission::where('name', $name)->where('guard_name', 'web')->first();
            if ($permission) {
                foreach (Role::where('guard_name', 'web')->get() as $role) $role->revokePermissionTo($permission);
                $permission->delete();
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
