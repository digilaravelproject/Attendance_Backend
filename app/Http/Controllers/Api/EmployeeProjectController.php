<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectTimelineEvent;
use App\Models\Task;
use App\Models\TaskHandover;
use App\Models\TaskTimeLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class EmployeeProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => ['sometimes', Rule::in(['all', 'All', 'Active', 'Not Started', 'In Progress', 'Completed', 'On Hold'])],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $userId = $request->user()->id;
        $query = $this->assignedProjects($userId);
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(fn (Builder $builder) => $builder
                ->where('name', 'like', "%{$search}%")
                ->orWhere('project_code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%"));
        }
        if ($request->filled('status') && strtolower((string) $request->input('status')) !== 'all') {
            $status = $request->input('status') === 'Active' ? 'In Progress' : $request->input('status');
            $query->where('status', $status);
        }

        $paginator = $query->withCount(['modules', 'tasks'])
            ->with(['tasks' => fn ($task) => $task->whereHas('assignees', fn ($assignee) => $assignee->whereKey($userId))])
            ->latest()->paginate((int) $request->input('per_page', 15));
        $assignedTasks = Task::whereHas('assignees', fn ($assignee) => $assignee->whereKey($userId));
        $statusCounts = $this->assignedProjects($userId)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json([
            'status' => true,
            'message' => 'Assigned projects retrieved successfully.',
            'overview' => [
                'total_tasks' => (clone $assignedTasks)->count(),
                'in_progress_tasks' => (clone $assignedTasks)->where('status', 'In Progress')->count(),
                'completed_tasks' => (clone $assignedTasks)->where('status', 'Completed')->count(),
            ],
            'project_counts' => [
                'all' => (int) $statusCounts->sum(),
                'active' => (int) ($statusCounts['In Progress'] ?? 0),
                'on_hold' => (int) ($statusCounts['On Hold'] ?? 0),
                'completed' => (int) ($statusCounts['Completed'] ?? 0),
            ],
            'total' => $paginator->total(),
            'data' => collect($paginator->items())->map(fn (Project $project) => $this->projectCard($project)),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $userId = $request->user()->id;
        $project = $this->assignedProjects($userId)->withCount(['modules', 'tasks'])->find($id);
        if (! $project) {
            return $this->notFound();
        }
        $project->load([
            'members:id,employee_id,name,email,designation,avatar,status',
            'files.uploader:id,name,email',
            'modules' => fn ($module) => $module
                ->whereHas('tasks.assignees', fn ($assignee) => $assignee->whereKey($userId))
                ->with(['tasks' => fn ($task) => $task->whereHas('assignees', fn ($assignee) => $assignee->whereKey($userId))]),
        ]);
        $myTasks = Task::where('project_id', $project->id)
            ->whereHas('assignees', fn ($assignee) => $assignee->whereKey($userId))->get();
        $handoverCount = TaskHandover::whereHas('task', fn ($task) => $task->where('project_id', $project->id))
            ->where(fn ($query) => $query->where('from_user_id', $userId)->orWhere('to_user_id', $userId)->orWhere('handed_over_by', $userId))->count();

        return response()->json([
            'status' => true,
            'message' => 'Assigned project details retrieved successfully.',
            'data' => [
                ...$this->projectCard($project),
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'deadline' => $project->end_date?->toDateString(),
                'duration_days' => ($project->start_date && $project->end_date) ? $project->start_date->diffInDays($project->end_date) + 1 : null,
                'timeline_count' => $project->timelineEvents()->count(),
                'handover_count' => $handoverCount,
                'my_progress' => [
                    'total' => $myTasks->count(),
                    'completed' => $myTasks->where('status', 'Completed')->count(),
                    'pending' => $myTasks->where('status', '!=', 'Completed')->count(),
                    'percentage' => $myTasks->count() ? round(($myTasks->where('status', 'Completed')->count() / $myTasks->count()) * 100, 1) : 0,
                ],
                'assigned_modules' => $project->modules->map(function ($module) {
                    $tasks = $module->tasks;
                    $completed = $tasks->where('status', 'Completed')->count();

                    return [
                        'id' => $module->id,
                        'title' => $module->title,
                        'description' => $module->description,
                        'status' => $module->status,
                        'tasks_assigned' => $tasks->count(),
                        'tasks_completed' => $completed,
                        'progress' => $tasks->count() ? round(($completed / $tasks->count()) * 100, 1) : 0,
                    ];
                })->values(),
                'files' => $project->files->map(fn ($file) => [
                    'id' => $file->id,
                    'name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size' => $file->size,
                    'url' => url(Storage::disk('public')->url($file->path)),
                    'uploaded_by' => $file->uploader,
                    'created_at' => $file->created_at,
                ])->values(),
            ],
        ]);
    }

    public function timeline(Request $request, string $id): JsonResponse
    {
        $project = $this->assignedProjects($request->user()->id)->with(['modules', 'timelineEvents.actor:id,name,email'])->find($id);
        if (! $project) {
            return $this->notFound();
        }
        $milestones = collect([[
            'id' => 'project-start', 'date' => $project->start_date?->toDateString(), 'title' => 'Project Started', 'status' => 'Completed',
        ]])->concat($project->modules->sortBy('created_at')->map(fn ($module) => [
            'id' => 'module-'.$module->id,
            'date' => $module->created_at?->toDateString(),
            'title' => $module->title,
            'status' => $module->status,
            'description' => $module->description,
        ]))->push([
            'id' => 'project-end', 'date' => $project->end_date?->toDateString(), 'title' => 'Final Release',
            'status' => $project->status === 'Completed' ? 'Completed' : 'Pending',
        ])->values();

        return response()->json([
            'status' => true,
            'message' => 'Assigned project timeline retrieved successfully.',
            'data' => [
                'project' => $this->projectCard($project),
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'milestones' => $milestones,
                'activity_log' => $project->timelineEvents->map(fn ($event) => [
                    'id' => $event->id, 'title' => $event->event, 'description' => $event->description,
                    'event_at' => $event->event_at, 'actor' => $event->actor,
                ])->values(),
            ],
        ]);
    }

    public function handovers(Request $request, string $id): JsonResponse
    {
        $userId = $request->user()->id;
        $project = $this->assignedProjects($userId)->find($id);
        if (! $project) {
            return $this->notFound();
        }
        $handovers = TaskHandover::with([
            'task:id,project_id,task_name,project_module_id', 'task.module:id,title',
            'fromUser:id,name,email,avatar,designation', 'toUser:id,name,email,avatar,designation',
            'handedOverBy:id,name,email,avatar,designation',
        ])->whereHas('task', fn ($task) => $task->where('project_id', $project->id))
            ->where(fn ($query) => $query->where('from_user_id', $userId)->orWhere('to_user_id', $userId)->orWhere('handed_over_by', $userId))
            ->latest()->get();

        return response()->json([
            'status' => true,
            'message' => 'Project handovers retrieved successfully.',
            'data' => ['total_handovers' => $handovers->count(), 'items' => $handovers],
        ]);
    }

    public function tasks(Request $request, string $id): JsonResponse
    {
        $userId = $request->user()->id;
        if (! $this->assignedProjects($userId)->whereKey($id)->exists()) {
            return $this->notFound();
        }
        $validator = Validator::make($request->all(), [
            'status' => ['sometimes', Rule::in(['all', 'All', 'Pending', 'In Progress', 'On Hold', 'Completed', 'In Review', 'Submitted For Testing', 'Cancelled'])],
            'module_id' => ['sometimes', 'integer'],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $base = Task::where('project_id', $id)->whereHas('assignees', fn ($assignee) => $assignee->whereKey($userId));
        $counts = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $query = $base->with(['module:id,project_id,title,status', 'assignees:id,name,email,avatar,designation']);
        if ($request->filled('status') && strtolower((string) $request->input('status')) !== 'all') {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('module_id')) {
            $query->where('project_module_id', $request->integer('module_id'));
        }
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(fn ($task) => $task->where('task_name', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"));
        }
        $paginator = $query->latest()->paginate((int) $request->input('per_page', 15));

        return response()->json([
            'status' => true,
            'message' => 'Assigned project tasks retrieved successfully.',
            'summary' => [
                'all' => (int) $counts->sum(), 'in_progress' => (int) ($counts['In Progress'] ?? 0),
                'completed' => (int) ($counts['Completed'] ?? 0), 'pending' => (int) ($counts['Pending'] ?? 0),
                'on_hold' => (int) ($counts['On Hold'] ?? 0),
            ],
            'total' => $paginator->total(),
            'data' => collect($paginator->items())->map(fn (Task $task) => $this->taskData($task)),
            'pagination' => [
                'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(), 'total' => $paginator->total(),
            ],
        ]);
    }

    public function task(Request $request, string $id, string $taskId): JsonResponse
    {
        $task = $this->assignedTask($request->user()->id, $id, $taskId);
        if (! $task) {
            return $this->taskNotFound();
        }
        $task->load([
            'project:id,project_code,name,status,progress', 'module:id,project_id,title,status',
            'assignees:id,name,email,avatar,designation', 'subtasks.assignedUser:id,name,email,avatar',
            'attachments.uploader:id,name,email', 'timeLogs.user:id,name,email',
            'handovers.fromUser:id,name,email,avatar,designation', 'handovers.toUser:id,name,email,avatar,designation',
        ]);
        $colleagues = $task->project->members()->where('users.id', '!=', $request->user()->id)
            ->where('status', '!=', 'Inactive')->get(['users.id', 'name', 'email', 'avatar', 'designation']);

        return response()->json([
            'status' => true,
            'message' => 'Assigned task details retrieved successfully.',
            'data' => [...$this->taskData($task), 'eligible_colleagues' => $colleagues],
        ]);
    }

    public function startTask(Request $request, string $id, string $taskId): JsonResponse
    {
        $task = $this->assignedTask($request->user()->id, $id, $taskId);
        if (! $task) {
            return $this->taskNotFound();
        }
        if ($task->status === 'Completed') {
            return response()->json(['status' => false, 'message' => 'A completed task cannot be started.'], 422);
        }
        if (! $task->is_timer_running) {
            $now = now();
            DB::transaction(function () use ($request, $task, $now) {
                $task->update(['is_timer_running' => true, 'timer_started_at' => $now, 'status' => 'In Progress']);
                TaskTimeLog::create([
                    'task_id' => $task->id, 'user_id' => $request->user()->id, 'action' => 'start',
                    'started_at' => $now, 'note' => $request->input('note', 'Started task from employee project view.'),
                ]);
                $this->record($task->project_id, 'Task Started', $task->task_name.' was started.', $request->user()->id);
            });
        }

        return response()->json(['status' => true, 'message' => 'Task started successfully.', 'data' => $this->taskData($task->fresh(['module', 'project']))]);
    }

    public function completeTask(Request $request, string $id, string $taskId): JsonResponse
    {
        $task = $this->assignedTask($request->user()->id, $id, $taskId);
        if (! $task) {
            return $this->taskNotFound();
        }
        DB::transaction(function () use ($request, $task) {
            $now = now();
            if ($task->is_timer_running && $task->timer_started_at) {
                $startedAt = $task->timer_started_at->copy();
                $elapsed = $startedAt->diffInSeconds($now);
                $task->total_logged_seconds += $elapsed;
                TaskTimeLog::create([
                    'task_id' => $task->id, 'user_id' => $request->user()->id, 'action' => 'stop',
                    'started_at' => $startedAt, 'stopped_at' => $now, 'duration_seconds' => $elapsed,
                    'note' => $request->input('remarks', 'Timer stopped when task was completed.'),
                ]);
            }
            $task->is_timer_running = false;
            $task->timer_started_at = null;
            $task->status = 'Completed';
            $task->completed_at = $task->completed_at ?? $now;
            $task->save();
            $this->record($task->project_id, 'Task Completed', $task->task_name.' was marked completed.', $request->user()->id);
        });

        return response()->json(['status' => true, 'message' => 'Task marked completed successfully.', 'data' => $this->taskData($task->fresh(['module', 'project']))]);
    }

    public function handoverTask(Request $request, string $id, string $taskId): JsonResponse
    {
        $userId = $request->user()->id;
        $task = $this->assignedTask($userId, $id, $taskId);
        if (! $task) {
            return $this->taskNotFound();
        }
        $validator = Validator::make($request->all(), [
            'to_user_id' => ['required', 'integer', 'different:from_user_id', 'exists:users,id'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'progress_percentage' => ['nullable', 'integer', 'between:0,100'],
            'attachment' => ['nullable', 'file', 'max:10240'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $toUserId = $request->integer('to_user_id');
        if ($toUserId === $userId || ! $task->project->members()->whereKey($toUserId)->where('status', '!=', 'Inactive')->exists()) {
            return response()->json([
                'status' => false, 'message' => 'The new assignee must be a different active member of this project.',
                'errors' => ['to_user_id' => ['Select a different active project colleague.']],
            ], 422);
        }
        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store('task-handovers/'.$task->id, 'public') : null;
        try {
            $handover = DB::transaction(function () use ($request, $task, $userId, $toUserId, $attachmentPath) {
                if ($task->is_timer_running && $task->timer_started_at) {
                    $now = now();
                    $startedAt = $task->timer_started_at->copy();
                    $elapsed = $startedAt->diffInSeconds($now);
                    $task->total_logged_seconds += $elapsed;
                    $task->is_timer_running = false;
                    $task->timer_started_at = null;
                    $task->save();
                    TaskTimeLog::create([
                        'task_id' => $task->id, 'user_id' => $userId, 'action' => 'stop',
                        'started_at' => $startedAt, 'stopped_at' => $now, 'duration_seconds' => $elapsed,
                        'note' => 'Timer stopped automatically during task handover.',
                    ]);
                }
                $task->assignees()->detach($userId);
                $task->assignees()->syncWithoutDetaching([$toUserId => ['assigned_by' => $userId]]);
                $handover = TaskHandover::create([
                    'task_id' => $task->id, 'from_user_id' => $userId, 'to_user_id' => $toUserId,
                    'handed_over_by' => $userId, 'reason' => trim((string) $request->input('reason')),
                    'progress_percentage' => $request->input('progress_percentage'), 'notes' => $request->input('notes'),
                    'attachment_path' => $attachmentPath,
                    'attachment_name' => $request->hasFile('attachment') ? $request->file('attachment')->getClientOriginalName() : null,
                    'status' => 'Approved',
                ]);
                $this->record($task->project_id, 'Task Handover', $task->task_name.' was handed over to '.User::find($toUserId)?->name.'.', $userId);

                return $handover;
            });
        } catch (\Throwable $exception) {
            if ($attachmentPath) {
                Storage::disk('public')->delete($attachmentPath);
            }
            throw $exception;
        }

        return response()->json([
            'status' => true,
            'message' => 'Task handed over successfully.',
            'data' => $handover->load(['task:id,task_name,project_id', 'fromUser:id,name,email,designation', 'toUser:id,name,email,designation', 'handedOverBy:id,name,email,designation']),
        ], 201);
    }

    private function assignedProjects(int $userId): Builder
    {
        return Project::query()->where(function (Builder $query) use ($userId) {
            $query->where('project_manager_id', $userId)
                ->orWhereHas('members', fn ($member) => $member->whereKey($userId))
                ->orWhereHas('tasks.assignees', fn ($assignee) => $assignee->whereKey($userId));
        });
    }

    private function assignedTask(int $userId, string $projectId, string $taskId): ?Task
    {
        return Task::with(['project', 'module'])
            ->whereKey($taskId)->where('project_id', $projectId)
            ->whereHas('assignees', fn ($assignee) => $assignee->whereKey($userId))->first();
    }

    private function projectCard(Project $project): array
    {
        return [
            'id' => $project->id, 'project_code' => $project->project_code, 'name' => $project->name,
            'description' => $project->description, 'category' => $project->category,
            'status' => $project->status, 'display_status' => $project->status === 'In Progress' ? 'Active' : $project->status,
            'progress' => $project->progress, 'modules_count' => $project->modules_count ?? $project->modules()->count(),
            'tasks_count' => $project->tasks_count ?? $project->tasks()->count(),
            'my_tasks_count' => $project->relationLoaded('tasks') ? $project->tasks->count() : null,
            'due_date' => $project->end_date?->toDateString(),
        ];
    }

    private function taskData(Task $task): array
    {
        $estimated = $this->hours($task->estimated_hours);
        $logged = round($task->current_logged_seconds / 3600, 2);

        return [
            'id' => $task->id, 'project_id' => $task->project_id, 'project_module_id' => $task->project_module_id,
            'task_name' => $task->task_name, 'description' => $task->description, 'category' => $task->category,
            'priority' => $task->priority, 'status' => $task->status,
            'start_date' => $task->start_date?->toDateString(), 'due_date' => $task->due_date?->toDateString(),
            'estimated_hours' => $estimated, 'logged_hours' => $logged, 'remaining_hours' => max(0, round($estimated - $logged, 2)),
            'logged_seconds' => $task->current_logged_seconds, 'formatted_logged_time' => $task->formatted_logged_time,
            'is_timer_running' => $task->is_timer_running, 'timer_started_at' => $task->timer_started_at,
            'completed_at' => $task->completed_at, 'module' => $task->relationLoaded('module') ? $task->module : null,
            'project' => $task->relationLoaded('project') ? $task->project : null,
            'assignees' => $task->relationLoaded('assignees') ? $task->assignees : null,
            'subtasks' => $task->relationLoaded('subtasks') ? $task->subtasks : null,
            'attachments' => $task->relationLoaded('attachments') ? $task->attachments : null,
            'time_logs' => $task->relationLoaded('timeLogs') ? $task->timeLogs : null,
            'handovers' => $task->relationLoaded('handovers') ? $task->handovers : null,
            'created_at' => $task->created_at, 'updated_at' => $task->updated_at,
        ];
    }

    private function hours(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }
        preg_match('/([0-9]+(?:\.[0-9]+)?)/', (string) $value, $match);

        return isset($match[1]) ? (float) $match[1] : 0;
    }

    private function record(int $projectId, string $event, string $description, int $actorId): void
    {
        ProjectTimelineEvent::create([
            'project_id' => $projectId, 'event' => $event, 'description' => $description,
            'actor_id' => $actorId, 'event_at' => now(),
        ]);
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Assigned project not found.'], 404);
    }

    private function taskNotFound(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Assigned task not found.'], 404);
    }

    private function validationError(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Validation error', 'errors' => $errors], 422);
    }
}
