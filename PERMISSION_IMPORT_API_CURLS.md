# Permission import and retrieval APIs

## JSON file format

The supplied `app_permissions_master.json` format is supported directly. Every import completely replaces the
current permissions and removes existing role-permission assignments.

```json
[
  {
    "module": "Employee Management",
    "module_slug": "employee_management",
    "description": "Employee directory and onboarding.",
    "permissions": [
      {
        "id": 1,
        "name": "View Employees",
        "slug": "view_employees",
        "description": "View the employee directory"
      },
      {
        "id": 2,
        "name": "Create Employee",
        "slug": "create_employee",
        "description": "Create and onboard employees"
      }
    ]
  }
]
```

Uploaded `id` values are ignored. Permissions are inserted in file order and
renumbered from `1`. The grouped `{"modules": [...]}` GET response is also accepted.

## 1. Log in and obtain an admin token

```powershell
curl.exe --location 'http://127.0.0.1:8000/api/admin/login' `
  --header 'Accept: application/json' `
  --header 'Content-Type: application/json' `
  --data-raw '{
    "email": "admin@example.com",
    "password": "your-password"
  }'
```

Copy the token from the login response and replace `<ADMIN_TOKEN>` below.

## 2. Replace permissions by uploading the JSON file

```powershell
curl.exe --location 'http://127.0.0.1:8000/api/admin/permissions/import' `
  --header 'Accept: application/json' `
  --header 'Authorization: Bearer <ADMIN_TOKEN>' `
  --form 'file=@"C:\Users\Darshan Kondekar\OneDrive\Pictures\Screenshots 1\AstaEngineering\NewFlow\app_permissions_master.json";type=application/json'
```

Successful response (`201 Created`):

```json
{
  "status": true,
  "message": "Permissions imported successfully.",
  "imported_permissions": 83,
  "total_categories": 15,
  "first_permission_id": 1,
  "last_permission_id": 83
}
```

## 3. Get all permissions

This lookup is public in the current API, so it does not require a token.

```powershell
curl.exe --location --request GET 'http://127.0.0.1:8000/api/admin/permissions' `
  --header 'Accept: application/json'
```

To return assignment status for a role, add its ID:

```powershell
curl.exe --location --request GET 'http://127.0.0.1:8000/api/admin/permissions?role_id=1' `
  --header 'Accept: application/json'
```
