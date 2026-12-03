<?php

namespace App\Http\Controllers;

use App\Services\MilestoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ItFlowMilestoneController extends Controller
{
    public function index(Request $request, MilestoneService $service): JsonResponse
    {
        return response()->json($service->listing($request->query(), $request->user()));
    }

    public function store(Request $request, MilestoneService $service): JsonResponse
    {
        return response()->json(['milestone' => $service->save(null, $request->all(), $request->user())], 201);
    }

    public function show(Request $request, int $milestone, MilestoneService $service): JsonResponse
    {
        return response()->json(['milestone' => $service->detail($milestone, $request->user())]);
    }

    public function update(Request $request, int $milestone, MilestoneService $service): JsonResponse
    {
        return response()->json(['milestone' => $service->save($milestone, $request->all(), $request->user())]);
    }

    public function approve(Request $request, int $milestone, MilestoneService $service): JsonResponse
    {
        return response()->json(['milestone' => $service->approve($milestone, $request->user())]);
    }

    public function destroy(Request $request, int $milestone, MilestoneService $service): Response
    {
        $values = $request->validate(['change_reason' => ['required', 'string']]);
        $service->archive($milestone, $request->user(), $values['change_reason']);

        return response()->noContent();
    }
}
