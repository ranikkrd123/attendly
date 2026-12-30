<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use App\Services\RoleGuardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    public function __construct(
        private readonly RoleGuardService $guard,
        private readonly AuditService $audit,
    ) {}

    public function stats(): JsonResponse
    {
        return response()->json([
            'total_roles' => Role::count(),
            'active_roles' => Role::where('is_active', true)->count(),
            'system_roles' => Role::where('is_system', true)->count(),
            'custom_roles' => Role::where('is_system', false)->count(),
            'total_permissions' => Permission::inUse()->count(),
            'users_with_role' => User::whereNotNull('role_id')->count(),
        ]);
    }

    public function permissionCatalog(): JsonResponse
    {
        $catalog = config('permissions', []);
        $permissions = Permission::orderBy('module')->orderBy('action')->get();

        $modules = collect($catalog)->map(function ($meta, $module) use ($permissions) {
            return [
                'module' => $module,
                'label' => $meta['label'],
                'actions' => collect($meta['actions'])->map(function ($action) use ($module, $permissions) {
                    $perm = $permissions->first(fn ($p) => $p->module === $module && $p->action === $action);

                    return $perm ? $perm->toApiArray() : null;
                })->filter()->values(),
            ];
        })->values();

        return response()->json([
            'modules' => $modules,
            'action_labels' => [
                'view' => 'View',
                'create' => 'Create',
                'edit' => 'Edit',
                'delete' => 'Delete',
                'export' => 'Export',
                'import' => 'Import',
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Role::query()->withCount(['users', 'permissions']);

        $query->when($request->filled('search'), function ($q) use ($request) {
            $term = '%'.$request->search.'%';
            $q->where(function ($inner) use ($term) {
                $inner->where('name', 'like', $term)
                    ->orWhere('slug', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        });

        if ($request->filled('access_level')) {
            $query->where('access_level', $request->access_level);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        $paginated = $query->orderByDesc('is_system')->orderBy('name')
            ->paginate((int) $request->input('per_page', 10));

        return response()->json([
            'data' => $paginated->getCollection()->map->toListArray(),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'from' => $paginated->firstItem(),
            'to' => $paginated->lastItem(),
            'total' => $paginated->total(),
        ]);
    }

    public function show(Role $role): JsonResponse
    {
        $role->load('permissions')->loadCount(['users', 'permissions']);

        return response()->json(['data' => $role->toDetailArray()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateRole($request);
        $this->guard->assertCanSaveRole($request->user(), null, $validated['permission_ids'] ?? null);

        $slug = Str::slug($validated['name']);
        $base = $slug;
        $i = 1;
        while (Role::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $role = Role::create([
            ...collect($validated)->except('permission_ids')->toArray(),
            'slug' => $slug,
            'is_system' => false,
        ]);

        if (! empty($validated['permission_ids'])) {
            $role->permissions()->sync($validated['permission_ids']);
        }

        $role->load('permissions')->loadCount(['users', 'permissions']);
        $this->audit->log('role.created', $role, null, $this->roleSnapshot($role));

        return response()->json([
            'message' => 'Role created successfully.',
            'data' => $role->toDetailArray(),
        ], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $validated = $this->validateRole($request, updating: true, role: $role);
        $this->guard->assertCanSaveRole($request->user(), $role, $validated['permission_ids'] ?? null);
        $before = $this->roleSnapshot($role);

        $role->update(collect($validated)->except('permission_ids')->toArray());

        if (array_key_exists('permission_ids', $validated)) {
            $role->permissions()->sync($validated['permission_ids'] ?? []);
        }

        $this->syncUsersAccessLevel($role);

        $role->load('permissions')->loadCount(['users', 'permissions']);
        $this->audit->log('role.updated', $role, $before, $this->roleSnapshot($role));

        return response()->json([
            'message' => 'Role updated successfully.',
            'data' => $role->fresh(['permissions'])->toDetailArray(),
        ]);
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->guard->assertCanSaveRole($request->user(), $role, null);

        if ($role->is_system) {
            return response()->json(['message' => 'System roles cannot be deleted.'], 422);
        }

        if ($role->users()->exists()) {
            return response()->json(['message' => 'Cannot delete a role that is assigned to users.'], 422);
        }

        $this->audit->log('role.deleted', $role, $this->roleSnapshot($role));
        $role->permissions()->detach();
        $role->delete();

        return response()->json(['message' => 'Role deleted successfully.']);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::query()
            ->with(['roleModel:id,name,slug,access_level', 'employee:id,user_id,employee_code,first_name,last_name']);

        if ($request->filled('search')) {
            $term = '%'.$request->search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhereHas('employee', function ($eq) use ($term) {
                        $eq->where('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term)
                            ->orWhere('employee_code', 'like', $term);
                    });
            });
        }

        if ($request->filled('role_id')) {
            $query->where('role_id', $request->role_id);
        }

        $paginated = $query->orderBy('name')->paginate((int) $request->input('per_page', 10));

        return response()->json([
            'data' => $paginated->getCollection()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_id' => $user->role_id,
                'assigned_role' => $user->roleModel ? [
                    'id' => $user->roleModel->id,
                    'name' => $user->roleModel->name,
                    'slug' => $user->roleModel->slug,
                    'access_level' => $user->roleModel->access_level,
                ] : null,
                'employee' => $user->employee ? [
                    'employee_code' => $user->employee->employee_code,
                    'name' => trim($user->employee->first_name.' '.($user->employee->last_name ?? '')),
                ] : null,
            ]),
            'current_page' => $paginated->currentPage(),
            'last_page' => $paginated->lastPage(),
            'from' => $paginated->firstItem(),
            'to' => $paginated->lastItem(),
            'total' => $paginated->total(),
        ]);
    }

    public function assignUser(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'role_id' => ['nullable', 'exists:roles,id'],
        ]);

        // Clearing the role means the ordinary Employee role: an account without a role has no access.
        $role = $validated['role_id']
            ? Role::findOrFail($validated['role_id'])
            : Role::where('slug', 'employee')->firstOrFail();

        if (! $role->is_active) {
            return response()->json(['message' => 'Cannot assign an inactive role.'], 422);
        }

        $this->guard->assertCanAssign($request->user(), $user, $role);
        $before = $user->roleModel?->slug;

        $user->update(['role_id' => $role->id, 'role' => $role->access_level]);
        $this->audit->log('user.role_changed', $user, ['role' => $before], ['role' => $role->slug], employeeId: $user->employee?->id);

        $user->load('roleModel:id,name,slug,access_level');

        return response()->json([
            'message' => 'User role updated successfully.',
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'role_id' => $user->role_id,
                'assigned_role' => $user->roleModel ? [
                    'id' => $user->roleModel->id,
                    'name' => $user->roleModel->name,
                    'slug' => $user->roleModel->slug,
                ] : null,
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function validateRole(Request $request, bool $updating = false, ?Role $role = null): array
    {
        return $request->validate([
            'name' => [$updating ? 'sometimes' : 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'access_level' => [
                $updating ? 'sometimes' : 'required',
                Rule::in(['admin', 'employee']),
                function ($attribute, $value, $fail) use ($role) {
                    if ($role?->is_system && $value !== $role->access_level) {
                        $fail('The access level of a built-in role cannot be changed.');
                    }
                },
            ],
            'is_active' => ['sometimes', 'boolean', function ($attribute, $value, $fail) use ($role) {
                if (in_array($role?->slug, ['super_admin', 'employee'], true) && ! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                    $fail('This built-in role must stay active.');
                }
            }],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);
    }

    /** @return array<string, mixed> */
    private function roleSnapshot(Role $role): array
    {
        return [
            ...$role->only(['name', 'access_level', 'is_active']),
            'permissions' => $role->permissions()->orderBy('key')->pluck('key')->all(),
        ];
    }

    private function syncUsersAccessLevel(Role $role): void
    {
        if ($role->wasChanged('access_level')) {
            $role->users()->update(['role' => $role->access_level]);
        }
    }
}
