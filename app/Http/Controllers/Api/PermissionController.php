<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class PermissionController extends Controller
{
    /**
     * Replace all permissions from the uploaded master JSON file.
     */
    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:json', 'max:2048'],
        ]);

        try {
            $payload = json_decode(
                $request->file('file')->get(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            return response()->json([
                'status' => false,
                'message' => 'The uploaded file does not contain valid JSON.',
                'errors' => ['file' => [$exception->getMessage()]],
            ], 422);
        }

        $permissions = $this->normalizeImportPayload($payload);

        if ($permissions === null || $permissions === []) {
            return response()->json([
                'status' => false,
                'message' => 'The JSON file must contain at least one module with permissions.',
                'errors' => ['file' => ['The permission master JSON structure is invalid or empty.']],
            ], 422);
        }

        $validator = Validator::make(['permissions' => $permissions], [
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*.module' => ['required', 'string', 'max:255'],
            'permissions.*.module_slug' => ['required', 'string', 'max:255'],
            'permissions.*.action' => ['required', 'string', 'max:255'],
            'permissions.*.name' => ['required', 'string', 'max:255'],
            'permissions.*.description' => ['nullable', 'string', 'max:255'],
        ]);

        $validator->after(function ($validator) use ($permissions) {
            $seen = [];

            foreach ($permissions as $index => $permission) {
                if (! isset($permission['module_slug'], $permission['action'])) {
                    continue;
                }

                $key = $permission['module_slug'].'|'.$permission['action'];
                if (isset($seen[$key])) {
                    $validator->errors()->add(
                        "permissions.{$index}.action",
                        'The module_slug and slug combination must be unique.'
                    );
                }
                $seen[$key] = true;
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $now = now();
        $rows = collect($validator->validated()['permissions'])
            ->values()
            ->map(fn (array $permission, int $index) => [
                // Uploaded IDs are intentionally ignored and regenerated from one.
                'id' => $index + 1,
                'module' => $permission['module'],
                'module_slug' => $permission['module_slug'],
                'action' => $permission['action'],
                'name' => $permission['name'],
                'description' => $permission['description'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

        DB::transaction(function () use ($rows) {
            // Assignments to deleted permission IDs cannot be retained safely.
            DB::table('permission_role')->delete();
            DB::table('permissions')->delete();
            DB::table('permissions')->insert($rows);
        });

        return response()->json([
            'status' => true,
            'message' => 'Permissions imported successfully.',
            'imported_permissions' => count($rows),
            'total_categories' => collect($rows)->unique('module_slug')->count(),
            'first_permission_id' => 1,
            'last_permission_id' => count($rows),
        ], 201);
    }

    public function total(): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => 'Total permission count retrieved successfully.',
            'total_permissions' => Permission::count(),
            'total_categories' => Permission::distinct()->count('module_slug'),
        ]);
    }

    /**
     * Get permission list with action status for a role (Requirement 2 & Screenshot 1)
     */
    public function index(Request $request, ?string $role_id = null): JsonResponse
    {
        $roleId = $role_id ?? $request->input('role_id');

        $assignedPermissionIds = [];
        $role = null;

        if ($roleId) {
            $role = Role::find($roleId);
            if (! $role) {
                return response()->json([
                    'status' => false,
                    'message' => 'Role not found.',
                ], 404);
            }
            $assignedPermissionIds = $role->permissions()->pluck('permissions.id')->toArray();
        }

        $allPermissions = Permission::orderBy('id')->get();

        // Group by module for matrix view (Screenshot 1 UI)
        $groupedModules = [];
        foreach ($allPermissions as $perm) {
            $slug = $perm->module_slug;
            if (! isset($groupedModules[$slug])) {
                $groupedModules[$slug] = [
                    'module' => $perm->module,
                    'module_slug' => $slug,
                    'permissions' => [],
                    // 'actions' => [],
                ];
            }

            $isAllowed = in_array($perm->id, $assignedPermissionIds);

            $groupedModules[$slug]['permissions'][] = [
                'id' => $perm->id,
                'name' => $perm->name,
                'slug' => $perm->action,
                'description' => $perm->description,
                'is_assigned' => $isAllowed,
                'status' => $isAllowed ? 'allowed' : 'not_allowed',
            ];
        }

        $groupedModules = array_map(function (array $module) {
            $module['total_permissions'] = count($module['permissions']);
            $module['assigned_permissions_count'] = count(array_filter(
                $module['permissions'],
                fn (array $permission) => $permission['is_assigned']
            ));
            $module['all_assigned'] = $module['total_permissions'] > 0
                && $module['assigned_permissions_count'] === $module['total_permissions'];

            return $module;
        }, $groupedModules);

        // Format flat permissions list
        $permissionsList = $allPermissions->map(function ($perm) use ($assignedPermissionIds) {
            $isAllowed = in_array($perm->id, $assignedPermissionIds);

            return [
                'id' => $perm->id,
                'module' => $perm->module,
                'module_slug' => $perm->module_slug,
                // 'action' => $perm->action,
                'name' => $perm->name,
                'description' => $perm->description,
                'is_assigned' => $isAllowed,
                'status' => $isAllowed ? 'allowed' : 'not_allowed',
            ];
        });

        return response()->json([
            'status' => true,
            'message' => 'Permissions retrieved successfully.',
            'role' => $role ? [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'status' => $role->status,
            ] : null,
            'total_permissions' => $allPermissions->count(),
            'total_categories' => count($groupedModules),
            'assigned_permissions_count' => count($assignedPermissionIds),
            'modules' => array_values($groupedModules),
            // 'data' => $permissionsList,
        ], 200);
    }

    /** @return array<int, array<string, mixed>>|null */
    private function normalizeImportPayload(mixed $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $modules = array_is_list($payload) ? $payload : ($payload['modules'] ?? null);
        if (! is_array($modules)) {
            return null;
        }

        $permissions = [];
        foreach ($modules as $module) {
            if (! is_array($module) || ! isset($module['permissions']) || ! is_array($module['permissions'])) {
                return null;
            }

            foreach ($module['permissions'] as $permission) {
                if (! is_array($permission)) {
                    return null;
                }

                $permissions[] = [
                    'module' => $module['module'] ?? null,
                    'module_slug' => $module['module_slug'] ?? null,
                    'action' => $permission['slug'] ?? $permission['action'] ?? null,
                    'name' => $permission['name'] ?? null,
                    'description' => $permission['description'] ?? null,
                ];
            }
        }

        return $permissions;
    }
}
