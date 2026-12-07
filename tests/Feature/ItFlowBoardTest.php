<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ItFlowBoardTest extends TestCase
{
    use DatabaseMigrations;

    private function user(string $role, string $nip): User
    {
        $id = DB::table('users')->insertGetId(['nip' => $nip, 'name' => $role, 'role' => $role,
            'password' => bcrypt('unused'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        return User::findOrFail($id);
    }

<<<<<<< HEAD
    public function test_configured_export_only_tl_can_download_only_his_visible_tasks(): void
    {
        $juhdi = $this->user('tl', '2302540426');
        $otherTl = $this->user('tl', '0000000902');
        $ownStaff = $this->user('it_staff', '0000000903');
        $outsideStaff = $this->user('it_staff', '0000000904');
        $atl = $this->user('atl', '0000000905');
        config(['itflow.cross_team_reader_id' => null, 'itflow.export_reader_id' => (string) $juhdi->id]);
        DB::table('tl_staff')->insert(['tl_id' => $juhdi->id, 'staff_id' => $ownStaff->id]);

        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Export Scope', 'prefix' => 'EXP'])->assertCreated()->json();
        $payload = ['project_id' => $project['id'], 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high'];
        $inside = $this->postJson('/board/api/tasks', $payload + ['title' => 'Inside Juhdi team', 'assignee_id' => $ownStaff->id])->assertCreated()->json();
        $outside = $this->postJson('/board/api/tasks', $payload + ['title' => 'Outside Juhdi team', 'assignee_id' => $outsideStaff->id])->assertCreated()->json();

        $this->actingAs($juhdi)->get('/board')->assertOk()->assertSee('"canExport":true', false)
            ->assertSee('Inside Juhdi team')->assertDontSee('Outside Juhdi team')->assertDontSee('user-management-trigger');
        $this->getJson('/board/api/export?period=all&preview=1')->assertJsonPath('count', 1);
        $this->getJson('/board/api/export?period=all&project=EXP&pic='.$ownStaff->id.'&preview=1')->assertJsonPath('count', 1);
        $this->getJson('/board/api/export?period=all&pic='.$outsideStaff->id.'&preview=1')->assertJsonPath('count', 0);
        $this->get('/board/api/export?period=all')->assertOk()->assertDownload();
        $this->getJson('/board/api/users')->assertForbidden();
        $this->actingAs($otherTl)->get('/board')->assertSee('"canExport":false', false);
        $this->get('/board/api/export?period=all&preview=1')->assertForbidden();

        DB::table('tasks')->whereIn('id', [$inside['id'], $outside['id']])->delete();
        config(['itflow.export_reader_id' => null]);
    }

    public function test_configured_tl_can_read_and_export_other_pic_without_mutation_or_user_management(): void
    {
        config(['itflow.export_reader_id' => null]);
        $specialTl = $this->user('tl', '2303550431');
        $otherTl = $this->user('tl', '0000000802');
        $outsideStaff = $this->user('it_staff', '0000000803');
        $atl = $this->user('atl', '0000000804');
        $manager = $this->user('manager_it', '0000000805');
        config(['itflow.cross_team_reader_id' => (string) $specialTl->id]);

        $this->actingAs($atl);
        $project = $this->postJson('/board/api/projects', ['name' => 'Outside Project', 'prefix' => 'OUT'])->assertCreated()->json();
        $otherProject = $this->postJson('/board/api/projects', ['name' => 'Other Project', 'prefix' => 'OTH'])->assertCreated()->json();
        $outside = $this->postJson('/board/api/tasks', [
            'project_id' => $project['id'], 'title' => 'Outside scope task', 'status' => 'todo',
            'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $outsideStaff->id,
        ])->assertCreated()->json();
        $other = $this->postJson('/board/api/tasks', [
            'project_id' => $otherProject['id'], 'title' => 'Outside other project', 'status' => 'todo',
            'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $outsideStaff->id,
        ])->assertCreated()->json();

        $this->actingAs($specialTl)->get('/board')->assertOk()->assertSee('Outside scope task')
            ->assertSee('itflowData.canReadAllTasks ? teamMembers.map(m => m.id)', false)
            ->assertSee('"canExport":true', false)->assertSee('"assignableIds":["'.$specialTl->id.'"]', false)
            ->assertSee("btnExportExcel.classList.toggle('hidden', !itflowData.canExport)", false)
            ->assertDontSee('user-management-trigger');
        $this->get('/board?pic='.$outsideStaff->id)->assertOk()->assertSee('Outside scope task');
        $this->getJson('/board/api/meta')->assertJsonFragment(['id' => $outsideStaff->id]);
        $this->getJson('/board/api/tasks/'.$outside['id'])->assertOk()->assertJsonPath('assignee_id', $outsideStaff->id);
        $this->getJson('/board/api/export?period=all&preview=1')->assertJsonPath('count', 2);
        $this->getJson('/board/api/export?period=all&project=OUT&pic='.$outsideStaff->id.'&preview=1')->assertJsonPath('count', 1);
        $this->get('/board/api/export?period=all&project=OUT&pic='.$outsideStaff->id)->assertOk()->assertDownload();
        $this->patchJson('/board/api/tasks/'.$outside['id'].'/status', ['status' => 'done'])->assertNotFound();
        $this->patchJson('/board/api/tasks/'.$outside['id'], ['title' => 'Changed'])->assertNotFound();
        $this->deleteJson('/board/api/tasks/'.$outside['id'])->assertNotFound();
        $this->postJson('/board/api/tasks', [
            'project_id' => $project['id'], 'title' => 'Illicit assignment', 'status' => 'todo',
            'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $outsideStaff->id,
        ])->assertForbidden();
        $this->getJson('/board/api/users')->assertForbidden();
        $this->postJson('/board/api/users', [])->assertForbidden();
        $this->patchJson('/board/api/users/'.$outsideStaff->id, [])->assertForbidden();
        $this->deleteJson('/board/api/users/'.$outsideStaff->id)->assertForbidden();

        $this->actingAs($otherTl)->get('/board')->assertDontSee('Outside scope task');
        $this->get('/board/api/export?period=all&preview=1')->assertForbidden();
        $this->getJson('/board/api/tasks/'.$outside['id'])->assertNotFound();
        foreach ([$atl, $manager] as $admin) {
            $this->actingAs($admin)->get('/board')->assertSee('Outside scope task');
            $this->getJson('/board/api/export?period=all&preview=1')->assertJsonPath('count', 2);
            $this->getJson('/board/api/users')->assertOk();
        }
        DB::table('tasks')->whereIn('id', [$outside['id'], $other['id']])->delete();
        config(['itflow.cross_team_reader_id' => null]);
=======
    public function test_custom_dates_are_inclusive_and_shared_by_board_and_excel(): void
    {
        $atl = $this->user('atl', '0000000901');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Date Range', 'prefix' => 'RNG'])->json();
        $ids = [];
        foreach (['2026-11-01 23:59:59', '2026-11-02 00:00:00', '2026-11-03 23:59:59', '2026-11-04 00:00:00'] as $index => $date) {
            $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'title' => 'Range '.$index,
                'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $atl->id])->assertCreated()->json();
            $ids[] = $task['id'];
            DB::table('tasks')->where('id', $task['id'])->update(['created_at' => $date]);
        }
        $range = 'period=custom&start_date=2026-11-02&end_date=2026-11-03';
        $this->getJson('/board?'.$range)->assertOk()->assertJsonCount(2, 'task_ids')
            ->assertJsonFragment(['task_ids' => [$ids[1], $ids[2]]]);
        $this->get('/board?'.$range)->assertOk()->assertViewHas('total', 2);
        $this->getJson('/board/api/export?preview=1&project=RNG&'.$range)->assertOk()->assertJsonPath('count', 2);
        $response = $this->get('/board/api/export?'.$range)->assertOk();
        $zip = new \ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        $this->assertStringContainsString('Range 1', $strings);
        $this->assertStringContainsString('Range 2', $strings);
        $this->assertStringNotContainsString('Range 0', $strings);
        $this->assertStringNotContainsString('Range 3', $strings);
        $zip->close();
        $this->getJson('/board/api/export?preview=1&period=all&start_date=invalid')->assertOk()->assertJsonPath('count', 4);
        $this->getJson('/board?period=custom&start_date=2026-11-02&end_date=2026-11-02')
            ->assertOk()->assertJsonCount(1, 'task_ids');
        $this->travelTo(\Carbon\Carbon::parse('2026-11-04 12:00:00'));
        foreach (['1d' => 2, '7d' => 4, '30d' => 4] as $period => $count) {
            $this->getJson('/board/api/export?preview=1&period='.$period.'&start_date=invalid')
                ->assertOk()->assertJsonPath('count', $count);
        }
        $this->travelBack();
        $staff = $this->user('it_staff', '0000000903');
        $this->actingAs($staff)->getJson('/board?'.$range)->assertOk()->assertJsonCount(0, 'task_ids');
        $this->getJson('/board/api/export?'.$range)->assertForbidden();
        DB::table('tasks')->whereIn('id', $ids)->delete();
    }

    public function test_custom_dates_validate_on_board_and_export(): void
    {
        $this->actingAs($this->user('atl', '0000000902'));
        foreach (['/board?', '/board/api/export?preview=1&'] as $endpoint) {
            $this->getJson($endpoint.'period=custom')->assertUnprocessable()->assertJsonValidationErrors(['start_date', 'end_date']);
            $this->getJson($endpoint.'period=custom&start_date=2026-11-04&end_date=2026-11-03')
                ->assertUnprocessable()->assertJsonValidationErrors('end_date');
            $this->getJson($endpoint.'period=custom&start_date=2026-02-30&end_date=2026-11-03')
                ->assertUnprocessable()->assertJsonValidationErrors('start_date');
        }
>>>>>>> 4f385b7f78d79c9783338c12e84910f6ee031aed
    }

    public function test_atl_and_manager_it_share_access_but_have_distinct_badges(): void
    {
        config(['itflow.cross_team_reader_id' => null, 'itflow.export_reader_id' => null]);
        $atl = $this->user('atl', '0000000201');
        $manager = $this->user('manager_it', '0000000202');
        $tl = $this->user('tl', '0000000203');
        $staff = $this->user('it_staff', '0000000204');

        foreach ([$atl, $manager] as $admin) {
            $this->actingAs($admin)->get('/board')->assertOk()
                ->assertSee('navDashboardBtn')->assertSee('Manajemen User')
                ->assertSee("if (!itflowData.canExport) {", false)
                ->assertSee($admin->role === 'atl' ? 'Area Team Leader (ATL)' : 'Manager IT');
            $this->get('/dashboard')->assertOk()->assertSee('dashboardPeriods');
            $this->getJson('/dashboard/api')->assertOk();
            $this->getJson('/board/api/users')->assertOk();
            $this->get('/board/api/export')->assertOk();
            $this->getJson('/board/api/export?period=all&preview=1')->assertOk();
            $this->getJson('/board/api/meta')->assertOk()->assertJsonFragment(['role' => 'manager_it']);
        }

        $this->actingAs($manager)->postJson('/board/api/users', [
            'name' => 'Manager Created Staff', 'nip' => '0000000206', 'role' => 'it_staff',
            'password' => 'password123', 'assignment_mode' => 'atl', 'tl_ids' => [],
        ])->assertCreated();

        $created = $this->actingAs($atl)->postJson('/board/api/users', [
            'name' => 'New Manager IT', 'nip' => '0000000205', 'role' => 'manager_it',
            'password' => 'password123', 'assignment_mode' => 'atl', 'tl_ids' => [],
        ])->assertCreated()->assertJsonPath('role', 'manager_it')->json();
        $this->actingAs($manager)->patchJson('/board/api/users/'.$atl->id, [])->assertForbidden();
        $this->deleteJson('/board/api/users/'.$created['id'])->assertForbidden();
        $this->actingAs($atl)->patchJson('/board/api/users/'.$manager->id, [])->assertForbidden();
        $this->deleteJson('/board/api/users/'.$manager->id)->assertForbidden();

        foreach ([$tl, $staff] as $member) {
            $this->actingAs($member)->get('/board')->assertOk()->assertDontSee('id="navDashboardBtn"', false);
            $this->get('/dashboard')->assertForbidden();
            $this->getJson('/dashboard/api')->assertForbidden();
            $this->getJson('/board/api/users')->assertForbidden();
            $this->postJson('/board/api/users', [])->assertForbidden();
            $this->patchJson('/board/api/users/'.$created['id'], [])->assertForbidden();
            $this->deleteJson('/board/api/users/'.$created['id'])->assertForbidden();
            $this->get('/board/api/export')->assertForbidden();
        }
    }

    public function test_only_atl_can_manage_users_and_history_blocks_permanent_delete(): void
    {
        $atl = $this->user('atl', '0000000101');
        $tl = $this->user('tl', '0000000102');
        $staff = $this->user('it_staff', '0000000103');

        $this->actingAs($tl)->getJson('/board/api/users')->assertForbidden();
        $created = $this->actingAs($atl)->postJson('/board/api/users', [
            'name' => 'New Staff', 'nip' => '0000000104', 'role' => 'it_staff', 'password' => 'password123', 'assignment_mode' => 'tl', 'tl_ids' => [$tl->id],
        ])->assertCreated()->json();
        $this->assertDatabaseHas('tl_staff', ['tl_id' => $tl->id, 'staff_id' => $created['id']]);

        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'History', 'prefix' => 'HIS'])->json();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => null, 'title' => 'Historical', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $created['id']])->json();
        $this->actingAs($atl)->deleteJson('/board/api/users/'.$created['id'])->assertJsonPath('deactivated', true);
        $this->assertDatabaseHas('users', ['id' => $created['id'], 'is_active' => false]);

        DB::table('users')->where('id', $created['id'])->update(['is_active' => false]);
        auth()->logout();
        $this->post('/login', ['nip' => '0000000104', 'password' => 'password123'])->assertSessionHasErrors('nip');
        $this->actingAs($atl)->getJson('/board/api/meta')->assertJsonMissing(['name' => 'New Staff']);
        $this->assertDatabaseHas('tasks', ['id' => $task['id'], 'assignee_id' => $created['id']]);
        DB::table('tasks')->where('id', $task['id'])->delete();
    }

    public function test_staff_assignment_modes_and_leading_zero_nip_are_validated(): void
    {
        $atl = $this->user('atl', '0000000111');
        $tlOne = $this->user('tl', '0000000112');
        $tlTwo = $this->user('tl', '0000000113');

        $direct = $this->actingAs($atl)->postJson('/board/api/users', ['name' => 'Direct Staff', 'nip' => '0012345678', 'role' => 'it_staff', 'password' => 'password123', 'assignment_mode' => 'atl', 'tl_ids' => []])->assertCreated()->json();
        $this->assertSame('0012345678', $direct['nip']);
        $this->assertDatabaseMissing('tl_staff', ['staff_id' => $direct['id']]);

        $multi = $this->postJson('/board/api/users', ['name' => 'Multi Staff', 'nip' => '0012345679', 'role' => 'it_staff', 'password' => 'password123', 'assignment_mode' => 'tl', 'tl_ids' => [$tlOne->id, $tlTwo->id]])->assertCreated()->json();
        $this->assertDatabaseCount('tl_staff', 2);
        $this->patchJson('/board/api/users/'.$multi['id'], ['name' => 'Multi Staff', 'nip' => '0012345679', 'role' => 'it_staff', 'password' => '', 'assignment_mode' => 'atl', 'tl_ids' => []])->assertOk();
        $this->assertDatabaseMissing('tl_staff', ['staff_id' => $multi['id']]);
        $this->postJson('/board/api/users', ['name' => 'Invalid NIP', 'nip' => '123', 'role' => 'it_staff', 'password' => 'password123', 'assignment_mode' => 'atl'])->assertStatus(422);
    }

    public function test_atl_dashboard_filters_completion_and_card_lists_match(): void
    {
        $atl = $this->user('atl', '0000000121');
        $staff = $this->user('it_staff', '0000000122');
        $this->actingAs($staff)->get('/dashboard')->assertForbidden();
        $this->getJson('/dashboard/api')->assertForbidden();
        $this->actingAs($atl)->get('/dashboard')->assertOk()->assertSee('Task Selesai');
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));
        $project = $this->postJson('/board/api/projects', ['name' => 'Dashboard', 'prefix' => 'DSH'])->assertCreated()->json();
        foreach (['/dashboard', '/board'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('navAllBoardsBtn')->assertSee('navDashboardBtn')
                ->assertSee('sidebarProjectTree')->assertSee('currentUserName')
                ->assertSee('sidebarToggleBtn')->assertSee('toggleWorkspaceSidebar()')
                ->assertSee('toggleDarkMode()')->assertSee('itflow/board.css')
                ->assertSee('itflow/dashboard.css')->assertSee('DSH');
        }
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => null,
            'title' => 'Task lama', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'critical',
            'assignee_id' => $staff->id])->assertCreated()->json();
        DB::table('tasks')->where('id', $task['id'])->update(['created_at' => '2026-10-20 00:00:00', 'due_date' => '2026-11-24']);
        $this->patchJson('/board/api/tasks/'.$task['id'].'/status', ['status' => 'done'])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $task['id'], 'completed_at' => now()->toDateTimeString()]);

        foreach (['today', '7d', 'mtd', 'ytd', 'all'] as $period) {
            $data = $this->getJson('/dashboard/api?period='.$period)->assertOk()->json();
            foreach (['new', 'done', 'overdue', 'critical'] as $key) {
                $list = $this->getJson('/dashboard/api?period='.$period.'&list='.$key)->assertOk()->json();
                $this->assertSame($data['counts'][$key], $list['count']);
                $this->assertCount($list['count'], $list['tasks']);
            }
            $this->assertSame(1, $data['counts']['done']);
            $this->assertSame(in_array($period, ['ytd', 'all'], true) ? 1 : 0, $data['counts']['new']);
            $this->assertSame(0, $data['counts']['overdue'] + $data['counts']['critical']);
        }
        $this->assertContains($task['id'], array_column($this->getJson('/dashboard/api?period=today&list=done')->json('tasks'), 'id'));
        DB::table('tasks')->where('id', $task['id'])->delete();
        $this->travelBack();
    }

    public function test_all_status_paths_record_completion_and_reopening_clears_it(): void
    {
        $atl = $this->user('atl', '0000000131');
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Completions', 'prefix' => 'CMP'])->assertCreated()->json();
        $payload = ['project_id' => $project['id'], 'sub_project_id' => null, 'title' => 'Track completion',
            'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $atl->id];

        $createdDone = $this->postJson('/board/api/tasks', $payload + ['status' => 'done'])->assertCreated()->json();
        $this->assertDatabaseHas('tasks', ['id' => $createdDone['id'], 'completed_at' => now()->toDateTimeString()]);

        $edited = $this->postJson('/board/api/tasks', $payload + ['status' => 'todo'])->assertCreated()->json();
        $this->patchJson('/board/api/tasks/'.$edited['id'], [
            'title' => 'Track completion', 'status' => 'done', 'sub_project_id' => null,
            'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $atl->id,
        ])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $edited['id'], 'completed_at' => now()->toDateTimeString()]);

        $moved = $this->postJson('/board/api/tasks', $payload + ['status' => 'todo'])->assertCreated()->json();
        $this->patchJson('/board/api/tasks/'.$moved['id'].'/status', ['status' => 'done'])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $moved['id'], 'completed_at' => now()->toDateTimeString()]);
        $this->patchJson('/board/api/tasks/'.$moved['id'].'/status', ['status' => 'todo'])->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $moved['id'], 'completed_at' => null]);
        DB::table('tasks')->whereIn('id', [$createdDone['id'], $edited['id'], $moved['id']])->delete();
        $this->travelBack();
    }

    public function test_follow_up_combines_overdue_and_critical_without_duplicates(): void
    {
        $atl = $this->user('atl', '0000000141');
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Follow up', 'prefix' => 'FUP'])->assertCreated()->json();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => null,
            'title' => 'Critical overdue', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'critical',
            'assignee_id' => $atl->id])->assertCreated()->json();
        DB::table('tasks')->where('id', $task['id'])->update(['due_date' => '2026-11-24']);

        $data = $this->getJson('/dashboard/api?period=7d')->assertOk()->json();
        $this->assertSame(1, $data['counts']['overdue']);
        $this->assertSame(1, $data['counts']['critical']);
        $this->assertCount(1, $data['follow_up']);
        $this->assertTrue($data['follow_up'][0]['overdue']);
        $this->assertTrue($data['follow_up'][0]['critical']);
        DB::table('tasks')->where('id', $task['id'])->delete();
        $this->travelBack();
    }

    public function test_dashboard_workload_follows_assignee_change_and_matches_clicked_list(): void
    {
        $atl = $this->user('atl', '0000000151');
        $firstPic = $this->user('it_staff', '0000000152');
        $secondPic = $this->user('it_staff', '0000000153');
        $firstPic->update(['name' => 'PIC Pertama']);
        $secondPic->update(['name' => 'PIC Kedua']);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Workload', 'prefix' => 'WRK'])->assertCreated()->json();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => null,
            'title' => 'PIC task', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $firstPic->id])->assertCreated()->json();

        $before = $this->getJson('/dashboard/api?period=7d')->assertOk()->json('workload');
        $this->assertSame(['pic_id' => $firstPic->id, 'pic' => 'PIC Pertama', 'todo' => 1, 'in_progress' => 0], $before[0]);
        $list = $this->getJson('/dashboard/api?period=7d&workload=1&pic='.$firstPic->id)->assertOk()->json();
        $this->assertSame($before[0]['todo'] + $before[0]['in_progress'], $list['count']);
        $this->assertSame('PIC Pertama', $list['tasks'][0]['pic']);

        $this->patchJson('/board/api/tasks/'.$task['id'], ['title' => 'PIC task', 'status' => 'in_progress',
            'sub_project_id' => null, 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $secondPic->id])->assertOk();
        $after = $this->getJson('/dashboard/api?period=7d')->assertOk()->json('workload');
        $this->assertSame(['pic_id' => $secondPic->id, 'pic' => 'PIC Kedua', 'todo' => 0, 'in_progress' => 1], $after[0]);
        $this->getJson('/dashboard/api?period=7d&workload=1&pic='.$firstPic->id)->assertJsonPath('count', 0);
        $this->getJson('/dashboard/api?period=7d&workload=1&pic='.$secondPic->id)->assertJsonPath('count', 1)->assertJsonPath('tasks.0.id', $task['id']);
        DB::table('tasks')->where('id', $task['id'])->delete();
        $this->travelBack();
    }


    public function test_project_task_detail_and_role_access_persist(): void
    {
        $atl = $this->user('atl', '0000000001');
        $staff = $this->user('it_staff', '0000000002');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Test Project', 'prefix' => 'TST', 'sub_projects' => ['Initial']])
            ->assertCreated()->json();
        $sub = DB::table('sub_projects')->where('project_id', $project['id'])->first();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => $sub->id,
            'title' => 'Server setup', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $atl->id, 'subtasks' => ['Prepare config']])->assertCreated()->json();
        $this->assertSame('TST-101', $task['code']);
        $this->patchJson('/board/api/tasks/'.$task['id'], ['title' => 'Server setup updated', 'description' => 'Network config',
            'status' => 'in_progress', 'sub_project_id' => $sub->id, 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $atl->id, 'subtasks' => [['id' => $task['subtasks'][0]['id'], 'title' => 'Prepare config', 'done' => true]],
            'comment' => 'Ready for test'])->assertOk();
        $this->patchJson('/board/api/tasks/'.$task['id'].'/status', ['status' => 'done'])->assertOk();
        $this->getJson('/board/api/tasks/'.$task['id'])->assertOk()->assertJsonPath('status', 'done')
            ->assertJsonPath('subtasks.0.done', 1)->assertJsonPath('comments.0.text', 'Ready for test');
        $this->actingAs($staff)->getJson('/board/api/tasks/'.$task['id'])->assertNotFound();
        $this->patchJson('/board/api/tasks/'.$task['id'].'/status', ['status' => 'todo'])->assertNotFound();
        $this->get('/board/api/export')->assertForbidden();
    }

    public function test_board_renders_reference_and_rejects_invalid_task_pairs(): void
    {
        $staff = $this->user('it_staff', '0000000003');
        $project = $this->actingAs($staff)->postJson('/board/api/projects', ['name' => 'Network', 'prefix' => 'NET',
            'sub_projects' => ['Routing']])->assertCreated()->json();
        $other = $this->postJson('/board/api/projects', ['name' => 'Devices', 'prefix' => 'DEV',
            'sub_projects' => ['Hardware']])->assertCreated()->json();
        $sub = DB::table('sub_projects')->where('project_id', $project['id'])->first();
        $this->postJson('/board/api/tasks', ['project_id' => $other['id'], 'sub_project_id' => $sub->id, 'title' => 'Invalid',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $staff->id])->assertStatus(422);
        $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => $sub->id, 'title' => 'Invalid',
            'status' => 'todo', 'category' => 'development', 'priority' => 'high', 'assignee_id' => $staff->id])->assertStatus(422);
        $this->get('/board')->assertOk()->assertSee('mainAppContainer')->assertSee('detailModal')->assertSee('newBoardModal')
            ->assertSee('<style id="sns-fluent">', false)->assertSee("classList.add('sns-boot')", false)
            ->assertSee('id="sns-chrome"', false)->assertSee('id="sns-light"', false);
    }

    public function test_atl_can_download_four_sheet_excel(): void
    {
        $atl = $this->user('atl', '0000000004');
        $response = $this->actingAs($atl)->get('/board/api/export?period=1d');
        $response->assertOk()->assertDownload('Rekap_ITFlow_1D_'.now()->format('Y-m-d').'.xlsx');
        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertSame('PK', file_get_contents($path, false, null, 0, 2));
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $this->assertSame(['Rekap Detail Task', 'Rekap Kinerja PIC', 'Rekap Per Project', 'Rekap Per Sub-Project'], $workbook->getSheetNames());
    }

    public function test_excel_sub_project_recap_respects_project_and_period(): void
    {
        $atl = $this->user('atl', '0000000904');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Export Board', 'prefix' => 'EXP'])->assertCreated()->json();
        $otherProject = $this->postJson('/board/api/projects', ['name' => 'Other Board', 'prefix' => 'OTH'])->assertCreated()->json();
        $subId = DB::table('sub_projects')->insertGetId(['project_id' => $project['id'], 'name' => 'Active Export']);
        DB::table('sub_projects')->insert(['project_id' => $project['id'], 'name' => 'Empty Export']);
        DB::table('sub_projects')->insert(['project_id' => $otherProject['id'], 'name' => 'Excluded Export']);
        foreach ([[$subId, 'done'], [$subId, 'todo'], [null, 'in_progress'], [$subId, 'done']] as $index => [$subProjectId, $status]) {
            $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => $subProjectId,
                'title' => 'Export '.$index, 'status' => $status, 'category' => 'maintenance', 'priority' => 'high',
                'assignee_id' => $atl->id])->assertCreated()->json();
            DB::table('tasks')->where('id', $task['id'])->update(['created_at' => $index === 3 ? '2026-11-01 12:00:00' : '2026-11-02 12:00:00']);
        }

        $response = $this->get('/board/api/export?project=EXP&period=custom&start_date=2026-11-02&end_date=2026-11-02')->assertOk();
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname());
        $sheet = $workbook->getSheetByName('Rekap Per Sub-Project');
        $this->assertSame([
            ['EXP', 'Export Board', 'Active Export', 2, 1, null, 1, '50%'],
            ['EXP', 'Export Board', 'Empty Export', null, null, null, null, '0%'],
            ['EXP', 'Export Board', 'Tanpa Sub-Project', 1, null, 1, null, '0%'],
            ['TOTAL', '1 Project', '2 Sub-Project', 3, 1, 1, 1, '33%'],
        ], $sheet->rangeToArray('A5:H8', null, false, false));
        $this->assertSame(8, $sheet->getHighestRow());
        DB::table('tasks')->where('project_id', $project['id'])->delete();
    }

    public function test_excel_exports_task_lifecycle_details_and_delivery_counts(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-03 12:00:00', 'Asia/Jakarta'));
        $atl = $this->user('atl', '0000000905');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Delivery Board', 'prefix' => 'DLV',
            'sub_projects' => ['Delivery Sub']])->assertCreated()->json();
        $subId = DB::table('sub_projects')->where('project_id', $project['id'])->value('id');
        $cases = [
            ['done', '2026-12-02', '2026-12-02 16:59:59', 'Selesai On Time'],
            ['done', '2026-12-02', '2026-12-02 17:00:00', 'Selesai Terlambat'],
            ['in_progress', '2026-12-02', null, 'Overdue Aktif'],
            ['todo', '2026-12-03', null, 'Belum Jatuh Tempo / Tanpa Deadline'],
            ['done', '2026-12-02', null, 'Tidak Dapat Ditentukan'],
            ['todo', null, null, 'Belum Jatuh Tempo / Tanpa Deadline'],
        ];
        foreach ($cases as $index => [$status, $dueDate, $completedAt, $label]) {
            $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => $subId,
                'title' => 'Delivery '.$index, 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
                'assignee_id' => $atl->id])->assertCreated()->json();
            DB::table('tasks')->where('id', $task['id'])->update(['status' => $status, 'due_date' => $dueDate,
                'completed_at' => $completedAt, 'started_at' => '2026-12-01 01:02:03', 'start_date' => '2026-12-01',
                'original_due_date' => '2026-12-01', 'description' => 'Full description', 'completion_notes' => 'Verified result',
                'blocked_reason' => 'Waiting approval', 'jira_issue_id' => 'JIRA-'.$index]);
        }
        DB::table('task_comments')->insert(['task_id' => $task['id'], 'user_id' => $atl->id, 'body' => 'Export comment',
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('task_histories')->insert(['task_id' => $task['id'], 'changed_by' => $atl->id, 'changed_field' => 'due_date',
            'old_value' => '2026-12-01', 'new_value' => '2026-12-02', 'reason' => 'Approved extension', 'changed_at' => '2026-12-02 01:00:00']);

        $response = $this->get('/board/api/export?project=DLV&period=all')->assertOk();
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname());
        $detail = $workbook->getSheetByName('Rekap Detail Task');
        $this->assertSame('Mulai Aktual (started_at)', $detail->getCell('T6')->getValue());
        $this->assertSame('Selesai Aktual (completed_at)', $detail->getCell('U6')->getValue());
        foreach ($cases as $index => [$status, $dueDate, $completedAt, $label]) {
            $row = $index + 7;
            $this->assertSame('2026-12-01 08:02:03', $detail->getCell('T'.$row)->getValue());
            $this->assertSame($label, $detail->getCell('Z'.$row)->getValue());
        }
        $this->assertSame('2026-12-02 23:59:59', $detail->getCell('U7')->getValue());
        $this->assertSame('2026-12-03 00:00:00', $detail->getCell('U8')->getValue());
        $this->assertSame('-', $detail->getCell('U11')->getValue());
        $this->assertSame('Full description', $detail->getCell('O7')->getValue());
        $this->assertSame($atl->nip, $detail->getCell('Q7')->getValue());
        $this->assertSame('Verified result', $detail->getCell('V7')->getValue());
        $this->assertSame('Waiting approval', $detail->getCell('W7')->getValue());
        $this->assertStringContainsString('Export comment', $detail->getCell('AA12')->getValue());
        $this->assertStringContainsString('due_date | 2026-12-01 -> 2026-12-02 | Approved extension', $detail->getCell('AB12')->getValue());
        foreach (['Rekap Kinerja PIC' => 'K', 'Rekap Per Project' => 'I', 'Rekap Per Sub-Project' => 'I'] as $name => $column) {
            $sheet = $workbook->getSheetByName($name);
            $end = $column === 'K' ? 'O' : 'M';
            $this->assertSame([[1, 1, 1, 2, 1]], $sheet->rangeToArray($column.'5:'.$end.'5', null, false, false));
            $last = $sheet->getHighestRow();
            $this->assertSame([[1, 1, 1, 2, 1]], $sheet->rangeToArray($column.$last.':'.$end.$last, null, false, false));
        }
        $this->travelBack();
    }

    public function test_general_task_survives_board_reload_edit_and_excel(): void
    {
        $atl = $this->user('atl', '0000000005');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'General Board', 'prefix' => 'GEN'])->assertCreated()->json();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => null,
            'title' => 'General task', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $atl->id])->assertCreated()->assertJsonPath('sub_project_id', null)->json();

        $this->get('/board')->assertOk()->assertSee('General task');
        $this->patchJson('/board/api/tasks/'.$task['id'], ['title' => 'Edited general task', 'status' => 'in_progress',
            'sub_project_id' => null, 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $atl->id,
            'subtasks' => []])->assertOk()->assertJsonPath('sub_project_id', null);
        $this->get('/board')->assertOk()->assertSee('Edited general task');

        $response = $this->get('/board/api/export?period=all');
        $response->assertOk()->assertDownload();
        $workbook = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname());
        $rows = $workbook->getSheetByName('Rekap Detail Task')->rangeToArray('A1:N10');
        $this->deleteJson('/board/api/tasks/'.$task['id'])->assertOk();
        $this->assertContains('Umum / Tanpa Sub-Project', array_merge(...$rows), json_encode($rows));
    }

    public function test_deletion_checks_all_tasks_including_invisible_tasks(): void
    {
        $atl = $this->user('atl', '0000000006');
        $staff = $this->user('it_staff', '0000000007');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Shared', 'prefix' => 'SHR',
            'sub_projects' => ['Used', 'Empty']])->assertCreated()->json();
        $used = DB::table('sub_projects')->where('project_id', $project['id'])->where('name', 'Used')->first();
        $empty = DB::table('sub_projects')->where('project_id', $project['id'])->where('name', 'Empty')->first();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => $used->id,
            'title' => 'Hidden from staff', 'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high',
            'assignee_id' => $atl->id])->assertCreated()->json();

        $this->actingAs($staff)->deleteJson('/board/api/sub-projects/'.$used->id)->assertStatus(409)
            ->assertJsonPath('message', 'Sub-project tidak dapat dihapus karena masih memiliki task.');
        $this->deleteJson('/board/api/projects/'.$project['id'])->assertStatus(409);
        $this->deleteJson('/board/api/sub-projects/'.$empty->id)->assertOk();
        $this->assertDatabaseHas('tasks', ['id' => $task['id'], 'sub_project_id' => $used->id]);

        $this->actingAs($atl)->deleteJson('/board/api/tasks/'.$task['id'])->assertOk();
        $this->actingAs($staff)->deleteJson('/board/api/sub-projects/'.$used->id)->assertOk();
        $this->deleteJson('/board/api/projects/'.$project['id'])->assertOk();
        $this->assertDatabaseMissing('projects', ['id' => $project['id']]);
    }

    public function test_general_task_blocks_project_deletion_after_sub_project_is_removed(): void
    {
        $atl = $this->user('atl', '0000000008');
        $tl = $this->user('tl', '0000000009');
        $project = $this->actingAs($atl)->postJson('/board/api/projects', ['name' => 'Shared General', 'prefix' => 'SGN',
            'sub_projects' => ['Empty']])->assertCreated()->json();
        $sub = DB::table('sub_projects')->where('project_id', $project['id'])->first();
        $task = $this->postJson('/board/api/tasks', ['project_id' => $project['id'], 'sub_project_id' => null,
            'title' => 'Invisible general task', 'status' => 'todo', 'category' => 'maintenance',
            'priority' => 'high', 'assignee_id' => $atl->id])->assertCreated()->json();

        $this->actingAs($tl)->deleteJson('/board/api/sub-projects/'.$sub->id)->assertOk();
        $this->deleteJson('/board/api/projects/'.$project['id'])->assertStatus(409)
            ->assertJsonPath('message', 'Project tidak dapat dihapus karena masih memiliki task.');
        $this->actingAs($atl)->deleteJson('/board/api/tasks/'.$task['id'])->assertOk();
    }
}
