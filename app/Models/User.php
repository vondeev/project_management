<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'nip', 'role', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function canManageItflow(): bool
    {
        return in_array($this->role, ['atl', 'manager_it'], true);
    }

    public function canReadAllItflowTasks(): bool
    {
        $readerId = config('itflow.cross_team_reader_id');

        return $this->canManageItflow() || ($this->role === 'tl' && $readerId !== null
            && ctype_digit((string) $readerId) && $this->id === (int) $readerId);
    }

    public function canExportItflow(): bool
    {
        $exportReaderId = config('itflow.export_reader_id');

        return $this->canReadAllItflowTasks() || ($this->role === 'tl' && $exportReaderId !== null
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