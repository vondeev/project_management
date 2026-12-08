<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // These drivers have explicit immutable-row triggers; do not silently weaken other drivers.
        $driver = DB::getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
            throw new RuntimeException('KPI snapshots support only sqlite, mysql and pgsql.');
        }

        Schema::create('kpi_report_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('generated_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('generated_at', 6);
            $table->string('calculation_version', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('cutoff', 6);
            $table->json('filters');
            $table->json('payload');
            $table->char('sha256', 64);
            $table->index(['generated_by', 'generated_at']);
            $table->index(['period_start', 'period_end']);
        });

        Schema::table('uat_histories', function (Blueprint $table): void {
            $table->index(['case_id', 'changed_at', 'id'], 'uat_histories_case_time_index');
            $table->index(['uat_id', 'case_id', 'changed_at', 'id'], 'uat_histories_session_case_time_index');
        });

        if ($driver === 'pgsql') {
            DB::unprepared("CREATE FUNCTION reject_kpi_snapshot_mutation() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN RAISE EXCEPTION 'KPI snapshots are immutable'; END; $$");
        }
        foreach (['update', 'delete'] as $operation) {
            $name = 'kpi_snapshots_no_'.$operation;
            $sql = match ($driver) {
                'sqlite' => "CREATE TRIGGER {$name} BEFORE {$operation} ON kpi_report_snapshots BEGIN SELECT RAISE(ABORT, 'KPI snapshots are immutable'); END",
                'mysql' => "CREATE TRIGGER {$name} BEFORE {$operation} ON kpi_report_snapshots FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'KPI snapshots are immutable'",
                'pgsql' => "CREATE TRIGGER {$name} BEFORE {$operation} ON kpi_report_snapshots FOR EACH ROW EXECUTE FUNCTION reject_kpi_snapshot_mutation()",
            };
            DB::unprepared($sql);
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            $suffix = DB::getDriverName() === 'pgsql' ? ' ON kpi_report_snapshots' : '';
            DB::unprepared('DROP TRIGGER IF EXISTS kpi_snapshots_no_'.$operation.$suffix);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS reject_kpi_snapshot_mutation()');
        }
        Schema::dropIfExists('kpi_report_snapshots');
        Schema::table('uat_histories', function (Blueprint $table): void {
            $table->dropIndex('uat_histories_case_time_index');
            $table->dropIndex('uat_histories_session_case_time_index');
        });
    }
};
