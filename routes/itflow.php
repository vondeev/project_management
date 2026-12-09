<?php

use App\Http\Controllers\ItFlowBoardApiController;
use App\Http\Controllers\ItFlowBoardController;
use App\Http\Controllers\ItFlowChatController;
use App\Http\Controllers\ItFlowDashboardController;
use App\Http\Controllers\ItFlowExportController;
use App\Http\Controllers\ItFlowKpiController;
use App\Http\Controllers\ItFlowManagementExportController;
use App\Http\Controllers\ItFlowManagementReportController;
use App\Http\Controllers\ItFlowMilestoneController;
use App\Http\Controllers\ItFlowProjectController;
use App\Http\Controllers\ItFlowSessionController;
use App\Http\Controllers\ItFlowUatBugFixController;
use App\Http\Controllers\ItFlowUatController;
use App\Http\Controllers\ItFlowUatEvidenceController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/board');
Broadcast::routes(['middleware' => ['web', 'auth', 'active']]);

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [ItFlowSessionController::class, 'create'])->name('login');
    Route::post('/login', [ItFlowSessionController::class, 'store'])
        ->middleware('throttle:30,1')->name('login.store');
});

Route::middleware(['auth', 'active'])->post('/workspace/switch', [ItFlowSessionController::class, 'switchWorkspace'])
    ->name('workspace.switch');

Route::middleware('auth')->post('/logout', [ItFlowSessionController::class, 'destroy'])->name('logout');

Route::middleware(['auth', 'active', 'itflow.workspace:it'])->group(function (): void {
    Route::redirect('/chat', '/board')->name('chat.index');
    Route::get('/chat/api/rooms', [ItFlowChatController::class, 'rooms']);
    Route::get('/chat/api/users', [ItFlowChatController::class, 'users']);
    Route::post('/chat/api/private/{user}', [ItFlowChatController::class, 'privateRoom']);
    Route::get('/chat/api/rooms/{room}/messages', [ItFlowChatController::class, 'messages']);
    Route::post('/chat/api/rooms/{room}/messages', [ItFlowChatController::class, 'send']);
    Route::post('/chat/api/rooms/{room}/read', [ItFlowChatController::class, 'read']);
    Route::patch('/chat/api/rooms/{room}/mute', [ItFlowChatController::class, 'mute']);
});

$workspaceRoutes = function (): void {
    Route::get('/board', ItFlowBoardController::class)->name('dashboard');
    Route::get('/dashboard', [ItFlowDashboardController::class, 'index'])->name('atl.dashboard');
    Route::get('/management-reports', [ItFlowManagementReportController::class, 'page'])->name('board.management-reports');
    Route::get('/dashboard/api', [ItFlowDashboardController::class, 'data'])->name('atl.dashboard.data');
    Route::get('/board/api/meta', [ItFlowBoardApiController::class, 'meta'])->name('board.meta');
    Route::post('/board/api/kpi/reports', [ItFlowKpiController::class, 'report'])->name('board.kpi.reports');
    Route::get('/board/api/management-reports/meta', [ItFlowManagementReportController::class, 'meta'])->name('board.management-reports.meta');
    Route::post('/board/api/management-reports', [ItFlowManagementReportController::class, 'report'])->name('board.management-reports.report');
    Route::post('/board/api/management-reports/details', [ItFlowManagementReportController::class, 'details'])->name('board.management-reports.details');
    Route::post('/board/api/management-reports/snapshots', [ItFlowManagementReportController::class, 'store'])->name('board.management-reports.snapshots.store');
    Route::post('/board/api/management-reports/export', [ItFlowManagementExportController::class, 'export'])->name('board.management-reports.export');
    Route::post('/board/api/kpi/snapshots', [ItFlowKpiController::class, 'store'])->name('board.kpi.snapshots.store');
    Route::get('/board/api/kpi/snapshots/{snapshot}', [ItFlowKpiController::class, 'show'])->whereNumber('snapshot')->name('board.kpi.snapshots.show');
    Route::get('/board/api/kpi/snapshots/{snapshot}/details', [ItFlowKpiController::class, 'details'])->whereNumber('snapshot')->name('board.kpi.snapshots.details');
    Route::get('/board/api/users', [ItFlowBoardApiController::class, 'users'])->name('board.users.index');
    Route::post('/board/api/users', [ItFlowBoardApiController::class, 'storeUser'])->name('board.users.store');
    Route::patch('/board/api/users/{user}', [ItFlowBoardApiController::class, 'updateUser'])->name('board.users.update');
    Route::delete('/board/api/users/{user}', [ItFlowBoardApiController::class, 'destroyUser'])->name('board.users.destroy');
    Route::post('/board/api/projects', [ItFlowBoardApiController::class, 'project'])->name('board.projects.store');
    Route::get('/board/api/projects/{project}', [ItFlowProjectController::class, 'showProject'])->name('board.projects.show');
    Route::patch('/board/api/projects/{project}', [ItFlowProjectController::class, 'updateProject'])->name('board.projects.update');
    Route::delete('/board/api/projects/{project}', [ItFlowBoardApiController::class, 'destroyProject'])->name('board.projects.destroy');
    Route::post('/board/api/sub-projects', [ItFlowBoardApiController::class, 'subProject'])->name('board.sub-projects.store');
    Route::get('/board/api/sub-projects/{subProject}', [ItFlowProjectController::class, 'showSubProject'])->name('board.sub-projects.show');
    Route::patch('/board/api/sub-projects/{subProject}', [ItFlowProjectController::class, 'updateSubProject'])->name('board.sub-projects.update');
    Route::delete('/board/api/sub-projects/{subProject}', [ItFlowBoardApiController::class, 'destroySubProject'])->name('board.sub-projects.destroy');
    Route::get('/board/api/milestones', [ItFlowMilestoneController::class, 'index'])->name('board.milestones.index');
    Route::post('/board/api/milestones', [ItFlowMilestoneController::class, 'store'])->name('board.milestones.store');
    Route::get('/board/api/milestones/{milestone}', [ItFlowMilestoneController::class, 'show'])->whereNumber('milestone')->name('board.milestones.show');
    Route::patch('/board/api/milestones/{milestone}', [ItFlowMilestoneController::class, 'update'])->whereNumber('milestone')->name('board.milestones.update');
    Route::post('/board/api/milestones/{milestone}/approve', [ItFlowMilestoneController::class, 'approve'])->whereNumber('milestone')->name('board.milestones.approve');
    Route::delete('/board/api/milestones/{milestone}', [ItFlowMilestoneController::class, 'destroy'])->whereNumber('milestone')->name('board.milestones.destroy');
    Route::get('/board/api/uat-sessions', [ItFlowUatController::class, 'index'])->name('board.uat.index');
    Route::post('/board/api/uat-sessions', [ItFlowUatController::class, 'store'])->name('board.uat.store');
    Route::get('/board/api/uat-sessions/{uat}', [ItFlowUatController::class, 'show'])->whereNumber('uat')->name('board.uat.show');
    Route::patch('/board/api/uat-sessions/{uat}', [ItFlowUatController::class, 'update'])->whereNumber('uat')->name('board.uat.update');
    Route::delete('/board/api/uat-sessions/{uat}', [ItFlowUatController::class, 'destroy'])->whereNumber('uat')->name('board.uat.destroy');
    Route::post('/board/api/uat-sessions/{uat}/sign-off', [ItFlowUatController::class, 'signOff'])->whereNumber('uat')->name('board.uat.sign-off');
    Route::post('/board/api/uat-sessions/{uat}/cases', [ItFlowUatController::class, 'storeCase'])->whereNumber('uat')->name('board.uat.cases.store');
    Route::patch('/board/api/uat-sessions/{uat}/cases/{case}', [ItFlowUatController::class, 'updateCase'])->whereNumber(['uat', 'case'])->name('board.uat.cases.update');
    Route::delete('/board/api/uat-sessions/{uat}/cases/{case}', [ItFlowUatController::class, 'destroyCase'])->whereNumber(['uat', 'case'])->name('board.uat.cases.destroy');
    Route::post('/board/api/uat-sessions/{uat}/cases/{case}/results', [ItFlowUatController::class, 'recordResult'])->whereNumber(['uat', 'case'])->name('board.uat.cases.results');
    Route::post('/board/api/uat-sessions/{uat}/cases/{case}/bug-fix', [ItFlowUatBugFixController::class, 'store'])->whereNumber(['uat', 'case'])->name('board.uat.cases.bug-fix');
    Route::post('/board/api/uat-sessions/{uat}/evidence', [ItFlowUatEvidenceController::class, 'store'])->whereNumber('uat')->name('board.uat.evidence.store');
    Route::get('/board/api/uat-evidence/{evidence}', [ItFlowUatEvidenceController::class, 'download'])->whereNumber('evidence')->name('board.uat.evidence.download');
    Route::post('/board/api/tasks', [ItFlowBoardApiController::class, 'storeTask'])->name('board.tasks.store');
    Route::get('/board/api/tasks/{task}', [ItFlowBoardApiController::class, 'showTask'])->name('board.tasks.show');
    Route::patch('/board/api/tasks/{task}', [ItFlowBoardApiController::class, 'updateTask'])->name('board.tasks.update');
    Route::patch('/board/api/tasks/{task}/status', [ItFlowBoardApiController::class, 'updateStatus'])->name('board.tasks.status');
    Route::delete('/board/api/tasks/{task}', [ItFlowBoardApiController::class, 'destroyTask'])->name('board.tasks.destroy');
    Route::get('/board/api/export', ItFlowExportController::class)->name('board.export');
};

Route::middleware(['auth', 'active', 'itflow.workspace:it'])->group($workspaceRoutes);
Route::prefix('finance')->name('finance.')->middleware(['auth', 'active', 'itflow.workspace:finance'])->group($workspaceRoutes);
