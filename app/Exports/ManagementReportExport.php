<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ManagementReportExport implements Export, WithMultipleSheets
{
    public function __construct(private array $report) {}

    public function sheets(): array
    {
        // The service/engine row budget bounds this synchronous, in-memory workbook.
        // This class only projects frozen report values; it never calculates KPIs.
        $metadata = [];
        foreach (['period', 'filters', 'calculation_version', 'snapshot_id', 'snapshot', 'generated_at', 'generated_by', 'quality', 'definitions', 'presentation'] as $key) {
            if (array_key_exists($key, $this->report)) {
                foreach ($this->flatten([$key => $this->report[$key]]) as $label => $value) {
                    $metadata[] = [$label, $value];
                }
            }
        }
        $metadata[] = ['worksheet_note', 'UAT/Trial Report is named UAT Trial Report because Excel worksheet titles cannot contain a slash.'];
        $metadata[] = ['export_mode', 'Synchronous in-memory export; bounded by the report engine row budget. No recalculation or Excel formulas.'];

        $metrics = [];
        foreach ($this->report['kpis'] as $key => $metric) {
            unset($metric['details']);
            foreach ($metric['variants'] ?? [] as $variant => $values) {
                unset($metric['variants'][$variant]['details']);
            }
            $metrics[] = ['metric' => $key] + $this->flatten($metric);
        }
        $sheets = [$this->sheet('Executive Summary', $metadata, $metrics, ['metric', 'value', 'numerator', 'denominator', 'target.value', 'target.operator', 'target.label', 'target.source', 'quality.status', 'definition'])];
        foreach ([
            'tasks' => 'Task Performance',
            'projects' => 'Project Summary',
            'subprojects' => 'Sub Project Summary',
            'pics' => 'PIC Performance',
            'milestones' => 'Milestone Report',
            'uat' => 'UAT Trial Report',
            'overdue' => 'Overdue Task Detail',
        ] as $section => $title) {
            $labels = $this->report['presentation']['labels'];
            $entity = match ($section) {
                'tasks', 'overdue' => 'tasks',
                'subprojects' => 'sub_projects',
                'pics' => 'users',
                'uat' => 'uat_sessions',
                default => $section,
            };
            $rows = [];
            foreach ($this->report['sections'][$section] as $row) {
                $display = ['name' => $labels[$entity][$row['id']] ?? null];
                foreach (['project_id' => 'projects', 'sub_project_id' => 'sub_projects', 'assignee_id' => 'users', 'owner_id' => 'users', 'tester_id' => 'users'] as $field => $map) {
                    if (isset($row[$field])) {
                        $display[substr($field, 0, -3).'_name'] = $labels[$map][$row[$field]] ?? null;
                    }
                }
                if ($section === 'pics') {
                    $display['nip'] = isset($this->report['presentation']['user_nips'][$row['id']])
                        ? (string) $this->report['presentation']['user_nips'][$row['id']] : null;
                }
                $rows[] = $this->flatten($row + $display);
            }
            $sheets[] = $this->sheet($title, $metadata, $rows);
        }

        return $sheets;
    }

    private function sheet(string $title, array $metadata, array $records, array $columns = []): ManagementReportSheet
    {
        foreach ($records as $record) {
            foreach (array_keys($record) as $key) {
                if (! in_array($key, $columns, true)) {
                    $columns[] = $key;
                }
            }
        }
        $columns = $columns ?: ['id', 'name', 'note'];
        $rows = [[$title], ...$metadata, [], $columns];
        $headerRow = count($rows);
        foreach ($records as $record) {
            $rows[] = array_map(fn (string $column): mixed => $record[$column] ?? null, $columns);
        }
        if ($records === []) {
            $rows[] = [null, null, 'No report rows available for this section.'];
        }

        return new ManagementReportSheet($title, $rows, $headerRow);
    }

    private function flatten(array $values, string $prefix = ''): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $label = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value) && $value !== [] && ! array_is_list($value)) {
                $result += $this->flatten($value, $label);
            } else {
                $result[$label] = is_array($value)
                    ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $value;
            }
        }

        return $result;
    }
}
