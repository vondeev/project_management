# ITFlow KPI Implementation Plan

## Phase 0 Scope

Source audit dated 2026-12-01. This document is a proposal, not approved business policy. No application features, migrations, dependencies, or existing records were changed. Schema below is derived from migrations, not verified against a deployed database. PHP 8.4.28 and Composer 2.10.1 are available; tests were inspected, not executed. Existing prototype and package-lock edits were left untouched.

## Phase 1 Implementation (2026-12-01)

The following supersedes the proposed Phase 1 field/history names below. See subsequent implementation sections for later changes; Phase 7 remains unimplemented.

- Added nullable `tasks.start_date` (planned date), `started_at` (first observed In Progress), `original_due_date` (first reliably captured commitment), `completion_notes` and `blocked_reason`. Reused existing `due_date` and `completed_at`; no duplicate baseline/date columns or stored overdue flag.
- Added `task_histories`: `id`, indexed `task_id`, restricted user FK `changed_by`, `changed_field`, nullable text `old_value`/`new_value`/`reason`, UTC `changed_at`; index `(task_id,changed_at,id)`. Task IDs intentionally have no FK so existing hard deletion does not destroy audit evidence. Added `(status,due_date)` task index. No existing row/date backfill and no application-database migration was run.
- `app/Services/TaskLifecycleService.php` centralizes transactional create/edit/status rules, row locking and field history. First In Progress sets start once; Done records completion; reopening clears current completion and retains the previous value in history; recompletion records a new value. Same-status saves do not invent missing dates.
- Deadline set/change/removal on an existing task requires nonblank `deadline_change_reason`. Original deadline is immutable through APIs. Existing task editors may authorize revisions under unchanged task permissions; actor/time/reason are retained. This is not a separate manager approval workflow.
- Audits status, actual/planned dates, original/current deadline, completion, PIC, project/subproject, completion notes and blockers. `app/Http/Controllers/ItFlowBoardApiController.php` exposes history only through existing task visibility, prohibits client-set actual/original dates and routes all interactive writes through the service. Audit actors are deactivated instead of deleted when referenced.
- `app/Models/Task.php` exposes dynamic delivery classification: `done_on_time`, `done_late`, `open`, `overdue`, or `unknown` when Done lacks deadline/completion evidence. It uses the current approved deadline, not the original KPI baseline. Date-only deadlines expire at the next midnight in `config('app.timezone')`; actual timestamps are explicitly UTC. The application currently defaults to UTC; the older dashboard still independently uses WIB and its aggregate semantics are unchanged.
- `public/itflow/board.js` extends existing create/detail dialogs with planned dates, notes, blockers, deadline reason, original/actual dates, delivery state and escaped text history; dragging refreshes task data from the same status endpoint. `app/Http/Controllers/ItFlowBoardController.php` supplies timezone and `resources/views/itflow/board.blade.php` cache-busts the changed script. Prototype/theme/layout are preserved.
- Additive migration: `database/migrations/2026_12_01_000003_add_task_lifecycle_and_history.php`. Targeted coverage: `tests/Feature/TaskLifecycleTest.php`. Run normal forward migrations during deployment; never reset existing databases. Rolling this migration back drops new fields/history and requires an explicit retention decision.

### Phase 1 Verification and Limits

- Final `php artisan test --compact tests/Feature/TaskLifecycleTest.php tests/Feature/ItFlowBoardTest.php`: **29 passed, 595 assertions**. Lifecycle alone: 16 passed, 331 assertions. Tightened the existing Board navigation absence assertion to the actual element ID, avoiding a false positive from unconditional CSS selectors. PHP Pint checks and Node syntax check passed.
- Tests use isolated SQLite `:memory:`; no existing database was reset or seeded. Production-engine migration/concurrency and browser/mobile rendering remain unverified.
- Existing edited deadlines cannot establish their original value. Existing original/start dates stay null; assigning a first deadline captures an original only when no prior deadline evidence exists. Imported Done rows remain unknown, and changing unrelated fields does not fabricate completion/start dates. No reliable pre-existing audit source was found for backfill.
- Audit starts with new interactive writes, not historical snapshots. The existing Jira/demo seeders intentionally remain historical import paths without invented transitions; any future operational import must supply authoritative event provenance before participating in history reconstruction. Direct SQL updates bypass lifecycle rules.
- Hard-deleted task history is retained but has no standalone report UI; former user IDs in field values are evidence, not preserved user-name snapshots. A separate approval queue, history pagination/retention policy, original-baseline KPI engine and dashboard timezone/overdue corrections are pending later decisions/phases.

## Phase 2 Implementation (2026-12-02)

Phase 1 was verified before integration: 29 tests, 595 assertions passed; the same suites also passed after project API integration. Phase 3 below supersedes the task-count-only progress method where milestones exist.

### Schema and Files

- `database/migrations/2026_12_02_000001_add_project_planning_and_history.php` adds nullable `start_date`, `target_end_date`, `original_end_date`, `actual_end_date` (dates), `owner_id` (restricted users FK), `lifecycle_status`, `health_status`, and text `health_notes` to both existing `projects` and `sub_projects`. Adds `original_start_date` to retain a stable baseline when planned start changes; no duplicate project tables or record backfill.
- Lifecycle values: `planned`, `in_progress`, `on_hold`, `completed`, `cancelled`. Health override values: `on_track`, `at_risk`, `off_track`, `not_assessed`; null means automatic calculation. Legacy lifecycle remains null, not fabricated Planned/In Progress. Health and lifecycle remain independent.
- `project_histories`: `id`, `entity_type` (`project`/`sub_project`), `entity_id`, restricted `changed_by` FK, `changed_field`, nullable text `old_value`, `new_value`, `reason`, UTC `changed_at`; index `(entity_type,entity_id,changed_at,id)`. No parent FK so existing empty-structure deletion retains history.
- `app/Services/ProjectPlanningService.php` validates and locks schedule writes, preserves original schedule, records field changes and computes current scoped progress/health. `app/Http/Controllers/ItFlowProjectController.php` and `routes/itflow.php` add GET/PATCH `/board/api/projects/{project}` and `/board/api/sub-projects/{subProject}`.
- `app/Http/Controllers/ItFlowBoardApiController.php` extends existing POST forms with optional planning values inside their existing transactions. Existing project prefixes, numbering, task parent constraints and plain Staff/TL create/delete behavior remain unchanged. Owner and audit actor references prevent permanent user deletion; deactivation preserves references.
- `public/itflow/project-planning.js`, included by `resources/views/itflow/board.blade.php`, extends existing forms and adds scoped details within the Board, not a separate management page. `public/itflow/board.js` forwards planning fields on existing create requests. Owner, timeline, baseline/current/actual dates, progress, variance, health, task statistics, blockers, subproject summaries and history are displayed without replacing sidebar navigation.
- `config/itflow.php`: `project_health_at_risk_threshold`, environment `ITFLOW_PROJECT_HEALTH_AT_RISK_THRESHOLD`, default 10 percentage points.

### Rules and Permissions

- ATL/Manager IT may edit schedules/lifecycle/owners and override/reset health. TL/Staff retain existing plain project creation/deletion and metadata/navigation access but cannot publish schedules or health overrides. Owners must be active permitted users; ownership does not grant task visibility or expand PIC permissions.
- Target date set/change/removal on existing records requires `deadline_change_reason`. Initial create records an initial-plan reason. The first known target is preserved even when start is entered later. Baseline start captures only an intentionally supplied valid schedule; an omitted half is trusted only with matching new audit evidence. Legacy schedules may establish an explicit new baseline but are never reconstructed retroactively. Original dates and actual completion cannot be supplied by clients.
- Entering Completed records today's application-timezone `actual_end_date`. Reopening clears current actual completion; history retains prior completion dates. Same-state edits do not manufacture legacy completion dates.
- Actual progress = Done tasks / total tasks * 100, explicitly provisional and equally weighted until Milestone integration. No tasks means null, not 100%. Planned progress is a provisional linear schedule target, not inferred work effort: inclusive calendar days from immutable original start through original end, using the current application's date as the end-of-day target, clamped 0..100. No valid baseline means null. Variance = actual minus planned, before display rounding.
- Automatic health: variance >= 0 On Track; negative variance down to the configurable tolerance inclusive At Risk; lower variance Off Track. Expired current target without completion is Off Track. Missing baseline/task evidence is otherwise Not Assessed. Cancelled lifecycle is Not Assessed, not a successful completion or automatic On Track.
- Any explicit health override/reset requires nonblank `health_override_reason`, retained with actor and time. Effective and calculated health are returned separately; automatic health is recomputed from current tasks rather than stored as stale status.
- Managers see global statistics/history/overrides. TL/Staff calculations and blockers use `Task::visibleTo`; responses are labelled `visible_tasks`, omit global override/notes/history and include only visible-task subproject summaries. A parent owner or metadata access does not reveal hidden tasks.

### Verification and Limitations

- Final `php artisan test --compact tests/Feature/ProjectPlanningTest.php tests/Feature/TaskLifecycleTest.php tests/Feature/ItFlowBoardTest.php`: **45 passed, 1,190 assertions**. Phase 2 alone: **16 passed, 595 assertions**, covering dates, baseline/revisions, ownership/authorization, overrides/reset, progress/health boundaries/configuration, completion history, scoped children/blockers, and legacy creation/deletion. PHP Pint and Node syntax checks passed. All tests use SQLite `:memory:`; no existing database was reset or migrated.
- Existing schedules/completion dates are not inferred from task dates, imported data or `updated_at`. Audit begins with new writes; no historical as-of reconstruction is claimed. Current task additions/deletions/reassignment can change the provisional denominator; no weights, milestone baselines or historical snapshots are implemented.
- The linear plan is an explicit provisional assumption, not a manually approved earned-progress curve. Revisions preserve the initial baseline; changing start/end does not silently rebaseline progress. On Hold does not pause the baseline calendar. Owners do not automatically complete from tasks; lifecycle completion is explicit and task statistics remain visible if tasks are incomplete.
- No Milestone, UAT/Trial, six-KPI report engine or Excel changes. Production-engine migration/locking and browser/mobile verification remain pending. Forward migration is additive; rollback removes new columns/history and must not be used as a production retention strategy.
- Detail histories and blocker lists are currently unpaginated, and project summaries query each child separately. Large project trees need query/memory profiling and bounded reporting before enterprise-scale rollout; no speculative cache or reporting abstraction was added.

## Phase 3 Implementation (2026-12-02)

Phase 1/2 integration baseline: 45 tests, 1,190 assertions passed before milestone work. Phase 4 below adds UAT; Phases 5-7 remain unimplemented.

### Milestone Domain

- Milestones belong to an existing project and optionally a subproject in that same project. Supporting tasks are linked through `milestone_task` with a per-link `required` flag; a task may support multiple milestones. All linked tasks must share the milestone project, and subproject milestones require exact task subproject membership. Project-level milestones may include tasks from child subprojects.
- Required fields are `project_id`, `name`, active `owner_id`, status and positive decimal `weight`. Nullable planning/achievement fields remain unknown until explicitly recorded; no existing task or project record is converted/backfilled into a milestone.
- Statuses: `pending`, `in_progress`, `ready_for_review`, `completed`, `cancelled`. Completion/approval are separate: all required tasks Done with known completion times can establish achievement at the latest required task completion time and move to Ready for Review. Done imports without actual dates cannot manufacture achievement.
- Milestones without required supporting tasks need manual evidence and an explicit nonfuture actual achievement timestamp before review/approval. Evidence may also establish an otherwise unknown task-supported achievement, but cannot bypass unfinished required tasks.
- Approval records `approved_by` and current UTC `approved_at`, separately from achievement `completed_at`. Only the approval action can enter Completed. Task reopening invalidates current readiness/approval and clears achievement, retaining earlier values in history. Explicit reopening of an approved milestone requires a reason.
- Deadline changes require a reason and preserve `original_due_date`; baseline start is retained separately. Delivery is computed dynamically against next local midnight in `config('app.timezone')`, never stored as an overdue boolean. Current and baseline delivery classifications are distinct.
- DELETE archives, never destroys the milestone, links or audit history. Linked tasks cannot be hard deleted or moved outside their linked milestone scope. Parent project/subproject deletion is rejected while any milestone, including archived, references it. Referenced owners/approvers/history actors are deactivated rather than deleted.

### Authorization and Rollups

- ATL and Manager IT retain global management/approval. TL may manage/approve only within permitted owner/PIC scope and when every supporting task is visible; Staff are read-only. A milestone with any hidden supporting task is not partially exposed, preventing counts/history/approval from revealing hidden work. Manual milestones use owner visibility. Owner assignment does not widen task access.
- Project/subproject progress uses `method = milestone_weights` when any fully visible milestones exist. Actual = achieved noncancelled weight / eligible noncancelled weight; Ready for Review achievement counts before approval, and approval remains separately visible. Archived commitments retain their metric contribution so archival cannot erase missed work. Cancelled-only scopes have unknown progress, not a task-count fallback.
- Planned progress uses weighted linear inclusive calendar-day targets from immutable milestone baseline schedules. Any missing/invalid eligible baseline makes planned progress unknown; actual weights are not silently dropped. Without visible milestones the existing explicitly provisional task-count method remains.
- Projects query each milestone once by `project_id`; subproject drill-down queries `sub_project_id`. Parent results never sum child percentages or child weights a second time. Supporting tasks affect milestone readiness but are not additionally counted as project earned weights.

### Files and Verification

- Backend: `app/Services/MilestoneService.php`, `app/Http/Controllers/ItFlowMilestoneController.php`, `routes/itflow.php`; task sync and guards in `app/Services/TaskLifecycleService.php` and `app/Http/Controllers/ItFlowBoardApiController.php`; weighted rollups in `app/Services/ProjectPlanningService.php`.
- UI: `public/itflow/milestones.js`, `public/itflow/project-planning.js`, `resources/views/itflow/board.blade.php`. Existing Board/project navigation is preserved; timeline and edit/review/approval/archive controls live in the selected Board scope.
- Migration: `database/migrations/2026_12_02_000002_create_milestones.php`. `milestones`: bigint ID; restricted `project_id`; nullable `sub_project_id` with composite project/subproject FK; string `name`; nullable text `description`; restricted `owner_id`; nullable dates `start_date`, `due_date`, `original_start_date`, `original_due_date`; nullable UTC `completed_at`; five-value `status`; decimal(12,4) `weight` default 1; nullable restricted `approved_by`, UTC `approved_at`; nullable text `notes`, `evidence`; UTC `archived_at`; timestamps; index `(project_id,archived_at,status)`.
- `milestone_task`: restricted milestone/task FKs, boolean `required` default true, unique `(milestone_id,task_id)`. `milestone_histories`: ID, restricted milestone and actor FKs, `changed_field`, nullable text `old_value`/`new_value`/`reason`, UTC `changed_at`, index `(milestone_id,changed_at,id)`. No existing table rebuild or record backfill.
- API: authenticated GET/POST `/board/api/milestones`, GET/PATCH/DELETE `/board/api/milestones/{milestone}`, POST `/board/api/milestones/{milestone}/approve`. List filters project/subproject and optional `include_archived=1`; archived records remain readable by scope but cannot be edited. Archive is management-only; TL approval is permitted only within its scoped milestone authority.
- Targeted tests: `tests/Feature/MilestoneTest.php`, **20 passed, 332 assertions**. Final combined command `php artisan test --compact tests/Feature/MilestoneTest.php tests/Feature/ProjectPlanningTest.php tests/Feature/TaskLifecycleTest.php tests/Feature/ItFlowBoardTest.php`: **65 passed, 1,522 assertions**. PHP lint/Pint and both changed JavaScript syntax checks passed. Tests use isolated SQLite `:memory:`; no application database migration/reset was run.
- Limits: no pre-existing milestone achievement/approval history is inferred. Current task/PIC membership determines access; direct SQL/import mutations bypass interactive lifecycle sync. This is not a historical as-of KPI engine. Milestone plan interpolation remains an explicit schedule assumption rather than an earned-value curve. Production-engine locking/load and browser/mobile verification remain pending.

## Phase 4 Implementation (2026-12-02)

Prior integration baseline: 65 tests, 1,522 assertions passed before UAT changes. This phase does not implement the six-KPI engine, report UI or Excel upgrades.

### Sessions, Execution and Acceptance

- Session types: `user_acceptance_test` and `operational_trial`. Lifecycle: `planned`, `in_progress`, `ready_for_sign_off`, `approved`, `rejected`, `cancelled`. Project, optional subproject and optional milestone must have consistent parentage; linked case tasks must be visible and in the same scope.
- Cases retain current scenario, expected/actual result, tester, required flag, status (`not_tested`, `passed`, `failed`, `blocked`), actual tested time, evidence, notes and optional linked task. Each execution appends an immutable result row; retesting never overwrites previous evidence/outcome history. Case/session deletion archives rather than destroys historical evidence.
- Test execution completion = (Passed + Failed) / all active cases; Blocked is not executed. Pass rate = Passed / (Passed + Failed). Zero denominators return unknown/null. These are different measures and neither implies business approval.
- Sign-off requires required cases Passed and at least one required acceptance case. Archived required commitments remain acceptance gates; archival cannot silently waive failures. Required criteria cannot be downgraded to optional after creation to evade sign-off. An explicitly documented accepted exception can bypass unmet case criteria only with authorized management approval; the recorder/reason are retained. Trial sessions additionally require a start, duration and evaluation criteria and cannot be signed off before the trial period has elapsed.
- Business approver identity is separate from the application recorder. An authorized internal account or recorded external approver name is required, together with approval evidence. External approval is an authorized recorder's attestation, not an external authenticated login or electronic-signature provider. There is no existing business-user role, so identity/evidence is recorded under current management/TL authority rather than inventing a new role. IT task completion never marks UAT Approved.
- Retests or acceptance-definition changes invalidate pending/current sign-off and completion while retaining former values in history. Current completion and approval dates are not inferred from related task/milestone dates. No legacy UAT history is backfilled.
- Session type is immutable to prevent an Operational Trial becoming UAT to bypass its duration gate. Project/subproject/milestone acceptance scope cannot be moved once cases exist; start a new session rather than reusing executions from another deliverable.
- Failed cases create at most one linked Bug Fix task under row locks and the existing project task-number lock. Repeated requests return the existing task. Fix tasks use the centralized task lifecycle/audit service, the case scope and permitted PIC; Done fixes do not automatically pass their test case.

### Evidence and Authorization

- Uploaded evidence is stored on a dedicated private local disk, never the public disk/symlink. Server-generated filenames, MIME/size validation, immutable metadata and attachment-only authenticated downloads prevent client-controlled storage paths or public URLs. Current whole-session authorization is rechecked on download; losing scope also loses file access. Evidence text is an attestation/reference, not interpreted as a filesystem path or automatically verified third-party signature.
- Only PDF, PNG, JPEG and plain text up to 10 MiB are accepted. HTML, SVG, executables and unsafe MIME types are rejected. Uploads are not accepted for archived/final approved sessions. Case testers may upload within their executable case scope; session-level evidence requires management authority. Evidence files are retained, not silently replaced/deleted.
- ATL/Manager IT manage globally; TL authority follows existing permitted tester/PIC relationships and full session visibility. Staff execute assigned visible cases but cannot manage sessions or record sign-off. Whole-session visibility checks all testers/linked tasks and optional milestone scope; no partial session totals or evidence reveal hidden cases.
- Existing Board task and parent deletion/movement guards protect UAT references. User deactivation preserves tester, approver, result, recorder and evidence-uploader history. Project summaries and milestone views expose only scoped UAT summaries/links, without widening task access or changing milestone weights.

### Files, Tests and Limits

- Core: `app/Services/UatService.php`, `app/Http/Controllers/ItFlowUatController.php`, `routes/itflow.php`. Bug Fix integration: `app/Http/Controllers/ItFlowUatBugFixController.php`, `app/Services/TaskLifecycleService.php`, `app/Http/Controllers/ItFlowBoardApiController.php`. Generated fixes are labelled `Bug Fix:` and reuse existing maintenance/high category/priority rather than adding an incompatible task type enum. Nonnull case task links cannot be removed/replaced to evade duplicate-fix protection.
- Evidence: `app/Http/Controllers/ItFlowUatEvidenceController.php`, `config/filesystems.php` disk `uat_evidence` rooted at `storage/app/uat-evidence` outside public/served local roots, `serve=false`. Existing details: `app/Services/ProjectPlanningService.php`, `app/Services/MilestoneService.php`.
- UI: `public/itflow/uat.js`, existing planning/milestone scripts and `resources/views/itflow/board.blade.php`. No replacement Board or duplicate project pages.
- Core migration: `database/migrations/2026_12_02_000003_create_uat_sessions.php`. `uat_sessions` fields: ID, restricted project FK, nullable composite project/subproject FK, nullable restricted milestone FK, two-value `type`, name/description, restricted `tester_id`, nullable dates start/due/original due, UTC `completed_at`, six-value status, nullable restricted `approver_id`, external approver name, restricted nullable internal recorder `approved_by`, UTC `approved_at`, approval evidence/notes/evaluation criteria text, nullable positive `trial_duration_days`, exception reason/authorized user, archival and timestamps; index `(project_id,archived_at,status)`.
- Public API fields use `tester_id` for account-backed tester assignment, `approver_id` for an optional internal business approver, and `external_approver_name` for a recorded external identity. User relationships are reused; no separate tester/approver account system or external sign-in is introduced.
- `uat_cases`: ID, restricted `uat_id`, scenario/expected/actual result text, restricted tester, four-value status, UTC tested time, evidence/notes, nullable restricted linked task, required boolean, archival and timestamps; index `(uat_id,archived_at)`. `uat_results`: append-only ID/session/case/actor/tester references, status, actual result, UTC tested time, evidence/notes; index `(uat_id,case_id,id)`. `uat_histories`: ID/session/optional case/actor references, changed field, old/new values, reason and UTC changed time; index `(uat_id,changed_at,id)`. All referenced entities use restricted deletion.
- API: authenticated `/board/api/uat-sessions` collection/detail CRUD, `/{uat}/cases` case CRUD, `/{uat}/cases/{case}/results`, `/{uat}/sign-off`, `/{uat}/cases/{case}/bug-fix`, `/{uat}/evidence` upload and `/board/api/uat-evidence/{evidence}` download. Only case-result endpoints set test outcomes; only sign-off sets approval. Session completion is recorded at accepted sign-off, separately from individual execution times retained on cases/results.
- Evidence migration: `database/migrations/2026_12_02_000004_create_uat_evidence.php`. `uat_evidence`: ID, restricted session/optional case/uploader FKs, disk, server-generated path, original filename, actual MIME, byte size, UTC created time; index `(uat_id,case_id)`. Metadata has no update/delete endpoint; detail exposes only metadata/download URLs, never raw disk or path.
- Targeted `tests/Feature/UatTest.php`: **17 passed, 317 assertions**. Final combined command `php artisan test --compact tests/Feature/UatTest.php tests/Feature/MilestoneTest.php tests/Feature/ProjectPlanningTest.php tests/Feature/TaskLifecycleTest.php tests/Feature/ItFlowBoardTest.php tests/Feature/ItFlowChatTest.php`: **86 passed, 1,895 assertions**. Coverage includes retests, approval invalidation, required/archive/exception gates, trial timezone boundaries, scope immutability, duplicate Bug Fix prevention, evidence byte-MIME validation and authorized downloads. Existing chat JavaScript: 2 passed. PHP lint/Pint, all three changed JavaScript syntax checks and route registration checks passed. Tests used SQLite `:memory:` and fake private evidence storage; no application database migration/reset has been performed.
- Pending deployment QA: browser/mobile rendering, production database concurrency/load, evidence retention/backups and malware scanning. MIME restrictions are not a malware scanner. Private storage must not be exposed through web-server aliases, backups must retain both metadata and files, and PHP/web-server body limits must permit the configured upload size. Histories and lists remain suitable for bounded operational use; large-scale report pagination/aggregation belongs to subsequent performance work.

## Phase 5: KPI Engine

This section supersedes the Phase 0 proposed KPI formulas below. Baseline before implementation: 86 tests, 1,895 assertions passed. Existing dashboard/export contracts remain unchanged; no full report UI is introduced.

### Reporting Contract

- Management reports retain existing ATL/Manager IT access only; TL/Staff are denied rather than accidentally exposed to global aggregates. Project/subproject filters must form a valid pair. PIC filtering is a union of unique user IDs, including inactive historical PICs, never repeated joins that multiply rows.
- Explicit local start/end dates use `config('app.timezone')`, UTC timestamp comparisons, and date deadlines expiring at the next local midnight. One reporting cutoff applies to all calculations. Previous-period comparisons use an adjacent period of equal calendar length; missing historical evidence remains explicit rather than substituted with current data.
- PIC means task assignee, project/milestone owner, and UAT session tester. This is not a shared/multiple-owner data-model change. Role authorization is current; attribute filtering is evaluated at the report cutoff when history supports it.
- Initial targets are configurable draft defaults, not company policy: completion/on-time/project-health/milestone >=90%, overdue <=5%, UAT completion =100%. Zero denominators return null / N/A and no fabricated target success.

| KPI | Final Cohort and Calculation |
| --- | --- |
| Task Completion | Unique tasks targeted in the reporting dates plus tasks created before period start and unfinished immediately at that start, including undated carry-over. Done at cutoff / target cohort. Carry-over remains eligible if completed during the period. |
| On-time Delivery | Tasks with actual completion in the period and Done at cutoff. On-time / completed tasks with a valid applicable deadline. Expose original commitment and authorized revised deadline performance separately; revisions after achievement must not improve delivery retrospectively. |
| Overdue Task | Unfinished target-cohort tasks whose effective deadline has expired at cutoff / the same target cohort used for completion. Completed-late tasks are separate detail, not active overdue. Missing deadlines are quality gaps, not assumed overdue. |
| Project On Track | On Track / all active projects at cutoff (`in_progress` or `on_hold`); At Risk, Off Track and Not Assessed remain separate. Planned/completed/cancelled are not active. Shared project health/progress rules are reused, not copied into controllers. |
| Milestone On Time | Approved achieved-on-time milestones / milestones due in the reporting period. Incomplete overdue milestones remain in the denominator; Ready for Review alone is not approved achievement. Achievement time and approval time are checked separately. |
| UAT / Trial Completion | Approved sessions by cutoff / sessions targeted to finish in the reporting period. Case execution completion and pass rate are separate operational metrics, never substituted for approval. |

Milestone and UAT target cohorts use immutable `original_due_date` to prevent revisions from moving commitments between reporting periods. Milestone timeliness uses the authorized deadline effective at achievement; unachieved milestones remain due-cohort failures until approved achievement is available. UAT approval after its due date but by cutoff still counts as completion; approval after cutoff does not. Task due-in-period selection uses the deadline effective at cutoff. A cutoff before period end is explicitly provisional and includes the full selected target period. An exclusive period-end cutoff excludes events exactly at next midnight; an explicit intra-period cutoff includes events at that instant.

Project health is evaluated for the selected parent project's full descendants, even with a subproject filter; the response labels this policy rather than presenting a child-only health percentage as whole-project health. PIC filtering selects the project owner, not a subset of its tasks. Not Assessed active projects stay in the denominator and have their own count.

### Historical Reliability and Retention

- Only reliable recorded changes may reconstruct a past state. Existing histories use UTC time plus row ID ordering, but legacy rows may lack initial evidence; hard-deleted tasks/projects have no reliable deletion timestamp. Such gaps produce partial/unavailable results, not invented histories.
- Initial-state coverage is recognized only when the necessary initial field events have null old values and timestamps matching entity creation. Optional nulls are inferred only within that verified initial batch. A later edit's old value does not prove the state arbitrarily far before the first recorded change. Projects have no complete creation batch, so historical unrecorded health/schedule defaults can legitimately remain Not Assessed. Current snapshots can use current values without pretending those values existed earlier.
- An authorized reasoned deadline revision is the existing application approval mechanism; there is no separate deadline approval queue. Original commitment remains separately reported. Cancellation requires recorded actor/reason/time; archival alone never removes committed work from historical metrics.
- Historical cancellation exclusion is conservative: a recorded reasoned cancellation before the original deadline expires can leave the committed cohort; late or unaudited cancellations remain in it and are flagged. Older project/milestone cancellation paths did not require a dedicated reason, so those records are not silently treated as approved exceptions. Tasks have no cancellation status.
- Immutable snapshots freeze the input period/cutoff, filter scope, all KPI values/targets/counts/details, quality indicators, comparison, calculation version, generator and generation time. Reads and drill-downs use the frozen payload, not current entity state. A changed role still prevents an unauthorized reader from retrieving an old snapshot.
- Capacity limits must reject excessive input explicitly rather than silently truncate denominators. Historical reconstruction requires bounded batched data; no per-task history queries or unbounded report/export loops should be introduced.

### Implementation and Verification

- `app/Services/ItFlowKpiService.php` calculates all six KPI cohorts and their previous period. `app/Services/KpiHistoricalState.php` resolves recorded fields at cutoff. `app/Services/ProjectHealthCalculator.php` is a database-free shared calculator reused by `ProjectPlanningService` and KPI reporting, so operational and reporting health formulas do not diverge.
- `app/Services/KpiSnapshotService.php` is the public consistent-read facade for transient reports and snapshots. `app/Models/KpiReportSnapshot.php` rejects model mutation; database triggers reject row UPDATE/DELETE. Snapshot retrieval verifies a canonical SHA-256 payload hash. Schema/table removal by database administrators is outside application-level immutability.
- `app/Http/Controllers/ItFlowKpiController.php` and `routes/itflow.php`: POST `/board/api/kpi/reports`, POST `/board/api/kpi/snapshots`, GET `/board/api/kpi/snapshots/{snapshot}`, GET `/board/api/kpi/snapshots/{snapshot}/details?metric=...&bucket=numerator|denominator&page=1&per_page=50` (maximum page size 100). No update/delete endpoint and no report UI.
- Input: required `start_date`, `end_date` as `Y-m-d`; optional offset-qualified ISO `cutoff`, `project_id`, `sub_project_id`, and distinct `pic_ids`. Invalid dates, unknown PICs, incompatible parent filters, future cutoffs or capacity overflow return 422; unauthorized active callers return 403. Existing inactive-account web middleware still redirects to login; direct service authorization returns 403. Current access is revalidated when retrieving a frozen report.
- Report output: `period`, `filters`, `calculation_version`, `generated_at`, `kpis`, `quality`, `previous_period`, `changes` in percentage points. Each metric has `numerator`, `denominator`, `value`, `target`, frozen `details.numerator`/`details.denominator`, and `quality`. Differences are unavailable when either period lacks a complete comparable value.
- `database/migrations/2026_12_02_000005_create_kpi_report_snapshots.php`: ID, restricted generator user FK, generation timestamp, calculation version, period start/end dates, cutoff timestamp, filters JSON, full payload JSON and SHA-256. Snapshot metadata indexes support generator/time and period access. Supported immutable-trigger engines are SQLite, MySQL and PostgreSQL; other drivers fail explicitly. Only SQLite is exercised here.
- Added `uat_histories(case_id,changed_at,id)` and `(uat_id,case_id,changed_at,id)` for the actual batch replay predicates; retained existing task/project/milestone history indexes. Snapshots preserve UTC microseconds, including fractional explicit cutoffs; original audit timestamps still have their existing precision and cannot distinguish unrecorded subsecond business events.
- `config/itflow.php` stores draft targets and bounded-report limits. Snapshot reads preserve original target values even when configuration changes. Existing legacy dashboard/Excel remain intentionally unchanged until Phase 6 adopts the new shared contract.
- Deployment uses normal forward migrations only. Do not run a destructive reset. Rolling back the snapshot migration drops frozen reports and must be treated as a retention/destructive action, not a routine report operation. Future correction reports should create a new snapshot/version rather than mutate a saved one.
- Database work is batched by entity/history rather than per drill-down row; histories are replayed in bounded PHP memory because the existing heterogeneous audit tables cannot be safely replaced by a simple current-state SQL count. Current and previous periods reuse the same loaded evidence. The cumulative row budget includes audit rows, not just entities, and fails explicitly when exceeded. SQL performs scope candidate selection and orphan-history counts. Larger deployments need production-engine query-plan and memory validation, not a claim of unlimited aggregate performance.
- `tests/Feature/KpiReportTest.php`: **22 passed, 339 assertions**. Final combined KPI, UAT, milestone, project, task, Board and chat feature run: **108 passed, 2,234 assertions**. Coverage includes known six-KPI results, all unfinished carry-over, reopening, original/revised deadlines, historical cutoffs/PICs, missing dates, cancellations, incomplete milestones, late approval, zero denominators, timezone/fractional cutoff handling, draft targets, immutable snapshot/details, role revocation and database mutation triggers. PHP Pint checks passed. No application database migration/reset is performed; tests use SQLite `:memory:`. MySQL/PostgreSQL trigger/isolation execution and production load remain deployment QA items.
- Current limitations: SQL candidate loading initially narrows by current or historical project membership, while PIC/subproject eligibility is finalized from replayed values. Narrow date/PIC filters alone may not reduce the evidence budget; historical boundaries require earlier state. Legacy or deleted populations can remain unavailable despite a valid filter. Application reports do not claim recovery of unaudited direct SQL/import changes.

## Phase 6: Management Reports and Excel

### Integration and Routes

- `/management-reports` reuses the existing Board shell and a management-only sidebar entry. Operational Dashboard, Board, Chat, planning, milestones and UAT retain their routes and behavior. No duplicate layout or chart dependency was introduced.
- UI: `resources/views/itflow/management-reports.blade.php`, `public/itflow/management-reports.js`, `public/itflow/management-reports.css`; shell integration in `resources/views/itflow/board.blade.php`. Responsive theme tokens, six KPI cards, numerator/denominator drill-downs, previous/current comparison charts, task/health distributions, project progress, overdue rows and six report tabs reuse existing visual patterns.
- Backend: `app/Services/ManagementReportService.php`, `app/Http/Controllers/ItFlowManagementReportController.php`, `routes/itflow.php`. All routes freshly enforce active ATL/Manager IT authority; TL/Staff are denied, including direct API/export requests.
- GET `/board/api/management-reports/meta`: filter options, current label maps, period definitions and paginated snapshot metadata. POST `/board/api/management-reports`: overview without bulk detail arrays. POST `/board/api/management-reports/details`: section or metric/bucket, server-side pagination capped at 100. POST `/board/api/management-reports/snapshots`: preset-normalized snapshot creation. POST `/board/api/management-reports/export`: XLSX download. Existing Phase 5 snapshot retrieval remains supported.
- Nine period presets: Today, Monday-based This Week/Last Week, Last 7 Days, MTD, Last Month, YTD, All Time and Custom. Dates use the configured application timezone; All Time starts at the earliest relevant entity creation. Periods are never silently truncated. Configurable `ITFLOW_KPI_MAX_DAYS` now defaults to 3,660 days to accommodate historical All Time reports; the independent evidence-row budget still applies.
- Overview, details, snapshots and export share the actual Phase 5 services. The browser pins the returned cutoff for subsequent detail/save/export requests. Snapshot viewing locks filters and reads stored facts; live labels/NIPs are explicitly marked `current_lookup_not_historical`, not represented as historical snapshots of names.
- Meaningful scope is shown: task PIC=assignee, project PIC=owner, milestone PIC=owner, UAT PIC=session tester. Project health always represents the full parent project, not a child-only subset. Subproject summaries contain eligible cohort counts/IDs; planned/actual subproject progress is N/A because the frozen core payload does not supply sufficient descendant evidence. No live progress is substituted into a historical report.
- Charts contain real engine values. The trend is explicitly a two-point previous/current period comparison, not fabricated daily history. Task distribution represents the target cohort, not every operational Board task. Missing/partial history, zero denominators, provisional periods and unknown target achievement remain visible. Configurable equality targets use equality rather than an implicit minimum threshold.

### Workbook

- `app/Http/Controllers/ItFlowManagementExportController.php`, `app/Exports/ManagementReportExport.php`, `app/Exports/ManagementReportSheet.php` reuse installed Laravel Excel/PhpSpreadsheet; existing operational exports are unchanged.
- Eight sheets, in order: Executive Summary; Task Performance; Project Summary; Sub Project Summary; PIC Performance; Milestone Report; UAT Trial Report; Overdue Task Detail. Excel forbids `/` in worksheet titles, so the UAT/Trial title is normalized with an explanatory note.
- Each workbook carries period/cutoff/timezone, filter IDs and readable labels, calculation version, snapshot metadata, quality indicators, draft targets and definitions. Rows use the same frozen facts as the UI; snapshots are not recalculated. Current names/NIPs are labelled as such.
- Untrusted strings are explicitly bound as text, including formula-like titles/names and leading-zero NIPs. Numeric counts/percentages, including zero, remain numeric. Headers, filters, freeze panes and bounded column widths improve readability.
- Export is synchronous/in-memory under the existing report row budget; large-range requests can fail explicitly rather than yield truncated denominators. Workbook metadata repeats label maps across sheets, so large workbooks require production memory profiling. ZIP extension is required; missing ZIP returns 503.

### Verification and Remaining Issues

- `tests/Feature/ManagementReportTest.php`: **10 passed, 7,691 assertions**, including all presets/timezone/DST boundaries, authorization, shared-engine parity, filters, server pagination, snapshots and actual XLSX loading with formula-safety/NIP checks.
- Combined report/KPI/UAT/milestone/project/task/Board/chat run: **118 passed, 9,925 assertions**. Report and chat JavaScript tests: **5 passed**. Frontend syntax checks and PHP Pint passed.
- Windows `npm.cmd run build` passed with Vite 8.4.0. The existing optional `fontaine` optimization warning remains; no dependency was added. Report assets remain explicitly cache-busted public scripts/styles, so they also receive separate Node syntax checks.
- Browser desktop/mobile visual and navigation E2E verification remains pending; JavaScript tests cover helpers, not full DOM navigation. Production-engine concurrency, query-plan/memory profiling and historical source completeness remain Phase 7/deployment QA. Server pagination slices bounded replay datasets in memory; it does not make historical reconstruction an unlimited SQL aggregate.
- No application database migration/reset was performed in Phase 6 and no new tables were needed. Earlier additive migrations must be deployed normally. Existing uncommitted changes from prior phases remain preserved.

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

- [x] Legacy null schedule/status remains valid and unassessed rather than auto-converted; managers explicitly opt boards into scheduling.
- [x] Added nullable schedule/owner/lifecycle/health fields and history using existing query-builder architecture.
- [x] Preserved task numbering transaction/row lock, composite parent integrity and general tasks; validated lifecycle and start/end dates.
- [x] Extended existing create dialogs and Board scoped details; retained plain create/delete permissions and restricted planning/overrides to management.

### Phase 3: Milestone

- [x] Added milestones with explicit parent integrity, owner, baseline/current dates, supporting-task links and achievement/approval history.
- [x] Separated evidence-backed achievement from authorized approval; defined reasoned reopen, cancellation and archival without converting existing records.
- [x] Added Board-scoped timeline/forms and targeted authorization, date, parent/task consistency, weighted progress and regression tests.

### Phase 4: UAT / Trial

- [x] Completed session/case lifecycle, immutable retest history, recorded business sign-off and trial criteria integration.
- [x] Verified required-case/accepted-exception gates, protected idempotent Bug Fix links and private evidence authorization.
- [x] Added existing-style UI and passed targeted/regression suites; browser/mobile and production-engine QA remain explicitly pending.

### Phase 5: KPI Calculation Engine

- [x] Added focused calculation/history services and shared project health logic without a generic metric registry.
- [x] Added consistent-read report/snapshot APIs and frozen paginated drill-downs; legacy dashboard/export remain unchanged until Phase 6.
- [x] Added cutoff replay, partial/unavailable quality indicators and immutable snapshot payloads with database mutation guards.
- [x] Added bounded batch reads and actual UAT replay indexes; production-engine plan/load validation remains pending.
- [x] Passed deterministic six-formula, history, scope, cancellation, precision and immutable-snapshot tests with prior-phase regressions.

### Phase 6: Report UI and Excel Export

- [x] Reused existing shell/theme with isolated report panels and SVG charts; preserved operational modules.
- [x] Added six KPI cards, quality/scope labels, nine presets, server-paginated drill-downs and snapshot controls with stale/error guards.
- [x] Added eight-sheet management export using the same core reports/cutoff; preserved legacy exports.
- [x] Included definitions/metadata and verified text binding, formula safety, leading-zero NIPs and actual workbook parity.
- [x] Bounded synchronous export by engine capacity; production memory/load testing and possible queuing remain Phase 7 decisions.

### Phase 7: Final QA

- [x] Ran the complete feature suite in isolated SQLite test storage: **120 tests, 9,928 assertions passed**. This includes Phase 1-6 lifecycle, project, milestone, UAT, KPI, report/export, Board and Chat coverage.
- [x] Ran frontend JavaScript regressions: **5 tests passed**. Production `npm.cmd run build` passed with only the existing optional `fontaine` optimization warning. Migration compatibility verified with `php artisan migrate:status`; no migration was applied or reset.
- [x] Covered management authorization, TL/Staff denial, inactive-account behavior, unauthorized IDs, cross-project relationships, approval gates, report/export parity, immutable snapshots and private evidence authorization.
- [x] Confirmed Board/task/project/milestone/UAT/report routes and existing Chat/Board feature regressions. Manual browser/mobile and IIS integration testing remain deployment prerequisites.
- [ ] Run production-engine disposable-copy migration rehearsal and query-plan/load testing before enabling broad historical reports.
- [ ] Obtain business sign-off on hand-calculated KPI fixtures and historical coverage labels before enabling reports.

### Final Review Findings (2026-12-02)

- **Fixed — High:** Existing User Management rendered user-controlled names/NIPs through `innerHTML` in `public/itflow/board.js`. Replaced the user list and TL assignment option rendering with DOM text nodes. This was the only confirmed injection issue found during this review; the full suite remained green.
- **No confirmed destructive migration issue:** Phase 1-5 migrations are additive; snapshot triggers intentionally reject UPDATE/DELETE. `migrate:status` confirms all migrations are recorded in the local environment. A disposable MySQL/PostgreSQL rehearsal is still required because only SQLite migrations/tests were executed.
- **No confirmed KPI formula/snapshot regression:** deterministic KPI and report tests pass, including cutoff precision, carry-over, reopened tasks, deadline revisions, cancellation policy, zero denominators, snapshot mutation rejection, XLSX parity and formula-safe strings.
- **Known limitations:** legacy/imported history is incomplete; direct SQL/import writes can bypass lifecycle events; Board/dashboard still have unpaginated or PHP-aggregated paths; report exports are synchronous/in-memory and bounded; browser/mobile visual testing, production load testing, malware scanning and backup restoration were not executed.
- **Operational dependencies:** `QUEUE_CONNECTION` defaults to database and `BROADCAST_CONNECTION` defaults to log. Reverb only requires a restart when enabled/configured for Chat; no Phase 6 worker is required because exports are synchronous.

### Windows Server / IIS Deployment Checklist

1. **Back up first:** database dump, `.env`, `storage/app` including private UAT evidence, `public` assets, and the current release. Verify backup restoration separately.
2. **Maintenance:** enable IIS/Laravel maintenance mode, stop or drain IIS app pool and any queue/Reverb processes only during the release window. Do not run `migrate:fresh`, `migrate:reset`, `truncate`, or destructive rollback commands.
3. **Release dependencies:** deploy the complete source including all additive migrations; run `composer install --no-dev --optimize-autoloader` with required PHP extensions (PDO database driver, ZIP for XLSX, Fileinfo and image/MIME support). Run frontend build in the build environment with `npm ci` then `npm run build`; publish generated assets.
4. **Database:** inspect `php artisan migrate:status`, take a second pre-migration backup, then run `php artisan migrate --force` during maintenance. Confirm migration success and snapshot trigger creation on the target engine. Never apply the SQLite-only test database to production.
5. **Caches:** run `php artisan optimize:clear`, then `php artisan config:cache`, `php artisan route:cache`, and `php artisan view:cache` after validating environment values (`APP_URL`, `APP_ENV`, timezone, database, private storage, `ITFLOW_KPI_MAX_DAYS`).
6. **Workers and Chat:** restart `php artisan queue:restart` and recycle any queue worker processes if database queues are enabled. If Reverb is enabled, restart the Reverb service/process and confirm its IIS/proxy WebSocket route; if broadcasting remains `log`, no Reverb restart is needed.
7. **Permissions:** grant the IIS app-pool identity read/execute access to the release and write access only to `storage` and `bootstrap/cache`; ensure `storage/app/uat-evidence` is not web-served or symlinked. Keep `.env` outside public web roots.
8. **Post-deployment verification:** check login/inactive redirects, Board drag/edit/create, project/subproject operations, User Management, Chat/notifications, Dashboard, report filters/presets, snapshot create/view, all eight XLSX sheets, private evidence download authorization, and representative KPI values against hand-calculated fixtures. Check logs and queue failures.
9. **Rollback:** stop traffic, preserve new evidence/snapshots and logs, restore the prior code release only if schema compatibility is confirmed. Do not roll back/drop additive migrations casually: snapshot/history/evidence data may be lost. Restore the database from the pre-migration backup only under an approved recovery procedure.


## Risks and Unresolved Decisions

**Historical limitations:** current rows cannot reconstruct former status/PIC/deadline/team membership or deleted work. Imported Done completion times are absent. No feature should fabricate those facts. Decide whether authoritative external backfill exists; any later backfill needs separate approval, provenance and idempotency.

**Business gates:** approve creation-cohort Task Completion versus due-cohort alternatives; delivery baseline and authorized rebaselining; final versus first completion on reopen; cancellation eligibility; project/board distinction; schedule-health proxy and required descendant coverage; UAT pass versus merely executed, evidence/approver/self-approval rules; PIC attribution; manager versus ATL separation; retention and historical coverage start. Proposed formulas are not existing product commitments.

**Authorization/regression:** Staff/TL global structure creation/deletion is explicitly tested. Hard-delete-to-archive changes visible behavior. Broadening reports without scoped queries leaks data. The prior User Management HTML interpolation issue was fixed during Phase 7; report exports bind untrusted strings as text. Browser exploit verification remains pending.

**Performance:** Board loads filtered tasks plus all visible tasks/comments/checklists; dashboard delegates to that loader before fetching aggregates. Dashboard details are unpaginated and chart timestamps are aggregated in PHP. Export loads whole collections and repeatedly filters per PIC/project. Avoid copying these patterns into KPI reporting; measure query counts, payload/memory and plans before adding caching.

**UI and period parity:** prototype marker/replacement coupling is fragile; preserve it during this upgrade. Dashboard uses WIB calendar periods while export uses rolling `1d/7d/30d/all` creation cohorts. Keep legacy outputs labelled; new KPI UI/export must share a single contract. External CDN/unpinned assets and overlapping modal requests are additional regression risks.

**Verification gaps:** existing Board tests cover management access, completion timestamps/reopening, dashboard card/list agreement, workload reassignment, follow-up deduplication, task validation, XLSX signature/sheet names and empty-structure deletion. They do not establish six-KPI correctness, historical reconstruction, full role-transition coverage, query budgets, export safety or browser rendering. PHPUnit uses SQLite in memory and `DatabaseMigrations`; no tests or live database inspection were run during this documentation-only audit. README setup guidance is older than the implemented application and is not the architecture source of truth.
