<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'manager')->update(['role' => 'atl']);
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('atl', 'tl', 'it_staff') NOT NULL");
        }
    }

    public function down(): void
    {
        // Manager accounts are intentionally normalized to ATL and cannot be restored safely.
    }
};
