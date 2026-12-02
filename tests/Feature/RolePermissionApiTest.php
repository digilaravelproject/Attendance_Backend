<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RolePermissionApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->admin = User::create([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);
    }

    public function test_permissions_are_grouped_and_totalled(): void
    {
        $this->actingAs($this->admin)->getJson('/api/admin/permissions/total')
            ->assertOk()
            ->assertJsonPath('total_permissions', 83)
            ->assertJsonPath('total_categories', 15);

        $this->actingAs($this->admin)->getJson('/api/admin/permissions')
            ->assertOk()
            ->assertJsonPath('total_permissions', 83)
            ->assertJsonPath('modules.0.module', 'Profile & Documents')
            ->assertJsonPath('modules.0.total_permissions', 4)
            ->assertJsonPath('modules.0.permissions.0.slug', 'view_profile_details')
            ->assertJsonPath('modules.14.module_slug', 'roles_permissions_rbac');
    }

    public function test_admin_can_import_the_permission_master_json_format_from_id_one(): void
    {
        $role = Role::create(['name' => 'Manager', 'status' => true]);
        $role->permissions()->attach(Permission::firstOrFail());

        $file = UploadedFile::fake()->createWithContent('app_permissions_master.json', json_encode([
            [
                'module' => 'Profile & Documents',
                'module_slug' => 'profile_documents',
                'description' => 'Module description',
                'permissions' => [
                    [
                        'id' => 45,
                        'name' => 'View Own Profile',
                        'slug' => 'view_profile_details',
                        'description' => 'View profile details',
                    ],
                    [
                        'id' => 99,
                        'name' => 'Edit Own Profile',
                        'slug' => 'edit_profile_info',
                        'description' => 'Edit profile details',
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($this->admin)->post('/api/admin/permissions/import', [
            'file' => $file,
        ])->assertCreated()
            ->assertJsonPath('imported_permissions', 2)
            ->assertJsonPath('first_permission_id', 1)
            ->assertJsonPath('last_permission_id', 2);

        $this->assertSame([1, 2], Permission::orderBy('id')->pluck('id')->all());
        $this->assertSame(
            ['view_profile_details', 'edit_profile_info'],
            Permission::orderBy('id')->pluck('action')->all()
        );
        $this->assertSame(0, DB::table('permission_role')->count());

        $this->getJson('/api/admin/permissions')
            ->assertOk()
            ->assertJsonPath('total_permissions', 2)
            ->assertJsonPath('modules.0.permissions.0.slug', 'view_profile_details');
    }

    public function test_invalid_permission_json_does_not_remove_existing_records(): void
    {
        $existingCount = Permission::count();
        $file = UploadedFile::fake()->createWithContent('app_permissions_master.json', '{invalid json');

        $this->actingAs($this->admin)->post('/api/admin/permissions/import', [
            'file' => $file,
        ])->assertUnprocessable()
            ->assertJsonPath('status', false);

        $this->assertSame($existingCount, Permission::count());
    }

    public function test_permission_import_requires_an_admin_token(): void
    {
        $file = UploadedFile::fake()->createWithContent('app_permissions_master.json', '[]');

        $this->withHeader('Accept', 'application/json')
            ->post('/api/admin/permissions/import', ['file' => $file])
            ->assertUnauthorized();
    }

    public function test_role_crud_uses_department_status_and_granular_permissions(): void
    {
        $permissionIds = Permission::limit(4)->pluck('id')->all();

        $created = $this->actingAs($this->admin)->postJson('/api/admin/roles', [
            'name' => 'Senior Flutter Developer',
            'department' => 'Engineering',
            'description' => 'Builds mobile applications',
            'status' => true,
            'permission_ids' => $permissionIds,
        ])->assertCreated()
            ->assertJsonPath('data.granted_permissions', 4)
            ->assertJsonPath('data.total_permissions', 83);

        $roleId = $created->json('data.id');

        $this->actingAs($this->admin)->putJson("/api/admin/roles/{$roleId}", [
            'status' => false,
            'permission_ids' => [$permissionIds[0]],
        ])->assertOk()
            ->assertJsonPath('data.status', false)
            ->assertJsonPath('data.granted_permissions', 1);

        $this->actingAs($this->admin)->getJson("/api/admin/permissions/{$roleId}")
            ->assertOk()
            ->assertJsonPath('assigned_permissions_count', 1);

        $this->actingAs($this->admin)->deleteJson("/api/admin/roles/{$roleId}")->assertOk();
    }

    public function test_removed_role_user_routes_are_not_available(): void
    {
        $this->actingAs($this->admin)->getJson('/api/admin/users')->assertNotFound();
        $this->actingAs($this->admin)->deleteJson('/api/admin/roles/1/users/1')->assertNotFound();
    }
}
