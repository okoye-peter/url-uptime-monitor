<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMonitorRequest;
use App\Http\Resources\MonitorResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class MonitorController extends Controller
{
    public function index(): JsonResponse
    {
        $monitors = Auth::user()->monitors;

        return MonitorResource::collection($monitors)->response();
    }

    public function store(StoreMonitorRequest $request): JsonResponse
    {
        $monitor = Auth::user()->monitors()->create([
            'url' => $request->validated('url'),
            'check_interval' => $request->validated('check_interval', 5),
            'threshold' => $request->validated('threshold', 3),
        ]);

        return (new MonitorResource($monitor))
            ->response()
            ->setStatusCode(201);
    }
}
