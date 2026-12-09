<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class ActivateItFlowFinanceUser extends Command
{
    protected $signature = 'itflow:activate-finance-user';

    protected $description = 'Activate one Finance user with an individually entered hidden password';

    public function handle(): int
    {
        $nip = trim((string) $this->ask('NIP Finance'));
        if ($nip === '' || strcasecmp($nip, 'Developer') === 0) {
            $this->error('NIP wajib diisi dan tidak boleh Developer.');

            return self::FAILURE;
        }
        $user = User::query()->where('nip', $nip)->get()->first(fn ($candidate) => $candidate->nip === $nip);
        if (! $user || ! $user->belongsToWorkspace('finance') || $user->is_active) {
            $this->error('Akun Finance nonaktif tidak ditemukan; akun aktif tidak diubah.');

            return self::FAILURE;
        }
        $password = $this->secret('Password individu (minimal 8 karakter)');
        if (! is_string($password) || strlen($password) < 8) {
            $this->error('Password minimal 8 karakter.');

            return self::FAILURE;
        }
        $user->update(['password' => Hash::make($password), 'is_active' => true]);
        $this->info('Akun Finance aktif; password tidak ditampilkan.');

        return self::SUCCESS;
    }
}
