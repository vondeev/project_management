<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Task extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'due_date' => 'date', 'start_date' => 'date', 'original_due_date' => 'date',
        ];
    }

    protected function startedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC'),
            set: fn ($value) => $value === null ? null : CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s'),
        );
    }

    protected function completedAt(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value === null ? null : CarbonImmutable::parse($value, 'UTC'),
            set: fn ($value) => $value === null ? null : CarbonImmutable::parse($value)->utc()->format('Y-m-d H:i:s'),
        );
    }

    public function deliveryStatus(): string
    {
        if ($this->status === 'done' && (! $this->completed_at || ! $this->due_date)) {
            return 'unknown';
        }
        if (! $this->due_date) {
            return 'open';
        }
        $deadline = CarbonImmutable::parse($this->due_date->toDateString(), config('app.timezone'))->addDay();
        if ($this->status === 'done') {
            return $this->completed_at->lt($deadline) ? 'done_on_time' : 'done_late';
        }

        return CarbonImmutable::now('UTC')->gte($deadline) ? 'overdue' : 'open';
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $query->inWorkspace();
        if ($user->canReadAllItflowTasks()) {
            return $query;
        }

        return $query->manageableBy($user);
    }

    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        $query->inWorkspace();
        if ($user->canManageItflow()) {
            return $query;
        }

        return match ($user->role) {
            'tl' => $query->where(fn (Builder $tasks) => $tasks->where('tasks.assignee_id', $user->id)
                ->orWhereIn('tasks.assignee_id', DB::table('tl_staff')->where('tl_id', $user->id)->select('staff_id'))),
            'it_staff' => $query->where('tasks.assignee_id', $user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public static function allowedAssignees(User $user): Builder
    {
        $workspace = request()->attributes->get('itflow_workspace', 'it');
        $query = User::query()->where('is_active', true)
            ->whereIn('users.id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'));
        if ($user->canManageItflow()) {
            return $query;
        }

        return match ($user->role) {
            'tl' => $query->where(function (Builder $members) use ($user, $workspace): void {
                $staffIds = DB::table('tl_staff')
                    ->where('tl_id', $user->id)
                    ->whereIn('staff_id', DB::table('workspace_memberships')->where('workspace', $workspace)->select('user_id'))
                    ->select('staff_id');

                $members->where('users.id', $user->id)
                    ->orWhereIn('users.id', $staffIds);
            }),
            'it_staff' => $query->whereKey($user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public static function readableAssignees(User $user): Builder
    {
        return $user->canReadAllItflowTasks()
            ? User::query()->where('is_active', true)->whereIn('users.id', DB::table('workspace_memberships')
                ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->select('user_id'))
            : self::allowedAssignees($user);
    }

    public function scopeInWorkspace(Builder $query): Builder
    {
        return $query->whereIn('tasks.project_id', DB::table('projects')
            ->where('workspace', request()->attributes->get('itflow_workspace', 'it'))->select('id'));
    }

    public function scopeExportableBy(Builder $query, User $user): Builder
    {
        return $user->canExportItflow() ? $query->inWorkspace() : $query->visibleTo($user);
    }
}
