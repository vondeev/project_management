<?php

namespace App\Services;

use App\Models\KpiReportSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use LogicException;

class KpiSnapshotService
{
    private const METRICS = ['task_completion', 'on_time_delivery', 'overdue_task', 'project_on_track', 'milestone_on_time', 'uat_completion'];

    public function __construct(private ItFlowKpiService $reports) {}

    public function report(array $input, User $actor, string $workspace = 'it'): array
    {
        $actor = $this->authorize($actor, $workspace);

        return $this->consistentRead(fn (): array => $this->reports->report($input, $actor, $workspace));
    }

    public function create(array $input, User $actor, string $workspace = 'it'): array
    {
        $actor = $this->authorize($actor, $workspace);

        return $this->consistentRead(function () use ($input, $actor, $workspace): array {
            $payload = $this->reports->report($input, $actor, $workspace);
            $generated = CarbonImmutable::parse($payload['generated_at'])->utc();
            $payload['generated_by'] = ['id' => $actor->id, 'name' => $actor->name, 'role' => $actor->role];
            $snapshot = KpiReportSnapshot::create([
                'workspace' => $workspace,
                'generated_by' => $actor->id,
                'generated_at' => $generated->format('Y-m-d H:i:s.u'),
                'calculation_version' => $payload['calculation_version'],
                'period_start' => $payload['period']['start_date'],
                'period_end' => $payload['period']['end_date'],
                'cutoff' => CarbonImmutable::parse($payload['period']['cutoff'])->utc()->format('Y-m-d H:i:s.u'),
                'filters' => $payload['filters'],
                'payload' => $payload,
                'sha256' => $this->hash($payload),
            ]);

            return $this->serialize($snapshot);
        });
    }

    public function show(int $id, User $actor, string $workspace = 'it'): array
    {
        $this->authorize($actor, $workspace);

        return $this->serialize(KpiReportSnapshot::query()->where('workspace', $workspace)->findOrFail($id));
    }

    public function details(int $id, array $input, User $actor, string $workspace = 'it'): array
    {
        $this->authorize($actor, $workspace);
        $data = Validator::make($input, [
            'metric' => ['required', Rule::in(self::METRICS)],
            'bucket' => ['required', Rule::in(['numerator', 'denominator'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ])->validate();
        $snapshot = $this->show($id, $actor, $workspace);
        $rows = $snapshot['payload']['kpis'][$data['metric']]['details'][$data['bucket']];
        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? 50);

        return [
            'snapshot_id' => $id,
            'metric' => $data['metric'],
            'bucket' => $data['bucket'],
            'data' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'current_page' => $page,
            'per_page' => $perPage,
            'total' => count($rows),
            'last_page' => max(1, (int) ceil(count($rows) / $perPage)),
        ];
    }

    private function authorize(User $actor, string $workspace): User
    {
        abort_unless(in_array($workspace, ['it', 'finance'], true), 403);
        $current = User::find($actor->id);
        abort_unless($current && $current->is_active && $current->canManageItflow() && $current->belongsToWorkspace($workspace), 403);

        return $current;
    }

    private function consistentRead(Closure $callback): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new LogicException('KPI snapshots support only sqlite, mysql and pgsql.');
        }
        if ($connection->transactionLevel() > 0) {
            if ($driver !== 'sqlite') {
                throw new LogicException('KPI calculation requires its own repeatable-read transaction.');
            }

            return $callback();
        }
        if ($driver === 'mysql') {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        return $connection->transaction(function () use ($connection, $driver, $callback): array {
            // PostgreSQL requires SET TRANSACTION after BEGIN, before the first query.
            if ($driver === 'pgsql') {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $callback();
        });
    }

    private function serialize(KpiReportSnapshot $snapshot): array
    {
        abort_unless(hash_equals($snapshot->sha256, $this->hash($snapshot->payload)), 409, 'Snapshot integrity verification failed.');

        return $snapshot->toArray();
    }

    private function hash(array $payload): string
    {
        // JSON engines may reorder object keys; hash canonical values rather than storage bytes.
        $normalize = function (array $value) use (&$normalize): array {
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }
            foreach ($value as $key => $item) {
                if (is_array($item)) {
                    $value[$key] = $normalize($item);
                }
            }

            return $value;
        };

        return hash('sha256', json_encode($normalize($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
