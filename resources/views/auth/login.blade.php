<x-app-layout title="Sign In · NOVA HORIZON">
    <section class="relative min-h-[85vh] flex items-center justify-center pt-28 pb-16 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md">
            <div class="relative rounded-3xl p-6 sm:p-8 glass-panel border border-white/15 shadow-[0_25px_80px_rgba(0,0,0,0.8)] overflow-hidden">
                <div class="absolute -top-20 -left-20 w-48 h-48 bg-purple-600/20 rounded-full blur-3xl pointer-events-none"></div>
                <div class="absolute -bottom-20 -right-20 w-48 h-48 bg-cyan-500/20 rounded-full blur-3xl pointer-events-none"></div>

                <div class="relative z-10 space-y-6">
                    <div class="text-center space-y-2">
                        <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-mono font-semibold bg-cyan-500/10 text-cyan-300 border border-cyan-500/30">
                            <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                            <span>SUPABASE AUTH</span>
                        </div>
                        <h1 class="font-display text-3xl font-extrabold text-white tracking-tight">
                            Welcome Back
                        </h1>
                        <p class="text-sm text-gray-400">
                            Sign in to manage your account and view linked passes.
                        </p>
                    </div>

                    @if (session('status'))
                        <div role="status" class="p-3.5 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 text-xs sm:text-sm text-emerald-300">
                            {{ session('status') }}
                        </div>
                    @endif

                    <form action="{{ route('login.store') }}" method="POST" class="space-y-5">
                        @csrf

                        <div class="space-y-2">
                            <label for="login-email" class="block text-sm font-semibold text-gray-200">
                                Email address
                            </label>
                            <input type="email"
                                   id="login-email"
                                   name="email"
                                   value="{{ old('email') }}"
                                   autocomplete="email"
                                   required
                                   placeholder="you@example.com"
                                   class="glass-input w-full px-4 py-3 rounded-2xl text-sm placeholder-gray-500 @error('email') border-red-500 ring-1 ring-red-500 @enderror">
                            @error('email')
                                <p role="alert" class="text-xs text-red-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <label for="login-password" class="block text-sm font-semibold text-gray-200">
                                Password
                            </label>
                            <input type="password"
                                   id="login-password"
                                   name="password"
                                   autocomplete="current-password"
                                   required
                                   placeholder="••••••••"
                                   class="glass-input w-full px-4 py-3 rounded-2xl text-sm placeholder-gray-500 @error('password') border-red-500 ring-1 ring-red-500 @enderror">
                            @error('password')
                                <p role="alert" class="text-xs text-red-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>

                        <button type="submit"
                                class="w-full relative group inline-flex items-center justify-center p-0.5 text-sm sm:text-base font-bold rounded-2xl overflow-hidden shadow-[0_0_30px_-5px_rgba(124,58,237,0.6)] hover:shadow-[0_0_40px_-5px_rgba(6,182,212,0.8)] transition-all duration-300">
                            <span class="absolute inset-0 bg-gradient-to-r from-purple-600 via-pink-600 to-cyan-500"></span>
                            <span class="relative w-full py-3.5 px-6 bg-[#090912] group-hover:bg-[#090912]/80 rounded-[14px] flex items-center justify-center gap-2 text-white transition-colors">
                                <i data-lucide="log-in" class="w-4 h-4 text-cyan-400"></i>
                                <span class="font-display">Sign In</span>
                            </span>
                        </button>
                    </form>

                    <div class="pt-4 border-t border-white/10 text-center text-xs sm:text-sm text-gray-400">
                        Don't have an account?
                        <a href="{{ route('signup') }}" class="text-cyan-400 hover:text-cyan-300 font-semibold transition-colors">
                            Create one
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</x-app-layout>
