<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_inactive_personal_access_tokens_are_deleted_before_sanctum_updates_activity(): void
    {
        config(['kampasi.session_inactivity_minutes' => 30]);

        $user = User::factory()->create();
        $plainTextToken = $user->createToken('inactive-token')->plainTextToken;
        $tokenId = (int) explode('|', $plainTextToken, 2)[0];

        DB::table('personal_access_tokens')
            ->where('id', $tokenId)
            ->update([
                'created_at' => now()->subMinutes(60),
                'last_used_at' => now()->subMinutes(30),
            ]);

        $this->withHeader('X-Kampasi-Token', $plainTextToken)
            ->postJson('/api/v1/auth/ping')
            ->assertUnauthorized()
            ->assertJson([
                'message' => 'Your session has expired due to 30 minutes of inactivity. Please sign in again.',
                'code' => 'SESSION_INACTIVE_EXPIRED',
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
    }

    public function test_authenticated_ping_returns_the_inactivity_timeout(): void
    {
        config(['kampasi.session_inactivity_minutes' => 30]);

        $user = User::factory()->create();
        $plainTextToken = $user->createToken('active-token')->plainTextToken;

        $this->withHeader('X-Kampasi-Token', $plainTextToken)
            ->postJson('/api/v1/auth/ping')
            ->assertOk()
            ->assertJson([
                'status' => 'alive',
                'expires_in_minutes' => 30,
            ]);
    }
}
