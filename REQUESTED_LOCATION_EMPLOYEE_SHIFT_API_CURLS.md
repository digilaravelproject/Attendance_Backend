# Requested API changes - copy-ready cURL

Replace `YOUR_BEARER_TOKEN` and IDs such as `COUNTRY_ID`, `STATE_ID`, and `CITY_ID` with values returned by the listing APIs.

## 1. Create designation (no `hierarchy_level`)

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/designations' \
  --header 'Content-Type: application/json' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --data-raw '{
    "name": "Flutter Developer",
    "skills": ["Flutter", "Dart"]
  }'
```

## 2. Create role (no `department`)

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/roles' \
  --header 'Content-Type: application/json' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --data-raw '{
    "name": "Mobile Developer",
    "description": "Builds mobile applications",
    "status": true,
    "permission_ids": [33, 34, 35, 36, 37, 38, 39, 40, 41, 42]
  }'
```

## 3. Location APIs

### Get countries

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/countries?per_page=100' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

### Get states for a country

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/states?country_id=COUNTRY_ID&per_page=100' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

### Get cities for a state

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/cities?state_id=STATE_ID&per_page=500' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

All three endpoints also support `search`, `page`, and `per_page` (maximum 500).

## 4. Create employee with location IDs and label

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employees' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --form 'name=Test Employee' \
  --form 'employee_id=EMP-2026-004' \
  --form 'gender=Male' \
  --form 'date_of_birth=1996-05-15' \
  --form 'mobile_number=9876543210' \
  --form 'email=test.employee@example.com' \
  --form 'emergency_contact=9876543211' \
  --form 'address=Pune, Maharashtra, India' \
  --form 'designation_id=DESIGNATION_ID' \
  --form 'date_of_joining=2026-11-23' \
  --form 'monthly_salary=50000' \
  --form 'skills[0]=Flutter' \
  --form 'skills[1]=Dart' \
  --form 'country_id=COUNTRY_ID' \
  --form 'state_id=STATE_ID' \
  --form 'city_id=CITY_ID' \
  --form 'label=Junior'
```

The create, list, search, show, and update employee responses include `country_id`, `state_id`, `city_id`, `country`, `state`, `city`, `location`, and `label`.

### Get employees

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employees' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

### Get one employee

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/employees/EMPLOYEE_DATABASE_ID' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

## 5. Create shift with breaks and alternate off

Use `1st_3rd` or `2nd_4th` for `alternate_off_pattern`.

```bash
curl --location 'https://attendance.digiemperor.com/api/admin/shifts' \
  --header 'Content-Type: application/json' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --data-raw '{
    "name": "General Shift",
    "code": "GENERAL",
    "shift_type": "Fixed Shift",
    "start_time": "09:00 AM",
    "end_time": "06:00 PM",
    "cross_midnight": false,
    "breaks_enabled": true,
    "breaks": [
      {
        "name": "Lunch Break",
        "type": "Paid",
        "start_time": "01:00 PM",
        "end_time": "02:00 PM"
      }
    ],
    "working_days": [
      {"day": "Monday", "enabled": true, "start_time": "09:00 AM", "end_time": "06:00 PM"},
      {"day": "Tuesday", "enabled": true, "start_time": "09:00 AM", "end_time": "06:00 PM"},
      {"day": "Wednesday", "enabled": true, "start_time": "09:00 AM", "end_time": "06:00 PM"},
      {"day": "Thursday", "enabled": true, "start_time": "09:00 AM", "end_time": "06:00 PM"},
      {"day": "Friday", "enabled": true, "start_time": "09:00 AM", "end_time": "06:00 PM"},
      {"day": "Saturday", "enabled": true, "start_time": "09:00 AM", "end_time": "06:00 PM"},
      {"day": "Sunday", "enabled": false, "start_time": null, "end_time": null}
    ],
    "alternate_off_enabled": true,
    "alternate_off_day": "Saturday",
    "alternate_off_pattern": "2nd_4th",
    "status": "Active"
  }'
```

The response includes the normalized break duration and an `alternate_off` object with the selected day, pattern label, and `today_is_off` calculation.

## Deployment commands

```bash
php artisan migrate --force
php artisan db:seed --class=LocationSeeder --force
```

The location seeder imports every page from `https://lgd-json-api.vercel.app/api/states` and `/api/cities` and can be safely rerun because it updates records by LGD code.
