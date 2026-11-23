<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Country;
use App\Models\State;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function countries(Request $request): JsonResponse
    {
        return $this->listing(Country::query(), $request, 'Countries retrieved successfully.');
    }

    public function states(Request $request): JsonResponse
    {
        $query = State::query()->with('country:id,name,code');
        if ($request->filled('country_id')) {
            $query->where('country_id', $request->integer('country_id'));
        }

        return $this->listing($query, $request, 'States retrieved successfully.');
    }

    public function cities(Request $request): JsonResponse
    {
        $query = City::query()->with('state:id,country_id,name,lgd_code');
        if ($request->filled('state_id')) {
            $query->where('state_id', $request->integer('state_id'));
        }

        return $this->listing($query, $request, 'Cities retrieved successfully.');
    }

    private function listing(Builder $query, Request $request, string $message): JsonResponse
    {
        $search = trim((string) $request->input('search', $request->input('query', '')));
        if ($search !== '') {
            $query->where('name', 'like', "%{$search}%");
        }

        $perPage = min(max($request->integer('per_page', 100), 1), 500);
        $items = $query->orderBy('name')->paginate($perPage);

        return response()->json([
            'status' => true,
            'message' => $message,
            'total' => $items->total(),
            'current_page' => $items->currentPage(),
            'last_page' => $items->lastPage(),
            'per_page' => $items->perPage(),
            'data' => $items->items(),
        ]);
    }
}
