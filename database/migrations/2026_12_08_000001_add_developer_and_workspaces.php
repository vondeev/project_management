<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('atl', 'tl', 'it_staff', 'manager_it', 'developer') NOT NULL");
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 80)->nullable()->after('nip');
            $table->string('default_workspace', 12)->default('it')->after('role');
        });
        // A normalized generated key enforces case-insensitive uniqueness even with a case-sensitive DB collation.
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE users ADD username_key VARCHAR(80) GENERATED ALWAYS AS (LOWER(username)) STORED, ADD UNIQUE INDEX users_username_key_unique (username_key)');
        } else {
            DB::statement('CREATE UNIQUE INDEX users_username_lower_unique ON users (LOWER(username))');
        }

        Schema::create('workspace_memberships', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('workspace', 12);
            $table->primary(['user_id', 'workspace']);
        });

        DB::table('users')->orderBy('id')->select('id')->chunk(500, function ($users): void {
            DB::table('workspace_memberships')->insertOrIgnore($users->map(fn ($user) => [
                'user_id' => $user->id, 'workspace' => 'it',
            ])->all());
        });
        DB::table('users')->whereNull('default_workspace')->update(['default_workspace' => 'it']);

        Schema::table('projects', function (Blueprint $table): void {
            $table->string('workspace', 12)->default('it')->index();
        });
        Schema::table('chat_rooms', function (Blueprint $table): void {
            $table->string('workspace', 12)->default('it')->index();
        });
        Schema::table('kpi_report_snapshots', function (Blueprint $table): void {
            $table->string('workspace', 12)->default('it')->index();
        });
        if (DB::getDriverName() === 'sqlite') {
            // SQLite rebuilds the table when adding a column; recreate immutability triggers afterwards.
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared("CREATE TRIGGER IF NOT EXISTS kpi_snapshots_no_{$operation} BEFORE {$operation} ON kpi_report_snapshots BEGIN SELECT RAISE(ABORT, 'KPI snapshots are immutable'); END");
            }
        }
    }

    public function down(): void
    {
        if (DB::table('users')->where('role', 'developer')->exists()
            || DB::table('workspace_memberships')->where('workspace', 'finance')->exists()) {
            throw new RuntimeException('Workspace atau akun Developer masih memiliki data; rollback ditolak.');
        }
        foreach (['projects', 'chat_rooms', 'kpi_report_snapshots'] as $table) {
            if (DB::table($table)->where('workspace', 'finance')->exists()) {
                throw new RuntimeException('Data Finance masih ada; rollback ditolak.');
            }
        }
        foreach (['projects', 'chat_rooms', 'kpi_report_snapshots'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropIndex($blueprint->getTable().'_workspace_index');
                $blueprint->dropColumn('workspace');
            });
        }
        Schema::dropIfExists('workspace_memberships');
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE users DROP INDEX users_username_key_unique, DROP COLUMN username_key');
        } else {
            DB::statement('DROP INDEX users_username_lower_unique');
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['username', 'default_workspace']);
        });
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE users MODIFY role ENUM('atl', 'tl', 'it_staff', 'manager_it') NOT NULL");
        }
    }
};
