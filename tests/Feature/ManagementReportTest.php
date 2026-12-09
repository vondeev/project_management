<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\KpiSnapshotService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ManagementReportTest extends TestCase
{
    use DatabaseMigrations;

    private User $manager;

    private int $projectId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'UTC']);
        $this->at('2026-11-01 09:00:00');
        $this->manager = $this->user('manager_it');
        $this->actingAs($this->manager);
        $this->projectId = $this->project();
    }

    protected function tearDown(): void
    {
        if (Schema::hasTable('uat_cases')) {
            DB::table('uat_cases')->update(['linked_task_id' => null]);
        }
        if (Schema::hasTable('milestone_task')) {
            DB::table('milestone_task')->delete();
        }
        DB::table('tasks')->delete();
        $this->travelBack();
        parent::tearDown();
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'UTC'));
    }

    private function user(string $role = 'it_staff', array $values = []): User
    {
        $number = DB::table('users')->count() + 1;
        $id = DB::table('users')->insertGetId(array_replace([
            'nip' => sprintf('%010d', 9000 + $number), 'name' => $role.' '.$number,
            'role' => $role, 'password' => bcrypt('unused'), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
        DB::table('workspace_memberships')->insertOrIgnore(['user_id' => $id, 'workspace' => 'it']);

        return User::findOrFail($id);
    }

    private function project(array $values = []): int
    {
        $number = DB::table('projects')->count() + 1;

        return $this->postJson('/board/api/projects', array_replace([
            'name' => 'Report project '.$number, 'prefix' => 'MR'.$number,
            'sub_projects' => [], 'start_date' => '2026-11-01',
            'target_end_date' => '2026-12-31', 'owner_id' => $this->manager->id,
            'lifecycle_status' => 'in_progress',
        ], $values))->assertCreated()->json('id');
    }

    private function subproject(string $name = 'Report child'): int
    {
        return $this->postJson('/board/api/sub-projects', [
            'project_id' => $this->projectId, 'name' => $name,
        ])->assertCreated()->json('id');
    }

    private function task(array $values = []): int
    {
        return $this->postJson('/board/api/tasks', array_replace([
            'project_id' => $this->projectId, 'sub_project_id' => null,
            'title' => 'Report delivery '.(DB::table('tasks')->count() + 1),
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $this->manager->id, 'due_date' => '2026-12-10',
        ], $values))->assertCreated()->json('id');
    }

    private function input(array $values = []): array
    {
        return array_replace(['period' => 'custom', 'start_date' => '2026-12-01',
            'end_date' => '2026-12-31'], $values);
    }

    private function overview(array $values = []): array
    {
        return $this->postJson('/board/api/management-reports', $this->input($values))
            ->assertOk()->json('report');
    }

    private function workbook(array $input): Spreadsheet
    {
        if (! extension_loaded('zip')) {
            $this->markTestSkipped('XLSX round-trip requires the PHP ZIP extension.');
        }
        $response = $this->postJson('/board/api/management-reports/export', $input)->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(storage_path('framework/testing'), 'management-report-');
        $this->assertNotFalse($path);
        try {
            file_put_contents($path, $response->streamedContent());

            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    public function test_management_page_preserves_shell_navigation_and_denies_staff_and_team_leaders(): void
    {
        foreach ([$this->manager, $this->user('atl')] as $manager) {
            $this->actingAs($manager)->get('/management-reports')->assertOk()
                ->assertSee('id="navReportsBtn"', false)
                ->assertSee('id="navDashboardBtn"', false)
                ->assertSee('id="navAllBoardsBtn"', false)
                ->assertSee('id="sidebarProjectTree"', false)
                ->assertSee('id="managementReportsView"', false)
                ->assertSee('id="itflowBoardToolbar"', false)
                ->assertSee('id="itflowBoardContent"', false)
                ->assertSee('itflow/management-reports.css')
                ->assertSee('Chat');
        }
        foreach ([$this->user(), $this->user('tl')] as $member) {
            $this->actingAs($member)->get('/management-reports')->assertForbidden();
            $this->get('/board')->assertOk()->assertDontSee('id="navReportsBtn"', false);
            foreach (['', '/details', '/snapshots', '/export'] as $suffix) {
                $this->postJson('/board/api/management-reports'.$suffix, $this->input())->assertForbidden();
            }
            $this->getJson('/board/api/management-reports/meta')->assertForbidden();
        }
    }

    public function test_overview_uses_shared_kpi_values_and_omits_heavy_detail_arrays(): void
    {
        $done = $this->task();
        $this->task();
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/tasks/'.$done.'/status', ['status' => 'done'])->assertOk();
        $this->at('2027-01-01 12:00:00');
        $core = app(KpiSnapshotService::class)->report($this->input(), $this->manager);
        $report = $this->overview();
        $this->assertCount(6, $report['kpis']);
        foreach ($core['kpis'] as $key => $metric) {
            foreach (['value', 'numerator', 'denominator', 'target', 'quality'] as $field) {
                $this->assertEquals($metric[$field], $report['kpis'][$key][$field], $key.'.'.$field);
            }
            $this->assertArrayNotHasKey('details', $report['kpis'][$key]);
            $this->assertArrayNotHasKey('details', $report['previous_period']['kpis'][$key]);
        }
        $this->assertArrayNotHasKey('sections', $report);
        $this->assertArrayNotHasKey('details', $report['kpis']['on_time_delivery']['variants']['original']);
        $this->assertNotEmpty($report['section_counts']);
        $this->assertSame(2, $report['kpis']['task_completion']['denominator']);
        $this->assertSame(50, (int) $report['kpis']['task_completion']['value']);
    }

    public function test_all_nine_presets_use_application_calendar_dates_and_monday_week_boundaries(): void
    {
        config(['app.timezone' => 'America/New_York']);
        $this->at('2026-12-07 05:30:00');
        $expected = [
            'today' => ['2026-12-07', '2026-12-07'],
            'this_week' => ['2026-12-07', '2026-12-07'],
            'last_week' => ['2026-11-30', '2026-12-06'],
            'last_7_days' => ['2026-12-01', '2026-12-07'],
            'mtd' => ['2026-12-01', '2026-12-07'],
            'last_month' => ['2026-11-01', '2026-11-30'],
            'ytd' => ['2026-01-01', '2026-12-07'],
            'all_time' => ['2026-11-01', '2026-12-07'],
            'custom' => ['2026-12-01', '2026-12-31'],
        ];
        $this->assertSame(array_keys($expected), $this->getJson('/board/api/management-reports/meta')->assertOk()->json('presets'));
        foreach ($expected as $preset => [$start, $end]) {
            $report = $this->overview(['period' => $preset]);
            $this->assertSame($start, $report['period']['start_date'], $preset);
            $this->assertSame($end, $report['period']['end_date'], $preset);
            $this->assertSame('America/New_York', $report['period']['timezone']);
        }
        $this->at('2027-01-01 04:30:00');
        $this->assertSame('2026-12-31', $this->overview(['period' => 'today'])['period']['start_date']);
        $this->at('2027-01-01 05:30:00');
        $report = $this->overview(['period' => 'last_month']);
        $this->assertSame('2026-12-01', $report['period']['start_date']);
        $this->assertSame('2026-12-31', $report['period']['end_date']);
    }

    public function test_dst_week_preserves_local_midnights_and_all_time_uses_earliest_entity(): void
    {
        config(['app.timezone' => 'America/New_York']);
        DB::table('projects')->where('id', $this->projectId)->update(['created_at' => '2024-01-01 02:00:00']);
        $this->at('2026-03-09 12:00:00');
        $report = $this->overview(['period' => 'last_week']);
        $this->assertSame('2026-03-02', $report['period']['start_date']);
        $this->assertSame('2026-03-08', $report['period']['end_date']);
        $this->assertTrue(CarbonImmutable::parse($report['period']['cutoff'])->equalTo(CarbonImmutable::parse('2026-03-09T04:00:00Z')));
        $this->assertSame('2023-12-31', $this->overview(['period' => 'all_time'])['period']['start_date']);
    }

    public function test_subproject_infers_parent_and_pic_filters_select_cutoff_assignees_without_duplicate_counts(): void
    {
        $pic = $this->user();
        $other = $this->user();
        $sub = $this->subproject();
        $selected = $this->task(['sub_project_id' => $sub, 'assignee_id' => $pic->id]);
        $this->task(['sub_project_id' => $sub, 'assignee_id' => $other->id]);
        $this->task(['assignee_id' => $pic->id]);
        $this->at('2026-12-15 12:00:00');
        $report = $this->overview(['sub_project_id' => $sub, 'pic_ids' => [$pic->id]]);
        $this->assertSame($this->projectId, $report['filters']['project_id']);
        $this->assertSame($sub, $report['filters']['sub_project_id']);
        $this->assertSame([$pic->id], $report['filters']['pic_ids']);
        $this->assertSame(1, $report['kpis']['task_completion']['denominator']);
        $this->assertSame(0, $report['kpis']['project_on_track']['denominator']);
        $parentHealth = $this->overview(['sub_project_id' => $sub]);
        $this->assertSame(1, $parentHealth['kpis']['project_on_track']['denominator']);
        $this->assertSame($pic->name, $report['presentation']['labels']['users'][$pic->id]);
        $rows = $this->postJson('/board/api/management-reports/details', $this->input([
            'sub_project_id' => $sub, 'pic_ids' => [$pic->id], 'section' => 'tasks',
        ]))->assertOk()->json('data');
        $this->assertSame([$selected], array_column($rows, 'id'));
        $this->postJson('/board/api/management-reports', $this->input([
            'sub_project_id' => $sub, 'project_id' => $this->project(),
        ]))->assertUnprocessable()->assertJsonValidationErrors('sub_project_id');
        $this->postJson('/board/api/management-reports', $this->input([
            'pic_ids' => [$pic->id, $pic->id],
        ]))->assertUnprocessable();
    }

    public function test_details_paginate_metric_buckets_and_all_sections_and_reject_invalid_limits(): void
    {
        $sub = $this->subproject();
        for ($i = 0; $i < 103; $i++) {
            $this->task(['sub_project_id' => $sub]);
        }
        $this->postJson('/board/api/milestones', [
            'project_id' => $this->projectId, 'sub_project_id' => $sub, 'name' => 'Report milestone',
            'owner_id' => $this->manager->id, 'due_date' => '2026-12-10', 'weight' => 1,
        ])->assertCreated();
        $this->postJson('/board/api/uat-sessions', [
            'project_id' => $this->projectId, 'sub_project_id' => $sub, 'name' => 'Report UAT',
            'type' => 'user_acceptance_test', 'tester_id' => $this->manager->id, 'due_date' => '2026-12-10',
        ])->assertCreated();
        $this->at('2026-12-15 12:00:00');
        $report = $this->overview();
        foreach (['tasks', 'projects', 'subprojects', 'pics', 'milestones', 'uat', 'overdue'] as $section) {
            $page = $this->postJson('/board/api/management-reports/details', $this->input([
                'section' => $section, 'per_page' => 100,
            ]))->assertOk()->json();
            $this->assertSame($report['section_counts'][$section], $page['total'], $section);
            $this->assertCount(min(100, $page['total']), $page['data']);
        }
        $first = $this->postJson('/board/api/management-reports/details', $this->input([
            'metric' => 'task_completion', 'bucket' => 'denominator', 'per_page' => 100,
        ]))->assertOk()->assertJsonPath('total', 103)->assertJsonPath('last_page', 2)->json('data');
        $second = $this->postJson('/board/api/management-reports/details', $this->input([
            'metric' => 'task_completion', 'bucket' => 'denominator', 'per_page' => 100, 'page' => 2,
        ]))->assertOk()->json('data');
        $this->assertCount(3, $second);
        $this->assertCount(103, array_unique(array_column([...$first, ...$second], 'id')));
        $this->postJson('/board/api/management-reports/details', $this->input([
            'metric' => 'task_completion', 'bucket' => 'numerator',
        ]))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total', 0);
        foreach ([['per_page' => 101], ['per_page' => 0], ['page' => 0], ['metric' => 'invalid'],
            ['section' => 'invalid'], ['bucket' => 'invalid'], ['metric' => 'task_completion', 'bucket' => 'completed_late']] as $invalid) {
            $this->postJson('/board/api/management-reports/details', $this->input($invalid))->assertUnprocessable();
        }
        $this->postJson('/board/api/management-reports/details', $this->input([
            'metric' => 'overdue_task', 'bucket' => 'numerator', 'page' => 99,
        ]))->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('total', 103);
    }

    public function test_normalized_snapshots_preserve_facts_and_targets_after_live_mutation(): void
    {
        $task = $this->task();
        $this->at('2026-12-15 12:00:00');
        $snapshot = $this->postJson('/board/api/management-reports/snapshots', ['period' => 'mtd'])
            ->assertCreated()->json('snapshot');
        $before = $this->overview(['snapshot_id' => $snapshot['id']]);
        $this->assertSame('2026-12-01', $snapshot['payload']['period']['start_date']);
        $this->assertSame('2026-12-15', $snapshot['payload']['period']['end_date']);
        $this->at('2026-12-16 12:00:00');
        $this->patchJson('/board/api/tasks/'.$task.'/status', ['status' => 'done'])->assertOk();
        config(['itflow.kpi.targets.task_completion.value' => 1]);
        DB::table('tasks')->where('id', $task)->update(['title' => 'Renamed live task']);
        $after = $this->overview(['snapshot_id' => $snapshot['id']]);
        foreach (['kpis', 'period', 'filters', 'summary', 'section_counts'] as $key) {
            $this->assertEquals($before[$key], $after[$key], $key);
        }
        $this->assertSame('immutable_snapshot_payload', $after['presentation']['facts_basis']);
        // Display names are explicitly live lookups, not invented historical labels.
        $this->assertSame('current_lookup_not_historical', $after['presentation']['labels_basis']);
        $this->assertArrayNotHasKey('tasks', $after['presentation']['labels']);
        $this->getJson('/board/api/kpi/snapshots/'.$snapshot['id'])->assertOk()
            ->assertJsonPath('snapshot.payload.kpis.task_completion.numerator', 0);
        $detail = $this->postJson('/board/api/management-reports/details', ['snapshot_id' => $snapshot['id'],
            'metric' => 'task_completion', 'bucket' => 'denominator'])
            ->assertOk()->assertJsonPath('data.0.status', 'todo')->json();
        $this->assertSame('Renamed live task', $detail['presentation']['labels']['tasks'][$task]);
    }

    public function test_xlsx_has_eight_sheets_ui_metric_parity_metadata_and_literal_user_strings(): void
    {
        $malicious = '=SUM(1,2)';
        $pic = $this->user('it_staff', ['name' => $malicious, 'nip' => '0000012345']);
        DB::table('projects')->where('id', $this->projectId)->update(['name' => $malicious]);
        $sub = $this->subproject($malicious);
        $done = $this->task(['title' => $malicious, 'sub_project_id' => $sub, 'assignee_id' => $pic->id]);
        $this->task(['sub_project_id' => $sub, 'assignee_id' => $pic->id]);
        $this->at('2026-12-09 12:00:00');
        $this->patchJson('/board/api/tasks/'.$done.'/status', ['status' => 'done'])->assertOk();
        $this->at('2026-12-15 12:00:00');
        $input = $this->input(['project_id' => $this->projectId, 'sub_project_id' => $sub, 'pic_ids' => [$pic->id]]);
        $report = $this->overview($input);
        $book = $this->workbook($input);
        try {
            $this->assertSame(['Executive Summary', 'Task Performance', 'Project Summary', 'Sub Project Summary',
                'PIC Performance', 'Milestone Report', 'UAT Trial Report', 'Overdue Task Detail'], $book->getSheetNames());
            $sheet = $book->getSheetByName('Executive Summary');
            $rows = $sheet->toArray(null, false, false, false);
            $header = null;
            $metadata = [];
            foreach ($rows as $index => $row) {
                if ($row[0] === 'metric') {
                    $header = array_flip(array_filter($row, fn ($value) => is_string($value)));
                    $headerIndex = $index;
                    break;
                }
                if (is_string($row[0]) && isset($row[1])) {
                    $metadata[$row[0]] = $row[1];
                }
            }
            $this->assertNotNull($header);
            foreach (array_slice($rows, $headerIndex + 1, 6) as $row) {
                $metric = $report['kpis'][$row[$header['metric']]];
                foreach (['value', 'numerator', 'denominator'] as $field) {
                    $this->assertEquals($metric[$field], $row[$header[$field]]);
                }
                $this->assertEquals($metric['target']['value'], $row[$header['target.value']]);
                $this->assertSame($metric['target']['operator'], $row[$header['target.operator']]);
            }
            foreach (['start_date', 'end_date', 'cutoff', 'timezone'] as $field) {
                $this->assertSame($report['period'][$field], $metadata['period.'.$field]);
            }
            $this->assertEquals($this->projectId, $metadata['filters.project_id']);
            $this->assertEquals($sub, $metadata['filters.sub_project_id']);
            $this->assertSame(json_encode([$pic->id]), $metadata['filters.pic_ids']);
            $this->assertSame($report['definitions']['task_completion']['denominator'], $metadata['definitions.task_completion.denominator']);
            $literalCount = $nipCount = 0;
            foreach ($book->getAllSheets() as $tab) {
                foreach ($tab->getRowIterator() as $row) {
                    $cells = $row->getCellIterator();
                    $cells->setIterateOnlyExistingCells(true);
                    foreach ($cells as $cell) {
                        $this->assertNotSame(DataType::TYPE_FORMULA, $cell->getDataType(), $tab->getTitle().'!'.$cell->getCoordinate());
                        if ($cell->getValue() === $malicious) {
                            $literalCount++;
                            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                        }
                        if ($cell->getValue() === '0000012345') {
                            $nipCount++;
                            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
                        }
                    }
                }
            }
            $this->assertGreaterThan(0, $literalCount, 'User-provided names/titles must be present as literal strings.');
            $this->assertGreaterThan(0, $nipCount, 'PIC identifiers must preserve leading zeroes.');
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_snapshot_export_keeps_frozen_numerator_and_denominator_after_completion(): void
    {
        $task = $this->task();
        $this->at('2026-12-15 12:00:00');
        $snapshot = $this->postJson('/board/api/management-reports/snapshots', ['period' => 'mtd'])
            ->assertCreated()->json('snapshot');
        $this->at('2026-12-16 12:00:00');
        $this->patchJson('/board/api/tasks/'.$task.'/status', ['status' => 'done'])->assertOk();
        $book = $this->workbook(['snapshot_id' => $snapshot['id']]);
        try {
            $rows = $book->getSheetByName('Executive Summary')->toArray(null, false, false, false);
            foreach ($rows as $row) {
                if ($row[0] === 'task_completion') {
                    $this->assertEquals(0, $row[1]);
                    $this->assertEquals(0, $row[2]);
                    $this->assertEquals(1, $row[3]);

                    return;
                }
            }
            $this->fail('Snapshot KPI row missing from workbook.');
        } finally {
            $book->disconnectWorksheets();
        }
    }

    public function test_empty_cohorts_remain_na_and_invalid_periods_filters_and_cutoffs_are_rejected(): void
    {
        $this->patchJson('/board/api/projects/'.$this->projectId, ['lifecycle_status' => 'planned'])->assertOk();
        $this->at('2026-12-15 12:00:00');
        foreach ($this->overview()['kpis'] as $metric) {
            $this->assertSame(0, $metric['denominator']);
            $this->assertNull($metric['value']);
            $this->assertNull($metric['target_met']);
        }
        foreach ([['period' => 'invalid'], ['start_date' => '2026-12-32'],
            ['start_date' => '2026-12-31', 'end_date' => '2026-12-01'],
            ['cutoff' => '2026-12-16T12:00:00Z'], ['cutoff' => '2026-11-30T23:59:59Z'],
            ['pic_ids' => [999999]], ['project_id' => 999999], ['snapshot_id' => -1]] as $invalid) {
            $this->postJson('/board/api/management-reports', $this->input($invalid))->assertUnprocessable();
        }
    }
}
