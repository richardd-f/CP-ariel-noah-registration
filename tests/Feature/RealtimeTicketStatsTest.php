<?php

namespace Tests\Feature;

use App\Models\AnonymousRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RealtimeTicketStatsTest extends TestCase
{
    use RefreshDatabase;

    private string $jwtSecret = 'super-secret-supabase-jwt-signing-key-for-tests';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.supabase', [
            'url' => 'https://example-project.supabase.co',
            'anon_key' => 'test-anon-key',
            'service_role_key' => 'test-service-role-key',
            'jwt_secret' => $this->jwtSecret,
        ]);
    }

    public function test_landing_page_shows_exact_applied_and_confirmed_ticket_counts(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Applied Tickets')
            ->assertSee('Confirmed Passes')
            ->assertDontSee('1,420+');

        AnonymousRegistration::create([
            'anonymous_ticket_id' => 'ANON-LIVE001',
            'nickname' => 'FirstGuest',
            'age_range' => '25-34',
            'country' => 'Indonesia',
            'favorite_genres' => ['Rock'],
            'agreed_anonymous' => true,
        ]);

        $confirmed = AnonymousRegistration::create([
            'anonymous_ticket_id' => 'ANON-LIVE002',
            'nickname' => 'SecondGuest',
            'age_range' => '18-24',
            'country' => 'Singapore',
            'favorite_genres' => ['EDM'],
            'agreed_anonymous' => true,
        ]);
        AnonymousRegistration::whereKey($confirmed->id)->update(['confirmed_at' => now()]);

        $this->get('/')
            ->assertOk()
            ->assertSee('liveTicketStats(2, 1, false)', false);
    }

    public function test_realtime_token_endpoint_requires_authentication_and_returns_session_token(): void
    {
        $this->get('/auth/realtime-token')->assertRedirect(route('login'));
        $this->getJson('/auth/realtime-token')->assertUnauthorized();

        $supabaseId = (string) Str::uuid();
        $user = User::factory()->create([
            'supabase_id' => $supabaseId,
            'email' => 'realtime@example.com',
        ]);

        $accessToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'realtime@example.com',
            'user_metadata' => ['name' => $user->name],
            'exp' => time() + 3600,
        ]);

        $response = $this->withSession([
            'supabase' => [
                'access_token' => $accessToken,
                'refresh_token' => 'refresh-token-rt',
                'expires_at' => time() + 3600,
            ],
        ])->getJson('/auth/realtime-token');

        $response->assertOk()
            ->assertJson([
                'access_token' => $accessToken,
                'user_id' => $user->id,
            ]);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('private', $cacheControl);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function makeJwt(array $claims): string
    {
        $header = $this->base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
        $payload = $this->base64UrlEncode((string) json_encode($claims));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $this->jwtSecret, true));

        return "{$header}.{$payload}.{$signature}";
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
