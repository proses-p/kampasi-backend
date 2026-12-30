<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomTokenHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_sanctum_authenticates_using_the_kampasi_token_header(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('custom-header-test')->plainTextToken;

        $this->withHeader('X-Kampasi-Token', $token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }
}
