<x-app-layout title="My Passes · NOVA HORIZON">
    @php
        $initialPasses = $registrations->map(fn ($registration): array => [
            'id' => $registration->id,
            'anonymous_ticket_id' => $registration->anonymous_ticket_id,
            'nickname' => $registration->nickname ?: 'Anonymous Guest',
            'favorite_genres' => $registration->favorite_genres ?? [],
            'confirmed_at' => $registration->confirmed_at?->toIso8601String(),
            'formatted_timestamp' => $registration->formatted_timestamp,
            'show_url' => route('ticket.show', $registration->anonymous_ticket_id),
            'download_url' => route('ticket.download', $registration->anonymous_ticket_id),
        ])->values()->all();
    @endphp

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
                    @if ($registrations->isEmpty())
                        <a href="{{ route('home') }}#registration-section"
                           class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-gradient-to-r from-purple-600 to-cyan-500 text-xs sm:text-sm font-semibold text-white shadow-lg shadow-purple-600/30 hover:opacity-90 transition-opacity">
                            <i data-lucide="ticket" class="w-4 h-4"></i>
                            <span>Register New Pass</span>
                        </a>
                    @endif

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

            <div x-data="liveDashboardPasses({{ Js::from($initialPasses) }}, {{ (int) $user->id }})" class="space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <h2 class="font-display text-xl sm:text-2xl font-bold text-white">
                            Your Linked Concert Passes
                        </h2>
                        <span x-show="realtimeStatus === 'connected'"
                              x-cloak
                              class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-mono font-semibold bg-emerald-500/10 text-emerald-300 border border-emerald-500/30">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                            LIVE SYNC
                        </span>
                    </div>
                    <span class="text-xs font-mono text-gray-400" x-text="passCountLabel()">
                        {{ $registrations->count() }} {{ \Illuminate\Support\Str::plural('pass', $registrations->count()) }}
                    </span>
                </div>

                <div x-show="passes.length === 0" class="rounded-3xl p-8 glass-panel border border-white/10 text-center space-y-3">
                    <p class="text-sm text-gray-300">
                        No passes linked to your account yet.
                    </p>
                    <p class="text-xs text-gray-500">
                        Reserve a seat while signed in and your ticket pass will appear here automatically.
                    </p>
                </div>

                <div x-show="passes.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <template x-for="pass in passes" :key="pass.id">
                        <div class="rounded-2xl p-6 glass-card border border-white/10 space-y-4">
                            <div class="flex items-center justify-between gap-3">
                                <span class="font-mono text-lg font-bold text-cyan-300" x-text="pass.anonymous_ticket_id"></span>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono"
                                      :class="pass.confirmed_at ? 'bg-emerald-500/10 text-emerald-300 border border-emerald-500/30' : 'bg-amber-500/10 text-amber-300 border border-amber-500/30'"
                                      x-text="pass.confirmed_at ? 'CONFIRMED' : 'PENDING'">
                                </span>
                            </div>

                            <div class="text-xs text-gray-400 space-y-1 font-mono">
                                <div>Alias: <span class="text-gray-200" x-text="pass.nickname || 'Anonymous Guest'"></span></div>
                                <div>Genres: <span class="text-gray-200" x-text="(pass.favorite_genres || []).join(', ')"></span></div>
                                <div>Issued: <span class="text-gray-200" x-text="pass.formatted_timestamp"></span></div>
                            </div>

                            <div class="pt-2 flex items-center gap-3">
                                <a :href="pass.show_url"
                                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/15 text-xs font-semibold text-white transition-colors">
                                    <i data-lucide="external-link" class="w-3.5 h-3.5 text-cyan-400"></i>
                                    <span>View Pass</span>
                                </a>
                                <a :href="pass.download_url"
                                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/5 hover:bg-white/10 border border-white/10 text-xs font-semibold text-gray-300 transition-colors">
                                    <i data-lucide="printer" class="w-3.5 h-3.5 text-pink-400"></i>
                                    <span>Print</span>
                                </a>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </section>
</x-app-layout>
