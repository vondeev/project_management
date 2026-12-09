<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\IsolatedDatabase;
use Tests\TestCase;

class FinanceWorkspaceTest extends TestCase
{
    use IsolatedDatabase;

    public function test_developer_switcher_labels_and_board_data_follow_each_workspace(): void
    {
        $developer = $this->member('Developer', 'developer', 'finance');
        DB::table('workspace_memberships')->insert(['user_id' => $developer->id, 'workspace' => 'it']);
        $this->actingAs($developer);
        foreach (['it' => '', 'finance' => '/finance'] as $key => $prefix) {
            $project = $this->postJson($prefix.'/board/api/projects', ['name' => $key.' unique board', 'prefix' => strtoupper($key)])
                ->assertCreated()->json('id');
            $this->postJson($prefix.'/board/api/tasks', ['project_id' => $project, 'title' => $key.' unique task',
                'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $developer->id])->assertCreated();
        }
        foreach (['finance', 'it', 'finance'] as $key) {
            $path = $key === 'finance' ? '/finance/board' : '/board';
            $label = $key === 'finance' ? 'Finance Internal' : 'IT Internal';
            $other = $key === 'finance' ? 'it' : 'finance';
            $this->post('/workspace/switch', ['workspace' => $key])->assertRedirect($path);
            $page = $this->get($path)->assertOk();
            $page->assertSee('<title>'.$label, false)
                ->assertSee('<option value="it"'.($key === 'it' ? ' selected' : '').'>IT Internal</option>', false)
                ->assertSee('<option value="finance"'.($key === 'finance' ? ' selected' : '').'>Finance Internal</option>', false)
                ->assertSee($key.' unique task')->assertDontSee($other.' unique task')
                ->assertSee($key.' unique board')->assertDontSee($other.' unique board');
            $this->assertSame($key, $developer->fresh()->default_workspace);
        }
    }

    private function resources(User $actor, string $workspace): array
    {
        $base = ($workspace === 'finance' ? '/finance' : '').'/board/api';
        $this->actingAs($actor);
        $project = $this->postJson($base.'/projects', ['name' => $workspace.' private project',
            'prefix' => strtoupper($workspace), 'sub_projects' => ['Private child'],
            'owner_id' => $actor->id, 'lifecycle_status' => 'in_progress',
            'start_date' => '2026-12-01', 'target_end_date' => '2026-12-31'])->assertCreated()->json('id');
        $subproject = DB::table('sub_projects')->where('project_id', $project)->value('id');
        $task = $this->postJson($base.'/tasks', ['project_id' => $project, 'sub_project_id' => $subproject,
            'title' => $workspace.' confidential task', 'status' => 'todo', 'category' => 'maintenance',
            'priority' => 'high', 'assignee_id' => $actor->id, 'due_date' => '2026-12-09'])->assertCreated()->json('id');
        $milestone = $this->postJson($base.'/milestones', ['project_id' => $project,
            'name' => $workspace.' private milestone', 'owner_id' => $actor->id,
            'start_date' => '2026-12-01', 'due_date' => '2026-12-09'])->assertCreated()->json('milestone.id');
        $uat = $this->postJson($base.'/uat-sessions', ['project_id' => $project,
            'type' => 'user_acceptance_test', 'name' => $workspace.' private acceptance',
            'tester_id' => $actor->id, 'start_date' => '2026-12-01', 'due_date' => '2026-12-09'])
            ->assertCreated()->json('session.id');
        $case = $this->postJson($base.'/uat-sessions/'.$uat.'/cases', ['scenario' => 'Private scenario',
            'expected_result' => 'Accepted', 'tester_id' => $actor->id, 'required' => true])
            ->assertCreated()->json('session.cases.0.id');
        $evidence = $this->postJson($base.'/uat-sessions/'.$uat.'/evidence', [
            'evidence_file' => UploadedFile::fake()->createWithContent('proof.txt', $workspace.' confidential evidence'),
        ])->assertCreated()->assertJsonPath('evidence.download_url', url($base.'/uat-evidence/'.(DB::table('uat_evidence')->max('id'))))
            ->json('evidence.id');
        $snapshot = $this->postJson($base.'/kpi/snapshots', ['start_date' => '2026-12-01', 'end_date' => '2026-12-09'])
            ->assertCreated()->json('snapshot.id');

        return compact('project', 'subproject', 'task', 'milestone', 'uat', 'case', 'evidence', 'snapshot');
    }

    public function test_existing_resource_ids_and_downloads_are_isolated_even_for_developer(): void
    {
        Storage::set('uat_evidence', Storage::fake('finance_workspace_evidence'));
        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:00:00', 'UTC'));
        $developer = $this->member('0000000030', 'developer', 'it');
        DB::table('workspace_memberships')->insert(['user_id' => $developer->id, 'workspace' => 'finance']);
        $it = $this->resources($developer, 'it');
        $finance = $this->resources($developer, 'finance');

        foreach ([['/finance', $it, $finance, 'finance', 'it'], ['', $finance, $it, 'it', 'finance']] as [$prefix, $foreign, $own, $workspace, $other]) {
            $base = $prefix.'/board/api';
            foreach (['projects' => 'project', 'sub-projects' => 'subproject', 'tasks' => 'task',
                'milestones' => 'milestone', 'uat-sessions' => 'uat', 'uat-evidence' => 'evidence', 'kpi/snapshots' => 'snapshot'] as $path => $key) {
                $this->getJson($base.'/'.$path.'/'.$foreign[$key])->assertNotFound();
                $this->getJson($base.'/'.$path.'/'.$own[$key])->assertOk();
            }
            foreach (['projects' => 'project', 'sub-projects' => 'subproject', 'tasks' => 'task',
                'milestones' => 'milestone', 'uat-sessions' => 'uat'] as $path => $key) {
                $this->patchJson($base.'/'.$path.'/'.$foreign[$key], [])->assertNotFound();
                $this->deleteJson($base.'/'.$path.'/'.$foreign[$key], ['change_reason' => 'Forbidden'])->assertNotFound();
            }
            $this->get($prefix.'/board?project='.$foreign['project'])->assertNotFound();
            $this->postJson($base.'/milestones/'.$foreign['milestone'].'/approve')->assertNotFound();
            $this->postJson($base.'/uat-sessions/'.$foreign['uat'].'/sign-off')->assertNotFound();
            $this->postJson($base.'/uat-sessions/'.$foreign['uat'].'/evidence')->assertNotFound();
            $this->patchJson($base.'/uat-sessions/'.$own['uat'].'/cases/'.$foreign['case'], [])->assertNotFound();
            $this->postJson($base.'/uat-sessions/'.$own['uat'].'/cases/'.$foreign['case'].'/results')->assertNotFound();
            $this->postJson($base.'/uat-sessions/'.$own['uat'].'/cases/'.$foreign['case'].'/bug-fix')->assertNotFound();
            $this->getJson($base.'/kpi/snapshots/'.$foreign['snapshot'].'/details?metric=task_completion&bucket=denominator')->assertNotFound();
            foreach (['management-reports', 'management-reports/details', 'management-reports/export'] as $path) {
                $this->postJson($base.'/'.$path, ['snapshot_id' => $foreign['snapshot']])->assertNotFound();
            }
            foreach (['milestones', 'uat-sessions', 'kpi/reports', 'management-reports', 'management-reports/export'] as $path) {
                $this->postJson($base.'/'.$path, ['project_id' => $foreign['project']])->assertNotFound();
            }
            $this->getJson($base.'/export?period=all&project='.strtoupper($other))->assertNotFound();
            $this->getJson($base.'/export?period=all&preview=1')->assertOk()->assertJsonPath('count', 1);
            $this->getJson($prefix.'/dashboard/api?period=all')->assertOk()->assertDontSee($other.' confidential task');
            $this->getJson($base.'/management-reports/meta')->assertOk()->assertJsonCount(1, 'projects')->assertJsonCount(1, 'snapshots.data');
            $report = $this->postJson($base.'/management-reports/details', ['period' => 'mtd', 'section' => 'tasks'])
                ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $own['task']);
            $this->assertStringNotContainsString($other.' confidential task', $report->getContent());

            foreach ([['GET', '/export?period=all', []], ['POST', '/management-reports/export', ['snapshot_id' => $own['snapshot']]]] as [$method, $path, $data]) {
                $download = $this->json($method, $base.$path, $data)->assertOk();
                $book = IOFactory::load($download->baseResponse->getFile()->getPathname());
                $cells = json_encode(array_map(fn ($sheet) => $sheet->toArray(), $book->getAllSheets()));
                $this->assertStringContainsString($workspace.' confidential task', $cells);
                $this->assertStringNotContainsString($other.' confidential task', $cells);
                $this->assertStringNotContainsString($other.' private project', $cells);
                $book->disconnectWorksheets();
            }
        }
        Storage::disk('uat_evidence')->assertExists(DB::table('uat_evidence')->where('id', $it['evidence'])->value('path'));
        $this->assertDatabaseCount('tasks', 2);
        $this->deleteJson('/finance/board/api/tasks/'.$finance['task'])->assertOk();
        $input = ['start_date' => '2026-12-01', 'end_date' => '2026-12-09'];
        $itReport = $this->postJson('/board/api/kpi/reports', $input)->assertOk()->json('report');
        $financeReport = $this->postJson('/finance/board/api/kpi/reports', $input)->assertOk()->json('report');
        $this->assertNotContains('deleted_task_history_without_tombstone', array_column($itReport['kpis']['task_completion']['quality']['reasons'], 'code'));
        $this->assertContains('deleted_task_history_without_tombstone', array_column($financeReport['kpis']['task_completion']['quality']['reasons'], 'code'));
        $this->travelBack();
    }

    public function test_workspace_user_management_and_it_only_reader_exceptions(): void
    {
        $it = $this->member('0000000040', 'manager_it', 'it');
        $finance = $this->member('2408850915', 'atl', 'finance');
        $itTl = $this->member('0000000041', 'tl', 'it');
        $financeTl = $this->member('0000000042', 'tl', 'finance');
        $staff = $this->member('0000000043', 'it_staff', 'finance');
        foreach ([[$it, '/board/api', $itTl, $financeTl], [$finance, '/finance/board/api', $financeTl, $itTl]] as [$manager, $base, $ownTl, $foreignTl]) {
            $this->actingAs($manager)->getJson($base.'/users')->assertOk()->assertDontSee($foreignTl->nip);
            $payload = ['name' => 'Managed staff', 'nip' => '00000000'.($manager->id + 60), 'role' => 'it_staff',
                'password' => 'individual123', 'assignment_mode' => 'tl', 'tl_ids' => [$ownTl->id]];
            $created = $this->postJson($base.'/users', $payload)->assertCreated()->json('id');
            $this->assertDatabaseHas('tl_staff', ['tl_id' => $ownTl->id, 'staff_id' => $created]);
            $this->patchJson($base.'/users/'.$created, array_replace($payload, ['tl_ids' => [$foreignTl->id]]))->assertUnprocessable();
            $this->patchJson($base.'/users/'.$created, array_replace($payload, ['role' => 'developer']))->assertForbidden();
            $this->patchJson($base.'/users/'.$foreignTl->id, $payload)->assertNotFound();
            $this->deleteJson($base.'/users/'.$foreignTl->id)->assertNotFound();
        }
        foreach ([$financeTl, $staff] as $actor) {
            $this->actingAs($actor)->getJson('/finance/board/api/users')->assertForbidden();
            $this->postJson('/finance/board/api/users', [])->assertForbidden();
            $this->patchJson('/finance/board/api/users/'.$staff->id, [])->assertForbidden();
            $this->deleteJson('/finance/board/api/users/'.$staff->id)->assertForbidden();
        }
        DB::table('workspace_memberships')->insert(['user_id' => $itTl->id, 'workspace' => 'finance']);
        $this->actingAs($finance)->deleteJson('/finance/board/api/users/'.$itTl->id)->assertForbidden();
        $this->patchJson('/finance/board/api/users/'.$itTl->id, [])->assertForbidden();
        foreach (['cross_team_reader_id', 'export_reader_id'] as $setting) {
            config(['itflow.cross_team_reader_id' => null, 'itflow.export_reader_id' => null, 'itflow.'.$setting => $itTl->id]);
            $this->actingAs($itTl)->getJson('/board/api/export?preview=1')->assertOk();
            $this->getJson('/finance/board/api/export?preview=1')->assertForbidden();
            $this->assertFalse($itTl->canReadAllItflowTasks());
        }
    }

    public function test_individual_activation_preserves_other_accounts_and_finance_logout_works(): void
    {
        $this->artisan('itflow:import-finance-users')->assertSuccessful();
        $before = User::where('nip', '0126101556')->firstOrFail()->password;
        $this->post('/login', ['nip' => '2408850915', 'password' => 'individual-zenia'])->assertSessionHasErrors('nip');
        foreach ([['2408850915', 'individual-zenia'], ['0126101556', 'individual-dhea'], ['126051392', 'individual-iskandar']] as [$nip, $password]) {
            $this->artisan('itflow:activate-finance-user')->expectsQuestion('NIP Finance', $nip)
                ->expectsQuestion('Password individu (minimal 8 karakter)', $password)->assertSuccessful();
            $user = User::where('nip', $nip)->firstOrFail();
            $this->assertTrue(Hash::check($password, $user->password));
            $this->assertTrue($user->is_active);
            $this->post('/login', ['nip' => $nip, 'password' => $password])->assertRedirect('/finance/board');
            $this->post('/logout')->assertRedirect('/login');
            $this->assertGuest();
        }
        $this->assertNotSame($before, User::where('nip', '0126101556')->firstOrFail()->password);
        $this->assertFalse(Hash::check('individual-zenia', User::where('nip', '0126101556')->firstOrFail()->password));
        $activeHash = User::where('nip', '2408850915')->firstOrFail()->password;
        $this->artisan('itflow:activate-finance-user')->expectsQuestion('NIP Finance', '2408850915')->assertFailed();
        $this->artisan('itflow:import-finance-users')->assertSuccessful();
        $this->assertSame($activeHash, User::where('nip', '2408850915')->firstOrFail()->password);
        $this->assertDatabaseCount('users', 13);
        foreach (['25111001223', '126031337', '126041372'] as $nip) {
            $this->assertDatabaseMissing('users', ['nip' => $nip]);
        }
    }

    public function test_developer_command_enforces_case_insensitive_username_and_both_workspaces(): void
    {
        $this->artisan('itflow:create-developer')
            ->expectsQuestion('Password Developer (minimal 8 karakter)', 'individual-developer')
            ->doesntExpectOutputToContain('individual-developer')->assertSuccessful();
        $developer = User::where('username', 'Developer')->firstOrFail();
        $this->assertSame('Developer', $developer->nip);
        $this->assertSame('developer', $developer->role);
        $this->assertNotSame('individual-developer', $developer->password);
        $this->assertTrue(Hash::check('individual-developer', $developer->password));
        $this->assertTrue($developer->belongsToWorkspace('it'));
        $this->assertTrue($developer->belongsToWorkspace('finance'));
        $original = $developer->getRawOriginal();
        $this->artisan('itflow:create-developer')->assertFailed();
        $this->assertSame($original, $developer->fresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 1);
        $this->post('/login', ['nip' => 'Developer', 'password' => 'individual-developer'])->assertRedirect('/board');
        $this->assertAuthenticatedAs($developer);
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['nip' => 'dEvElOpEr', 'password' => 'individual-developer'])->assertRedirect('/board');
        $this->assertAuthenticatedAs($developer);
        $this->post('/workspace/switch', ['workspace' => 'finance'])->assertRedirect('/finance/board');
        $this->assertSame('finance', $developer->fresh()->default_workspace);
        $this->post('/workspace/switch', ['workspace' => 'it'])->assertRedirect('/board');
        $this->assertSame('it', $developer->fresh()->default_workspace);
        $this->patchJson('/board/api/users/'.$developer->id, ['is_active' => false])->assertForbidden();
        $this->assertTrue($developer->fresh()->is_active);
    }

    #[TestWith(['username', 'Developer'])]
    #[TestWith(['username', 'dEvElOpEr'])]
    #[TestWith(['nip', 'Developer'])]
    #[TestWith(['nip', 'DEVELOPER'])]
    public function test_developer_bootstrap_refuses_conflicts_without_changing_existing_accounts(string $field, string $value): void
    {
        $existing = $this->member('0123456789', 'it_staff', 'it');
        $existing->update([$field => $value]);
        $original = $existing->fresh()->getRawOriginal();

        $this->artisan('itflow:create-developer')
            ->expectsOutput('Username atau NIP Developer sudah dipakai; akun tidak diubah.')->assertFailed();

        $this->assertSame($original, $existing->fresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('workspace_memberships', 1);
        $this->assertFalse($existing->belongsToWorkspace('finance'));
        $this->post('/login', ['nip' => 'Developer', 'password' => 'password123'])->assertSessionHasErrors('nip');
        $this->assertGuest();
    }

    public function test_developer_bootstrap_rejects_short_password_without_creating_an_account(): void
    {
        $this->artisan('itflow:create-developer')
            ->expectsQuestion('Password Developer (minimal 8 karakter)', 'short')
            ->doesntExpectOutputToContain('short')->assertFailed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('workspace_memberships', 0);
    }

    #[TestWith(['it', 'manager_it', '1987654321', '/board'])]
    #[TestWith(['finance', 'atl', '2408850915', '/finance/board'])]
    public function test_employee_nips_reserve_developer_and_login_preserves_leading_zeroes(string $workspace, string $role, string $nip, string $board): void
    {
        $manager = $this->member($nip, $role, $workspace);
        $this->post('/login', ['nip' => $nip, 'password' => 'password123'])->assertRedirect($board);
        $this->assertAuthenticatedAs($manager);
        $payload = ['name' => 'Employee', 'nip' => '0123456789', 'role' => 'it_staff',
            'password' => 'individual-employee', 'assignment_mode' => 'atl'];
        $staffId = $this->postJson($board.'/api/users', $payload)->assertCreated()->json('id');
        $staff = User::findOrFail($staffId);
        $original = $staff->getRawOriginal();
        $this->assertSame('0123456789', $staff->nip);

        foreach (['Developer', 'developer', ''] as $invalid) {
            $this->postJson($board.'/api/users', array_replace($payload, ['nip' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('nip');
            $this->patchJson($board.'/api/users/'.$staffId, array_replace($payload, ['nip' => $invalid]))
                ->assertUnprocessable()->assertJsonValidationErrors('nip');
        }
        $this->postJson($board.'/api/users', array_replace($payload, ['nip' => '0987654321', 'username' => 'Developer']))
            ->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertSame($original, $staff->fresh()->getRawOriginal());
        $this->assertDatabaseCount('users', 2);
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', ['nip' => '123456789', 'password' => 'individual-employee'])->assertSessionHasErrors('nip');
        $this->assertGuest();
        $this->post('/login', ['nip' => '0123456789', 'password' => 'individual-employee'])->assertRedirect($board);
        $this->assertAuthenticatedAs($staff);
    }

    private function member(string $nip, string $role, string $workspace): User
    {
        $user = User::create(['name' => $nip, 'nip' => $nip, 'role' => $role,
            'default_workspace' => $workspace, 'is_active' => true, 'password' => 'password123']);
        DB::table('workspace_memberships')->insertOrIgnore(['user_id' => $user->id, 'workspace' => $workspace]);

        return $user;
    }

    public function test_login_workspace_isolation_developer_and_finance_staff(): void
    {
        $developer = $this->member('0000000001', 'developer', 'it');
        $developer->update(['username' => 'Developer']);
        DB::table('workspace_memberships')->insert(['user_id' => $developer->id, 'workspace' => 'finance']);
        $zen = $this->member('2408850915', 'atl', 'finance');
        $staff = $this->member('0126101556', 'it_staff', 'finance');
        $farhan = $this->member('0000000002', 'atl', 'it');

        foreach ([[$developer, 'developer', '/board'], [$zen, $zen->nip, '/finance/board'],
            [$staff, $staff->nip, '/finance/board'], [$farhan, $farhan->nip, '/board']] as [$account, $login, $route]) {
            auth()->logout();
            $this->post('/login', ['nip' => $login, 'password' => 'password123'])->assertRedirect($route);
        }
        $this->actingAs($zen)->get('/board')->assertForbidden();
        $this->actingAs($farhan)->get('/finance/board')->assertForbidden();
        $this->actingAs($developer)->post('/workspace/switch', ['workspace' => 'finance'])->assertRedirect('/finance/board');
        $this->get('/finance/board')->assertOk()->assertSee('Finance Internal');
        $this->actingAs($staff)->get('/finance/board')->assertOk()->assertSee('Finance Internal');
        $this->post('/workspace/switch', ['workspace' => 'it'])->assertForbidden();
    }

    public function test_finance_board_and_api_reject_it_ids_in_both_directions(): void
    {
        $itAdmin = $this->member('0000000003', 'atl', 'it');
        $financeAdmin = $this->member('2408850915', 'atl', 'finance');
        $financeStaff = $this->member('0126101556', 'it_staff', 'finance');
        $itProject = $this->actingAs($itAdmin)->postJson('/board/api/projects', ['name' => 'IT', 'prefix' => 'ITX'])->assertCreated()->json();
        $itTask = $this->postJson('/board/api/tasks', ['project_id' => $itProject['id'], 'title' => 'IT secret',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $itAdmin->id])->assertCreated()->json();

        $this->actingAs($financeAdmin)->get('/finance/board')->assertOk()->assertDontSee('IT secret');
        $this->getJson('/finance/board/api/meta')->assertJsonPath('projects', []);
        $this->getJson('/finance/board/api/tasks/'.$itTask['id'])->assertNotFound();
        $this->patchJson('/finance/board/api/tasks/'.$itTask['id'].'/status', ['status' => 'done'])->assertNotFound();
        $this->postJson('/finance/board/api/tasks', ['project_id' => $itProject['id'], 'title' => 'Leak',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $financeStaff->id])->assertNotFound();
        $this->getJson('/finance/board/api/export?period=all&preview=1')->assertJsonPath('count', 0);

        $financeProject = $this->postJson('/finance/board/api/projects', ['name' => 'Finance', 'prefix' => 'FIN'])->assertCreated()->json();
        $financeTask = $this->postJson('/finance/board/api/tasks', ['project_id' => $financeProject['id'], 'title' => 'Finance secret',
            'status' => 'todo', 'category' => 'maintenance', 'priority' => 'high', 'assignee_id' => $financeStaff->id])->assertCreated()->json();
        $this->getJson('/finance/board/api/tasks/'.$financeTask['id'])->assertOk();
        $this->actingAs($itAdmin)->getJson('/board/api/tasks/'.$financeTask['id'])->assertNotFound();
        $this->getJson('/board/api/export?period=all&preview=1')->assertJsonPath('count', 1);
        $this->getJson('/board/api/export?period=all&project=FIN&preview=1')->assertNotFound();
        $this->actingAs($financeAdmin)->getJson('/finance/board/api/export?period=all&pic='.$itAdmin->id.'&preview=1')->assertUnprocessable();
        DB::table('tasks')->whereIn('id', [$itTask['id'], $financeTask['id']])->delete();
    }

    public function test_finance_report_snapshot_and_evidence_do_not_cross_workspaces(): void
    {
        $it = $this->member('0000000011', 'atl', 'it');
        $finance = $this->member('2408850915', 'atl', 'finance');
        $this->actingAs($it)->postJson('/board/api/projects', ['name' => 'IT evidence', 'prefix' => 'ITS'])->assertCreated();
        $this->actingAs($finance)->postJson('/finance/board/api/projects', ['name' => 'Finance evidence', 'prefix' => 'FNS'])->assertCreated();
        $this->get('/finance/dashboard')->assertOk();
        $this->getJson('/finance/dashboard/api?period=all')->assertOk()->assertJsonPath('counts.new', 0);
        $this->getJson('/finance/board/api/management-reports/meta')->assertOk();
        $this->getJson('/finance/board/api/management-reports/meta')->assertJsonCount(1, 'projects');
        $this->getJson('/finance/board/api/uat-evidence/999999')->assertNotFound();
        $this->getJson('/finance/board/api/kpi/snapshots/999999')->assertNotFound();
    }

    public function test_only_developer_can_assign_role_and_import_does_not_replace_existing_account(): void
    {
        $developer = $this->member('0000000004', 'developer', 'it');
        $developer->update(['username' => 'Developer']);
        DB::table('workspace_memberships')->insert(['user_id' => $developer->id, 'workspace' => 'finance']);
        $zen = $this->member('2408850915', 'atl', 'finance');
        $payload = ['name' => 'Unauthorized Developer', 'nip' => '0000000005', 'role' => 'developer',
            'password' => 'password123', 'assignment_mode' => 'atl'];
        $this->actingAs($zen)->postJson('/finance/board/api/users', $payload)->assertForbidden();
        $this->getJson('/finance/board/api/users')->assertOk();
        $this->actingAs($developer)->patchJson('/board/api/users/'.$developer->id,
            ['name' => 'Demoted', 'nip' => $developer->nip, 'role' => 'tl', 'assignment_mode' => 'atl'])->assertStatus(403);
        $this->deleteJson('/board/api/users/'.$developer->id)->assertForbidden();
        $this->artisan('itflow:import-finance-users')->assertSuccessful();
        $this->assertDatabaseHas('users', ['nip' => $zen->nip, 'role' => 'atl', 'is_active' => true]);
        $this->assertDatabaseHas('users', ['nip' => '0126101556', 'role' => 'it_staff', 'is_active' => false]);
        $before = DB::table('users')->where('nip', '0126101556')->first();
        $this->artisan('itflow:import-finance-users')->assertSuccessful();
        $after = DB::table('users')->where('nip', '0126101556')->first();
        $this->assertSame($before->id, $after->id);
        $this->assertSame($before->password, $after->password);
        $this->assertSame(10, strlen($after->nip));
    }
}
