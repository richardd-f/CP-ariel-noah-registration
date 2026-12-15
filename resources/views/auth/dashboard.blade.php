<x-app-layout title="My Passes · NOVA HORIZON">
    <section class="relative min-h-[85vh] pt-28 pb-20 px-4 sm:px-6 lg:px-8">
        <div class="max-w-5xl mx-auto space-y-8">
            <div class="rounded-3xl p-6 sm:p-8 glass-panel border border-white/15 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-6">
                <div class="space-y-2">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full text-xs font-mono font-semibold bg-emerald-500/10 text-emerald-300 border border-emerald-500/30">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        <span>AUTHENTICATED SESSION</span>
                    </div>
                    <h1 class="font-display text-2xl sm:text-3xl font-extrabold text-white">
                        Welcome, {{ $user->name }}
                    </h1>
                    <p class="text-xs sm:text-sm text-gray-400 font-mono">
                        {{ $user->email }} · Supabase ID: {{ $user->supabase_id }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('home') }}#registration-section"
                       class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-cyan-500 text-xs sm:text-sm font-semibold text-white shadow-lg shadow-purple-600/30 hover:opacity-90 transition-opacity">
                        <i data-lucide="ticket" class="w-4 h-4"></i>
                        <span>Register New Pass</span>
                    </a>

                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 text-xs sm:text-sm font-semibold text-gray-200 transition-colors">
                            <i data-lucide="log-out" class="w-4 h-4 text-pink-400"></i>
                            <span>Sign Out</span>
                        </button>
                    </form>
                </div>
            </div>

            <div class="space-y-4">
                <div class="flex items-center justify-between">
                    <h2 class="font-display text-xl sm:text-2xl font-bold text-white">
                        Your Linked Concert Passes
                    </h2>
                    <span class="text-xs font-mono text-gray-400">
                        {{ $registrations->count() }} {{ \Illuminate\Support\Str::plural('pass', $registrations->count()) }}
                    </span>
                </div>

                @if ($registrations->isEmpty())
                    <div class="rounded-3xl p-8 glass-panel border border-white/10 text-center space-y-3">
                        <p class="text-sm text-gray-300">
                            No passes linked to your account yet.
                        </p>
                        <p class="text-xs text-gray-500">
                            Reserve a seat while signed in and your ticket pass will appear here automatically.
                        </p>
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        @foreach ($registrations as $registration)
                            <div class="rounded-2xl p-6 glass-card border border-white/10 space-y-4">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="font-mono text-lg font-bold text-cyan-300">
                                        {{ $registration->anonymous_ticket_id }}
                                    </span>
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono {{ $registration->confirmed_at ? 'bg-emerald-500/10 text-emerald-300 border border-emerald-500/30' : 'bg-amber-500/10 text-amber-300 border border-amber-500/30' }}">
                                        {{ $registration->confirmed_at ? 'CONFIRMED' : 'PENDING' }}
                                    </span>
                                </div>

                                <div class="text-xs text-gray-400 space-y-1 font-mono">
                                    <div>Alias: <span class="text-gray-200">{{ $registration->nickname ?: 'Anonymous Guest' }}</span></div>
                                    <div>Genres: <span class="text-gray-200">{{ implode(', ', $registration->favorite_genres ?? []) }}</span></div>
                                    <div>Issued: <span class="text-gray-200">{{ $registration->formatted_timestamp }}</span></div>
                                </div>

                                <div class="pt-2 flex items-center gap-3">
                                    <a href="{{ route('ticket.show', $registration->anonymous_ticket_id) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/15 text-xs font-semibold text-white transition-colors">
                                        <i data-lucide="external-link" class="w-3.5 h-3.5 text-cyan-400"></i>
                                        <span>View Pass</span>
                                    </a>
                                    <a href="{{ route('ticket.download', $registration->anonymous_ticket_id) }}"
                                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 text-xs font-semibold text-gray-300 transition-colors">
                                        <i data-lucide="printer" class="w-3.5 h-3.5 text-pink-400"></i>
                                        <span>Print</span>
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </section>
</x-app-layout>
