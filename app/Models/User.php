<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

#[Fillable(['name', 'nip', 'username', 'role', 'password', 'is_active', 'default_workspace'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function canManageItflow(): bool
    {
        return in_array($this->role, ['atl', 'manager_it', 'developer'], true);
    }

    public function isDeveloper(): bool
    {
        return $this->role === 'developer';
    }

    public function belongsToWorkspace(string $workspace): bool
    {
        return DB::table('workspace_memberships')
            ->where('user_id', $this->id)->where('workspace', $workspace)->exists();
    }

    public function workspaces(): array
    {
        return DB::table('workspace_memberships')
            ->where('user_id', $this->id)->pluck('workspace')->all();
    }

    public function canReadAllItflowTasks(): bool
    {
        $readerId = config('itflow.cross_team_reader_id');

        return $this->canManageItflow() || (request()->attributes->get('itflow_workspace', 'it') === 'it'
            && $this->role === 'tl' && $readerId !== null
            && ctype_digit((string) $readerId) && $this->id === (int) $readerId);
    }

    public function canExportItflow(): bool
    {
        $exportReaderId = config('itflow.export_reader_id');

        return $this->canReadAllItflowTasks() || (request()->attributes->get('itflow_workspace', 'it') === 'it'
            && $this->role === 'tl' && $exportReaderId !== null
            && ctype_digit((string) $exportReaderId) && $this->id === (int) $exportReaderId);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
// davi
