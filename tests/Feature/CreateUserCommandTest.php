<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rejects_uppercase_emails(): void
    {
        $this->artisan('user:create', [
            '--name' => 'Jane Doe',
            '--email' => 'Jane@Example.com',
            '--password' => 'a-strong-password',
        ])->assertFailed();

        $this->assertSame(0, User::count());
    }

    public function test_it_creates_a_user_with_a_hashed_password(): void
    {
        $this->artisan('user:create', [
            '--name' => 'Jane Doe',
            '--email' => 'jane@example.com',
            '--password' => 'a-strong-password',
        ])->assertSuccessful();

        $user = User::where('email', 'jane@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('a-strong-password', $user->password));
    }

    public function test_it_rejects_duplicate_emails(): void
    {
        User::factory()->create(['email' => 'jane@example.com']);

        $this->artisan('user:create', [
            '--name' => 'Jane',
            '--email' => 'jane@example.com',
            '--password' => 'a-strong-password',
        ])->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_it_rejects_weak_passwords(): void
    {
        $this->artisan('user:create', [
            '--name' => 'Jane',
            '--email' => 'jane@example.com',
            '--password' => 'short',
        ])->assertFailed();

        $this->assertSame(0, User::count());
    }
}
