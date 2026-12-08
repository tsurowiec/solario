<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ImportSqlite extends Command
{
    protected $signature = 'db:import-sqlite
        {path : the SQLite database file to copy from (e.g. the old production storage/database.sqlite)}
        {--force : empty the target tables first if they already hold data}';

    protected $description = 'Copy the app data (users, passkeys, prices, readings, car charges) from a SQLite file into the default database';

    /** Tables holding the app's data, parents before children. Cache, jobs, sessions and migrations are left out. */
    public const TABLES = ['users', 'passkeys', 'prices', 'pv_inverter_readings', 'meter_daily_readings', 'car_charges'];

    private const SOURCE = 'sqlite_import';

    private const CHUNK = 200;

    public function handle(): int
    {
        $path = $this->argument('path');

        if (! is_file($path)) {
            $this->error("No such file: {$path}");

            return self::FAILURE;
        }

        config(['database.connections.'.self::SOURCE => [
            'driver' => 'sqlite',
            'database' => realpath($path),
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]]);

        $source = DB::connection(self::SOURCE);
        $target = DB::connection();

        $missing = array_filter(self::TABLES, fn (string $table) => ! Schema::hasTable($table));

        if ($missing) {
            $this->error('Missing tables in the target database (run php artisan migrate first): '.implode(', ', $missing));

            return self::FAILURE;
        }

        $filled = array_filter(self::TABLES, fn (string $table) => $target->table($table)->exists());

        if ($filled && ! $this->option('force')) {
            $this->error('Target tables already hold data: '.implode(', ', $filled).' (use --force to replace it).');

            return self::FAILURE;
        }

        $target->transaction(function () use ($source, $target) {
            foreach (array_reverse(self::TABLES) as $table) {
                $target->table($table)->delete();
            }

            foreach (self::TABLES as $table) {
                if (! $source->getSchemaBuilder()->hasTable($table)) {
                    $this->warn("{$table}: not in the source file, skipped");

                    continue;
                }

                // Copy only the columns both sides have, so a slightly older or newer schema still imports.
                $columns = array_values(array_intersect(
                    $source->getSchemaBuilder()->getColumnListing($table),
                    Schema::getColumnListing($table),
                ));

                $count = 0;

                $source->table($table)->select($columns)->orderBy('id')->chunk(self::CHUNK, function ($rows) use ($target, $table, &$count) {
                    $target->table($table)->insert($rows->map(fn ($row) => (array) $row)->all());
                    $count += $rows->count();
                });

                $this->resetSequence($table);

                $this->line("{$table}: {$count} rows");
            }
        });

        DB::purge(self::SOURCE);

        $this->info('Import finished.');

        return self::SUCCESS;
    }

    /** Postgres keeps its own id counter, which inserting explicit ids does not move: point it past the highest id. */
    private function resetSequence(string $table): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(
            "select setval(pg_get_serial_sequence(?, 'id'), coalesce(max(id), 1), max(id) is not null) from {$table}",
            [$table],
        );
    }
}
