<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $permissionIds = [];

            foreach ($this->permissionGroups() as $group) {
                foreach ($group['permissions'] as [$name, $slug, $description]) {
                    $permission = Permission::updateOrCreate(
                        ['module_slug' => $group['slug'], 'action' => $slug],
                        ['module' => $group['module'], 'name' => $name, 'description' => $description]
                    );
                    $permissionIds[] = $permission->id;
                }
            }

            Permission::whereNotIn('id', $permissionIds)->delete();

            $adminRole = Role::updateOrCreate(
                ['name' => 'Admin'],
                ['description' => 'Full system access', 'status' => true]
            );
            $adminRole->permissions()->sync($permissionIds);
        });
    }

    /** @return array<int, array{module: string, slug: string, permissions: array<int, array{string, string, string}>}> */
    private function permissionGroups(): array
    {
        return [
            ['module' => 'Profile & Documents', 'slug' => 'profile_documents', 'permissions' => [
                ['View Own Profile', 'view_profile_details', 'View own profile, contact details, address, and bank information'],
                ['Edit Own Profile', 'edit_profile_info', 'Edit own profile details, avatar, and personal info'],
                ['View Own Documents', 'view_documents', 'View own uploaded verification and onboarding documents'],
                ['Upload Personal Documents', 'upload_documents', 'Upload personal documents, KYC, and certificates'],
            ]],
            ['module' => 'Employee Management', 'slug' => 'employee_management', 'permissions' => [
                ['View Employee Directory', 'view_employee_directory', 'View general employee directory with basic contact details'],
                ['View My Team (Reportees)', 'view_my_team', 'View list and profiles of direct reportees and team members (for Managers/Team Leads)'],
                ['View All Employees (Detailed)', 'view_all_employees', 'Access full employee list with administrative and personal details (HR/Admin)'],
                ['Add New Employee', 'add_new_employee', 'Create and onboard new employees into the system'],
                ['Edit Employee Details', 'edit_employee_details', 'Modify employee employment details, department, designation, and reporting manager'],
                ['Delete / Deactivate Employee', 'delete_employee', 'Terminate or deactivate employee access'],
                ['View Salary Structure', 'view_salary_structure', 'View employee monthly/yearly compensation structures'],
                ['Edit Salary Structure', 'edit_salary_structure', 'Update employee salary components and compensation plans'],
            ]],
            ['module' => 'Attendance & Regularization', 'slug' => 'attendance_regularization', 'permissions' => [
                ['Check-In / Check-Out', 'check_in_check_out', 'Mark daily attendance punch-in and punch-out via geofence / selfie'],
                ['View Attendance History', 'view_attendance_history', 'View personal monthly attendance logs and working hours'],
                ['Request Regularization', 'request_regularization', 'Submit attendance correction or regularization request for missed punches'],
                ['View Team Attendance', 'view_team_attendance', 'Monitor daily check-in, presence, and logs of team members (Manager/TL)'],
                ['Approve / Reject Regularization', 'approve_regularization', 'Approve or reject regularization requests submitted by team members'],
                ['Manage All Attendance Records', 'manage_all_attendance', 'Manually add, override, or edit attendance for any employee (HR/Admin)'],
                ['Export Attendance', 'export_attendance', 'Export attendance sheets to Excel or PDF'],
            ]],
            ['module' => 'Shift Management', 'slug' => 'shift_management', 'permissions' => [
                ['View Shifts', 'view_shifts', 'View existing shifts, timings, and schedules'],
                ['Create Shift', 'create_shift', 'Create new shifts with custom timings, breaks, and overtime rules'],
                ['Edit Shift', 'edit_shift', 'Modify shift parameters, alternate off patterns, and grace times'],
                ['Assign Shift', 'assign_shift', 'Assign or reassign shifts to employees and departments'],
                ['Delete Shift', 'delete_shift', 'Delete inactive or unused shifts'],
            ]],
            ['module' => 'Leave Management', 'slug' => 'leave_management', 'permissions' => [
                ['View Leave Dashboard', 'view_leave_dashboard', 'View personal leave dashboard and holiday overview'],
                ['Apply for Leave', 'apply_for_leave', 'Submit paid, casual, medical, or unpaid leave applications'],
                ['Cancel Own Leave', 'cancel_leave', 'Cancel pending or approved future leave applications'],
                ['View Leave Balance', 'view_leave_balance', 'Check available and utilized leave balances'],
                ['View Team Leave Requests', 'view_team_leaves', 'View leave requests submitted by direct reportees (Manager/TL)'],
                ['Approve / Reject Leave', 'approve_reject_leave', 'Approve or reject leave applications for team members'],
                ['All Employees Requests', 'all_employees_requests', 'View and manage all leave requests across the company (HR/Admin)'],
                ['Manage Leave Policy', 'manage_leave_policy', 'Configure leave types, yearly quotas, carry-forward, and policies'],
            ]],
            ['module' => 'Tasks & Projects', 'slug' => 'tasks_projects', 'permissions' => [
                ['View Tasks', 'view_tasks', 'View assigned or project tasks'],
                ['Create Task', 'create_task', 'Create new tasks with deadlines and priorities'],
                ['Edit Task', 'edit_task', 'Update task details, status, and descriptions'],
                ['Delete Task', 'delete_task', 'Remove tasks permanently'],
                ['Assign Task', 'assign_task', 'Delegate tasks to team members'],
                ['Daily Task Update', 'daily_task_update', 'Post daily task progress, blockers, and work logs'],
                ['View Projects', 'view_projects', 'View list of active and completed company projects'],
                ['Create / Manage Projects', 'manage_projects', 'Create, edit, or archive client and internal projects'],
            ]],
            ['module' => 'Departments & Designations', 'slug' => 'departments_designations', 'permissions' => [
                ['View Departments', 'view_departments', 'View department directory and member counts'],
                ['Manage Departments', 'manage_departments', 'Create, update, or remove company departments'],
                ['View Designations', 'view_designations', 'View job roles and designations list'],
                ['Manage Designations', 'manage_designations', 'Create, update, or remove designations'],
            ]],
            ['module' => 'Payroll & Salary', 'slug' => 'payroll_salary', 'permissions' => [
                ['View Own Salary', 'view_my_salary', 'View personal salary details, breakdown, and monthly slips'],
                ['Download Payslip', 'download_payslip', 'Download monthly payslip in PDF format'],
                ['Manage Company Payroll', 'manage_company_payroll', 'Access company payroll overview, salary structures, and deductions'],
                ['Process Monthly Payroll', 'process_monthly_payroll', 'Calculate attendance-based deductions and generate company payroll'],
            ]],
            ['module' => 'Clients & Leads (CRM)', 'slug' => 'clients_leads_crm', 'permissions' => [
                ['View Leads', 'view_leads', 'View leads pipeline and inquiry records'],
                ['Add / Edit Lead', 'manage_leads', 'Create new leads and update contact / requirement info'],
                ['Delete Lead', 'delete_lead', 'Delete leads from pipeline'],
                ['Assign Sales Team', 'assign_sales_team', 'Assign leads to specific sales executives'],
                ['Update Lead Status', 'update_lead_status', 'Move leads across pipeline stages (New, Contacted, Proposal, Won, Lost)'],
                ['View Clients', 'view_clients', 'Access active client directory'],
                ['Create / Edit Client', 'manage_clients', 'Add new clients and update client accounts'],
                ['Delete Client', 'delete_client', 'Remove client accounts'],
            ]],
            ['module' => 'Meetings & Follow-ups', 'slug' => 'meetings_follow_ups', 'permissions' => [
                ['View Meetings', 'view_meetings', 'View scheduled meetings and follow-up timeline'],
                ['Schedule Meeting', 'schedule_meeting', 'Set up meetings with clients or internal team'],
                ['Edit / Reschedule Meeting', 'edit_reschedule_meeting', 'Change meeting timing, location, or participants'],
                ['Add Meeting Notes', 'add_meeting_notes', 'Log meeting summary, client remarks, and next action points'],
            ]],
            ['module' => 'Assets Management', 'slug' => 'assets_management', 'permissions' => [
                ['View Own Assigned Assets', 'view_my_assets', 'View company assets currently assigned to self (laptop, phone, etc.)'],
                ['View Company Assets', 'view_assets', 'View company-wide asset inventory and availability'],
                ['Add / Edit Asset', 'manage_assets', 'Register new assets and update serial numbers or specs'],
                ['Assign Asset to Staff', 'assign_asset_to_staff', 'Allocate company hardware or tools to employees'],
                ['Accept Asset Return', 'accept_asset_return', 'Inspect and mark returned assets back into inventory'],
            ]],
            ['module' => 'Holidays & Announcements', 'slug' => 'holidays_announcements', 'permissions' => [
                ['View Holiday Calendar', 'view_holidays', 'View declared public and optional company holidays'],
                ['Manage Company Holidays', 'manage_holidays', 'Add, modify, or remove official holidays'],
                ['View Announcements', 'view_announcements', 'Read company broadcasts, policy updates, and notices'],
                ['Post / Manage Announcements', 'manage_announcements', 'Publish and broadcast announcements to staff'],
            ]],
            ['module' => 'Reports & Analytics', 'slug' => 'reports_analytics', 'permissions' => [
                ['View Attendance Reports', 'view_attendance_reports', 'Access late-mark, overtime, absenteeism, and daily attendance statistics'],
                ['View Leave Reports', 'view_leave_reports', 'Access department-wise leave balance and trend analytics'],
                ['View Payroll Reports', 'view_payroll_reports', 'Access monthly salary disbursements and deduction reports'],
                ['Export Analytics & Reports', 'export_reports', 'Download analytical reports to Excel / CSV / PDF'],
            ]],
            ['module' => 'Documents & Policies', 'slug' => 'documents_policies', 'permissions' => [
                ['Browse Document Folders', 'browse_document_folders', 'Browse shared company resources, templates, and pitch decks'],
                ['Upload Documents', 'upload_documents', 'Upload files into shared folders'],
                ['Delete Documents', 'delete_documents', 'Delete shared folder files'],
                ['Read Compliance Policies', 'read_compliance_policies', 'Read POSH, Code of Conduct, NDA, and HR policies'],
                ['Manage Compliance Policies', 'manage_compliance_policies', 'Upload and update company compliance handbooks'],
            ]],
            ['module' => 'Roles & Permissions (RBAC)', 'slug' => 'roles_permissions_rbac', 'permissions' => [
                ['View Roles List', 'view_roles_list', 'View existing roles and assigned permission counts'],
                ['Create New Role', 'create_new_role', 'Define new system roles and select applicable permissions'],
                ['Edit Role Permissions', 'edit_role_permissions', 'Modify permissions matrix for any role'],
                ['Delete Role', 'delete_role', 'Remove obsolete roles'],
                ['Assign User Roles', 'assign_user_roles', 'Assign or switch user roles for employees'],
            ]],
        ];
    }
}
