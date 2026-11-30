<?php

namespace Database\Seeders;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class JiraImportSeeder extends Seeder
{
    private const USERS = [
        'athar rizaldi' => 10,
        'aris anggara' => 7,
        'davi' => 8,
        'desy' => 11,
        'dhiaurrahman raziq ramadhan' => 5,
        'dimas tri saputra' => 9,
        'farhan haidar rosadi' => 1,
        'it03 snsac' => 3,
        'juhdi rosadi' => 2,
    ];

    private const PROJECTS = [
        'IMS' => 'Sparepart System',
        'OPRS' => 'Operational System',
        'HRIS' => 'HR System',
        'ADMS' => 'Admin System',
        'ASTM' => 'Asset Management',
        'DSOP' => 'Dashboard Operational',
        'FINS' => 'Finance System',
        'CLMS' => 'Claim System',
        'SEAS' => 'Seafood System',
        'OBSG' => 'Signus OB',
        'OPSG' => 'Signus Operational',
        'IS' => 'IT Support',
        'SERV' => 'Server Infrastructure & Devops',
    ];

    private const STATUSES = [
        'Backlog' => 'todo',
        'Selected for Development' => 'todo',
        'To Do' => 'todo',
        'In Progress' => 'in_progress',
        'Done' => 'done',
    ];

    public function run(): void
    {
        $rows = $this->readCsv(storage_path('app/private/jira-import.csv'));
        $summary = DB::transaction(fn () => $this->import($rows), 3);

        $this->command?->info(sprintf(
            'Jira: %d task baru, %d sudah diimpor, %d project baru, %d task baru tanpa PIC Jira memakai Reporter.',
            $summary['inserted'],
            $summary['skipped'],
            $summary['projects'],
            $summary['fallback'],
        ));
    }

    private function readCsv(string $path): array
    {
        if (! is_readable($path) || ($file = fopen($path, 'rb')) === false) {
            throw new RuntimeException("CSV Jira tidak bisa dibuka: {$path}");
        }

        $projects = [];
        $seenIds = [];
        $seenCodes = [];
        $record = 1;

        try {
            $headers = fgetcsv($file, 0, ',', '"', '');
            if ($headers === false) {
                throw new RuntimeException('CSV Jira kosong.');
            }

            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
            $headers = array_map('trim', $headers);
            $required = ['Issue key', 'Issue id', 'Summary', 'Issue Type', 'Assignee',
                'Reporter', 'Priority', 'Status', 'Created', 'Updated', 'Due date'];

            if ($missing = array_diff($required, $headers)) {
                throw new RuntimeException('Kolom CSV tidak ditemukan: ' . implode(', ', $missing));
            }

            while (($values = fgetcsv($file, 0, ',', '"', '')) !== false) {
                $record++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($headers)) {
                    throw new RuntimeException("Jumlah kolom CSV tidak sesuai pada record {$record}.");
                }

                $row = array_map(static fn ($value) => trim((string) $value), array_combine($headers, $values));
                $code = $row['Issue key'];
                $jiraId = $row['Issue id'];
                if (! preg_match('/\A([A-Z]+)-([1-9][0-9]{0,8})\z/', $code, $key)
                    || ! isset(self::PROJECTS[$key[1]])
                    || ! preg_match('/\A[0-9]{1,32}\z/', $jiraId)
                    || $row['Summary'] === '' || mb_strlen($row['Summary']) > 255) {
                    throw new RuntimeException("Issue key, Issue id, project, atau judul invalid pada record {$record} ({$code}).");
                }
                if (isset($seenIds[$jiraId]) || isset($seenCodes[$code])) {
                    throw new RuntimeException("Duplikat Issue id atau Issue key dalam CSV: {$code}.");
                }
                $seenIds[$jiraId] = true;
                $seenCodes[$code] = true;
                $projects[$key[1]][] = $this->mapTask($row, $key[1]);
            }
        } finally {
            fclose($file);
        }

        if ($projects === []) {
            throw new RuntimeException('CSV tidak berisi issue.');
        }

        ksort($projects);

        return $projects;
    }

    private function mapTask(array $row, string $prefix): array
    {
        $code = $row['Issue key'];
        $reporterId = $this->userId($row['Reporter'], $code, 'Reporter');
        $assigneeId = $row['Assignee'] === ''
            ? $reporterId
            : $this->userId($row['Assignee'], $code, 'Assignee');

        $status = self::STATUSES[$row['Status']]
            ?? throw new RuntimeException("{$code}: status Jira tidak dikenal: {$row['Status']}");
        $type = $row['Issue Type'];
        $category = match ($type) {
            'Bug', 'Incident', 'Support', 'Service Request' => 'maintenance',
            'Story', 'Epic' => 'development',
            'Task', 'Sub-task', 'Subtask' => in_array($prefix, ['IS', 'SERV'], true)
                ? 'maintenance' : 'development',
            default => throw new RuntimeException("{$code}: tipe Jira tidak dikenal: {$type}"),
        };

        $jiraPriority = $row['Priority'];
        $priority = match ($jiraPriority) {
            'Low' => $category === 'maintenance' ? 'low' : 'basic',
            'Medium' => $category === 'maintenance' ? 'low' : 'great',
            'High' => $category === 'maintenance' ? 'high' : 'great',
            default => throw new RuntimeException("{$code}: prioritas Jira tidak dikenal: {$jiraPriority}"),
        };
        if ($type === 'Epic') {
            $priority = 'epic';
        }

        $description = "Impor Jira: {$code}\nTipe Jira: {$type}\nPrioritas Jira: {$jiraPriority}\nStatus Jira: {$row['Status']}";
        if ($row['Assignee'] === '') {
            $description .= "\nPIC Jira kosong. Reporter dipakai sebagai PIC saat impor.";
        }
        if (in_array($type, ['Sub-task', 'Subtask'], true)) {
            $description .= "\nSubtask Jira diimpor sebagai task karena kolom Parent tidak tersedia.";
        }

        return [
            'jira_issue_id' => $row['Issue id'],
            'code' => $code,
            'title' => $row['Summary'],
            'description' => $description,
            'sub_project_id' => null,
            'assignee_id' => $assigneeId,
            'reporter_id' => $reporterId,
            'category' => $category,
            'priority' => $priority,
            'status' => $status,
            'created_at' => $this->date($row['Created'], $code)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'updated_at' => $this->date($row['Updated'], $code)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'due_date' => $row['Due date'] === '' ? null : $this->date($row['Due date'], $code)->format('Y-m-d'),
            'completed_at' => null,
        ];
    }

    private function userId(string $name, string $code, string $field): int
    {
        return self::USERS[strtolower($name)]
            ?? throw new RuntimeException("{$code}: {$field} belum ada dalam mapping: {$name}");
    }

    private function date(string $value, string $code): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!d/M/y g:i A', $value, new DateTimeZone('Asia/Jakarta'));
        $errors = DateTimeImmutable::getLastErrors();
        if ($parsed === false || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))) {
            throw new RuntimeException("{$code}: format tanggal Jira tidak valid: {$value}");
        }

        return $parsed;
    }

    private function import(array $projects): array
    {
        $missingUsers = array_diff(self::USERS, DB::table('users')->whereIn('id', self::USERS)->pluck('id')->all());
        if ($missingUsers) {
            throw new RuntimeException('ID user berikut belum ada: ' . implode(', ', $missingUsers));
        }

        $totals = ['inserted' => 0, 'skipped' => 0, 'projects' => 0, 'fallback' => 0];

        foreach ($projects as $prefix => $tasks) {
            $project = DB::table('projects')->where('prefix', $prefix)->lockForUpdate()->first();
            if ($project === null) {
                $projectId = DB::table('projects')->insertGetId([
                    'prefix' => $prefix,
                    'name' => self::PROJECTS[$prefix],
                    'next_task_number' => 101,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $nextNumber = 101;
                $totals['projects']++;
            } else {
                $projectId = $project->id;
                $nextNumber = (int) $project->next_task_number;
            }

            foreach ($tasks as $task) {
                $byIssue = DB::table('tasks')->where('jira_issue_id', $task['jira_issue_id'])->first();
                if ($byIssue !== null && $byIssue->code === $task['code'] && (int) $byIssue->project_id === (int) $projectId) {
                    $totals['skipped']++;
                    continue;
                }
                if ($byIssue !== null || DB::table('tasks')->where('code', $task['code'])->exists()) {
                    throw new RuntimeException("Konflik task Jira: {$task['code']}. Data impor dibatalkan.");
                }

                DB::table('tasks')->insert($task + ['project_id' => $projectId]);
                $totals['inserted']++;
                if (str_contains($task['description'], 'PIC Jira kosong.')) {
                    $totals['fallback']++;
                }
            }

            $nextNumber = max(101, $nextNumber);
            foreach (DB::table('tasks')->where('project_id', $projectId)->pluck('code') as $code) {
                if (preg_match('/\A' . preg_quote($prefix, '/') . '-([0-9]{1,9})\z/', $code, $matches)) {
                    $nextNumber = max($nextNumber, (int) $matches[1] + 1);
                }
            }

            DB::table('projects')->where('id', $projectId)
                ->where('next_task_number', '<', $nextNumber)
                ->update(['next_task_number' => $nextNumber, 'updated_at' => now()]);
        }

        return $totals;
    }
}
