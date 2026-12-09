<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ImportItFlowFinanceUsers extends Command
{
    protected $signature = 'itflow:import-finance-users';

    protected $description = 'Import Finance accounts without replacing existing users or passwords';

    private const ACCOUNTS = [
        ['2408850915', 'ZENIA FEBRIANITA S.', 'atl'],
        ['2411880972', 'ANNISA ULUL FADILAH', 'it_staff'],
        ['0126101556', 'DHEA EFNELIA PUTRI', 'it_staff'],
        ['2211500385', 'DINA SULISTYA NINGRUM', 'it_staff'],
        ['2511991195', 'NUR ALINA PITRIANINGSIH', 'it_staff'],
        ['2501390990', 'NUR SHABRINA', 'it_staff'],
        ['0126071453', 'RADHA NUR SAYEKTI', 'it_staff'],
        ['4126070081', 'SHAFA ANEIRA', 'it_staff'],
        ['0126051393', 'MUHAMMAD IKHSAN ZAMANI', 'it_staff'],
        ['2203350223', 'USWATUN HASANAH', 'it_staff'],
        ['2502911028', 'ADRIANO CHIESA', 'it_staff'],
        ['126051392', 'MUHAMMAD ISKANDAR', 'it_staff'],
        ['2506951107', 'NOFI ADELIA PUTRI', 'it_staff'],
    ];

    public function handle(): int
    {
        $created = 0;
        foreach (self::ACCOUNTS as [$nip, $name, $role]) {
            if (DB::table('users')->where('nip', $nip)->exists()) {
                $this->warn("Lewati {$nip} ({$name}): NIP telah dipakai; akun dan membership tidak diubah.");

                continue;
            }
            DB::transaction(function () use ($nip, $name, $role, &$created): void {
                // A random unknown password prevents login until individually activated.
                $id = DB::table('users')->insertGetId(['nip' => $nip, 'name' => $name, 'role' => $role,
                    'password' => Hash::make(bin2hex(random_bytes(32))), 'is_active' => false,
                    'default_workspace' => 'finance', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('workspace_memberships')->insertOrIgnore(['user_id' => $id, 'workspace' => 'finance']);
                $created++;
            });
        }
        foreach (['25111001223', '126031337', '126041372'] as $removed) {
            $account = DB::table('users')->where('nip', $removed)->where('is_active', true)->first();
            if ($account) {
                $this->warn("Tinjau akun aktif di luar daftar terbaru: {$account->nip} | {$account->name}; tidak diubah.");
            }
        }
        $this->info("{$created} akun Finance baru dibuat nonaktif; jalankan aktivasi individual.");

        return self::SUCCESS;
    }
}
