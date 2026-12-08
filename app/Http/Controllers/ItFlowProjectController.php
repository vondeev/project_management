<?php

namespace App\Http\Controllers;

use App\Services\ProjectPlanningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItFlowProjectController extends Controller
{
    public function showProject(Request $request, int $project, ProjectPlanningService $planning): JsonResponse
    {
        return response()->json($planning->detail('projects', $project, $request->user()));
    }

    public function updateProject(Request $request, int $project, ProjectPlanningService $planning): JsonResponse
    {
        abort_unless($request->user()->canManageItflow(), 403);
        $planning->save('projects', $project, $request->validate($planning->rules()), $request->user());

        return response()->json($planning->detail('projects', $project, $request->user()));
    }

    public function showSubProject(Request $request, int $subProject, ProjectPlanningService $planning): JsonResponse
    {
        return response()->json($planning->detail('sub_projects', $subProject, $request->user()));
    }

    public function updateSubProject(Request $request, int $subProject, ProjectPlanningService $planning): JsonResponse
    {
        abort_unless($request->user()->canManageItflow(), 403);
        $planning->save('sub_projects', $subProject, $request->validate($planning->rules()), $request->user());

        return response()->json($planning->detail('sub_projects', $subProject, $request->user()));
    }
}
