# Project, Module and Task APIs — Postman-ready cURL

Base URL: `https://attendance.digiemperor.com`

All APIs below use the logged-in Sanctum access token. There is no admin-role or manager-role middleware on these project APIs. Replace `YOUR_ACCESS_TOKEN`, IDs, and local file paths with real values.

## 0. Login and obtain the access token

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/login' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--data-raw '{
  "email": "admin@example.com",
  "password": "your-password"
}'
```

Copy `access_token` from the response.

## 1. Project list

`status` supports `all`, `Active`, `Not Started`, `In Progress`, `Completed`, and `On Hold`.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects?status=all&per_page=15' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 2. Search projects

Search matches project code, name, description, and category.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/search?query=E-Commerce&per_page=15' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 3. Create project

The server automatically generates `project_code` (for example, `PRJ-001`) and stores the logged-in user's ID as `created_by`. `employee_ids[]` values must be real active employee user IDs. Each optional file can be up to 10 MB.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--form 'name=E-Commerce Mobile App' \
--form 'description=Build and maintain the E-Commerce application for Android and iOS.' \
--form 'category=Mobile App' \
--form 'start_date=2026-12-10' \
--form 'end_date=2027-01-09' \
--form 'status=In Progress' \
--form 'progress=0' \
--form 'employee_ids[]=2' \
--form 'employee_ids[]=3' \
--form 'files[]=@"C:/Users/YourName/Documents/project-brief.pdf"'
```

To create without a file, remove the `files[]` line.

## 4. Get project by ID with complete dashboard details

The response includes overview, duration/deadline, team, modules, tasks, time allocation, module progress, task status breakdown, files, and activity timeline.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 5. Create task inside a project

`module_id` must belong to the project in the URL. `employee_id` is the assigned employee user ID. You may instead send `employee_ids` as an array when assigning multiple employees.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/tasks' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--data-raw '{
  "task_title": "Payment Gateway Webhook Integration",
  "module_id": 1,
  "employee_id": 2,
  "allocated_time": 8,
  "priority": "Medium",
  "status": "Pending",
  "start_date": "2026-12-11",
  "due_date": "2026-12-20",
  "description": "Implement, test, and document payment gateway webhooks."
}'
```

## 6. Create module inside a project

Valid module statuses: `Pending`, `In Progress`, `Completed`, and `On Hold`.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/modules' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--data-raw '{
  "title": "User Authentication",
  "status": "In Progress",
  "description": "Login, registration, password recovery, and authorization requirements."
}'
```

## 7. View project report and obtain the PDF link

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/report' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

The JSON response contains `data.pdf_download_url`. The direct PDF download request is:

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/report/pdf' \
--header 'Accept: application/pdf' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--output 'project-1-report.pdf'
```

## 8. Upload a project file

Supported file extensions: JPG, JPEG, PNG, WebP, PDF, DOC, DOCX, XLS, XLSX, CSV, TXT, and ZIP. Maximum size: 10 MB.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/files' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--form 'file_name=Project SRS Specification v2' \
--form 'file=@"C:/Users/YourName/Documents/Project_SRS_Specification_v2.pdf"'
```

## 9. Get project file by ID

Here, `1` is the project ID and `10` is the project-file ID. The response contains the public file URL in `data.url`.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/files/10' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 10. Delete project file

```bash
curl --location --request DELETE 'https://attendance.digiemperor.com/api/admin/projects/1/files/10' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 11. Project handover audit log

Returns all task handovers for tasks belonging to this project, including source user, destination user, actor, reason, and timestamp.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/handovers' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 12. View project timeline

Returns project dates/progress, module milestones, and activity logs (including task handovers).

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1/timeline' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN'
```

## 13. Update project

Only send fields that must change. If `employee_ids` is supplied, it replaces the project's current team assignment list.

```bash
curl --location --request PATCH 'https://attendance.digiemperor.com/api/admin/projects/1' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--data-raw '{
  "name": "E-Commerce Mobile App v2",
  "description": "Updated project scope for Android and iOS delivery.",
  "category": "Mobile App",
  "start_date": "2026-12-10",
  "end_date": "2027-01-20",
  "status": "On Hold",
  "progress": 20,
  "employee_ids": [2, 3, 4]
}'
```

For an update that also uploads files, use the multipart-compatible POST alias:

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/projects/1' \
--header 'Accept: application/json' \
--header 'Authorization: Bearer YOUR_ACCESS_TOKEN' \
--form 'status=In Progress' \
--form 'progress=45' \
--form 'files[]=@"C:/Users/YourName/Documents/project-progress.pdf"'
```

## Deployment commands

```bash
php artisan migrate --force
php artisan storage:link
php artisan optimize:clear
```
