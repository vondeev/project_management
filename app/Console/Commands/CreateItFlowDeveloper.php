<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class CreateItFlowDeveloper extends Command
{
    private const IDENTITY = 'Developer';

    protected $signature = 'itflow:create-developer';

    protected $description = 'Bootstrap the Developer account with a hidden password';

    public function handle(): int
    {
        if (! Schema::hasTable('workspace_memberships') || ! Schema::hasColumn('users', 'username')) {
            $this->error('Jalankan migration workspace terlebih dahulu.');

            return self::FAILURE;
        }

        if (User::query()->whereRaw('LOWER(username) = ?', [strtolower(self::IDENTITY)])
            ->orWhereRaw('LOWER(nip) = ?', [strtolower(self::IDENTITY)])->exists()) {
            $this->error('Username atau NIP Developer sudah dipakai; akun tidak diubah.');

            return self::FAILURE;
        }

        $password = $this->secret('Password Developer (minimal 8 karakter)', false);
        if (! is_string($password) || strlen($password) < 8) {
            $this->error('Password minimal 8 karakter; akun tidak dibuat.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($password): void {
                $user = User::create(['username' => self::IDENTITY, 'nip' => self::IDENTITY, 'name' => self::IDENTITY,
                    'role' => 'developer', 'password' => Hash::make($password), 'is_active' => true,
                    'default_workspace' => 'it']);
                DB::table('workspace_memberships')->insert([
                    ['user_id' => $user->id, 'workspace' => 'it'],
                    ['user_id' => $user->id, 'workspace' => 'finance'],
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $this->error('Username atau NIP sudah dipakai; akun tidak ditimpa.');

            return self::FAILURE;
        }

        $this->info('Akun Developer dibuat. Password tidak ditampilkan.');

        return self::SUCCESS;
    }
}
