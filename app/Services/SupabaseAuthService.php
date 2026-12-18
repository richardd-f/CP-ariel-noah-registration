<?php

namespace App\Services;

use App\Exceptions\SupabaseAuthException;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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
        $response = $this->postAuth('/auth/v1/signup', [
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
        $response = $this->postAuth('/auth/v1/token?grant_type=password', [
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

        if ($algorithm === 'ES256' || $algorithm === 'RS256') {
            $jwksResult = $this->verifyViaJwks(
                encodedHeader: $encodedHeader,
                encodedPayload: $encodedPayload,
                encodedSignature: $encodedSignature,
                header: $header,
                payload: $payload,
                exp: $exp,
            );

            if ($jwksResult === false) {
                return null;
            }

            if (is_array($jwksResult)) {
                return $jwksResult;
            }
        }

        return $this->verifyViaUserEndpoint($accessToken, $exp);
    }

    /**
     * Generate a cryptographically random PKCE verifier and SHA-256 challenge.
     *
     * @return array{verifier: string, challenge: string}
     */
    public function generatePkcePair(): array
    {
        $verifier = $this->base64UrlEncode(random_bytes(48));
        $challenge = $this->base64UrlEncode(hash('sha256', $verifier, true));

        return [
            'verifier' => $verifier,
            'challenge' => $challenge,
        ];
    }

    /**
     * Build the Supabase OAuth authorization URL for a social provider.
     */
    public function buildOAuthUrl(string $provider, string $redirectTo, string $codeChallenge): string
    {
        $url = rtrim((string) config('services.supabase.url', ''), '/');

        if ($url === '') {
            throw new SupabaseAuthException('Supabase Auth is not configured. Set SUPABASE_URL.');
        }

        return $url.'/auth/v1/authorize?'.http_build_query([
            'provider' => $provider,
            'redirect_to' => $redirectTo,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 's256',
        ]);
    }

    /**
     * Exchange an OAuth PKCE authorization code for a Supabase session.
     *
     * @return array{
     *     user: array<string, mixed>,
     *     access_token: string,
     *     refresh_token: string|null,
     *     expires_at: int|null
     * }
     */
    public function exchangeCodeForSession(string $authCode, string $codeVerifier): array
    {
        $response = $this->postAuth('/auth/v1/token?grant_type=pkce', [
            'auth_code' => $authCode,
            'code_verifier' => $codeVerifier,
        ]);

        if ($response->failed()) {
            throw new SupabaseAuthException($this->extractErrorMessage($response, 'Google authentication failed. Please try again.'));
        }

        /** @var array<string, mixed> $payload */
        $payload = $response->json() ?? [];

        if (
            empty($payload['access_token'])
            || ! is_string($payload['access_token'])
            || empty($payload['user'])
            || ! is_array($payload['user'])
        ) {
            throw new SupabaseAuthException('Supabase Auth returned an incomplete OAuth session.');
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
            ?? $metadata['full_name']
            ?? $metadata['name']
            ?? ($email !== null ? strstr($email, '@', true) : null)
            ?? 'Supabase User';

        $user->supabase_id = $supabaseId;

        if ($email !== null) {
            $user->email = $email;
        }

        if (
            $user->name === null
            || $user->name === ''
            || is_string($supabaseUser['name'] ?? null)
            || is_string($metadata['full_name'] ?? null)
            || is_string($metadata['name'] ?? null)
        ) {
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
     * Verify an asymmetric Supabase JWT locally using cached JWKS public keys.
     *
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $payload
     * @return array{
     *     supabase_id: string,
     *     email: string|null,
     *     name: string|null,
     *     email_confirmed_at: string|null,
     *     exp: int
     * }|false|null Returns normalized claims when valid, false when signature is invalid, or null if JWKS cannot verify.
     */
    protected function verifyViaJwks(
        string $encodedHeader,
        string $encodedPayload,
        string $encodedSignature,
        array $header,
        array $payload,
        int $exp,
    ): array|false|null {
        if (! $this->isConfigured() || ! function_exists('openssl_verify')) {
            return null;
        }

        $algorithm = is_string($header['alg'] ?? null) ? $header['alg'] : '';
        $kid = is_string($header['kid'] ?? null) ? $header['kid'] : null;

        $jwk = $this->resolveJwk($algorithm, $kid);

        if ($jwk === null) {
            return null;
        }

        $rawSignature = $this->base64UrlDecode($encodedSignature);

        if ($rawSignature === null) {
            return false;
        }

        $pem = $this->jwkToPem($jwk, $algorithm);

        if ($pem === null) {
            return null;
        }

        $signatureToVerify = $algorithm === 'ES256'
            ? $this->rawEs256SignatureToDer($rawSignature)
            : $rawSignature;

        if ($signatureToVerify === null) {
            return false;
        }

        $verified = openssl_verify(
            "{$encodedHeader}.{$encodedPayload}",
            $signatureToVerify,
            $pem,
            OPENSSL_ALGO_SHA256,
        );

        if ($verified !== 1) {
            return false;
        }

        if (empty($payload['sub']) || ! is_string($payload['sub'])) {
            return false;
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

    /**
     * Find a matching JWK from cache, refreshing once if a key ID is not found.
     *
     * @return array<string, mixed>|null
     */
    protected function resolveJwk(string $algorithm, ?string $kid): ?array
    {
        $expectedKty = $algorithm === 'ES256' ? 'EC' : 'RSA';
        $keys = $this->fetchJwks();
        $match = $this->matchJwk($keys, $expectedKty, $kid);

        if ($match === null && $kid !== null) {
            $keys = $this->fetchJwks(forceRefresh: true);
            $match = $this->matchJwk($keys, $expectedKty, $kid);
        }

        return $match;
    }

    /**
     * Fetch and cache Supabase's public JWKS keys.
     *
     * @return list<array<string, mixed>>
     */
    protected function fetchJwks(bool $forceRefresh = false): array
    {
        $url = rtrim((string) config('services.supabase.url', ''), '/');
        $cacheKey = 'supabase.jwks.'.md5($url);

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        /** @var list<array<string, mixed>> $keys */
        $keys = Cache::remember($cacheKey, now()->addHour(), function (): array {
            try {
                $response = $this->client()
                    ->timeout(5)
                    ->get('/auth/v1/.well-known/jwks.json');
            } catch (Throwable) {
                return [];
            }

            if ($response->failed()) {
                return [];
            }

            $keys = $response->json('keys');

            if (! is_array($keys)) {
                return [];
            }

            return array_values(array_filter($keys, 'is_array'));
        });

        return $keys;
    }

    /**
     * Match a JWK entry by key type and optional key ID.
     *
     * @param  list<array<string, mixed>>  $keys
     * @return array<string, mixed>|null
     */
    protected function matchJwk(array $keys, string $expectedKty, ?string $kid): ?array
    {
        $candidates = array_values(array_filter($keys, function (array $key) use ($expectedKty): bool {
            return ($key['kty'] ?? null) === $expectedKty;
        }));

        if ($kid !== null) {
            foreach ($candidates as $candidate) {
                if (($candidate['kid'] ?? null) === $kid) {
                    return $candidate;
                }
            }

            return null;
        }

        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /**
     * Convert an EC P-256 or RSA JWK into a PEM public key string.
     *
     * @param  array<string, mixed>  $jwk
     */
    protected function jwkToPem(array $jwk, string $algorithm): ?string
    {
        if ($algorithm === 'ES256') {
            if (($jwk['crv'] ?? null) !== 'P-256' || ! is_string($jwk['x'] ?? null) || ! is_string($jwk['y'] ?? null)) {
                return null;
            }

            $x = $this->base64UrlDecode($jwk['x']);
            $y = $this->base64UrlDecode($jwk['y']);

            if ($x === null || $y === null || strlen($x) > 32 || strlen($y) > 32) {
                return null;
            }

            $x = str_pad($x, 32, "\x00", STR_PAD_LEFT);
            $y = str_pad($y, 32, "\x00", STR_PAD_LEFT);
            $spkiHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');

            if ($spkiHeader === false) {
                return null;
            }

            $spki = $spkiHeader."\x04".$x.$y;

            return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
        }

        if ($algorithm === 'RS256') {
            if (! is_string($jwk['n'] ?? null) || ! is_string($jwk['e'] ?? null)) {
                return null;
            }

            $modulus = $this->base64UrlDecode($jwk['n']);
            $exponent = $this->base64UrlDecode($jwk['e']);

            if ($modulus === null || $exponent === null || $modulus === '' || $exponent === '') {
                return null;
            }

            $nDer = $this->encodeAsn1Integer($modulus);
            $eDer = $this->encodeAsn1Integer($exponent);
            $rsaPublicKey = "\x30".$this->encodeAsn1Length(strlen($nDer.$eDer)).$nDer.$eDer;
            $bitString = "\x03".$this->encodeAsn1Length(1 + strlen($rsaPublicKey))."\x00".$rsaPublicKey;
            $algId = hex2bin('300d06092a864886f70d0101010500');

            if ($algId === false) {
                return null;
            }

            $spki = "\x30".$this->encodeAsn1Length(strlen($algId.$bitString)).$algId.$bitString;

            return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
        }

        return null;
    }

    protected function rawEs256SignatureToDer(string $rawSignature): ?string
    {
        if (strlen($rawSignature) !== 64) {
            return null;
        }

        $rDer = $this->encodeAsn1Integer(substr($rawSignature, 0, 32));
        $sDer = $this->encodeAsn1Integer(substr($rawSignature, 32, 32));

        return "\x30".$this->encodeAsn1Length(strlen($rDer.$sDer)).$rDer.$sDer;
    }

    protected function encodeAsn1Integer(string $rawBytes): string
    {
        $trimmed = ltrim($rawBytes, "\x00");

        if ($trimmed === '') {
            $trimmed = "\x00";
        } elseif (ord($trimmed[0]) >= 0x80) {
            $trimmed = "\x00".$trimmed;
        }

        return "\x02".$this->encodeAsn1Length(strlen($trimmed)).$trimmed;
    }

    protected function encodeAsn1Length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $encoded = '';

        while ($length > 0) {
            $encoded = chr($length & 0xFF).$encoded;
            $length >>= 8;
        }

        return chr(0x80 | strlen($encoded)).$encoded;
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

    /**
     * Send a POST request to Supabase Auth and translate transport errors cleanly.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function postAuth(string $uri, array $payload): Response
    {
        try {
            return $this->client()->post($uri, $payload);
        } catch (ConnectionException $exception) {
            report($exception);

            throw new SupabaseAuthException('Unable to connect to the authentication service. Please try again.', 0, $exception);
        }
    }

    protected function client(): PendingRequest
    {
        $url = rtrim((string) config('services.supabase.url', ''), '/');
        $anonKey = (string) config('services.supabase.anon_key', '');

        if ($url === '' || $anonKey === '') {
            throw new SupabaseAuthException('Supabase Auth is not configured. Set SUPABASE_URL and SUPABASE_ANON_KEY.');
        }

        $request = Http::baseUrl($url)
            ->acceptJson()
            ->asJson()
            ->timeout(10)
            ->withHeaders([
                'apikey' => $anonKey,
            ]);

        $caBundle = $this->resolveCaBundle();

        if ($caBundle !== null) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        return $request;
    }

    protected function resolveCaBundle(): ?string
    {
        $configured = config('services.supabase.ca_bundle');

        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        if (
            PHP_OS_FAMILY === 'Windows'
            && trim((string) ini_get('curl.cainfo')) === ''
            && trim((string) ini_get('openssl.cafile')) === ''
        ) {
            foreach ([
                'C:\\php\\extras\\ssl\\cacert.pem',
                'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
                'C:\\Program Files\\Git\\usr\\ssl\\certs\\ca-bundle.crt',
            ] as $candidate) {
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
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

    protected function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
