<?php

namespace App\Services;

use App\Exceptions\SupabaseAuthException;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

class SupabaseAuthService
{
    /**
     * Register a new user with Supabase Auth.
     *
     * @return array{
     *     user: array<string, mixed>,
     *     access_token: string|null,
     *     refresh_token: string|null,
     *     expires_at: int|null,
     *     requires_email_confirmation: bool
     * }
     */
    public function signUp(string $email, string $password, string $name): array
    {
        $response = $this->client()->post('/auth/v1/signup', [
            'email' => $email,
            'password' => $password,
            'data' => [
                'name' => $name,
            ],
        ]);

        if ($response->failed()) {
            throw new SupabaseAuthException($this->extractErrorMessage($response, 'Unable to create your account.'));
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];
        $user = isset($payload['user']) && is_array($payload['user']) ? $payload['user'] : $payload;

        if (empty($user['id']) || ! is_string($user['id'])) {
            throw new SupabaseAuthException('Supabase Auth returned an unexpected signup response.');
        }

        $accessToken = isset($payload['access_token']) && is_string($payload['access_token'])
            ? $payload['access_token']
            : null;

        return [
            'user' => $user,
            'access_token' => $accessToken,
            'refresh_token' => isset($payload['refresh_token']) && is_string($payload['refresh_token'])
                ? $payload['refresh_token']
                : null,
            'expires_at' => isset($payload['expires_at']) ? (int) $payload['expires_at'] : null,
            'requires_email_confirmation' => $accessToken === null,
        ];
    }

    /**
     * Authenticate a user with email and password via Supabase Auth.
     *
     * @return array{
     *     user: array<string, mixed>,
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_at: int|null
     * }
     */
    public function signInWithPassword(string $email, string $password): array
    {
        $response = $this->client()->post('/auth/v1/token?grant_type=password', [
            'email' => $email,
            'password' => $password,
        ]);

        if ($response->failed()) {
            throw new SupabaseAuthException($this->extractErrorMessage($response, 'Invalid email or password.'));
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];

        if (
            empty($payload['access_token'])
            || ! is_string($payload['access_token'])
            || empty($payload['user'])
            || ! is_array($payload['user'])
        ) {
            throw new SupabaseAuthException('Supabase Auth returned an incomplete login session.');
        }

        return [
            'user' => $payload['user'],
            'access_token' => $payload['access_token'],
            'refresh_token' => isset($payload['refresh_token']) && is_string($payload['refresh_token'])
                ? $payload['refresh_token']
                : null,
            'expires_at' => isset($payload['expires_at']) ? (int) $payload['expires_at'] : null,
        ];
    }

    /**
     * Refresh an expired Supabase Auth session using a refresh token.
     *
     * @return array{
     *     user: array<string, mixed>,
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_at: int|null
     * }|null
     */
    public function refreshSession(string $refreshToken): ?array
    {
        if ($refreshToken === '' || ! $this->isConfigured()) {
            return null;
        }

        try {
            $response = $this->client()->post('/auth/v1/token?grant_type=refresh_token', [
                'refresh_token' => $refreshToken,
            ]);
        } catch (Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];

        if (
            empty($payload['access_token'])
            || ! is_string($payload['access_token'])
            || empty($payload['user'])
            || ! is_array($payload['user'])
        ) {
            return null;
        }

        return [
            'user' => $payload['user'],
            'access_token' => $payload['access_token'],
            'refresh_token' => isset($payload['refresh_token']) && is_string($payload['refresh_token'])
                ? $payload['refresh_token']
                : null,
            'expires_at' => isset($payload['expires_at']) ? (int) $payload['expires_at'] : null,
        ];
    }

    /**
     * Revoke the active Supabase Auth session.
     */
    public function signOut(string $accessToken): void
    {
        if ($accessToken === '' || ! $this->isConfigured()) {
            return;
        }

        try {
            $this->client()
                ->withToken($accessToken)
                ->post('/auth/v1/logout');
        } catch (Throwable) {
            // Local session invalidation still proceeds even if remote revocation fails.
        }
    }

    /**
     * Verify a Supabase JWT access token locally (HS256) or via Supabase Auth API (asymmetric JWTs).
     *
     * @return array{
     *     supabase_id: string,
     *     email: string|null,
     *     name: string|null,
     *     email_confirmed_at: string|null,
     *     exp: int
     * }|null
     */
    public function verifyAccessToken(string $accessToken): ?array
    {
        $parts = explode('.', $accessToken);

        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = $parts;
        $headerJson = $this->base64UrlDecode($encodedHeader);
        $payloadJson = $this->base64UrlDecode($encodedPayload);

        if ($headerJson === null || $payloadJson === null) {
            return null;
        }

        $header = json_decode($headerJson, true);
        $payload = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($payload)) {
            return null;
        }

        $exp = isset($payload['exp']) ? (int) $payload['exp'] : 0;

        if ($exp <= time()) {
            return null;
        }

        $algorithm = is_string($header['alg'] ?? null) ? $header['alg'] : '';
        $jwtSecret = (string) config('services.supabase.jwt_secret', '');

        if ($algorithm === 'HS256' && $jwtSecret !== '') {
            $rawSignature = $this->base64UrlDecode($encodedSignature);

            if ($rawSignature === null) {
                return null;
            }

            $expectedSignature = hash_hmac('sha256', "{$encodedHeader}.{$encodedPayload}", $jwtSecret, true);

            if (! hash_equals($expectedSignature, $rawSignature)) {
                return null;
            }

            if (empty($payload['sub']) || ! is_string($payload['sub'])) {
                return null;
            }

            $userMetadata = is_array($payload['user_metadata'] ?? null) ? $payload['user_metadata'] : [];

            return [
                'supabase_id' => $payload['sub'],
                'email' => is_string($payload['email'] ?? null) ? $payload['email'] : null,
                'name' => is_string($userMetadata['name'] ?? null) ? $userMetadata['name'] : null,
                'email_confirmed_at' => is_string($payload['email_confirmed_at'] ?? null)
                    ? $payload['email_confirmed_at']
                    : null,
                'exp' => $exp,
            ];
        }

        return $this->verifyViaUserEndpoint($accessToken, $exp);
    }

    /**
     * Synchronize or create a Laravel User linked to the Supabase Auth UUID.
     *
     * @param  array<string, mixed>  $supabaseUser
     */
    public function syncLocalUser(array $supabaseUser): User
    {
        $supabaseId = $supabaseUser['supabase_id'] ?? $supabaseUser['id'] ?? null;

        if (! is_string($supabaseId) || $supabaseId === '') {
            throw new SupabaseAuthException('Supabase user payload is missing a valid UUID.');
        }

        $email = is_string($supabaseUser['email'] ?? null) ? $supabaseUser['email'] : null;

        $user = User::where('supabase_id', $supabaseId)->first();

        if (! $user instanceof User && $email !== null) {
            $user = User::where('email', $email)->first();
        }

        if (! $user instanceof User) {
            $user = new User;
        }

        $metadata = is_array($supabaseUser['user_metadata'] ?? null) ? $supabaseUser['user_metadata'] : [];
        $resolvedName = $supabaseUser['name']
            ?? $metadata['name']
            ?? ($email !== null ? strstr($email, '@', true) : null)
            ?? 'Supabase User';

        $user->supabase_id = $supabaseId;

        if ($email !== null) {
            $user->email = $email;
        }

        if ($user->name === null || $user->name === '' || is_string($supabaseUser['name'] ?? null) || is_string($metadata['name'] ?? null)) {
            $user->name = (string) $resolvedName;
        }

        $confirmedAt = $supabaseUser['email_confirmed_at'] ?? $supabaseUser['confirmed_at'] ?? null;

        if (is_string($confirmedAt) && $confirmedAt !== '' && $user->email_verified_at === null) {
            $user->email_verified_at = Carbon::parse($confirmedAt);
        }

        if (! $user->exists || $user->isDirty()) {
            $user->save();
        }

        return $user;
    }

    /**
     * Verify an asymmetric or non-HS256 Supabase token against the GoTrue user endpoint.
     *
     * @return array{
     *     supabase_id: string,
     *     email: string|null,
     *     name: string|null,
     *     email_confirmed_at: string|null,
     *     exp: int
     * }|null
     */
    protected function verifyViaUserEndpoint(string $accessToken, int $exp): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            $response = $this->client()
                ->withToken($accessToken)
                ->get('/auth/v1/user');
        } catch (Throwable) {
            return null;
        }

        if ($response->failed()) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];

        if (empty($payload['id']) || ! is_string($payload['id'])) {
            return null;
        }

        $userMetadata = is_array($payload['user_metadata'] ?? null) ? $payload['user_metadata'] : [];

        return [
            'supabase_id' => $payload['id'],
            'email' => is_string($payload['email'] ?? null) ? $payload['email'] : null,
            'name' => is_string($userMetadata['name'] ?? null) ? $userMetadata['name'] : null,
            'email_confirmed_at' => is_string($payload['email_confirmed_at'] ?? null)
                ? $payload['email_confirmed_at']
                : null,
            'exp' => $exp,
        ];
    }

    protected function client(): PendingRequest
    {
        $url = rtrim((string) config('services.supabase.url', ''), '/');
        $anonKey = (string) config('services.supabase.anon_key', '');

        if ($url === '' || $anonKey === '') {
            throw new SupabaseAuthException('Supabase Auth is not configured. Set SUPABASE_URL and SUPABASE_ANON_KEY.');
        }

        return Http::baseUrl($url)
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->withHeaders([
                'apikey' => $anonKey,
            ]);
    }

    protected function isConfigured(): bool
    {
        return rtrim((string) config('services.supabase.url', ''), '/') !== ''
            && (string) config('services.supabase.anon_key', '') !== '';
    }

    protected function extractErrorMessage(Response $response, string $fallback): string
    {
        $body = $response->json();

        if (is_array($body)) {
            foreach (['msg', 'error_description', 'message', 'error'] as $key) {
                if (isset($body[$key]) && is_string($body[$key]) && $body[$key] !== '') {
                    return $body[$key];
                }
            }
        }

        return $fallback;
    }

    protected function base64UrlDecode(string $segment): ?string
    {
        $remainder = strlen($segment) % 4;

        if ($remainder > 0) {
            $segment .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($segment, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
