<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_user(): void
    {
        $this->artisan('user:create', ['name' => 'Jane Doe', 'email' => 'jane@example.com', '--password' => 'abcdefgh'])
            ->expectsOutput('Created user Jane Doe <jane@example.com>.')
            ->assertSuccessful();

        $user = User::where('email', 'jane@example.com')->sole();
        $this->assertSame('Jane Doe', $user->name);
        $this->assertTrue(Hash::check('abcdefgh', $user->password));
    }

    public function test_it_asks_for_missing_values(): void
    {
        $this->artisan('user:create')
            ->expectsQuestion('Name', 'Jane Doe')
            ->expectsQuestion('Email', 'jane@example.com')
            ->expectsQuestion('Password', 'abcdefgh')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);
    }

    public function test_it_rejects_a_password_shorter_than_8_characters(): void
    {
        $this->artisan('user:create', ['name' => 'Jane Doe', 'email' => 'jane@example.com', '--password' => 'abcdefg'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_it_rejects_a_taken_email(): void
    {
        User::factory()->create(['email' => 'jane@example.com']);

        $this->artisan('user:create', ['name' => 'Jane Doe', 'email' => 'jane@example.com', '--password' => 'abcdefgh'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
