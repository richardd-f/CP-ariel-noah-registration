<?php

namespace App\Auth;

use App\Services\SupabaseAuthService;
use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Http\Request;

class SupabaseGuard implements Guard
{
    use GuardHelpers;

    private bool $resolvedFromRequest = false;

    public function __construct(
        UserProvider $provider,
        protected Request $request,
        protected SupabaseAuthService $supabaseAuth,
    ) {
        $this->provider = $provider;
    }

    /**
     * Resolve the currently authenticated user from a Bearer JWT or encrypted session.
     */
    public function user(): ?Authenticatable
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $bearerToken = $this->request->bearerToken();

        if (is_string($bearerToken) && $bearerToken !== '') {
            $claims = $this->supabaseAuth->verifyAccessToken($bearerToken);

            if ($claims !== null) {
                $this->user = $this->supabaseAuth->syncLocalUser($claims);
                $this->resolvedFromRequest = true;

                return $this->user;
            }

            return null;
        }

        if (! $this->request->hasSession()) {
            return null;
        }

        $session = $this->request->session();
        $accessToken = $session->get('supabase.access_token');

        if (is_string($accessToken) && $accessToken !== '') {
            $claims = $this->supabaseAuth->verifyAccessToken($accessToken);

            if ($claims !== null) {
                $this->user = $this->supabaseAuth->syncLocalUser($claims);
                $this->resolvedFromRequest = true;

                return $this->user;
            }
        }

        $refreshToken = $session->get('supabase.refresh_token');

        if (is_string($refreshToken) && $refreshToken !== '') {
            $refreshed = $this->supabaseAuth->refreshSession($refreshToken);

            if ($refreshed !== null) {
                $session->put('supabase', [
                    'access_token' => $refreshed['access_token'],
                    'refresh_token' => $refreshed['refresh_token'],
                    'expires_at' => $refreshed['expires_at'],
                ]);

                $this->user = $this->supabaseAuth->syncLocalUser($refreshed['user']);
                $this->resolvedFromRequest = true;

                return $this->user;
            }
        }

        $session->forget('supabase');

        return null;
    }

    /**
     * Validate a user's credentials.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function validate(array $credentials = []): bool
    {
        return false;
    }

    /**
     * Explicitly set the current user on the guard.
     */
    public function setUser(Authenticatable $user): static
    {
        $this->user = $user;
        $this->resolvedFromRequest = false;

        return $this;
    }

    /**
     * Update the request instance on the guard across HTTP lifecycles.
     */
    public function setRequest(Request $request): static
    {
        $this->request = $request;

        if ($this->resolvedFromRequest) {
            $this->user = null;
            $this->resolvedFromRequest = false;
        }

        return $this;
    }

    /**
     * Clear the authenticated user and stored Supabase session tokens.
     */
    public function logout(): void
    {
        if ($this->request->hasSession()) {
            $this->request->session()->forget('supabase');
        }

        $this->user = null;
        $this->resolvedFromRequest = false;
    }
}
