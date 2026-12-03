<?php

namespace App\Http\Controllers;

use App\Services\UatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItFlowUatController extends Controller
{
    public function __construct(private readonly UatService $uat) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->uat->listing($request->all(), $request->user()));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['session' => $this->uat->saveSession(null, $request->all(), $request->user())], 201);
    }

    public function show(Request $request, int $uat): JsonResponse
    {
        return response()->json(['session' => $this->uat->detail($uat, $request->user())]);
    }

    public function update(Request $request, int $uat): JsonResponse
    {
        return response()->json(['session' => $this->uat->saveSession($uat, $request->all(), $request->user())]);
    }

    public function destroy(Request $request, int $uat): JsonResponse
    {
        $data = $request->validate(['change_reason' => ['required', 'string']]);
        $this->uat->archiveSession($uat, $request->user(), $data['change_reason']);

        return response()->json(['session' => $this->uat->detail($uat, $request->user())]);
    }

    public function signOff(Request $request, int $uat): JsonResponse
    {
        return response()->json(['session' => $this->uat->signOff($uat, $request->all(), $request->user())]);
    }

    public function storeCase(Request $request, int $uat): JsonResponse
    {
        return response()->json(['session' => $this->uat->saveCase($uat, null, $request->all(), $request->user())], 201);
    }

    public function updateCase(Request $request, int $uat, int $case): JsonResponse
    {
        return response()->json(['session' => $this->uat->saveCase($uat, $case, $request->all(), $request->user())]);
    }

    public function destroyCase(Request $request, int $uat, int $case): JsonResponse
    {
        $data = $request->validate(['change_reason' => ['required', 'string']]);
        $this->uat->archiveCase($uat, $case, $request->user(), $data['change_reason']);

        return response()->json(['session' => $this->uat->detail($uat, $request->user())]);
    }

    public function recordResult(Request $request, int $uat, int $case): JsonResponse
    {
        return response()->json(['session' => $this->uat->recordResult($uat, $case, $request->all(), $request->user())]);
    }
}
