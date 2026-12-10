# Employee Project and Task APIs — Postman-ready cURL

Base URL: `https://attendance.digiemperor.com`

These APIs require a valid Sanctum bearer token, but they do **not** use an employee-only role middleware. Project and task visibility is calculated from the logged-in token's project membership, project-manager assignment, and task assignments.

Replace `YOUR_ACCESS_TOKEN`, project/task/user IDs, and local attachment paths with real values.

## 0. Login and obtain an access token

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/login' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--data-raw '{
  "email": "employee@example.com",
  "password": "your-password"
}'
```

Copy the `access_token` value from the response and use it below.

## Admin project deletion — delete the project and all related data

This deletes the project, team assignments, modules, tasks, task assignees, subtasks, comments, timers, attachments, handovers, project files, timeline entries, and their locally stored files.

```bash
curl --location --request DELETE 'https://attendance.digiemperor.com/api/admin/projects/1' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 1. Get assigned projects

Supports `status=all`, `Active`, `Not Started`, `In Progress`, `Completed`, or `On Hold`. The response also includes task overview totals and project-tab counts.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects?status=Active&search=&per_page=15' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 2. Get assigned project by ID

Returns project dates, duration, progress, module/task totals, the logged-in user's progress, assigned modules, documents, and quick-access counts.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 3. Get project timeline

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/timeline' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 4. Get project handovers

Returns handovers for this project's tasks where the logged-in user is the source user, destination user, or handover actor.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/handovers' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 5. View all assigned tasks in a project

`status` supports `all`, `Pending`, `In Progress`, `On Hold`, `Completed`, `In Review`, `Submitted For Testing`, and `Cancelled`. `module_id` and `search` are optional.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks?status=all&per_page=15' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

Example with filters:

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks?status=In%20Progress&module_id=2&search=API&per_page=15' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 6. Get assigned task by ID

Here, `1` is the project ID and `10` is the task ID. The response includes timer information, allocated/logged/remaining hours, module, project, subtasks, attachments, time logs, handovers, and eligible project colleagues.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks/10' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 7. Start task/work timer

Starting a task changes its status to `In Progress` and starts its timer. Repeating the request while the timer is already running is safe.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks/10/start' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--data-raw '{
  "note": "Starting work on API integration."
}'
```

## 8. Mark task completed

If the timer is running, it is stopped and its elapsed time is saved before the task is completed.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks/10/complete' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--data-raw '{
  "remarks": "API integration and error handling completed."
}'
```

## 9. Handover task to a colleague

`to_user_id` must be a different active member of the same project. The logged-in user is automatically used as the source user and handover actor. The attachment is optional and can be up to 10 MB.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks/10/handover' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--form 'to_user_id=25' \
--form 'reason=Workload balance' \
--form 'notes=I am handling another high-priority task. Please continue this API integration.' \
--form 'progress_percentage=50' \
--form 'attachment=@"C:/Users/YourName/Documents/handover-notes.pdf"'
```

Without an attachment:

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employee/projects/1/tasks/10/handover' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--data-raw '{
  "to_user_id": 25,
  "reason": "Workload balance",
  "notes": "Please continue from the current implementation.",
  "progress_percentage": 50
}'
```

## Deployment commands

```bash
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
```
