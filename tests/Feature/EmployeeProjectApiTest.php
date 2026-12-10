<?php

namespace Tests\Feature;

use App\Models\ProjectFile;
use App\Models\TaskAttachment;
use App\Models\TaskComment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EmployeeProjectApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_token_scoped_employee_project_task_and_handover_workflow(): void
    {
        Storage::fake('public');
        $creator = User::factory()->create(['role' => 'admin', 'status' => 'Active']);
        $employee = User::factory()->create(['role' => 'employee', 'status' => 'Active']);
        $colleague = User::factory()->create(['role' => 'employee', 'status' => 'Active']);
        $outsider = User::factory()->create(['role' => 'employee', 'status' => 'Active']);

        $projectId = $this->actingAs($creator)->postJson('/api/admin/projects', [
            'name' => 'E-Commerce Mobile App',
            'description' => 'Build and maintain the mobile application.',
            'category' => 'Mobile App',
            'start_date' => '2026-12-10',
            'end_date' => '2027-01-09',
            'status' => 'In Progress',
            'progress' => 37,
            'employee_ids' => [$employee->id, $colleague->id],
        ])->assertCreated()->json('data.id');

        $moduleId = $this->actingAs($creator)->postJson("/api/admin/projects/{$projectId}/modules", [
            'title' => 'Authentication & Security',
            'status' => 'In Progress',
            'description' => 'JWT and biometric login.',
        ])->assertCreated()->json('data.id');

        $taskId = $this->actingAs($creator)->postJson("/api/admin/projects/{$projectId}/tasks", [
            'task_title' => 'API Integration',
            'module_id' => $moduleId,
            'employee_id' => $employee->id,
            'allocated_time' => 8,
            'priority' => 'High',
            'status' => 'Pending',
            'start_date' => '2026-12-11',
            'due_date' => '2026-12-20',
            'description' => 'Integrate APIs with caching and retry logic.',
        ])->assertCreated()->json('data.id');

        $this->actingAs($employee)->getJson('/api/admin/employee/projects?status=Active')
            ->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $projectId)
            ->assertJsonPath('data.0.my_tasks_count', 1);
        $this->actingAs($outsider)->getJson('/api/admin/employee/projects')->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($employee)->getJson("/api/admin/employee/projects/{$projectId}")->assertOk()
            ->assertJsonPath('data.my_progress.total', 1)
            ->assertJsonPath('data.assigned_modules.0.id', $moduleId);
        $this->actingAs($outsider)->getJson("/api/admin/employee/projects/{$projectId}")->assertNotFound();
        $this->actingAs($employee)->getJson("/api/admin/employee/projects/{$projectId}/timeline")
            ->assertOk()->assertJsonPath('data.milestones.1.id', 'module-'.$moduleId);
        $this->actingAs($employee)->getJson("/api/admin/employee/projects/{$projectId}/tasks")
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $taskId);
        $this->actingAs($employee)->getJson("/api/admin/employee/projects/{$projectId}/tasks/{$taskId}")
            ->assertOk()->assertJsonPath('data.eligible_colleagues.0.id', $colleague->id);

        $this->actingAs($employee)->postJson("/api/admin/employee/projects/{$projectId}/tasks/{$taskId}/start", [
            'note' => 'Starting assigned work.',
        ])->assertOk()->assertJsonPath('data.status', 'In Progress')->assertJsonPath('data.is_timer_running', true);

        $handover = $this->actingAs($employee)->post("/api/admin/employee/projects/{$projectId}/tasks/{$taskId}/handover", [
            'to_user_id' => $colleague->id,
            'reason' => 'Workload balance',
            'notes' => 'Please continue the API integration.',
            'progress_percentage' => 50,
            'attachment' => UploadedFile::fake()->create('handover-notes.pdf', 50, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.from_user_id', $employee->id)
            ->assertJsonPath('data.to_user_id', $colleague->id)
            ->assertJsonPath('data.status', 'Approved');
        $handoverPath = $handover->json('data.attachment_path');
        Storage::disk('public')->assertExists($handoverPath);

        $this->actingAs($employee)->getJson("/api/admin/employee/projects/{$projectId}/handovers")
            ->assertOk()->assertJsonPath('data.total_handovers', 1);
        $this->actingAs($employee)->getJson("/api/admin/employee/projects/{$projectId}/tasks/{$taskId}")->assertNotFound();
        $this->actingAs($colleague)->getJson("/api/admin/employee/projects/{$projectId}/tasks/{$taskId}")->assertOk();
        $this->actingAs($colleague)->postJson("/api/admin/employee/projects/{$projectId}/tasks/{$taskId}/complete", [
            'remarks' => 'Integration completed.',
        ])->assertOk()->assertJsonPath('data.status', 'Completed')->assertJsonPath('data.is_timer_running', false);
    }

    public function test_delete_project_removes_related_database_records_and_stored_files(): void
    {
        Storage::fake('public');
        $creator = User::factory()->create(['role' => 'admin', 'status' => 'Active']);
        $employee = User::factory()->create(['role' => 'employee', 'status' => 'Active']);
        $projectId = $this->actingAs($creator)->postJson('/api/admin/projects', [
            'name' => 'Disposable Project', 'description' => 'Delete all related data.',
            'category' => 'Testing', 'start_date' => '2026-12-10', 'end_date' => '2026-12-20',
            'status' => 'In Progress', 'employee_ids' => [$employee->id],
        ])->assertCreated()->json('data.id');
        $moduleId = $this->actingAs($creator)->postJson("/api/admin/projects/{$projectId}/modules", [
            'title' => 'Delete Module',
        ])->assertCreated()->json('data.id');
        $taskId = $this->actingAs($creator)->postJson("/api/admin/projects/{$projectId}/tasks", [
            'task_title' => 'Delete Task', 'module_id' => $moduleId,
            'employee_id' => $employee->id, 'allocated_time' => 2,
        ])->assertCreated()->json('data.id');

        Storage::disk('public')->put('project-files/'.$projectId.'/spec.pdf', 'project');
        ProjectFile::create([
            'project_id' => $projectId, 'original_name' => 'spec.pdf', 'path' => 'project-files/'.$projectId.'/spec.pdf',
            'mime_type' => 'application/pdf', 'size' => 7, 'uploaded_by' => $creator->id,
        ]);
        Storage::disk('public')->put('task_attachments/task.txt', 'task');
        TaskAttachment::create([
            'task_id' => $taskId, 'file_path' => 'task_attachments/task.txt', 'file_name' => 'task.txt',
            'file_size' => 4, 'file_type' => 'text/plain', 'uploaded_by' => $creator->id,
        ]);
        Storage::disk('public')->put('task_comments/comment.txt', 'comment');
        TaskComment::create([
            'task_id' => $taskId, 'user_id' => $creator->id, 'comment' => 'Delete me',
            'attachment_path' => 'task_comments/comment.txt', 'attachment_name' => 'comment.txt',
        ]);

        $this->actingAs($creator)->deleteJson("/api/admin/projects/{$projectId}")
            ->assertOk()->assertJsonPath('message', 'Project and all related data deleted successfully.');
        $this->assertDatabaseMissing('projects', ['id' => $projectId]);
        $this->assertDatabaseMissing('project_modules', ['id' => $moduleId]);
        $this->assertDatabaseMissing('tasks', ['id' => $taskId]);
        $this->assertDatabaseMissing('project_files', ['project_id' => $projectId]);
        $this->assertDatabaseMissing('task_attachments', ['task_id' => $taskId]);
        $this->assertDatabaseMissing('task_comments', ['task_id' => $taskId]);
        Storage::disk('public')->assertMissing('project-files/'.$projectId.'/spec.pdf');
        Storage::disk('public')->assertMissing('task_attachments/task.txt');
        Storage::disk('public')->assertMissing('task_comments/comment.txt');
    }
}
