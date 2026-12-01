<?php

namespace Tests\Feature;

use App\Models\Designation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagerListingApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_listing_returns_filtered_records_and_database_total(): void
    {
        $admin = User::factory()->create(['status' => 'Active']);
        $managerRole = Role::create(['name' => 'Project Manager', 'status' => true]);
        $managerDesignation = Designation::create(['name' => 'Delivery Manager', 'skills' => []]);

        $roleManager = User::factory()->create([
            'name' => 'Asha Manager',
            'employee_id' => 'MGR-001',
            'status' => 'Active',
        ]);
        $roleManager->roles()->attach($managerRole);

        User::factory()->create([
            'name' => 'Bharat Manager',
            'employee_id' => 'MGR-002',
            'designation_id' => $managerDesignation->id,
            'designation' => $managerDesignation->name,
            'status' => 'Active',
        ]);

        $reportingManager = User::factory()->create([
            'name' => 'Chitra Lead',
            'employee_id' => 'MGR-003',
            'status' => 'Active',
        ]);
        User::factory()->create(['reporting_manager_id' => $reportingManager->id, 'status' => 'Active']);

        User::factory()->create([
            'name' => 'Inactive Manager',
            'designation' => 'Manager',
            'status' => 'Inactive',
        ]);

        $this->actingAs($admin)->getJson('/api/admin/managers?per_page=2&page=1')
            ->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('pagination.current_page', 1)
            ->assertJsonPath('pagination.per_page', 2)
            ->assertJsonPath('pagination.total', 3)
            ->assertJsonPath('pagination.last_page', 2);

        $this->actingAs($admin)->getJson('/api/admin/managers?search=MGR-003')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.name', 'Chitra Lead')
            ->assertJsonPath('data.0.direct_reports_count', 1);
    }
}
