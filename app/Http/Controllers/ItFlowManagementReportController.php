<?php

namespace App\Http\Controllers;

use App\Services\KpiSnapshotService;
use App\Services\ManagementReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ItFlowManagementReportController extends Controller
{
    public function page(Request $request): View
    {
        $actor = $request->user()->fresh();
        abort_unless($actor && $actor->is_active && $actor->canManageItflow(), 403);

        return app(ItFlowBoardController::class)($request);
    }

    public function report(Request $request, ManagementReportService $service): JsonResponse
    {
        return response()->json(['report' => $service->overview($request->all(), $request->user(), $request->attributes->get('itflow_workspace', 'it'))]);
    }

    public function details(Request $request, ManagementReportService $service): JsonResponse
    {
        return response()->json($service->details($request->all(), $request->user(), $request->attributes->get('itflow_workspace', 'it')));
    }

    public function meta(Request $request, ManagementReportService $service): JsonResponse
    {
        return response()->json($service->meta($request->query(), $request->user(), $request->attributes->get('itflow_workspace', 'it')));
    }

    public function store(Request $request, ManagementReportService $service, KpiSnapshotService $snapshots): JsonResponse
    {
        $actor = $request->user()->fresh();
        abort_unless($actor && $actor->is_active && $actor->canManageItflow(), 403);
        $workspace = $request->attributes->get('itflow_workspace', 'it');
        $input = $service->normalize($request->all(), $workspace);
        if (isset($input['snapshot_id'])) {
            throw ValidationException::withMessages(['snapshot_id' => 'A stored snapshot cannot be used to create a recalculated snapshot.']);
        }

        return response()->json(['snapshot' => $snapshots->create($input, $actor, $workspace)], 201);
    }
}
