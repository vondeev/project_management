<?php

namespace App\Http\Controllers;

use App\Exports\ManagementReportExport;
use App\Services\ManagementReportService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ItFlowManagementExportController extends Controller
{
    public function export(Request $request, ManagementReportService $reports): BinaryFileResponse
    {
        abort_unless($request->user(), 403);
        // fullReport freshly authorizes the actor and resolves snapshot_id without recalculation.
        $report = $reports->fullReport($request->all(), $request->user(), $request->attributes->get('itflow_workspace', 'it'));
        abort_unless(extension_loaded('zip'), 503, 'The PHP zip extension is required to download Excel reports.');

        return Excel::download(new ManagementReportExport($report), 'ITFlow_Management_Report.xlsx');
    }
}
