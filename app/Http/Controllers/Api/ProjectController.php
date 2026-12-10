<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectModule;
use App\Models\ProjectTimelineEvent;
use App\Models\Task;
use App\Models\TaskHandover;
use App\Models\User;
use App\Services\ProjectReportPdfService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return $this->projectList($request, Project::query(), 'Projects retrieved successfully.');
    }

    public function total(Request $request): JsonResponse
    {
        $counts = Project::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return response()->json([
            'status' => true,
            'message' => 'Project totals retrieved successfully.',
            'data' => [
                'total_projects' => (int) $counts->sum(),
                'not_started' => (int) ($counts['Not Started'] ?? 0),
                'in_progress' => (int) ($counts['In Progress'] ?? 0),
                'active' => (int) ($counts['In Progress'] ?? 0),
                'completed' => (int) ($counts['Completed'] ?? 0),
                'on_hold' => (int) ($counts['On Hold'] ?? 0),
            ],
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['query' => ['required', 'string', 'max:255']]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $request->merge(['search' => $request->input('query')]);

        return $this->projectList($request, Project::query(), 'Project search results retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->normalizeEmployeeIds($request);
        $validator = Validator::make($request->all(), $this->rules());
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $validated = $validator->validated();
        $project = DB::transaction(function () use ($request, $validated) {
            $project = Project::create([
                ...collect($validated)->except(['employee_ids', 'files'])->all(),
                'progress' => $this->progress($validated),
                'created_by' => $request->user()->id,
            ]);
            $project->forceFill(['project_code' => sprintf('PRJ-%03d', $project->id)])->save();
            $this->syncMembers($project, $validated['employee_ids'] ?? [], $request->user()->id);
            $this->storeFiles($project, $request);
            $this->record($project, 'Created', 'Project created and team members assigned.', $request->user()->id);

            return $project;
        });

        return response()->json([
            'status' => true,
            'message' => 'Project created successfully.',
            'data' => $this->details($project),
        ], 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $project = Project::find($id);
        if (! $project) {
            return $this->notFound();
        }

        return response()->json([
            'status' => true,
            'message' => 'Project details retrieved successfully.',
            'data' => $this->details($project),
        ]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $project = Project::find($id);
        if (! $project) {
            return $this->notFound();
        }
        $this->normalizeEmployeeIds($request);
        if ($request->has('start_date') && ! $request->has('end_date')) {
            $request->merge(['end_date' => $project->end_date->toDateString()]);
        }
        if ($request->has('end_date') && ! $request->has('start_date')) {
            $request->merge(['start_date' => $project->start_date->toDateString()]);
        }
        $validator = Validator::make($request->all(), $this->rules(true, $project));
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $validated = $validator->validated();
        DB::transaction(function () use ($request, $project, $validated) {
            $payload = collect($validated)->except(['employee_ids', 'files'])->all();
            if (array_key_exists('status', $validated) || array_key_exists('progress', $validated)) {
                $payload['progress'] = $this->progress([...$project->only(['status', 'progress']), ...$validated]);
            }
            if ($payload !== []) {
                $project->update($payload);
            }
            if (array_key_exists('employee_ids', $validated)) {
                $this->syncMembers($project, $validated['employee_ids'], $request->user()->id);
            }
            $this->storeFiles($project, $request);
            $this->record($project, 'Updated', 'Project details or team assignments were updated.', $request->user()->id);
        });

        return response()->json([
            'status' => true,
            'message' => 'Project updated successfully.',
            'data' => $this->details($project->fresh()),
        ]);
    }

    public function removeEmployee(Request $request, string $id, string $employeeId): JsonResponse
    {
        $project = Project::find($id);
        if (! $project) {
            return $this->notFound();
        }
        if (! $project->members()->whereKey($employeeId)->exists()) {
            return response()->json(['status' => false, 'message' => 'Employee is not assigned to this project.'], 404);
        }

        $employee = User::find($employeeId);
        $project->members()->detach($employeeId);
        $this->record($project, 'Member Removed', ($employee?->name ?? 'Employee').' was removed from the project.', $request->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Employee removed from project successfully.',
            'data' => $this->details($project->fresh()),
        ]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $project = Project::with(['files', 'tasks.attachments', 'tasks.comments', 'tasks.handovers'])->find($id);
        if (! $project) {
            return $this->notFound();
        }
        $paths = $project->files->pluck('path')
            ->concat($project->tasks->flatMap->attachments->pluck('file_path'))
            ->concat($project->tasks->flatMap->comments->pluck('attachment_path'))
            ->concat($project->tasks->flatMap->handovers->pluck('attachment_path'))
            ->filter(fn ($path) => $path && ! filter_var($path, FILTER_VALIDATE_URL))
            ->unique()->values()->all();
        $taskIds = $project->tasks->pluck('id');

        DB::transaction(fn () => $project->delete());
        Storage::disk('public')->delete($paths);
        Storage::disk('public')->deleteDirectory('project-files/'.$project->id);
        foreach ($taskIds as $taskId) {
            Storage::disk('public')->deleteDirectory('task-handovers/'.$taskId);
        }

        return response()->json([
            'status' => true,
            'message' => 'Project and all related data deleted successfully.',
        ]);
    }

    public function storeModule(Request $request, string $id): JsonResponse
    {
        $project = Project::find($id);
        if (! $project) {
            return $this->notFound();
        }
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['Pending', 'In Progress', 'Completed', 'On Hold'])],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $module = $project->modules()->create([
            ...$validator->validated(),
            'status' => $request->input('status', 'Pending'),
            'created_by' => $request->user()->id,
        ]);
        $this->record($project, 'Module Created', $module->title.' module was created.', $request->user()->id);

        return response()->json([
            'status' => true,
            'message' => 'Project module created successfully.',
            'data' => $module->load('creator:id,name,email'),
        ], 201);
    }

    public function storeTask(Request $request, string $id): JsonResponse
    {
        $project = Project::find($id);
        if (! $project) {
            return $this->notFound();
        }
        $request->merge([
            'task_name' => $request->input('task_name', $request->input('task_title')),
            'project_module_id' => $request->input('project_module_id', $request->input('module_id')),
            'estimated_hours' => $request->input('estimated_hours', $request->input('allocated_time')),
        ]);
        if (! $request->has('employee_ids') && $request->filled('employee_id')) {
            $request->merge(['employee_ids' => [$request->input('employee_id')]]);
        }
        $validator = Validator::make($request->all(), [
            'task_name' => ['required', 'string', 'max:255'],
            'project_module_id' => ['required', 'integer', Rule::exists('project_modules', 'id')->where('project_id', $project->id)],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'estimated_hours' => ['required', 'numeric', 'min:0.01'],
            'priority' => ['sometimes', Rule::in(['Low', 'Medium', 'High', 'Urgent'])],
            'status' => ['sometimes', Rule::in(['Pending', 'In Progress', 'On Hold', 'Completed', 'In Review', 'Submitted For Testing', 'Cancelled'])],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $validated = $validator->validated();
        $task = DB::transaction(function () use ($project, $request, $validated) {
            $task = $project->tasks()->create([
                ...collect($validated)->except('employee_ids')->all(),
                'priority' => $validated['priority'] ?? 'Medium',
                'status' => $validated['status'] ?? 'Pending',
                'created_by' => $request->user()->id,
            ]);
            $task->assignees()->syncWithPivotValues($validated['employee_ids'], ['assigned_by' => $request->user()->id]);
            $this->record($project, 'Task Created', $task->task_name.' task was created and assigned.', $request->user()->id);

            return $task;
        });

        return response()->json([
            'status' => true,
            'message' => 'Project task created successfully.',
            'data' => $task->load(['module', 'creator:id,name,email', 'assignees:id,name,email,designation']),
        ], 201);
    }

    public function report(Request $request, string $id): JsonResponse
    {
        $project = Project::with(['modules', 'tasks'])->find($id);
        if (! $project) {
            return $this->notFound();
        }

        return response()->json([
            'status' => true,
            'message' => 'Project report retrieved successfully.',
            'data' => [
                ...$this->reportData($project),
                'pdf_download_url' => route('admin.projects.report.pdf', ['id' => $project->id]),
            ],
        ]);
    }

    public function downloadReport(Request $request, string $id, ProjectReportPdfService $pdfService)
    {
        $project = Project::with(['modules', 'tasks'])->find($id);
        if (! $project) {
            return $this->notFound();
        }
        $pdf = $pdfService->render($project, $this->reportData($project));

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="project-'.$project->id.'-report.pdf"',
            'Content-Length' => strlen($pdf),
        ]);
    }

    public function uploadFile(Request $request, string $id): JsonResponse
    {
        $project = Project::find($id);
        if (! $project) {
            return $this->notFound();
        }
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip'],
            'file_name' => ['nullable', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $uploaded = $request->file('file');
        $file = $project->files()->create([
            'original_name' => $request->input('file_name', $uploaded->getClientOriginalName()),
            'path' => $uploaded->store('project-files/'.$project->id, 'public'),
            'mime_type' => $uploaded->getMimeType(),
            'size' => $uploaded->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
        $this->record($project, 'File Uploaded', $file->original_name.' was uploaded.', $request->user()->id);

        return response()->json(['status' => true, 'message' => 'Project file uploaded successfully.', 'data' => $this->fileData($file)], 201);
    }

    public function showFile(Request $request, string $id, string $fileId): JsonResponse
    {
        $file = ProjectFile::with('uploader:id,name,email')->where('project_id', $id)->find($fileId);
        if (! $file) {
            return response()->json(['status' => false, 'message' => 'Project file not found.'], 404);
        }

        return response()->json(['status' => true, 'message' => 'Project file retrieved successfully.', 'data' => $this->fileData($file)]);
    }

    public function deleteFile(Request $request, string $id, string $fileId): JsonResponse
    {
        $file = ProjectFile::where('project_id', $id)->find($fileId);
        if (! $file) {
            return response()->json(['status' => false, 'message' => 'Project file not found.'], 404);
        }
        $project = $file->project;
        Storage::disk('public')->delete($file->path);
        $name = $file->original_name;
        $file->delete();
        $this->record($project, 'File Deleted', $name.' was deleted.', $request->user()->id);

        return response()->json(['status' => true, 'message' => 'Project file deleted successfully.']);
    }

    public function handoverHistory(Request $request, string $id): JsonResponse
    {
        if (! Project::whereKey($id)->exists()) {
            return $this->notFound();
        }
        $handovers = TaskHandover::with([
            'task:id,project_id,task_name', 'fromUser:id,name,email,designation',
            'toUser:id,name,email,designation', 'handedOverBy:id,name,email,designation',
        ])->whereHas('task', fn ($query) => $query->where('project_id', $id))->latest()->get();

        return response()->json(['status' => true, 'message' => 'Project handover audit log retrieved successfully.', 'data' => $handovers]);
    }

    public function timeline(Request $request, string $id): JsonResponse
    {
        $project = Project::with(['timelineEvents.actor:id,name,email', 'modules.creator:id,name,email'])->find($id);
        if (! $project) {
            return $this->notFound();
        }
        $today = today();
        $daysLeft = $project->end_date ? max(0, $today->diffInDays($project->end_date, false)) : null;
        $events = $project->timelineEvents->map(fn ($event) => [
            'id' => $event->id, 'title' => $event->event, 'description' => $event->description,
            'event_at' => $event->event_at, 'actor' => $event->actor,
        ])->values();
        $handoverEvents = TaskHandover::with(['task:id,project_id,task_name', 'fromUser:id,name', 'toUser:id,name', 'handedOverBy:id,name'])
            ->whereHas('task', fn ($query) => $query->where('project_id', $project->id))
            ->get()->map(fn (TaskHandover $handover) => [
                'id' => 'handover-'.$handover->id,
                'title' => 'Task Handover: '.$handover->task->task_name,
                'description' => 'Handover from '.$handover->fromUser->name.' to '.$handover->toUser->name.'. Reason: '.$handover->reason,
                'event_at' => $handover->created_at,
                'actor' => $handover->handedOverBy,
            ]);
        $activity = $events->concat($handoverEvents)->sortByDesc('event_at')->values();

        return response()->json([
            'status' => true,
            'message' => 'Project timeline retrieved successfully.',
            'data' => [
                'project' => ['id' => $project->id, 'name' => $project->name, 'start_date' => $project->start_date?->toDateString(), 'end_date' => $project->end_date?->toDateString(), 'progress' => $project->progress, 'days_left' => $daysLeft],
                'milestones' => $project->modules->map(fn ($module) => ['id' => $module->id, 'title' => $module->title, 'status' => $module->status, 'date' => $module->created_at?->toDateString(), 'description' => $module->description])->values(),
                'activity_log' => $activity,
            ],
        ]);
    }

    public function assigned(Request $request): JsonResponse
    {
        $query = Project::whereHas('members', fn ($member) => $member->whereKey($request->user()->id));

        return $this->projectList($request, $query, 'Assigned projects retrieved successfully.');
    }

    public function assignedShow(Request $request, string $id): JsonResponse
    {
        $project = Project::whereKey($id)
            ->whereHas('members', fn ($member) => $member->whereKey($request->user()->id))
            ->first();
        if (! $project) {
            return response()->json(['status' => false, 'message' => 'Assigned project not found.'], 404);
        }

        return response()->json([
            'status' => true,
            'message' => 'Assigned project details retrieved successfully.',
            'data' => $this->details($project),
        ]);
    }

    private function projectList(Request $request, $query, string $message): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => ['sometimes', Rule::in(['all', 'All', 'Active', 'Not Started', 'In Progress', 'Completed', 'On Hold'])],
            'category' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(fn ($builder) => $builder->where('name', 'like', "%{$search}%")
                ->orWhere('project_code', 'like', "%{$search}%")
                ->orWhere('description', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%"));
        }
        if ($request->filled('status') && strtolower($request->input('status')) !== 'all') {
            $query->where('status', $request->input('status') === 'Active' ? 'In Progress' : $request->input('status'));
        }
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }
        $paginator = $query->with(['members:id,employee_id,name,email,designation,avatar,status'])
            ->withCount(['members', 'modules', 'files'])->latest()->paginate((int) $request->input('per_page', 15));

        return response()->json([
            'status' => true,
            'message' => $message,
            'total' => $paginator->total(),
            'data' => collect($paginator->items())->map(fn (Project $project) => $this->summary($project)),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    private function rules(bool $updating = false, ?Project $project = null): array
    {
        $presence = $updating ? 'sometimes' : 'required';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'description' => [$presence, 'string', 'max:5000'],
            'category' => [$presence, 'string', 'max:100'],
            'start_date' => [$presence, 'date_format:Y-m-d'],
            'end_date' => [$presence, 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => [$presence, Rule::in(['Not Started', 'In Progress', 'Completed', 'On Hold'])],
            'progress' => ['sometimes', 'integer', 'between:0,100'],
            'employee_ids' => ['sometimes', 'array'],
            'employee_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'employee')->where('status', '!=', 'Inactive'))],
            'files' => ['sometimes', 'array', 'max:10'],
            'files.*' => ['file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,txt,zip'],
        ];
    }

    private function normalizeEmployeeIds(Request $request): void
    {
        $ids = $request->input('employee_ids', $request->input('assigned_employee_ids'));
        if (is_string($ids)) {
            $decoded = json_decode($ids, true);
            $ids = is_array($decoded) ? $decoded : explode(',', $ids);
        }
        if ($ids !== null && ! is_array($ids)) {
            $ids = [$ids];
        }
        if (is_array($ids)) {
            $request->merge(['employee_ids' => array_values(array_unique(array_filter($ids, fn ($id) => $id !== null && $id !== '')))]);
        }
    }

    private function syncMembers(Project $project, array $employeeIds, int $assignedBy): void
    {
        $project->members()->syncWithPivotValues($employeeIds, ['assigned_by' => $assignedBy]);
    }

    private function storeFiles(Project $project, Request $request): void
    {
        foreach ($request->file('files', []) as $file) {
            $project->files()->create([
                'original_name' => $file->getClientOriginalName(),
                'path' => $file->store('project-files/'.$project->id, 'public'),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);
        }
    }

    private function record(Project $project, string $event, string $description, int $actorId): void
    {
        ProjectTimelineEvent::create([
            'project_id' => $project->id,
            'event' => $event,
            'description' => $description,
            'actor_id' => $actorId,
            'event_at' => now(),
        ]);
    }

    private function progress(array $data): int
    {
        if (($data['status'] ?? null) === 'Completed') {
            return 100;
        }

        return (int) ($data['progress'] ?? 0);
    }

    private function summary(Project $project): array
    {
        return [
            'id' => $project->id,
            'project_code' => $project->project_code,
            'lead_id' => $project->lead_id,
            'client_id' => $project->client_id,
            'name' => $project->name,
            'description' => $project->description,
            'deliverables' => $project->deliverables,
            'special_instructions' => $project->special_instructions,
            'category' => $project->category,
            'priority' => $project->priority,
            'start_date' => $project->start_date?->toDateString(),
            'end_date' => $project->end_date?->toDateString(),
            'working_days' => $project->working_days,
            'agreed_value' => $project->agreed_value,
            'status' => $project->status,
            'display_status' => $project->status === 'In Progress' ? 'Active' : $project->status,
            'progress' => $project->progress,
            'members_count' => $project->members_count ?? ($project->relationLoaded('members') ? $project->members->count() : 0),
            'files_count' => $project->files_count ?? ($project->relationLoaded('files') ? $project->files->count() : 0),
            'modules_count' => $project->modules_count ?? ($project->relationLoaded('modules') ? $project->modules->count() : 0),
            'team' => $project->members->map(fn (User $user) => $this->memberData($user))->values(),
            'created_at' => $project->created_at,
            'updated_at' => $project->updated_at,
        ];
    }

    private function details(Project $project): array
    {
        $project->load([
            'creator:id,name,email,role',
            'lead',
            'client',
            'projectManager:id,employee_id,name,email,designation,avatar,status',
            'members:id,employee_id,name,email,designation,avatar,status',
            'files.uploader:id,name,email',
            'modules.creator:id,name,email',
            'timelineEvents.actor:id,name,email',
            'tasks.module:id,project_id,title,status',
            'tasks.creator:id,name,email,avatar,role',
            'tasks.assignees:id,employee_id,name,email,avatar,role,designation',
            'tasks.subtasks',
        ]);
        $files = $project->files->map(fn ($file) => [
            'id' => $file->id,
            'name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size' => $file->size,
            'url' => url(Storage::disk('public')->url($file->path)),
            'uploaded_by' => $file->uploader,
            'created_at' => $file->created_at,
        ])->values();
        $report = $this->reportData($project);

        return [
            ...$this->summary($project),
            'created_by' => $project->creator,
            'lead' => $project->lead,
            'client' => $project->client,
            'project_manager' => $project->projectManager,
            'overview' => [
                'description' => $project->description,
                'start_date' => $project->start_date?->toDateString(),
                'end_date' => $project->end_date?->toDateString(),
                'deadline' => $project->end_date?->toDateString(),
                'duration_days' => ($project->start_date && $project->end_date) ? $project->start_date->diffInDays($project->end_date) + 1 : null,
                'status' => $project->status,
                'progress' => $project->progress,
                'status_track' => $this->statusTrack($project->status),
            ],
            'tasks' => $this->taskData($project),
            'time_allocation_summary' => $report['time_summary'],
            'module_progress' => $report['module_progress'],
            'task_status_breakdown' => $report['task_status'],
            'modules' => $project->modules->map(fn (ProjectModule $module) => [
                'id' => $module->id,
                'title' => $module->title,
                'status' => $module->status,
                'description' => $module->description,
                'tasks_count' => $module->tasks()->count(),
                'created_by' => $module->creator,
                'created_at' => $module->created_at,
                'updated_at' => $module->updated_at,
            ])->values(),
            'team' => $project->members->map(fn (User $user) => $this->memberData($user))->values(),
            'files' => $files,
            'timeline' => $project->timelineEvents->map(fn ($event) => [
                'id' => $event->id,
                'event' => $event->event,
                'description' => $event->description,
                'event_at' => $event->event_at,
                'actor' => $event->actor,
            ])->values(),
        ];
    }

    private function taskData(Project $project): array
    {
        $tasks = $project->tasks;

        return [
            'is_static' => false,
            'summary' => [
                'total' => $tasks->count(),
                'completed' => $tasks->where('status', 'Completed')->count(),
                'in_progress' => $tasks->where('status', 'In Progress')->count(),
                'testing' => $tasks->whereIn('status', ['In Review', 'Submitted For Testing'])->count(),
                'to_do' => $tasks->where('status', 'Pending')->count(),
                'on_hold' => $tasks->where('status', 'On Hold')->count(),
                'cancelled' => $tasks->where('status', 'Cancelled')->count(),
            ],
            'items' => $tasks->map(fn (Task $task) => [
                'id' => $task->id,
                'task_name' => $task->task_name,
                'description' => $task->description,
                'category' => $task->category,
                'priority' => $task->priority,
                'status' => $task->status,
                'start_date' => $task->start_date?->toDateString(),
                'due_date' => $task->due_date?->toDateString(),
                'completed_at' => $task->completed_at?->toIso8601String(),
                'estimated_hours' => $task->estimated_hours,
                'module' => $task->module,
                'logged_seconds' => $task->current_logged_seconds,
                'logged_time' => $task->formatted_logged_time,
                'is_timer_running' => $task->is_timer_running,
                'subtasks_total' => $task->subtasks->count(),
                'subtasks_completed' => $task->subtasks->where('is_completed', true)->count(),
                'creator' => $task->creator,
                'assignees' => $task->assignees,
                'created_at' => $task->created_at,
                'updated_at' => $task->updated_at,
            ])->values(),
        ];
    }

    private function reportData(Project $project): array
    {
        $tasks = $project->tasks;
        $modules = $project->modules;
        $estimated = round($tasks->sum(fn (Task $task) => $this->hours($task->estimated_hours)), 2);
        $actual = round($tasks->sum(fn (Task $task) => $task->current_logged_seconds) / 3600, 2);
        $moduleCounts = collect(['Completed', 'In Progress', 'Pending', 'On Hold'])
            ->mapWithKeys(fn ($status) => [$status => $modules->where('status', $status)->count()])->all();
        $taskTotal = max(1, $tasks->count());
        $taskStatuses = collect(['Completed', 'In Progress', 'Pending', 'On Hold', 'Cancelled'])
            ->mapWithKeys(function ($status) use ($tasks, $taskTotal) {
                $count = $tasks->where('status', $status)->count();

                return [$status => ['count' => $count, 'percentage' => round(($count / $taskTotal) * 100, 1)]];
            })->all();
        $overdue = $tasks->filter(fn (Task $task) => $task->status !== 'Completed' && $task->due_date?->isPast())->count();
        $taskStatuses['Overdue'] = ['count' => $overdue, 'percentage' => round(($overdue / $taskTotal) * 100, 1)];

        return [
            'project' => $this->summary($project),
            'time_summary' => [
                'estimated_hours' => $estimated,
                'actual_hours' => $actual,
                'remaining_hours' => max(0, round($estimated - $actual, 2)),
            ],
            'module_progress' => [
                'total' => $modules->count(),
                'completion_percentage' => $modules->count() ? round(($moduleCounts['Completed'] / $modules->count()) * 100, 1) : 0,
                'counts' => $moduleCounts,
            ],
            'task_status' => $taskStatuses,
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

    private function fileData(ProjectFile $file): array
    {
        $file->loadMissing('uploader:id,name,email');

        return [
            'id' => $file->id,
            'project_id' => $file->project_id,
            'name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'size' => $file->size,
            'url' => url(Storage::disk('public')->url($file->path)),
            'uploaded_by' => $file->uploader,
            'created_at' => $file->created_at,
            'updated_at' => $file->updated_at,
        ];
    }

    private function memberData(User $user): array
    {
        return [
            'id' => $user->id,
            'employee_id' => $user->employee_id,
            'name' => $user->name,
            'email' => $user->email,
            'designation' => $user->designation,
            'avatar' => $user->avatar,
            'status' => $user->status,
        ];
    }

    private function statusTrack(string $current): array
    {
        $order = ['Not Started', 'In Progress', 'Completed'];
        $currentIndex = array_search($current, $order, true);

        return collect($order)->map(fn ($status, $index) => [
            'status' => $status,
            'is_current' => $current === $status,
            'is_completed' => $current === 'Completed' || ($currentIndex !== false && $index < $currentIndex),
        ])->values()->all();
    }

    private function notFound(): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Project not found.'], 404);
    }

    private function validationError(array $errors): JsonResponse
    {
        return response()->json(['status' => false, 'message' => 'Validation error', 'errors' => $errors], 422);
    }
}
