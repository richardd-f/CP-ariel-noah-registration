<?php

namespace Tests\Feature;

use App\Models\AnonymousRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SupabaseAuthTest extends TestCase
{
    use RefreshDatabase;

    private string $supabaseUrl = 'https://example-project.supabase.co';

    private string $anonKey = 'test-anon-key';

    private string $jwtSecret = 'super-secret-supabase-jwt-signing-key-for-tests';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.supabase', [
            'url' => $this->supabaseUrl,
            'anon_key' => $this->anonKey,
            'service_role_key' => 'test-service-role-key',
            'jwt_secret' => $this->jwtSecret,
        ]);
    }

    public function test_guests_can_view_auth_pages_and_are_redirected_from_dashboard(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome Back');
        $this->get('/signup')->assertOk()->assertSee('Create Account');
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_signup_with_immediate_session_creates_local_user_and_authenticates(): void
    {
        $supabaseId = (string) Str::uuid();
        $accessToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'nova@example.com',
            'email_confirmed_at' => '2026-12-15T10:00:00Z',
            'user_metadata' => ['name' => 'Nova Fan'],
            'exp' => time() + 3600,
        ]);

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/signup" => Http::response([
                'access_token' => $accessToken,
                'refresh_token' => 'refresh-token-123',
                'expires_at' => time() + 3600,
                'user' => [
                    'id' => $supabaseId,
                    'email' => 'nova@example.com',
                    'email_confirmed_at' => '2026-12-15T10:00:00Z',
                    'user_metadata' => ['name' => 'Nova Fan'],
                ],
            ], 200),
        ]);

        $response = $this->post('/signup', [
            'name' => 'Nova Fan',
            'email' => 'nova@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::where('supabase_id', $supabaseId)->first();
        $this->assertNotNull($user);
        $this->assertSame('nova@example.com', $user->email);
        $this->assertSame('Nova Fan', $user->name);
        $this->assertNotNull($user->email_verified_at);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Nova Fan')
            ->assertSee($supabaseId);
    }

    public function test_signup_requiring_email_confirmation_syncs_user_and_redirects_to_login(): void
    {
        $supabaseId = (string) Str::uuid();

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/signup" => Http::response([
                'id' => $supabaseId,
                'email' => 'pending@example.com',
                'user_metadata' => ['name' => 'Pending Fan'],
            ], 200),
        ]);

        $response = $this->post('/signup', [
            'name' => 'Pending Fan',
            'email' => 'pending@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('status');
        $this->assertGuest();

        $this->assertDatabaseHas('users', [
            'supabase_id' => $supabaseId,
            'email' => 'pending@example.com',
            'name' => 'Pending Fan',
        ]);
    }

    public function test_login_syncs_existing_user_by_email_without_duplication(): void
    {
        $existingUser = User::factory()->create([
            'supabase_id' => null,
            'name' => 'Legacy Name',
            'email' => 'returning@example.com',
        ]);

        $supabaseId = (string) Str::uuid();
        $accessToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'returning@example.com',
            'email_confirmed_at' => '2026-12-15T10:00:00Z',
            'user_metadata' => ['name' => 'Updated Supabase Name'],
            'exp' => time() + 3600,
        ]);

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/token?grant_type=password" => Http::response([
                'access_token' => $accessToken,
                'refresh_token' => 'refresh-abc',
                'expires_at' => time() + 3600,
                'user' => [
                    'id' => $supabaseId,
                    'email' => 'returning@example.com',
                    'email_confirmed_at' => '2026-12-15T10:00:00Z',
                    'user_metadata' => ['name' => 'Updated Supabase Name'],
                ],
            ], 200),
        ]);

        $response = $this->post('/login', [
            'email' => 'returning@example.com',
            'password' => 'secret-pass',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertDatabaseCount('users', 1);

        $existingUser->refresh();
        $this->assertSame($supabaseId, $existingUser->supabase_id);
        $this->assertSame('Updated Supabase Name', $existingUser->name);
    }

    public function test_invalid_login_credentials_return_validation_error_and_stay_guest(): void
    {
        Http::fake([
            "{$this->supabaseUrl}/auth/v1/token?grant_type=password" => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'Invalid login credentials',
            ], 400),
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'wrong@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Invalid login credentials']);
        $this->assertGuest();
    }

    public function test_guard_verifies_bearer_hs256_jwt_and_rejects_tampered_or_expired_tokens(): void
    {
        $supabaseId = (string) Str::uuid();
        $validToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'bearer@example.com',
            'user_metadata' => ['name' => 'Bearer User'],
            'exp' => time() + 3600,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$validToken)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Bearer User');

        $tamperedToken = substr($validToken, 0, -4).'xxxx';
        $this->withHeader('Authorization', 'Bearer '.$tamperedToken)
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        $expiredToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'bearer@example.com',
            'exp' => time() - 60,
        ]);
        $this->withHeader('Authorization', 'Bearer '.$expiredToken)
            ->get('/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_guard_refreshes_expired_session_token_automatically(): void
    {
        $supabaseId = (string) Str::uuid();
        $expiredToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'refresh@example.com',
            'exp' => time() - 120,
        ]);
        $freshToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'refresh@example.com',
            'user_metadata' => ['name' => 'Refreshed User'],
            'exp' => time() + 3600,
        ]);

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/token?grant_type=refresh_token" => Http::response([
                'access_token' => $freshToken,
                'refresh_token' => 'new-refresh-token',
                'expires_at' => time() + 3600,
                'user' => [
                    'id' => $supabaseId,
                    'email' => 'refresh@example.com',
                    'user_metadata' => ['name' => 'Refreshed User'],
                ],
            ], 200),
        ]);

        $response = $this->withSession([
            'supabase' => [
                'access_token' => $expiredToken,
                'refresh_token' => 'old-refresh-token',
                'expires_at' => time() - 120,
            ],
        ])->get('/dashboard');

        $response->assertOk()->assertSee('Refreshed User');
        $response->assertSessionHas('supabase.access_token', $freshToken);
        $response->assertSessionHas('supabase.refresh_token', 'new-refresh-token');
    }

    public function test_guard_falls_back_to_supabase_user_endpoint_for_asymmetric_jwt(): void
    {
        $supabaseId = (string) Str::uuid();
        $es256Token = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'asymmetric@example.com',
            'exp' => time() + 3600,
        ], 'ES256');

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/.well-known/jwks.json" => Http::response(['keys' => []], 200),
            "{$this->supabaseUrl}/auth/v1/user" => Http::response([
                'id' => $supabaseId,
                'email' => 'asymmetric@example.com',
                'email_confirmed_at' => '2026-12-15T10:00:00Z',
                'user_metadata' => ['name' => 'Asymmetric User'],
            ], 200),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$es256Token)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Asymmetric User');

        Http::assertSent(function (HttpClientRequest $request) use ($es256Token): bool {
            return $request->url() === "{$this->supabaseUrl}/auth/v1/user"
                && $request->hasHeader('Authorization', 'Bearer '.$es256Token)
                && $request->hasHeader('apikey', $this->anonKey);
        });
    }

    public function test_guard_verifies_es256_jwt_locally_using_cached_jwks_without_calling_user_endpoint(): void
    {
        $privateKeyPem = <<<'PEM'
-----BEGIN PRIVATE KEY-----
MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgRhnWcMLQx5c4JCcE
XYMbjq8JmLg6VDIBIZAv6wr2a+uhRANCAARj9Cbk9BDEsp/lW5VUvREoAilsvD3t
XEm8S0Tyv5mcOfNU3baWfDVNPgGtOenBQucKZUsPrqSTEJFQmC71uNGs
-----END PRIVATE KEY-----
PEM;

        $privateKey = openssl_pkey_get_private($privateKeyPem);
        $this->assertNotFalse($privateKey);

        $kid = 'test-es256-key-1';
        $supabaseId = (string) Str::uuid();
        $es256Token = $this->makeEs256Jwt([
            'sub' => $supabaseId,
            'email' => 'jwks@example.com',
            'email_confirmed_at' => '2026-12-15T10:00:00Z',
            'user_metadata' => ['name' => 'JWKS Local User'],
            'exp' => time() + 3600,
        ], $privateKey, $kid);

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/.well-known/jwks.json" => Http::response([
                'keys' => [
                    [
                        'kid' => $kid,
                        'kty' => 'EC',
                        'crv' => 'P-256',
                        'alg' => 'ES256',
                        'use' => 'sig',
                        'x' => 'Y_Qm5PQQxLKf5VuVVL0RKAIpbLw97VxJvEtE8r-ZnDk',
                        'y' => '81TdtpZ8NU0-Aa056cFC5wplSw-upJMQkVCYLvW40aw',
                    ],
                ],
            ], 200),
        ]);

        $this->withHeader('Authorization', 'Bearer '.$es256Token)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('JWKS Local User');

        $this->withHeader('Authorization', 'Bearer '.$es256Token)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('JWKS Local User');

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === "{$this->supabaseUrl}/auth/v1/.well-known/jwks.json";
        });
        Http::assertNotSent(function (HttpClientRequest $request): bool {
            return $request->url() === "{$this->supabaseUrl}/auth/v1/user";
        });

        $tamperedToken = substr($es256Token, 0, -4).'aaaa';
        $this->withHeader('Authorization', 'Bearer '.$tamperedToken)
            ->get('/dashboard')
            ->assertRedirect(route('login'));

        Http::assertSentCount(1);
    }

    public function test_logout_revokes_supabase_session_and_clears_local_session(): void
    {
        $supabaseId = (string) Str::uuid();
        $accessToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'logout@example.com',
            'user_metadata' => ['name' => 'Logout User'],
            'exp' => time() + 3600,
        ]);

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/logout" => Http::response([], 204),
        ]);

        $response = $this->withSession([
            'supabase' => [
                'access_token' => $accessToken,
                'refresh_token' => 'refresh-logout',
                'expires_at' => time() + 3600,
            ],
        ])->post('/logout');

        $response->assertRedirect(route('home'));
        $this->assertGuest();

        Http::assertSent(function (HttpClientRequest $request) use ($accessToken): bool {
            return $request->url() === "{$this->supabaseUrl}/auth/v1/logout"
                && $request->hasHeader('Authorization', 'Bearer '.$accessToken);
        });

        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_authenticated_concert_registration_links_user_and_appears_on_dashboard(): void
    {
        Mail::fake();
        $user = User::factory()->create(['name' => 'Ticket Owner']);

        $this->actingAs($user)
            ->postJson('/register', [
                'email' => 'guest@example.com',
                'nickname' => 'LinkedAlias',
                'age_range' => '25-34',
                'country' => 'Indonesia',
                'favorite_genres' => ['Rock', 'EDM'],
                'agree_anonymous' => true,
            ])
            ->assertCreated();

        $linkedRegistration = AnonymousRegistration::firstOrFail();
        $this->assertSame($user->id, $linkedRegistration->user_id);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($linkedRegistration->anonymous_ticket_id)
            ->assertSee('LinkedAlias');
    }

    public function test_guest_concert_registration_leaves_user_id_null(): void
    {
        Mail::fake();

        $this->postJson('/register', [
            'email' => 'guest@example.com',
            'nickname' => 'PureGuest',
            'age_range' => '18-24',
            'country' => 'Singapore',
            'favorite_genres' => ['Pop'],
            'agree_anonymous' => true,
        ])->assertCreated();

        $registration = AnonymousRegistration::firstOrFail();
        $this->assertNull($registration->user_id);
    }

    public function test_google_oauth_redirect_stores_pkce_verifier_and_redirects_to_supabase_authorize(): void
    {
        $this->get('/login')->assertOk()->assertSee('Continue with Google');
        $this->get('/signup')->assertOk()->assertSee('Continue with Google');

        $response = $this->get(route('auth.google'));
        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith("{$this->supabaseUrl}/auth/v1/authorize?", $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('google', $query['provider'] ?? null);
        $this->assertSame('s256', $query['code_challenge_method'] ?? null);
        $this->assertSame(route('auth.callback'), $query['redirect_to'] ?? null);

        $verifier = session('supabase_pkce_verifier');
        $this->assertIsString($verifier);
        $this->assertNotSame('', $verifier);
        $this->assertSame($this->base64UrlEncode(hash('sha256', $verifier, true)), $query['code_challenge'] ?? null);
    }

    public function test_google_oauth_callback_exchanges_pkce_code_syncs_user_and_authenticates(): void
    {
        $supabaseId = (string) Str::uuid();
        $accessToken = $this->makeJwt([
            'sub' => $supabaseId,
            'email' => 'googleuser@example.com',
            'email_confirmed_at' => '2026-12-18T01:00:00Z',
            'user_metadata' => ['full_name' => 'Google Concert Fan'],
            'exp' => time() + 3600,
        ]);

        Http::fake([
            "{$this->supabaseUrl}/auth/v1/token?grant_type=pkce" => Http::response([
                'access_token' => $accessToken,
                'refresh_token' => 'google-refresh-123',
                'expires_at' => time() + 3600,
                'user' => [
                    'id' => $supabaseId,
                    'email' => 'googleuser@example.com',
                    'email_confirmed_at' => '2026-12-18T01:00:00Z',
                    'user_metadata' => ['full_name' => 'Google Concert Fan'],
                ],
            ], 200),
        ]);

        $response = $this->withSession([
            'supabase_pkce_verifier' => 'test-pkce-verifier-secret',
        ])->get(route('auth.callback', ['code' => 'google-auth-code-123']));

        $response->assertRedirect(route('dashboard'));
        $response->assertSessionMissing('supabase_pkce_verifier');
        $this->assertAuthenticated();

        Http::assertSent(function (HttpClientRequest $request): bool {
            return $request->url() === "{$this->supabaseUrl}/auth/v1/token?grant_type=pkce"
                && $request['auth_code'] === 'google-auth-code-123'
                && $request['code_verifier'] === 'test-pkce-verifier-secret';
        });

        $this->assertDatabaseHas('users', [
            'supabase_id' => $supabaseId,
            'email' => 'googleuser@example.com',
            'name' => 'Google Concert Fan',
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Google Concert Fan');
    }

    public function test_google_oauth_callback_rejects_missing_verifier_and_handles_provider_errors(): void
    {
        $this->get(route('auth.callback', ['error_description' => 'Access denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Access denied']);
        $this->assertGuest();

        $this->get(route('auth.callback', ['code' => 'orphan-code']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_oauth_and_login_handle_connection_exceptions_gracefully(): void
    {
        Http::fake([
            "{$this->supabaseUrl}/auth/v1/token?grant_type=password" => function (): void {
                throw new ConnectionException('cURL error 60: SSL certificate problem');
            },
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => 'user@example.com',
                'password' => 'Password123!',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Unable to connect to the authentication service. Please try again.']);

        $this->assertGuest();
    }

    public function test_authenticated_user_cannot_register_twice_via_json_or_classic_form(): void
    {
        Mail::fake();
        $user = User::factory()->create(['name' => 'Single Pass Owner']);

        $payload = [
            'email' => 'owner@example.com',
            'nickname' => 'FirstPass',
            'age_range' => '25-34',
            'country' => 'Indonesia',
            'favorite_genres' => ['Rock', 'EDM'],
            'agree_anonymous' => true,
        ];

        $first = $this->actingAs($user)
            ->postJson('/register', $payload)
            ->assertCreated();

        $firstTicketId = $first->json('ticket.ticket_id');
        $this->assertDatabaseCount('anonymous_registrations', 1);
        Mail::assertSentCount(1);

        $this->actingAs($user)
            ->postJson('/register', array_replace($payload, ['nickname' => 'SecondPass']))
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('existing_ticket.ticket_id', $firstTicketId);

        $this->actingAs($user)
            ->post('/register', array_replace($payload, ['nickname' => 'ThirdPass']))
            ->assertRedirect(route('home', ['#registration-section']))
            ->assertSessionHasErrors('registration');

        $this->assertDatabaseCount('anonymous_registrations', 1);
        Mail::assertSentCount(1);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('You are already registered')
            ->assertSee($firstTicketId);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Register New Pass');
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function makeJwt(array $claims, string $alg = 'HS256'): string
    {
        $header = $this->base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => $alg]));
        $payload = $this->base64UrlEncode((string) json_encode($claims));
        $signature = $alg === 'HS256'
            ? $this->base64UrlEncode(hash_hmac('sha256', "{$header}.{$payload}", $this->jwtSecret, true))
            : $this->base64UrlEncode('asymmetric-signature');

        return "{$header}.{$payload}.{$signature}";
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function makeEs256Jwt(array $claims, mixed $privateKey, string $kid): string
    {
        $header = $this->base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256', 'kid' => $kid]));
        $payload = $this->base64UrlEncode((string) json_encode($claims));
        $derSignature = '';
        $signed = openssl_sign("{$header}.{$payload}", $derSignature, $privateKey, OPENSSL_ALGO_SHA256);
        $this->assertTrue($signed);

        $rawSignature = $this->derToRawEs256Signature($derSignature);

        return "{$header}.{$payload}.".$this->base64UrlEncode($rawSignature);
    }

    private function derToRawEs256Signature(string $der): string
    {
        $offset = 2;
        $r = $this->readDerInteger($der, $offset);
        $s = $this->readDerInteger($der, $offset);

        return str_pad($r, 32, "\x00", STR_PAD_LEFT).str_pad($s, 32, "\x00", STR_PAD_LEFT);
    }

    private function readDerInteger(string $der, int &$offset): string
    {
        $this->assertSame(0x02, ord($der[$offset]));
        $offset++;
        $length = ord($der[$offset]);
        $offset++;
        $value = substr($der, $offset, $length);
        $offset += $length;

        return ltrim($value, "\x00");
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
