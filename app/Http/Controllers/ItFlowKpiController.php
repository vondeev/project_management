<?php

namespace App\Http\Controllers;

use App\Services\KpiSnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItFlowKpiController extends Controller
{
    public function report(Request $request, KpiSnapshotService $service): JsonResponse
    {
        return response()->json(['report' => $service->report($request->all(), $request->user(), $request->attributes->get('itflow_workspace', 'it'))]);
    }

    public function store(Request $request, KpiSnapshotService $service): JsonResponse
    {
        return response()->json(['snapshot' => $service->create($request->all(), $request->user(), $request->attributes->get('itflow_workspace', 'it'))], 201);
    }

    public function show(Request $request, int $snapshot, KpiSnapshotService $service): JsonResponse
    {
        return response()->json(['snapshot' => $service->show($snapshot, $request->user(), $request->attributes->get('itflow_workspace', 'it'))]);
    }

    public function details(Request $request, int $snapshot, KpiSnapshotService $service): JsonResponse
    {
        return response()->json($service->details($snapshot, $request->query(), $request->user(), $request->attributes->get('itflow_workspace', 'it')));
    }
}
