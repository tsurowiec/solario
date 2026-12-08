<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportSqliteTest extends TestCase
{
    use RefreshDatabase;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        // Build a source file with the app's schema by migrating a throwaway SQLite connection.
        $this->path = tempnam(sys_get_temp_dir(), 'solario-import-').'.sqlite';
        touch($this->path);
        config(['database.connections.source_fixture' => [
            'driver' => 'sqlite',
            'database' => $this->path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        Artisan::call('migrate', ['--database' => 'source_fixture']);

        $source = DB::connection('source_fixture');
        $source->table('users')->insert(['id' => 7, 'name' => 'Jane', 'email' => 'jane@example.com', 'password' => 'hash']);
        $source->table('prices')->insert(['id' => 3, 'since' => '2026-01-01', ...array_fill_keys([
            'peak_sell', 'off_peak_sell', 'peak_distr', 'off_peak_distr', 'peak_quality', 'off_peak_quality',
            'peak_oze', 'off_peak_oze', 'peak_cogen', 'off_peak_cogen',
            'sell_monthly', 'power_monthly', 'subscription_monthly', 'network_monthly',
        ], 0.5)]);
        $source->table('car_charges')->insert([
            ['id' => 1, 'date' => '2026-11-01', 'car_id' => 'a', 'charged' => 10],
            ['id' => 2, 'date' => '2026-11-02', 'car_id' => 'b', 'charged' => 20],
        ]);
        DB::purge('source_fixture');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    public function test_it_copies_the_app_tables_keeping_ids(): void
    {
        $this->artisan('db:import-sqlite', ['path' => $this->path])
            ->expectsOutput('car_charges: 2 rows')
            ->expectsOutput('Import finished.')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['id' => 7, 'email' => 'jane@example.com', 'password' => 'hash']);
        $this->assertDatabaseHas('prices', ['id' => 3]);
        $this->assertSame([10, 20], DB::table('car_charges')->orderBy('id')->pluck('charged')->map(fn ($v) => (int) $v)->all());
    }

    public function test_it_refuses_to_overwrite_data_without_force(): void
    {
        User::factory()->create();

        $this->artisan('db:import-sqlite', ['path' => $this->path])->assertFailed();
        $this->assertDatabaseMissing('users', ['email' => 'jane@example.com']);

        $this->artisan('db:import-sqlite', ['path' => $this->path, '--force' => true])->assertSuccessful();
        $this->assertSame(['jane@example.com'], DB::table('users')->pluck('email')->all());
    }

    public function test_it_fails_for_a_missing_file(): void
    {
        $this->artisan('db:import-sqlite', ['path' => '/nope/missing.sqlite'])->assertFailed();
    }
}
