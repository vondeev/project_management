<?php

namespace App\Http\Controllers;

use App\Services\UatService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ItFlowUatEvidenceController extends Controller
{
    public function store(Request $request, int $uat, UatService $service): JsonResponse
    {
        $workspace = $request->attributes->get('itflow_workspace');
        abort_unless(in_array($workspace, ['it', 'finance'], true) && $request->user()?->belongsToWorkspace($workspace), 403);
        $data = $request->validate([
            'evidence_file' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,txt', 'max:10240'],
            'case_id' => ['nullable', 'integer', 'exists:uat_cases,id'],
        ]);
        $file = $request->file('evidence_file');
        $extensions = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'text/plain' => 'txt'];
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        if (! isset($extensions[$mime]) || ! in_array(strtolower($file->getClientOriginalExtension()), [$extensions[$mime], $mime === 'image/jpeg' ? 'jpeg' : $extensions[$mime]], true)) {
            throw ValidationException::withMessages(['evidence_file' => 'Unsupported evidence content.']);
        }
        $path = null;
        try {
            $id = DB::transaction(function () use ($request, $uat, $service, $data, $file, $mime, $extensions, &$path): int {
                $session = $service->visibleQuery($request->user(), true)->where('uat_sessions.id', $uat)->lockForUpdate()->first();
                abort_unless($session, 404);
                $service->detail($uat, $request->user());
                abort_if($session->archived_at || in_array($session->status, ['approved', 'cancelled'], true), 409);
                if (! empty($data['case_id'])) {
                    $service->assertExecutableCase($uat, (int) $data['case_id'], $request->user());
                } else {
                    abort_unless($service->canManage($session, $request->user()), 403);
                }
                $path = $file->storeAs((string) $uat, Str::uuid().'.'.$extensions[$mime], 'uat_evidence');

                return DB::table('uat_evidence')->insertGetId([
                    'uat_id' => $uat, 'case_id' => $data['case_id'] ?? null, 'uploaded_by' => $request->user()->id,
                    'disk' => 'uat_evidence', 'path' => $path, 'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255),
                    'mime' => $mime, 'size' => $file->getSize(), 'created_at' => CarbonImmutable::now('UTC'),
                ]);
            });
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('uat_evidence')->delete($path);
            }
            throw $exception;
        }
        $metadata = DB::table('uat_evidence')->where('id', $id)->where('uat_id', $uat)->first(['id', 'case_id', 'original_name', 'mime', 'size']);
        $metadata->download_url = url(($workspace === 'finance' ? '/finance' : '').'/board/api/uat-evidence/'.$id);

        return response()->json(['evidence' => $metadata], 201);
    }

    public function download(Request $request, int $evidence, UatService $service): StreamedResponse
    {
        $workspace = $request->attributes->get('itflow_workspace');
        abort_unless(in_array($workspace, ['it', 'finance'], true) && $request->user()?->belongsToWorkspace($workspace), 403);
        $file = DB::table('uat_evidence')->join('uat_sessions', 'uat_sessions.id', '=', 'uat_evidence.uat_id')
            ->join('projects', 'projects.id', '=', 'uat_sessions.project_id')
            ->where('uat_evidence.id', $evidence)->where('projects.workspace', $workspace)->first('uat_evidence.*');
        abort_unless($file, 404);
        $service->detail((int) $file->uat_id, $request->user());
        abort_unless($file->case_id === null || DB::table('uat_cases')->where('id', $file->case_id)->where('uat_id', $file->uat_id)->exists(), 404);
        abort_unless($file->disk === 'uat_evidence' && preg_match('/^'.preg_quote((string) $file->uat_id, '/').'\/[a-f0-9-]+\.(pdf|png|jpg|txt)$/', $file->path), 404);
        abort_unless(Storage::disk('uat_evidence')->exists($file->path), 404);

        return Storage::disk('uat_evidence')->download($file->path, $file->original_name, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
