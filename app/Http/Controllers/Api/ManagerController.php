<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManagerController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = User::query()
            ->where(fn (Builder $query) => $query
                ->whereHas('roles', fn (Builder $role) => $role->where('name', 'like', '%manager%'))
                ->orWhereHas('designationDetails', fn (Builder $designation) => $designation->where('name', 'like', '%manager%'))
                ->orWhere('designation', 'like', '%manager%')
                ->orWhereHas('directReports'))
            ->where(fn (Builder $query) => $query->whereNull('status')->orWhereRaw('LOWER(status) = ?', ['active']));
        $search = trim((string) ($validated['search'] ?? $validated['q'] ?? ''));
        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $query) => $query->where('name', 'like', $term)
                ->orWhere('employee_id', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhere('mobile_number', 'like', $term));
        }
        $managers = $query
            ->with(['designationDetails:id,name', 'departmentDetails:id,name'])
            ->withCount(['managedProjects', 'directReports'])
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 20, [
                'id', 'employee_id', 'name', 'email', 'mobile_number', 'department', 'department_id',
                'designation', 'designation_id', 'avatar', 'status',
            ]);

        return response()->json([
            'status' => true,
            'message' => 'Managers retrieved successfully.',
            'total' => $managers->total(),
            'data' => $managers->items(),
            'pagination' => [
                'current_page' => $managers->currentPage(),
                'last_page' => $managers->lastPage(),
                'per_page' => $managers->perPage(),
                'total' => $managers->total(),
                'from' => $managers->firstItem(),
                'to' => $managers->lastItem(),
            ],
        ]);
    }
}
