<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('atl', 'tl', 'it_staff', 'manager_it') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            if (DB::table('users')->where('role', 'manager_it')->exists()) {
                throw new \RuntimeException('Ubah role akun Manager IT sebelum rollback migration ini.');
            }
            DB::statement("ALTER TABLE users MODIFY role ENUM('atl', 'tl', 'it_staff') NOT NULL");
        }
    }
};
