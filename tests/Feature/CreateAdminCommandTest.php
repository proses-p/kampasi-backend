<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_be_created_interactively_with_a_hashed_password_and_admin_role(): void
    {
        $this->artisan('kampasi:create-admin')
            ->expectsQuestion('Name', 'New Kampasi Admin')
            ->expectsQuestion('Email', 'new-admin@example.test')
            ->expectsQuestion('Phone (optional)', '+255700000009')
            ->expectsQuestion('Password (minimum 12 characters)', 'unique-test-password')
            ->expectsOutput('Administrator account created for new-admin@example.test.')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'new-admin@example.test')->firstOrFail();

        $this->assertSame('New Kampasi Admin', $admin->name);
        $this->assertSame('+255700000009', $admin->phone);
        $this->assertTrue(Hash::check('unique-test-password', $admin->password));
        $this->assertTrue($admin->hasRole('admin'));
    }

    public function test_admin_creation_rejects_a_short_password(): void
    {
        $this->artisan('kampasi:create-admin')
            ->expectsQuestion('Name', 'New Kampasi Admin')
            ->expectsQuestion('Email', 'short-password-admin@example.test')
            ->expectsQuestion('Phone (optional)', '')
            ->expectsQuestion('Password (minimum 12 characters)', 'too-short')
            ->expectsOutput('The password field must be at least 12 characters.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'short-password-admin@example.test']);
    }
}
