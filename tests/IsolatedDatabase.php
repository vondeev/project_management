<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use RuntimeException;

trait IsolatedDatabase
{
    public function setUpIsolatedDatabase(): void
    {
        if (! app()->environment('testing') || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || config('database.connections.sqlite.url')) {
            throw new RuntimeException('Tests require an isolated SQLite :memory: database.');
        }

        DB::purge('sqlite');
        $this->artisan('migrate', ['--database' => 'sqlite', '--force' => true])->assertSuccessful();
    }
}
