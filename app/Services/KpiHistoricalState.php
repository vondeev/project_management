<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/** Resolves audited fields without treating today's legacy values as historical evidence. */
class KpiHistoricalState
{
    private array $fields = [];

    private bool $creation = false;

    public function __construct(private array $row, array $history, private string $kind, private CarbonImmutable $generatedAt)
    {
        foreach ($history as $event) {
            $event = (array) $event;
            foreach (['old_value', 'new_value'] as $value) {
                $event[$value] = $this->normalize($event['changed_field'], $event[$value]);
            }
            $this->fields[$event['changed_field']][] = $event;
        }
        foreach ($this->row as $field => $value) {
            $this->row[$field] = $this->normalize($field, $value);
        }
        foreach ($this->fields as &$events) {
            usort($events, fn ($a, $b) => [$a['changed_at'], (int) $a['id']] <=> [$b['changed_at'], (int) $b['id']]);
        }
        unset($events);
        $required = match ($kind) {
            'task' => ['status', 'project_id', 'assignee_id'],
            'milestone' => ['status', 'project_id', 'owner_id', 'weight'],
            'uat' => ['status', 'project_id', 'tester_id', 'type'],
            'case' => ['status', 'uat_id', 'tester_id'],
            default => [],
        };
        $this->creation = $required !== [];
        foreach ($required as $field) {
            $first = $this->fields[$field][0] ?? null;
            $this->creation = $this->creation && $first !== null && $first['old_value'] === null
                && CarbonImmutable::parse($first['changed_at'], 'UTC')->equalTo(CarbonImmutable::parse($row['created_at'], 'UTC'));
        }
    }

    public function existsAt(CarbonImmutable $at): bool
    {
        return isset($this->row['created_at']) && CarbonImmutable::parse($this->row['created_at'], 'UTC')->lte($at);
    }

    public function hasCreation(): bool
    {
        return $this->creation;
    }

    /** @return array{known: bool, value: mixed} */
    public function field(string $field, CarbonImmutable $at): array
    {
        if (! $this->existsAt($at)) {
            return ['known' => false, 'value' => null];
        }
        if ($at->gte($this->generatedAt)) {
            return ['known' => true, 'value' => $this->row[$field] ?? null];
        }
        $before = null;
        foreach ($this->fields[$field] ?? [] as $event) {
            if (CarbonImmutable::parse($event['changed_at'], 'UTC')->lte($at)) {
                $before = $event;
            } else {
                if ($before === null && ! $this->creation) {
                    return ['known' => false, 'value' => null];
                }

                return ['known' => true, 'value' => $this->decode($before === null ? $event['old_value'] : $before['new_value'])];
            }
        }
        if ($before !== null) {
            return ['known' => true, 'value' => $this->decode($before['new_value'])];
        }

        // Creation writers omit unchanged null values; only a verified creation batch proves those defaults.
        return ['known' => $this->creation, 'value' => null];
    }

    public function snapshot(array $fields, CarbonImmutable $at): array
    {
        $values = ['id' => (int) $this->row['id']];
        $missing = [];
        foreach ($fields as $field) {
            $value = $this->field($field, $at);
            if ($value['value'] !== null && str_ends_with($field, '_date')) {
                $value['value'] = CarbonImmutable::parse($value['value'], 'UTC')->toDateString();
            }
            $values[$field] = $value['value'];
            if (! $value['known']) {
                $missing[] = $field;
            }
        }

        return ['values' => $values, 'missing' => $missing,
            'creation_verified' => $this->creation || $at->gte($this->generatedAt)];
    }

    public function cancellationApproved(CarbonImmutable $at, CarbonImmutable $deadline): bool
    {
        $last = null;
        foreach ($this->fields['status'] ?? [] as $event) {
            if (CarbonImmutable::parse($event['changed_at'], 'UTC')->lte($at)) {
                $last = $event;
            }
        }

        return $last !== null && $this->decode($last['new_value']) === 'cancelled'
            && trim((string) ($last['reason'] ?? '')) !== ''
            && CarbonImmutable::parse($last['changed_at'], 'UTC')->lt($deadline);
    }

    public function deadlineAt(CarbonImmutable $at): array
    {
        $value = $this->field('due_date', $at);
        $last = null;
        foreach ($this->fields['due_date'] ?? [] as $event) {
            if (CarbonImmutable::parse($event['changed_at'], 'UTC')->lte($at)) {
                $last = $event;
            }
        }
        if ($last !== null && CarbonImmutable::parse($last['changed_at'], 'UTC')->gt(CarbonImmutable::parse($this->row['created_at'], 'UTC'))
            && trim((string) ($last['reason'] ?? '')) === '') {
            $value['known'] = false;
        }

        return $value;
    }

    private function decode(mixed $value): mixed
    {
        // Some audit producers encode scalar strings as JSON; plain dates/statuses remain untouched.
        if (is_string($value) && str_starts_with($value, '"')) {
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_string($decoded)) {
                return $decoded;
            }
        }

        return $value;
    }

    private function normalize(string $field, mixed $value): mixed
    {
        $value = $this->decode($value);
        if ($value !== null && in_array($field, ['due_date', 'original_due_date', 'start_date', 'original_start_date', 'target_end_date', 'original_end_date'], true)) {
            return substr((string) $value, 0, 10);
        }

        return $value;
    }
}
