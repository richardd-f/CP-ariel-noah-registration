<x-app-layout title="Create Account · NOVA HORIZON">
    <section class="relative min-h-[85vh] flex items-center justify-center pt-28 pb-16 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md">
            <div class="relative rounded-3xl p-6 sm:p-8 glass-panel border border-white/15 shadow-[0_25px_80px_rgba(0,0,0,0.8)] overflow-hidden">
                <div class="absolute -top-20 -left-20 w-48 h-48 bg-pink-600/20 rounded-full blur-3xl pointer-events-none"></div>
                <div class="absolute -bottom-20 -right-20 w-48 h-48 bg-purple-600/20 rounded-full blur-3xl pointer-events-none"></div>

                <div class="relative z-10 space-y-6">
                    <div class="text-center space-y-2">
                        <h1 class="font-display text-3xl font-extrabold text-white tracking-tight">
                            Create Account
                        </h1>
                        <p class="text-sm text-gray-400">
                            Sync your concert registrations across devices.
                        </p>
                    </div>

                    <a href="{{ route('auth.google') }}"
                       class="w-full inline-flex items-center justify-center gap-3 px-5 py-3 rounded-2xl bg-white/5 hover:bg-white/10 border border-white/15 hover:border-white/25 text-sm font-semibold text-white transition-colors">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"/>
                            <path fill="#34A853" d="M12 24c3.3 0 6.08-1.09 8.1-2.96l-3.88-3.05c-1.09.74-2.5 1.18-4.22 1.18-3.24 0-5.99-2.18-6.97-5.12H1.03v3.14C3.04 21.18 7.21 24 12 24Z"/>
                            <path fill="#FBBC05" d="M5.03 14.05c-.25-.74-.39-1.53-.39-2.35s.14-1.61.39-2.35V6.21H1.03C.37 7.52 0 9.01 0 11.7s.37 4.18 1.03 5.49l4-3.14Z"/>
                            <path fill="#EA4335" d="M12 4.83c1.8 0 3.41.62 4.68 1.84l3.51-3.51C18.07 1.19 15.3 0 12 0 7.21 0 3.04 2.82 1.03 6.91l4 3.14c.98-2.94 3.73-5.22 6.97-5.22Z"/>
                        </svg>
                        <span>Continue with Google</span>
                    </a>

                    <div class="relative flex items-center py-1">
                        <div class="flex-grow border-t border-white/10"></div>
                        <span class="px-3 text-[11px] font-mono uppercase tracking-wider text-gray-500">or sign up with email</span>
                        <div class="flex-grow border-t border-white/10"></div>
                    </div>

                    <form action="{{ route('signup.store') }}" method="POST" class="space-y-4">
                        @csrf

                        <div class="space-y-2">
                            <label for="signup-name" class="block text-sm font-semibold text-gray-200">
                                Display Name
                            </label>
                            <input type="text"
                                   id="signup-name"
                                   name="name"
                                   value="{{ old('name') }}"
                                   autocomplete="name"
                                   required
                                   maxlength="100"
                                   placeholder="Your name or stage alias"
                                   class="glass-input w-full px-4 py-3 rounded-2xl text-sm placeholder-gray-500 @error('name') border-red-500 ring-1 ring-red-500 @enderror">
                            @error('name')
                                <p role="alert" class="text-xs text-red-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <label for="signup-email" class="block text-sm font-semibold text-gray-200">
                                Email address
                            </label>
                            <input type="email"
                                   id="signup-email"
                                   name="email"
                                   value="{{ old('email') }}"
                                   autocomplete="email"
                                   required
                                   maxlength="254"
                                   placeholder="you@example.com"
                                   class="glass-input w-full px-4 py-3 rounded-2xl text-sm placeholder-gray-500 @error('email') border-red-500 ring-1 ring-red-500 @enderror">
                            @error('email')
                                <p role="alert" class="text-xs text-red-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <label for="signup-password" class="block text-sm font-semibold text-gray-200">
                                Password
                            </label>
                            <input type="password"
                                   id="signup-password"
                                   name="password"
                                   autocomplete="new-password"
                                   required
                                   minlength="8"
                                   placeholder="At least 8 characters"
                                   class="glass-input w-full px-4 py-3 rounded-2xl text-sm placeholder-gray-500 @error('password') border-red-500 ring-1 ring-red-500 @enderror">
                            @error('password')
                                <p role="alert" class="text-xs text-red-400 font-mono">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <label for="signup-password-confirmation" class="block text-sm font-semibold text-gray-200">
                                Confirm Password
                            </label>
                            <input type="password"
                                   id="signup-password-confirmation"
                                   name="password_confirmation"
                                   autocomplete="new-password"
                                   required
                                   minlength="8"
                                   placeholder="Repeat your password"
                                   class="glass-input w-full px-4 py-3 rounded-2xl text-sm placeholder-gray-500">
                        </div>

                        <button type="submit"
                                class="w-full relative group inline-flex items-center justify-center p-0.5 text-sm sm:text-base font-bold rounded-2xl overflow-hidden shadow-[0_0_30px_-5px_rgba(236,72,153,0.5)] hover:shadow-[0_0_40px_-5px_rgba(6,182,212,0.8)] transition-all duration-300 mt-2">
                            <span class="absolute inset-0 bg-gradient-to-r from-pink-600 via-purple-600 to-cyan-500"></span>
                            <span class="relative w-full py-3.5 px-6 bg-[#090912] group-hover:bg-[#090912]/80 rounded-[14px] flex items-center justify-center gap-2 text-white transition-colors">
                                <i data-lucide="sparkles" class="w-4 h-4 text-pink-400"></i>
                                <span class="font-display">Create Account</span>
                            </span>
                        </button>
                    </form>

                    <div class="pt-4 border-t border-white/10 text-center text-xs sm:text-sm text-gray-400">
                        Already have an account?
                        <a href="{{ route('login') }}" class="text-cyan-400 hover:text-cyan-300 font-semibold transition-colors">
                            Sign in
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</x-app-layout>
