<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Support\BoardDateRange;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ItFlowExportController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()->canExportItflow(), 403);
        $data = $request->validate([
            'period' => ['nullable', Rule::in(['1d', '7d', '30d', 'all', 'custom'])],
            'project' => ['nullable', Rule::exists('projects', 'prefix')->where('workspace', $request->attributes->get('itflow_workspace', 'it'))],
            'pic' => ['nullable', 'integer', Rule::exists('workspace_memberships', 'user_id')->where('workspace', $request->attributes->get('itflow_workspace', 'it'))],
            'preview' => ['nullable', 'boolean'],
        ]);
        $period = $data['period'] ?? '7d';
        $project = $data['project'] ?? null;
        $selectedPic = $data['pic'] ?? null;
        $workspace = $request->attributes->get('itflow_workspace', 'it');
        $projects = DB::table('projects')->where('workspace', $workspace)->orderBy('id')->get()->keyBy('id');
        $subProjects = DB::table('sub_projects')->whereIn('project_id', $projects->keys())->orderBy('id')->get()->keyBy('id');
        $users = DB::table('users')->whereIn('id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))
            ->orderBy('id')->get()->keyBy('id');
        $tasks = Task::query()->exportableBy($request->user())
            ->when($selectedPic, fn ($query) => $query->where('tasks.assignee_id', $selectedPic))
            ->when($project, fn ($query) => $query->whereIn('tasks.project_id', $projects->where('prefix', $project)->pluck('id')))
            ->when($period === 'custom', fn ($query) => BoardDateRange::apply($query, $request))
            ->when(! in_array($period, ['all', 'custom']), fn ($query) => $query->where('tasks.created_at', '>=', now()->subDays((int) $period)))
            ->orderBy('tasks.created_at')->get();

        if ($request->boolean('preview')) {
            return response()->json(['count' => $tasks->count()]);
        }
        abort_unless(extension_loaded('zip'), 503, 'Ekstensi PHP zip diperlukan untuk mengunduh Excel.');

        $subtasks = DB::table('subtasks')->whereIn('task_id', $tasks->pluck('id'))->orderBy('id')->get()->groupBy('task_id');
        $comments = DB::table('task_comments')->whereIn('task_id', $tasks->pluck('id'))->orderBy('created_at')->orderBy('id')->get()->groupBy('task_id');
        $histories = DB::table('task_histories')->whereIn('task_id', $tasks->pluck('id'))->orderBy('changed_at')->orderBy('id')->get()->groupBy('task_id');
        $timezone = config('app.timezone');
        $formatTime = fn ($value) => $value ? CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i:s') : '-';
        $deliveryStatuses = $tasks->mapWithKeys(fn (Task $task) => [$task->id => $task->deliveryStatus()]);
        $deliveryLabels = ['done_on_time' => 'Selesai On Time', 'done_late' => 'Selesai Terlambat', 'overdue' => 'Overdue Aktif', 'open' => 'Belum Jatuh Tempo / Tanpa Deadline', 'unknown' => 'Tidak Dapat Ditentukan'];
        $deliveryHeaders = ['Selesai On Time', 'Selesai Terlambat', 'Overdue Aktif', 'Belum Jatuh Tempo / Tanpa Deadline', 'Tidak Dapat Ditentukan'];
        $deliveryCounts = function ($items) use ($deliveryStatuses) {
            $counts = $deliveryStatuses->only($items->pluck('id')->all())->countBy();

            return array_map(fn ($status) => $counts->get($status, 0), ['done_on_time', 'done_late', 'overdue', 'open', 'unknown']);
        };
        $done = $tasks->where('status', 'done')->count();
        $progress = $tasks->where('status', 'in_progress')->count();
        $todo = $tasks->where('status', 'todo')->count();
        $critical = $tasks->where('priority', 'critical')->where('status', '!=', 'done')->count();
        $periodText = $period === 'custom' ? $request->input('start_date').' s/d '.$request->input('end_date')
            : ['1d' => '1 Hari Terakhir', '7d' => '7 Hari Terakhir', '30d' => '30 Hari Terakhir', 'all' => 'Semua Periode'][$period];
        $scopeText = $project ? $project.' — '.$projects->firstWhere('prefix', $project)->name : 'Semua Project / Board '.ucfirst($workspace);
        if ($selectedPic) {
            $scopeText .= ' | PIC: '.($users[$selectedPic]->name ?? '-');
        }
        $subtitle = 'Periode Laporan: '.$periodText.'   |   Cakupan: '.$scopeText.'   |   Dicetak: '.now()->format('d M Y, H:i');

        $detail = [
            ['LAPORAN REKAPITULASI TASK DIVISI IT — ITFLOW'], [$subtitle.' | Zona Waktu: '.$timezone.' | Filter berdasarkan tanggal dibuat'], [null],
            ['Dicetak Oleh:', $request->user()->name.' (NIP: '.$request->user()->nip.')', '', 'Total Task:', $tasks->count(), '', 'Done / Resolved:', $done, '', 'In Progress:', $progress, '', 'To Do:', $todo], [null],
            ['No', 'Kode Task', 'Project / Board', 'Sub-Project', 'Kategori', 'Level / Prioritas', 'Status', 'Judul Pekerjaan', 'PIC (Assignee)', 'NIP PIC', 'Progres Sub-Task', 'Detail Checklist Sub-Task', 'Tanggal Dibuat', 'Target Selesai', 'Deskripsi', 'Pelapor', 'NIP Pelapor', 'Rencana Mulai (start_date)', 'Deadline Awal (original_due_date)', 'Mulai Aktual (started_at)', 'Selesai Aktual (completed_at)', 'Catatan Penyelesaian', 'Alasan Terhambat', 'Terakhir Diperbarui', 'Jira Issue ID', 'Status Ketepatan Waktu', 'Komentar', 'Riwayat Perubahan', 'ID Task'],
        ];
        foreach ($tasks as $index => $task) {
            $subs = $subtasks->get($task->id, collect());
            $complete = $subs->where('is_done', 1)->count();
            $detail[] = [$index + 1, $task->code, $projects[$task->project_id]->prefix.' - '.$projects[$task->project_id]->name,
                $task->sub_project_id === null ? 'Umum / Tanpa Sub-Project' : ($subProjects[$task->sub_project_id]->name ?? '-'), $task->category === 'maintenance' ? 'Maintenance / Support' : 'Development',
                ucfirst($task->priority), ['todo' => 'To Do', 'in_progress' => 'In Progress', 'done' => 'Done / Resolved'][$task->status],
                $task->title, $users[$task->assignee_id]->name ?? '-', $users[$task->assignee_id]->nip ?? '-',
                $subs->count() ? $complete.'/'.$subs->count().' ('.round($complete * 100 / $subs->count()).'%)' : '-',
                $subs->count() ? $subs->map(fn ($sub) => ($sub->is_done ? '☑' : '☐').' '.$sub->title)->implode("\n") : '-',
                $formatTime($task->created_at), $task->due_date?->format('Y-m-d') ?? '-',
                $task->description ?? '-', $users[$task->reporter_id]->name ?? '-', $users[$task->reporter_id]->nip ?? '-',
                $task->start_date?->format('Y-m-d') ?? '-', $task->original_due_date?->format('Y-m-d') ?? '-',
                $formatTime($task->started_at), $formatTime($task->completed_at), $task->completion_notes ?? '-', $task->blocked_reason ?? '-',
                $formatTime($task->updated_at), $task->jira_issue_id ?? '-', $deliveryLabels[$deliveryStatuses[$task->id]],
                $comments->get($task->id, collect())->map(fn ($comment) => $formatTime($comment->created_at).' | '.($users[$comment->user_id]->name ?? '-').' | '.$comment->body)->implode("\n") ?: '-',
                $histories->get($task->id, collect())->map(fn ($history) => $formatTime($history->changed_at).' | '.($users[$history->changed_by]->name ?? '-').' | '.$history->changed_field.' | '.($history->old_value ?? '-').' -> '.($history->new_value ?? '-').' | '.($history->reason ?? '-'))->implode("\n") ?: '-',
                $task->id];
        }
        if ($tasks->isEmpty()) {
            $detail[] = array_replace(array_fill(0, 29, '-'), [2 => 'Tidak ada task pada periode waktu yang dipilih.']);
        }

        $pic = [['REKAPITULASI BEBAN KERJA & KINERJA TIM IT'], [$subtitle], [null],
            ['No', 'NIP', 'Nama Personel IT', 'Jabatan / Spesialisasi', 'Total Task', 'To Do', 'In Progress', 'Done / Resolved', 'Critical Aktif', 'Rasio Selesai', ...$deliveryHeaders]];
        foreach ($users->values() as $index => $member) {
            $items = $tasks->where('assignee_id', $member->id);
            $memberDone = $items->where('status', 'done')->count();
            $pic[] = [$index + 1, $member->nip, $member->name, match ($member->role) {
                'atl' => 'Area Team Leader (ATL)', 'manager_it' => 'Manager IT', 'tl' => 'Team Leader (TL)', default => 'IT Staff'
            },
                $items->count(), $items->where('status', 'todo')->count(), $items->where('status', 'in_progress')->count(), $memberDone,
                $items->where('priority', 'critical')->where('status', '!=', 'done')->count(), $items->count() ? round($memberDone * 100 / $items->count()).'%' : '0%', ...$deliveryCounts($items)];
        }
        $pic[] = ['', '', 'TOTAL KESELURUHAN', '', $tasks->count(), $todo, $progress, $done, $critical, $tasks->count() ? round($done * 100 / $tasks->count()).'%' : '0%', ...$deliveryCounts($tasks)];

        $targetProjects = $project ? $projects->where('prefix', $project) : $projects;
        $boards = [['REKAPITULASI PROGRES PER PROJECT (BOARD)'], [$subtitle], [null],
            ['Prefix', 'Nama Project / Board', 'Jumlah Sub-Project', 'Total Task', 'To Do', 'In Progress', 'Done / Resolved', 'Progres Selesai', ...$deliveryHeaders]];
        foreach ($targetProjects as $item) {
            $items = $tasks->where('project_id', $item->id);
            $itemDone = $items->where('status', 'done')->count();
            $boards[] = [$item->prefix, $item->name, $subProjects->where('project_id', $item->id)->count(), $items->count(),
                $items->where('status', 'todo')->count(), $items->where('status', 'in_progress')->count(), $itemDone,
                $items->count() ? round($itemDone * 100 / $items->count()).'%' : '0%', ...$deliveryCounts($items)];
        }
        $boards[] = ['TOTAL', $targetProjects->count().' Project', $subProjects->whereIn('project_id', $targetProjects->keys())->count(),
            $tasks->count(), $todo, $progress, $done, $tasks->count() ? round($done * 100 / $tasks->count()).'%' : '0%', ...$deliveryCounts($tasks)];

        $targetSubProjects = $subProjects->whereIn('project_id', $targetProjects->keys());
        $subProjectRows = [['REKAPITULASI PROGRES PER SUB-PROJECT'], [$subtitle], [null],
            ['Prefix', 'Nama Project / Board', 'Nama Sub-Project', 'Total Task', 'To Do', 'In Progress', 'Done / Resolved', 'Progres Selesai', ...$deliveryHeaders]];
        foreach ($targetSubProjects->sortBy(fn ($item) => [$projects[$item->project_id]->prefix, $item->name]) as $item) {
            $items = $tasks->where('project_id', $item->project_id)->where('sub_project_id', $item->id);
            $itemDone = $items->where('status', 'done')->count();
            $subProjectRows[] = [$projects[$item->project_id]->prefix, $projects[$item->project_id]->name, $item->name,
                $items->count(), $items->where('status', 'todo')->count(), $items->where('status', 'in_progress')->count(), $itemDone,
                $items->count() ? round($itemDone * 100 / $items->count()).'%' : '0%', ...$deliveryCounts($items)];
        }
        foreach ($targetProjects as $item) {
            $items = $tasks->where('project_id', $item->id)->whereNotIn('sub_project_id', $subProjects->where('project_id', $item->id)->keys());
            if ($items->isEmpty()) {
                continue;
            }
            $itemDone = $items->where('status', 'done')->count();
            $subProjectRows[] = [$item->prefix, $item->name, 'Tanpa Sub-Project', $items->count(),
                $items->where('status', 'todo')->count(), $items->where('status', 'in_progress')->count(), $itemDone,
                round($itemDone * 100 / $items->count()).'%', ...$deliveryCounts($items)];
        }
        $subProjectRows[] = ['TOTAL', $targetProjects->count().' Project', $targetSubProjects->count().' Sub-Project',
            $tasks->count(), $todo, $progress, $done, $tasks->count() ? round($done * 100 / $tasks->count()).'%' : '0%', ...$deliveryCounts($tasks)];

        $sheets = [
            new ItFlowSheet('Rekap Detail Task', $detail, 29, 6, ['E' => 20, 'H' => 38, 'L' => 42, 'M' => 22, 'O' => 50, 'P' => 24, 'T' => 22, 'U' => 22, 'V' => 40, 'W' => 40, 'X' => 22, 'Z' => 30, 'AA' => 60, 'AB' => 80], 10),
            new ItFlowSheet('Rekap Kinerja PIC', $pic, 15, 4, ['C' => 24, 'D' => 22, 'N' => 30, 'O' => 24], 2),
            new ItFlowSheet('Rekap Per Project', $boards, 13, 4, ['B' => 32, 'L' => 30, 'M' => 24], null),
            new ItFlowSheet('Rekap Per Sub-Project', $subProjectRows, 13, 4, ['A' => 12, 'B' => 30, 'C' => 35, 'D' => 14, 'E' => 12, 'G' => 18, 'H' => 18, 'L' => 30, 'M' => 24], null),
        ];

        return Excel::download(new class($sheets) implements Export, WithMultipleSheets
        {
            public function __construct(private array $items) {}

            public function sheets(): array
            {
                return $this->items;
            }
        }, 'Rekap_ITFlow_'.($period === 'all' ? 'Semua' : strtoupper($period)).'_'.now()->format('Y-m-d').'.xlsx');
    }
}

class ItFlowSheet implements Export, FromArray, WithEvents, WithTitle
{
    public function __construct(private string $name, private array $rows, private int $columns, private int $headerRow, private array $widths, private ?int $nipColumn) {}

    public function title(): string
    {
        return $this->name;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $last = $sheet->getHighestRow();
            $end = Coordinate::stringFromColumnIndex($this->columns);
            $sheet->mergeCells("A1:{$end}1");
            $sheet->mergeCells("A2:{$end}2");
            $sheet->getStyle("A1:{$end}1")->applyFromArray(['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F172A']]]);
            $sheet->getStyle("A2:{$end}2")->applyFromArray(['font' => ['italic' => true, 'color' => ['rgb' => 'E2E8F0']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E293B']]]);
            $sheet->getStyle("A{$this->headerRow}:{$end}{$this->headerRow}")->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'wrapText' => true]]);
            $sheet->getRowDimension(1)->setRowHeight(30);
            $sheet->getRowDimension($this->headerRow)->setRowHeight(28);
            foreach ($this->widths as $column => $width) {
                $sheet->getColumnDimension($column)->setWidth($width);
            }
            for ($index = 1; $index <= $this->columns; $index++) {
                $column = Coordinate::stringFromColumnIndex($index);
                if (! isset($this->widths[$column])) {
                    $sheet->getColumnDimension($column)->setWidth(16);
                }
            }
            $nipColumns = $this->name === 'Rekap Detail Task' ? [10, 17] : array_filter([$this->nipColumn]);
            foreach ($nipColumns as $nipColumn) {
                $column = Coordinate::stringFromColumnIndex($nipColumn);
                for ($row = $this->headerRow + 1; $row <= $last; $row++) {
                    $value = $sheet->getCell("{$column}{$row}")->getValue();
                    if ($value !== null && $value !== '') {
                        $sheet->setCellValueExplicit("{$column}{$row}", (string) $value, DataType::TYPE_STRING);
                    }
                }
            }
            $sheet->getStyle('A'.($this->headerRow + 1).":{$end}{$last}")->getAlignment()->setWrapText(true);
            if ($this->name !== 'Rekap Detail Task') {
                $sheet->getStyle("A{$last}:{$end}{$last}")->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']]]);
            }
        }];
    }
}
