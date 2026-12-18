<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\SupabaseAuthException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\SupabaseAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SupabaseAuthController extends Controller
{
    public function __construct(
        protected SupabaseAuthService $supabaseAuth,
    ) {}

    /**
     * Show the Supabase sign-in form.
     */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate an existing user through Supabase Auth.
     */
    public function login(LoginRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $session = $this->supabaseAuth->signInWithPassword(
                email: $validated['email'],
                password: $validated['password'],
            );
        } catch (SupabaseAuthException $exception) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $exception->getMessage()]);
        }

        $this->supabaseAuth->syncLocalUser($session['user']);

        $request->session()->put('supabase', [
            'access_token' => $session['access_token'],
            'refresh_token' => $session['refresh_token'],
            'expires_at' => $session['expires_at'],
        ]);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Show the Supabase sign-up form.
     */
    public function showRegister(): View
    {
        return view('auth.register');
    }

    /**
     * Register a new user through Supabase Auth and sync the local profile.
     */
    public function register(RegisterRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $result = $this->supabaseAuth->signUp(
                email: $validated['email'],
                password: $validated['password'],
                name: $validated['name'],
            );
        } catch (SupabaseAuthException $exception) {
            return back()
                ->withInput($request->only('name', 'email'))
                ->withErrors(['email' => $exception->getMessage()]);
        }

        $this->supabaseAuth->syncLocalUser($result['user']);

        if ($result['access_token'] !== null) {
            $request->session()->put('supabase', [
                'access_token' => $result['access_token'],
                'refresh_token' => $result['refresh_token'],
                'expires_at' => $result['expires_at'],
            ]);
            $request->session()->regenerate();

            return redirect()->route('dashboard');
        }

        return redirect()->route('login')
            ->with('status', 'Account created. Please check your email to confirm your account before signing in.');
    }

    /**
     * Redirect the user to Supabase Google OAuth with PKCE challenge.
     */
    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $pkce = $this->supabaseAuth->generatePkcePair();

        try {
            $authorizeUrl = $this->supabaseAuth->buildOAuthUrl(
                provider: 'google',
                redirectTo: route('auth.callback'),
                codeChallenge: $pkce['challenge'],
            );
        } catch (SupabaseAuthException $exception) {
            return redirect()->route('login')
                ->withErrors(['email' => $exception->getMessage()]);
        }

        $request->session()->put('supabase_pkce_verifier', $pkce['verifier']);

        return redirect()->away($authorizeUrl);
    }

    /**
     * Handle the OAuth callback from Supabase and exchange the PKCE code for a session.
     */
    public function handleOAuthCallback(Request $request): RedirectResponse
    {
        $error = $request->query('error_description') ?? $request->query('error');

        if (is_string($error) && $error !== '') {
            $request->session()->forget('supabase_pkce_verifier');

            return redirect()->route('login')
                ->withErrors(['email' => $error]);
        }

        $code = $request->query('code');
        $verifier = $request->session()->pull('supabase_pkce_verifier');

        if (! is_string($code) || $code === '' || ! is_string($verifier) || $verifier === '') {
            return redirect()->route('login')
                ->withErrors(['email' => 'Google sign-in session expired or was invalid. Please try again.']);
        }

        try {
            $session = $this->supabaseAuth->exchangeCodeForSession($code, $verifier);
        } catch (SupabaseAuthException $exception) {
            return redirect()->route('login')
                ->withErrors(['email' => $exception->getMessage()]);
        }

        $this->supabaseAuth->syncLocalUser($session['user']);

        $request->session()->put('supabase', [
            'access_token' => $session['access_token'],
            'refresh_token' => $session['refresh_token'],
            'expires_at' => $session['expires_at'],
        ]);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Sign the user out of Supabase Auth and invalidate the Laravel session.
     */
    public function logout(Request $request): RedirectResponse
    {
        $accessToken = $request->session()->get('supabase.access_token');

        if (is_string($accessToken) && $accessToken !== '') {
            $this->supabaseAuth->signOut($accessToken);
        }

        Auth::guard('supabase')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /**
     * Return the active Supabase access token for authenticated Realtime subscriptions.
     */
    public function realtimeToken(Request $request): JsonResponse
    {
        $accessToken = $request->session()->get('supabase.access_token');

        return response()->json([
            'access_token' => is_string($accessToken) && $accessToken !== '' ? $accessToken : null,
            'user_id' => $request->user()?->id,
        ])->header('Cache-Control', 'no-store, private');
    }
}
