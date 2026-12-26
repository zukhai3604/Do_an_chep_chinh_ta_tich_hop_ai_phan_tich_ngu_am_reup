<?php

namespace App\Services\Auth;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CmsPermissionService
{

    public function syncRolesToDatabase(): array
    {
        $roles = [];

        foreach (['admin', 'mod', 'user'] as $name) {
            Role::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
            );
            $roles[] = $name;
        }

        return $roles;
    }


    public function definitions(): array
    {
        $definitions = [];

        foreach (config('cms_permissions.modules', []) as $module => $moduleConfig) {
            $moduleLabel = $moduleConfig['label'] ?? $module;

            foreach ($moduleConfig['permissions'] ?? [] as $action => $actionMeta) {
                $name = $this->permissionName($module, $action);

                $definitions[$name] = [
                    'label' => $moduleLabel . ' — ' . ($actionMeta['label'] ?? $action),
                    'group' => $moduleConfig['group'] ?? 'system',
                    'module' => $module,
                    'action' => $action,
                    'description' => $actionMeta['description'] ?? null,
                ];
            }
        }

        return $definitions;
    }


    public function allPermissionNames(): array
    {
        return array_keys($this->definitions());
    }

    public function permissionName(string $module, string $action): string
    {
        return "{$action}_{$module}";
    }

    public function labelFor(string $permissionName): string
    {
        return $this->definitions()[$permissionName]['label'] ?? $permissionName;
    }


    public function labels(): array
    {
        return collect($this->definitions())
            ->mapWithKeys(fn (array $meta, string $key) => [$key => $meta['label']])
            ->all();
    }

    public function syncToDatabase(): int
    {
        $synced = 0;

        foreach ($this->definitions() as $name => $meta) {
            Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
            );
            $synced++;
        }

        $this->migrateLegacyAssignments();

        return $synced;
    }

    public function migrateLegacyAssignments(): void
    {
        $map = config('cms_permissions.legacy_map', []);

        foreach ($map as $legacyName => $newNames) {
            $legacyPermission = Permission::where('name', $legacyName)->first();

            if ($legacyPermission === null) {
                continue;
            }

            $newPermissionIds = Permission::query()
                ->whereIn('name', $newNames)
                ->pluck('id');

            if ($newPermissionIds->isEmpty()) {
                continue;
            }

            $assignments = DB::table('model_has_permissions')
                ->where('permission_id', $legacyPermission->id)
                ->where('model_type', User::class)
                ->get(['model_id']);

            foreach ($assignments as $assignment) {
                $user = User::find($assignment->model_id);

                if ($user === null) {
                    continue;
                }

                $user->permissions()->syncWithoutDetaching($newPermissionIds);
            }
        }
    }

    public function userCan(User $user, string $permission): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->hasPermission($permission);
    }

    public function userCanAny(User $user, array $permissions): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }
}
