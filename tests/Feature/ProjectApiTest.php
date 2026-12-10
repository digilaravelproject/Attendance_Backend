<?php

namespace Tests\Feature;

use App\Models\Designation;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProjectApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_projects_and_assign_multiple_employees(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'Active']);
        $employeeOne = User::factory()->create(['role' => 'employee', 'status' => 'Active', 'employee_id' => 'EMP-1']);
        $employeeTwo = User::factory()->create(['role' => 'employee', 'status' => 'Active', 'employee_id' => 'EMP-2']);

        $created = $this->actingAs($admin)->post('/api/admin/projects', [
            'name' => 'Website Redesign',
            'description' => 'Redesign and develop the company website.',
            'category' => 'Web Development',
            'start_date' => '2026-09-29',
            'end_date' => '2026-10-29',
            'status' => 'Not Started',
            'employee_ids' => [$employeeOne->id, $employeeTwo->id],
            'files' => [UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf')],
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonCount(2, 'data.team')
            ->assertJsonCount(1, 'data.files')
            ->assertJsonPath('data.tasks.is_static', false);
        $id = $created->json('data.id');
        $task = Task::create([
            'task_name' => 'Build project dashboard',
            'project_id' => $id,
            'priority' => 'High',
            'status' => 'In Progress',
            'created_by' => $admin->id,
        ]);
        $task->assignees()->attach($employeeOne->id, ['assigned_by' => $admin->id]);

        $this->actingAs($admin)->getJson('/api/admin/projects/total')->assertOk()
            ->assertJsonPath('data.total_projects', 1)
            ->assertJsonPath('data.not_started', 1);
        $this->actingAs($admin)->getJson('/api/admin/projects/search?query=website')->assertOk()
            ->assertJsonPath('total', 1);
        $this->actingAs($admin)->getJson("/api/admin/projects/{$id}")->assertOk()
            ->assertJsonPath('data.overview.status', 'Not Started')
            ->assertJsonPath('data.tasks.summary.total', 1)
            ->assertJsonPath('data.tasks.summary.in_progress', 1)
            ->assertJsonPath('data.tasks.items.0.task_name', 'Build project dashboard')
            ->assertJsonCount(2, 'data.team');
        $this->actingAs($admin)->patchJson("/api/admin/projects/{$id}", [
            'status' => 'In Progress', 'progress' => 41,
        ])->assertOk()->assertJsonPath('data.progress', 41);
        $this->actingAs($admin)->deleteJson("/api/admin/projects/{$id}/employees/{$employeeTwo->id}")
            ->assertOk()->assertJsonCount(1, 'data.team');
        $this->actingAs($admin)->deleteJson("/api/admin/projects/{$id}")->assertOk();
        $this->assertDatabaseMissing('projects', ['id' => $id]);
    }

    public function test_authenticated_users_can_use_admin_project_apis_and_assigned_views_remain_scoped(): void
    {
        $managerDesignation = Designation::create(['name' => 'Project Manager', 'hierarchy_level' => 'manager']);
        $manager = User::factory()->create([
            'role' => 'employee', 'status' => 'Active', 'designation_id' => $managerDesignation->id,
        ]);
        $employee = User::factory()->create(['role' => 'employee', 'status' => 'Active']);
        $otherEmployee = User::factory()->create(['role' => 'employee', 'status' => 'Active']);

        $project = $this->actingAs($manager)->postJson('/api/admin/projects', [
            'name' => 'Mobile App Development',
            'description' => 'Build the employee mobile application.',
            'category' => 'Mobile Development',
            'start_date' => '2026-10-01',
            'end_date' => '2026-12-31',
            'status' => 'In Progress',
            'progress' => 40,
            'employee_ids' => [$manager->id, $employee->id],
        ])->assertCreated()->json('data');

        $this->actingAs($employee)->getJson('/api/admin/projects')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs($employee)->getJson('/api/admin/projects/assigned')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $project['id']);
        $this->actingAs($employee)->getJson("/api/admin/projects/assigned/{$project['id']}")->assertOk()
            ->assertJsonStructure(['data' => ['overview', 'tasks', 'team', 'files', 'timeline']]);
        $this->actingAs($otherEmployee)->getJson('/api/admin/projects/assigned')->assertOk()
            ->assertJsonPath('total', 0);
        $this->actingAs($otherEmployee)->getJson("/api/admin/projects/assigned/{$project['id']}")->assertNotFound();
    }

    public function test_project_dashboard_workflow_supports_modules_tasks_reports_files_and_timeline(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => 'employee', 'status' => 'Active']);
        $assignee = User::factory()->create(['role' => 'employee', 'status' => 'Active']);
        $projectId = $this->actingAs($user)->postJson('/api/admin/projects', [
            'name' => 'E-Commerce Mobile App',
            'description' => 'Build the customer application.',
            'category' => 'Mobile App',
            'start_date' => '2026-12-10',
            'end_date' => '2027-01-09',
            'status' => 'In Progress',
            'progress' => 20,
            'employee_ids' => [$assignee->id],
        ])->assertCreated()->json('data.id');

        $moduleId = $this->actingAs($user)->postJson("/api/admin/projects/{$projectId}/modules", [
            'title' => 'User Authentication',
            'status' => 'In Progress',
            'description' => 'Login, registration, and authorization.',
        ])->assertCreated()->assertJsonPath('data.creator.id', $user->id)->json('data.id');

        $this->actingAs($user)->postJson("/api/admin/projects/{$projectId}/tasks", [
            'task_title' => 'Payment Gateway Webhook Integration',
            'module_id' => $moduleId,
            'employee_id' => $assignee->id,
            'allocated_time' => 8,
            'priority' => 'Medium',
            'start_date' => '2026-12-11',
            'due_date' => '2026-12-20',
            'description' => 'Implement and verify payment webhooks.',
        ])->assertCreated()
            ->assertJsonPath('data.project_id', $projectId)
            ->assertJsonPath('data.project_module_id', $moduleId)
            ->assertJsonPath('data.created_by', $user->id);

        $fileId = $this->actingAs($user)->post("/api/admin/projects/{$projectId}/files", [
            'file_name' => 'Project SRS Specification',
            'file' => UploadedFile::fake()->create('srs.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($user)->getJson("/api/admin/projects/{$projectId}")->assertOk()
            ->assertJsonCount(1, 'data.modules')
            ->assertJsonPath('data.tasks.summary.total', 1)
            ->assertJsonCount(1, 'data.files');
        $this->actingAs($user)->getJson("/api/admin/projects/{$projectId}/files/{$fileId}")->assertOk()
            ->assertJsonPath('data.name', 'Project SRS Specification');
        $this->actingAs($user)->getJson("/api/admin/projects/{$projectId}/report")->assertOk()
            ->assertJsonPath('data.time_summary.estimated_hours', 8)
            ->assertJsonPath('data.module_progress.counts.In Progress', 1)
            ->assertJsonStructure(['data' => ['pdf_download_url']]);
        $this->actingAs($user)->get("/api/admin/projects/{$projectId}/report/pdf")->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->actingAs($user)->getJson("/api/admin/projects/{$projectId}/timeline")->assertOk()
            ->assertJsonCount(1, 'data.milestones');
        $this->actingAs($user)->getJson("/api/admin/projects/{$projectId}/handovers")->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($user)->deleteJson("/api/admin/projects/{$projectId}/files/{$fileId}")->assertOk();
        $this->assertDatabaseMissing('project_files', ['id' => $fileId]);
    }
}
