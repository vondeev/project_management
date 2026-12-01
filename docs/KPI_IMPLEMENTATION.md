# ITFlow KPI Implementation Plan

## Phase 0 Scope

Source audit dated 2026-12-01. This document is a proposal, not approved business policy. No application features, migrations, dependencies, or existing records were changed. Schema below is derived from migrations, not verified against a deployed database. PHP 8.4.28 and Composer 2.10.1 are available; tests were inspected, not executed. Existing prototype and package-lock edits were left untouched.

## Existing Architecture and File Map

Laravel 13, session/NIP authentication, Blade and vanilla JavaScript. Controllers use Eloquent for tasks/users and query builder for other entities; there is no existing project domain/service layer to replace. API-shaped URLs are authenticated web routes with session/CSRF middleware, not a separate token API.

| Area | Exact relevant paths |
| --- | --- |
| Routing and authentication | `bootstrap/app.php`, `routes/web.php`, `routes/itflow.php`, `app/Http/Controllers/ItFlowSessionController.php`, `app/Http/Middleware/EnsureActiveUser.php` |
| Models and task scope | `app/Models/Task.php`, `app/Models/User.php` |
| Board loading and mutations | `app/Http/Controllers/ItFlowBoardController.php`, `app/Http/Controllers/ItFlowBoardApiController.php` |
| Dashboard and export | `app/Http/Controllers/ItFlowDashboardController.php`, `app/Http/Controllers/ItFlowExportController.php` |
| UI | `resources/views/itflow/board.blade.php`, `resources/views/itflow/dashboard.blade.php`, `public/itflow/board.js`, `public/itflow/board.css`, `public/itflow/dashboard.js`, `public/itflow/dashboard.css` |
| Runtime prototype | `docs/references/itflow-prototype.html`: Blade extracts markup/scripts using exact markers and replacements; this is a production dependency, not merely a reference |
| Imports and seed fixtures | `database/seeders/JiraImportSeeder.php`, `database/seeders/DatabaseSeeder.php` |
| Tests | `tests/Feature/ItFlowBoardTest.php`, `tests/Feature/ItFlowChatTest.php`, `tests/Js/itflow-chat.test.cjs`, `phpunit.xml` |
| Dependencies/configuration | `composer.json`, `composer.lock`, `package.json`, `config/app.php`, `config/database.php` |

Reusable UI: Board filters, task dialogs, PIC selection, status columns, dashboard period controls, cards, drill-downs, custom SVG task-flow chart and CSS workload bars. No dedicated chart package is needed. Existing runtime libraries include Tailwind CDN, SortableJS 1.15.2 and Lucide; the package manifest also includes Vite/Tailwind/Echo/Pusher.

Excel is already installed: `maatwebsite/excel` 4.0.7, locked PhpSpreadsheet 5.12.0. Existing export uses array-based multiple sheets and events; downloads require PHP ZIP. Preserve the existing sheets (`Rekap Detail Task`, `Rekap Kinerja PIC`, `Rekap Per Project`) and existing export contract.

## Existing Database Schema

Relevant effective schema after all migrations; IDs are bigint identifiers and domain tables have timestamps unless noted.

| Table | Fields and integrity |
| --- | --- |
| `users` | `id`, unique `nip` (20), `name`, `role` (20), `password`, `remember_token`, `is_active`, timestamps. Effective application roles: `atl`, `manager_it`, `tl`, `it_staff`. |
| `tl_staff` | `tl_id`, `staff_id`, composite primary key; both user FKs cascade on deletion. No timestamps, effective dates or membership history. |
| `projects` | `id`, unique `prefix` (12), `name`, unsigned `next_task_number` default 101, timestamps. Represents a board, not a scheduled project. |
| `sub_projects` | `id`, `project_id` restricted FK, `name` (150), timestamps; unique `(project_id,name)` and `(project_id,id)`. |
| `tasks` | `id`, required `project_id`, nullable `sub_project_id`, required `assignee_id` and `reporter_id`, unique `code` (33), `title`, nullable text `description`, `status`, `category`, `priority`, nullable date `due_date`, nullable timestamp `completed_at`, nullable unique `jira_issue_id` (32), timestamps. |
| `subtasks` | `id`, `task_id` cascading FK, `title`, boolean `is_done` default false, timestamps. Checklist only; no PIC, deadline or acceptance semantics. |
| `task_comments` | `id`, cascading `task_id`, restricted `user_id`, text `body`, timestamps. Not change history. |

Task status enum: `todo`, `in_progress`, `done`. Category: `maintenance`, `development`. Priority: `low`, `high`, `critical`, `basic`, `great`, `epic`; controller validates category/priority combinations. User FKs restrict deletion. Standalone project FK and composite `(project_id,sub_project_id)` FK restrict deletion and prevent cross-project subproject selection. Explicit task reporting indexes currently cover `created_at` and `(assignee_id,created_at)`, not completion/deadline cohorts.

Schema source paths:

- `database/migrations/0001_01_01_000000_create_users_table.php`
- `database/migrations/2026_11_23_000001_create_tl_staff_table.php`
- `database/migrations/2026_11_23_000002_create_projects_and_sub_projects_tables.php`
- `database/migrations/2026_11_23_000003_create_tasks_table.php`
- `database/migrations/2026_11_23_000004_create_subtasks_and_task_comments_tables.php`
- `database/migrations/2026_11_24_000001_allow_tasks_without_sub_project.php`
- `database/migrations/2026_11_24_000002_enforce_general_task_project.php`
- `database/migrations/2026_11_25_000001_add_is_active_to_users_table.php`
- `database/migrations/2026_11_26_000001_add_manager_role_to_users.php`
- `database/migrations/2026_11_26_000002_remove_manager_role.php`
- `database/migrations/2026_11_27_210000_add_jira_issue_id_to_tasks_table.php`
- `database/migrations/2026_11_28_000001_add_manager_it_role_to_users.php`

Sessions, cache and chat tables are infrastructure outside KPI denominators. Chat migrations are `2026_12_01_000001_create_itflow_chat_tables.php` and `2026_12_01_000002_add_chat_message_encryption_flag.php` under `database/migrations/`.

### Lifecycle and Reuse Limits

- `Task` has assignee/reporter relationships and a `due_date` cast, but no `completed_at` datetime cast. Add relationships only where the new queries need them.
- Create may immediately set Done; edit and status endpoints set completion on entering Done, clear it on reopening, and preserve it for unchanged status. No strict transition graph or checklist completion gate exists.
- Due date, PIC and subproject updates overwrite prior values. Hard deletion removes the task and cascades comments/checklists. Checklist updates replace the submitted set; omitted items are deleted.
- Project/subproject creation and empty-structure deletion exist; no scheduling/status/PIC workflow exists. Project `updated_at` also changes with task-number allocation and is not progress evidence.
- Jira Done imports have `completed_at = null`; Jira Updated cannot establish completion time. Imported subtasks become ordinary tasks, and subprojects are null. Missing assignee falls back to reporter; provenance is description text. Reimport skips existing matches.
- Dashboard completed counts use completion time and current Done status; Excel completion uses current status within a creation-time cohort. These are not interchangeable.
- Dashboard overdue applies a due-date lower bound from the selected period, omitting older backlog; `today` requires due date both today-or-later and yesterday-or-earlier, yielding zero. Workload/critical also select tasks created in the period, not all current backlog.

## Required Additive Schema and Relationships

Do not rename tables, rebuild existing migrations, repurpose checklists, change status enums, or infer historical dates. New fields start nullable so existing Board records remain valid. Proposed names below are implementation targets, not existing files/tables.

| Change | Minimum proposed fields / behavior |
| --- | --- |
| `tasks` | Retain current `due_date`, `completed_at`, assignee and reporter. Add nullable `baseline_due_date` (date, original approved commitment) and `archived_at` (timestamp) only with approved retention semantics. No duplicate PIC field. Add datetime casts. |
| New `task_events` | `id`, restricted `task_id`, nullable actor FK, `event_type`, `occurred_at` UTC, JSON `before_values`/`after_values`, `source` (UI/import/baseline). Record creation, status/completion, due/baseline date, PIC, project/subproject and archive changes atomically. Index `(task_id,occurred_at,id)`; never cascade away history. |
| `projects` and `sub_projects` | Nullable `pic_id` user FK, `status` (`planned`, `active`, `completed`, `cancelled`), `start_date`, `due_date`, `baseline_due_date`, `completed_at`, `archived_at`. Null status means unmanaged legacy board/group, not Active. Validate start <= due and completion/status consistency. |
| New `milestones` | `id`, required `project_id`, nullable `sub_project_id`, `title`, nullable `pic_id`, `status` (`planned`, `in_progress`, `completed`, `cancelled`), required `due_date` and `baseline_due_date` for published commitments, nullable `completed_at`, `archived_at`, timestamps. |
| New `uat_trials` | One planned acceptance item: `id`, required `project_id`, nullable `sub_project_id`, `title`, `kind` (`uat`, `trial`), nullable `pic_id`, `status` (`planned`, `in_progress`, `passed`, `failed`, `blocked`, `cancelled`), required published `due_date`/`baseline_due_date`, nullable `accepted_at`, `accepted_by` user FK, text `evidence`, `archived_at`, timestamps. A failed attempt is not completion. |

Relationships: project has many subprojects/tasks/milestones/UAT items; subproject belongs to project and has the same scoped children; task belongs to project, optional subproject, assignee and reporter, and has many events. Parent PICs are independent from task assignees. Milestone/UAT parent pairs must use the existing composite FK pattern plus a standalone project FK. User/parent deletes restrict when referenced. General tasks/items without subprojects remain supported. No task-milestone pivot, multiple-PIC pivot or UAT test-case/attempt framework is required for these six KPIs unless business scope expands.

**History decision:** trustworthy arbitrary period-end reports require retained changes for every KPI input, not just tasks. If approved, add explicit `project_events`, `sub_project_events`, `milestone_events`, `uat_trial_events` with the same narrow event columns and an entity FK as their respective phases land. Use ordinary tables/writes, not an event-sourcing framework. Archive referenced entities rather than hard-delete them. This intentionally changes deletion semantics and requires approval/tests. If rejected, ship only clearly labelled current-state reports; do not claim historical as-of accuracy. Do not build both event histories and a snapshot subsystem by default.

At history activation, a separately approved, idempotent baseline capture may record existing state with its actual capture time and provenance. It must not invent past events, dates or assignments. Phase 0 performs no capture/backfill. Old periods stay unavailable or explicitly partial. Retain event ordering by timestamp plus ID and use transactions/locking so concurrent updates cannot lose transitions. Include query-builder/import paths; model observers alone cannot capture them.

Candidate indexes to validate against actual query plans: tasks `(status,due_date)`, `completed_at`, `baseline_due_date`, and scoped `(project_id,status)` / `(assignee_id,status)` only if needed; milestones/UAT `(project_id,status,baseline_due_date)` and completion/acceptance time. Do not add every possible filter combination blindly.

## KPI Contract (Proposed, Requires Sign-Off)

### Reporting Periods

- Business timezone: `Asia/Jakarta` (WIB), matching dashboard; store timestamps in UTC as today. A date deadline expires at the next local midnight, not UTC midnight.
- Reuse `today`, `7d` (today plus previous six dates), `mtd`, `ytd`, `all`; optionally add a validated inclusive local custom date range. Convert to UTC half-open `[start, end)` for timestamp queries. Capture one `as_of` per response/export; clamp current periods to that instant. Historical period-end state is immediately before exclusive end.
- Flow metrics use one named cohort; never divide completed-in-period by created-in-period. Stock metrics evaluate the entire eligible population at cutoff, not just dates inside the period. Due cohorts end on the selected local final date; current-day commitments not yet expired remain pending and the result is labelled provisional.
- Apply identical role/project/subproject/PIC filters to numerator, denominator, details and export. Proposed PIC attribution is assignee/owner at cutoff, not reporter or today's reassignment for historical reports. Authorization uses current access, not historical access grants. Team membership history is not available; historical team-composition analysis is out of scope unless separately added.
- Return numerator, denominator, percentage, unknown/excluded count, pending count where applicable, as-of and history coverage start. Zero denominator is `N/A`, never 0% or 100%. Round display percentages only; list rows reconcile to counts. Unknown data is not silently a failure or a success.
- Archived records remain in past cohorts. Proposed cancellation rule: exclude cancellation approved before baseline commitment expires; cancellation after deadline remains in its committed cohort. Tasks have no cancellation status today; deletion/archive is not automatically cancellation. Confirm this rule before implementation.

### Definitions

| KPI | Proposed denominator | Proposed numerator / result |
| --- | --- | --- |
| Task Completion | Tasks created in the selected period and eligible at cutoff | Those Done at cutoff / denominator. Reopened tasks are not Done. Legacy current-state completion can use status despite missing actual completion date; historical state still requires coverage. Label explicitly as creation-cohort completion. |
| On-time Delivery | Tasks with baseline due dates in the selected period | Those Done at cutoff with known actual completion before midnight following baseline due date / denominator. Open or late tasks do not count as on-time. Missing actual dates in Done tasks are reported unknown; show a qualified rate over known outcomes alongside eligible/unknown counts, not an unqualified definitive score. |
| Overdue Task | All eligible open tasks at cutoff with known effective due date, regardless of creation/period start | Count whose effective due date has expired; optional rate = overdue / dated open tasks. Undated open tasks shown separately. Use due date effective at cutoff for operational backlog, baseline for delivery performance. |
| Project On Track | Active scheduled projects at cutoff with sufficient schedule coverage | Projects whose own deadline has not expired and have no overdue open descendant tasks, milestones or required UAT items / denominator. Proposed operational schedule-health proxy, not earned-value/forecast performance. Undated required work or unmanaged/empty projects are Unknown, not automatically on track; completed/cancelled projects excluded. Subproject drill-down uses the same rule, without double-counting parent totals. |
| Milestone On Time | Published milestones with baseline due dates in selected period | Completed at cutoff before midnight following baseline due date / denominator. Open/late fail; unknown actual completion is separately qualified as above. Count milestones, not their tasks/checklists. |
| UAT / Trial Completion | Published acceptance items with baseline due dates in selected period | Items accepted/passed at cutoff with `accepted_at`, authorized `accepted_by` and required evidence / denominator. Failed/blocked/in-progress do not count. Retests remain the same item; retain transitions rather than enlarging denominator. Late acceptance counts as completion, not on-time delivery. |

For on-time metrics, let E be the eligible due cohort, U its Done rows with unknown completion time, and N its verified on-time rows. Display N / (E - U), labelled "known outcomes", with E and U alongside it; when U = 0 this is the full-cohort score. Open commitments still within their deadline remain in the provisional cohort and are separately counted as pending, not labelled late. Missing baseline dates are excluded with counts. No baseline is inferred from an edited deadline. Before activation, even a correct current snapshot cannot establish how the same population looked at an earlier cutoff.

## Permission Matrix

Current permissions are source-verified, not recommendations. Manager means `manager_it`, not the removed `manager` role.

| Capability | ATL | Manager IT | TL | IT Staff |
| --- | --- | --- | --- | --- |
| Board/task visibility | All | All | Self + linked staff assignments | Own assignments |
| Task create PIC | Any active user | Any active user | Self + active linked users | Self |
| Edit/status/delete task | All | All | Any visible task | Any visible task |
| Dashboard/API/Excel | Global | Global | Denied | Denied |
| User management | Yes | Yes | Denied | Denied |
| Read project/subproject metadata | All | All | All | All |
| Create/delete empty project/subproject | Yes | Yes | Yes | Yes |
| Proposed new KPI report/export | Global | Global | Denied initially | Denied initially |
| Proposed schedule/baseline publication and UAT acceptance | Yes | Yes | No initially | No initially |

Preserve existing endpoints' permissions unless explicitly approved otherwise. New schedule/milestone/UAT management defaults to ATL/Manager; any delegated PIC execution or TL reporting is a separate decision. Existing ATL/Manager accounts are protected from edit/delete through user endpoints, while TL/Staff promotion to Manager is allowed. Task read/edit/delete all share `visibleTo`; visibility is current assignee-based, not creator-based.

Keep report, drill-down and export authorization server-side, including all parent IDs and filter IDs. Do not merely relax dashboard's management guard: its queries currently have global scope. A visible child must not grant access to hidden sibling details through parent totals. Current TL links can be stale after role changes; explicitly test and resolve membership semantics before exposing team KPIs.

## Phased Implementation Checklist

### Phase 1: Task Improvement

- [ ] Approve KPI cohorts, missing-data rules, deadline baseline/rebaseline, reopen and archive semantics.
- [ ] Add nullable baseline/retention fields and history table using new additive migrations; preserve existing constraints and status values.
- [ ] Add completion cast and necessary relationships; record atomic events from create, full edit, status, archive and import paths without changing checklist behavior accidentally.
- [ ] Preserve current completion behavior; history retains previous completion cycles. Expose unknown imported completion dates, never substitute `updated_at`.
- [ ] Test same-status saves, Done-on-create, reopen/recomplete, PIC/deadline changes, concurrency and general tasks. Separate any approved baseline capture from schema migration.

### Phase 2: Project and Sub Project

- [ ] Confirm which boards are scheduled projects; legacy null schedule/status remains valid and excluded/unknown rather than auto-converted.
- [ ] Add nullable schedule/PIC/status fields and required history; introduce small Eloquent models only where useful.
- [ ] Preserve task numbering transaction/row lock, composite parent integrity and general tasks. Validate lifecycle and start/end dates.
- [ ] Add schedule controls within existing dialogs; retain current create/delete permissions unless a deliberate policy change is approved.

### Phase 3: Milestone

- [ ] Add milestones with explicit parent integrity, owner, baseline/current due dates and completion lifecycle/history.
- [ ] Require approved dates before publishing; define reopen/cancel handling. Do not convert checklist items or subprojects into milestones.
- [ ] Add minimal existing-style list/dialog and authorization, date and parent-consistency tests.

### Phase 4: UAT / Trial

- [ ] Add acceptance items and lifecycle/history; approve whether UAT and Trial share acceptance rules and evidence requirements.
- [ ] Guard acceptance server-side, retain failed/reopened transitions and keep one denominator item across retests.
- [ ] Add minimal UI and tests for accept/reject/reopen, unauthorized approval, evidence, parent scope and cancellation.

### Phase 5: KPI Calculation Engine

- [ ] Add one focused `app/Services/ItFlowKpiService.php` for validated reporting scope, cohort queries and aggregates; no generic metric registry/repository framework.
- [ ] Use the same definitions for cards, drill-downs and export; new endpoint/controller in `routes/itflow.php` rather than silently rewriting legacy dashboard semantics.
- [ ] Resolve as-of values from retained history only within verified coverage; expose partial/unsupported historical periods explicitly.
- [ ] Aggregate/filter in SQL where practical, paginate details, bound ranges and query count; validate indexes on the deployment database and SQLite test database.
- [ ] Test six formulas with fixed clocks, zero/unknown denominators, WIB boundaries, old backlog, reopens, reassignments, archive/cancel and parent rollups.

### Phase 6: Report UI and Excel Export

- [ ] Reuse existing Blade shell, CSS, SVG charts and filter/dialog patterns; do not replace Board or introduce a frontend/chart framework.
- [ ] Add six KPI cards, numerator/denominator/coverage labels, shared filters and paginated drill-downs. Ignore stale responses and clear all widgets consistently on failure.
- [ ] Add a KPI-specific export using the same service/as-of/filter contract; preserve legacy export and its three sheets.
- [ ] Include definitions, timezone, cutoff, coverage and exclusions in workbook; explicitly bind untrusted text as text, retain leading-zero NIPs, and test formula injection.
- [ ] Use bounded/chunked queries for exports where supported; add queuing only if measured size requires it. Keep preview cheap and authorization identical to download.

### Phase 7: Final QA

- [ ] Run existing feature/chat/JS suites plus dedicated KPI unit/feature tests in isolated test storage only; verify migrated schema on a disposable copy of the production engine.
- [ ] Prove no loss/change of old records during additive migration; test legacy null fields/imported Done rows and rollback limitations without destructive production rollback.
- [ ] Cover role matrix, inactive sessions, unauthorized IDs, cross-project children, TL link changes and report/export parity.
- [ ] Verify Board dragging/editing, task numbering, checklist replacement, comments, navigation/deep links and prototype extraction remain intact.
- [ ] Browser-check desktop/mobile, date filters, stale/failed requests, empty data, chart totals and workbook contents; load-test large histories and exports.
- [ ] Obtain business sign-off on representative hand-calculated KPI fixtures and historical coverage labels before enabling reports.

## Risks and Unresolved Decisions

**Historical limitations:** current rows cannot reconstruct former status/PIC/deadline/team membership or deleted work. Imported Done completion times are absent. No feature should fabricate those facts. Decide whether authoritative external backfill exists; any later backfill needs separate approval, provenance and idempotency.

**Business gates:** approve creation-cohort Task Completion versus due-cohort alternatives; delivery baseline and authorized rebaselining; final versus first completion on reopen; cancellation eligibility; project/board distinction; schedule-health proxy and required descendant coverage; UAT pass versus merely executed, evidence/approver/self-approval rules; PIC attribution; manager versus ATL separation; retention and historical coverage start. Proposed formulas are not existing product commitments.

**Authorization/regression:** Staff/TL global structure creation/deletion is explicitly tested. Hard-delete-to-archive changes visible behavior. Broadening reports without scoped queries leaks data. User rendering in `public/itflow/board.js` interpolates names into HTML (potential stored injection); existing export binds NIP as text but other untrusted cells need formula-binding verification. These candidates were not exploit-tested and are not fixed in Phase 0.

**Performance:** Board loads filtered tasks plus all visible tasks/comments/checklists; dashboard delegates to that loader before fetching aggregates. Dashboard details are unpaginated and chart timestamps are aggregated in PHP. Export loads whole collections and repeatedly filters per PIC/project. Avoid copying these patterns into KPI reporting; measure query counts, payload/memory and plans before adding caching.

**UI and period parity:** prototype marker/replacement coupling is fragile; preserve it during this upgrade. Dashboard uses WIB calendar periods while export uses rolling `1d/7d/30d/all` creation cohorts. Keep legacy outputs labelled; new KPI UI/export must share a single contract. External CDN/unpinned assets and overlapping modal requests are additional regression risks.

**Verification gaps:** existing Board tests cover management access, completion timestamps/reopening, dashboard card/list agreement, workload reassignment, follow-up deduplication, task validation, XLSX signature/sheet names and empty-structure deletion. They do not establish six-KPI correctness, historical reconstruction, full role-transition coverage, query budgets, export safety or browser rendering. PHPUnit uses SQLite in memory and `DatabaseMigrations`; no tests or live database inspection were run during this documentation-only audit. README setup guidance is older than the implemented application and is not the architecture source of truth.
