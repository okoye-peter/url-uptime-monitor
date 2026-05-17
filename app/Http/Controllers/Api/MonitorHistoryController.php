<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MonitorCheckResource;
use App\Models\Monitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class MonitorHistoryController extends Controller
{
    public function index(Request $request, Monitor $monitor): JsonResponse
    {
        if ($monitor->user_id !== Auth::id()) {
            return response()->json(['message' => 'Monitor not found.'], 404);
        }

        $perPage = min($request->integer('per_page', 15), 100);
        $page = $request->integer('page', 1);

        $checks = $monitor->checks()
            ->orderBy('checked_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'data' => MonitorCheckResource::collection($checks->items()),
            'meta' => [
                'current_page' => $checks->currentPage(),
                'per_page' => $checks->perPage(),
                'total' => $checks->total(),
            ],
        ]);
    }
}
