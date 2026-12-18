import Alpine from 'alpinejs';
import {
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    Calendar,
    Check,
    CheckCircle,
    ChevronDown,
    Clock,
    Copy,
    Cpu,
    Disc,
    Download,
    ExternalLink,
    EyeOff,
    Fingerprint,
    Globe,
    Lock,
    LogIn,
    LogOut,
    MapPin,
    Menu,
    Music2,
    Navigation,
    Printer,
    Radio,
    RadioTower,
    Satellite,
    Shield,
    ShieldAlert,
    ShieldCheck,
    Shirt,
    Sparkle,
    Sparkles,
    Ticket,
    UserPlus,
    UserX,
    Volume2,
    X,
    Zap,
    createIcons,
} from 'lucide';

window.Alpine = Alpine;

const usedIcons = {
    ArrowLeft,
    ArrowRight,
    ArrowUp,
    Calendar,
    Check,
    CheckCircle,
    ChevronDown,
    Clock,
    Copy,
    Cpu,
    Disc,
    Download,
    ExternalLink,
    EyeOff,
    Fingerprint,
    Globe,
    Lock,
    LogIn,
    LogOut,
    MapPin,
    Menu,
    Music2,
    Navigation,
    Printer,
    Radio,
    RadioTower,
    Satellite,
    Shield,
    ShieldAlert,
    ShieldCheck,
    Shirt,
    Sparkle,
    Sparkles,
    Ticket,
    UserPlus,
    UserX,
    Volume2,
    X,
    Zap,
};

function renderIcons() {
    createIcons({
        icons: usedIcons,
        attrs: {
            'stroke-width': 1.8,
            class: 'lucide-icon inline-block',
        },
    });
}

async function renderStandaloneTicketQr() {
    const canvas = document.getElementById('ticket-qr');
    const qrContent = canvas?.dataset?.qrContent;

    if (!canvas || !qrContent) {
        return;
    }

    try {
        const { default: QRCode } = await import('qrcode');
        await QRCode.toCanvas(canvas, qrContent, {
            width: 144,
            margin: 1,
            color: {
                dark: '#030303',
                light: '#FFFFFF',
            },
        });
    } catch (error) {
        console.error('QR generation failed:', error);
    }
}

// Registration Form Store & State for Alpine
Alpine.data('registrationApp', (initialData = {}) => ({
    email: initialData.oldEmail || '',
    nickname: initialData.oldNickname || '',
    ageRange: initialData.oldAgeRange || '',
    country: initialData.oldCountry || '',
    favoriteGenres: initialData.oldGenres || [],
    referralSource: initialData.oldReferral || '',
    message: initialData.oldMessage || '',
    agreeAnonymous: false,

    isSubmitting: false,
    errors: initialData.errors || {},
    showSuccessModal: !!initialData.successTicket,
    successMessage: initialData.successMessage || '',
    ticket: initialData.successTicket || null,
    qrDataUrl: '',
    isAuthenticated: Boolean(initialData.isAuthenticated),
    existingTicket: initialData.existingTicket || null,

    init() {
        this.$nextTick(() => {
            renderIcons();
            if (this.ticket && this.ticket.ticket_id) {
                this.generateTicketQR(this.ticket.ticket_id);
                this.fireConfetti();
            }
        });
    },

    toggleGenre(genre) {
        if (this.favoriteGenres.includes(genre)) {
            this.favoriteGenres = this.favoriteGenres.filter((g) => g !== genre);
        } else {
            this.favoriteGenres.push(genre);
        }
        if (this.errors.favorite_genres && this.favoriteGenres.length > 0) {
            delete this.errors.favorite_genres;
        }
    },

    validate() {
        this.errors = {};

        if (!this.email.trim()) {
            this.errors.email = 'Please enter your email address for the confirmation.';
        }
        if (!this.ageRange) {
            this.errors.age_range = 'Please select your age category.';
        }
        if (!this.country) {
            this.errors.country = 'Please choose your country.';
        }
        if (!this.favoriteGenres || this.favoriteGenres.length === 0) {
            this.errors.favorite_genres = 'Pick at least one music genre.';
        }
        if (!this.agreeAnonymous) {
            this.errors.agree_anonymous = 'Please acknowledge how your email is used and that your ticket ID is required for entry.';
        }

        return Object.keys(this.errors).length === 0;
    },

    async submitForm() {
        if (this.isSubmitting) {
            return;
        }

        if (!this.validate()) {
            const formCard = document.getElementById('registration-section');
            if (formCard) {
                formCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return;
        }

        this.isSubmitting = true;

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
            const response = await fetch('/register', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    email: this.email,
                    nickname: this.nickname,
                    age_range: this.ageRange,
                    country: this.country,
                    favorite_genres: this.favoriteGenres,
                    referral_source: this.referralSource,
                    message: this.message,
                    agree_anonymous: this.agreeAnonymous,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                if (response.status === 422 && data.errors) {
                    this.errors = Object.keys(data.errors).reduce((acc, key) => {
                        acc[key] = data.errors[key][0];
                        return acc;
                    }, {});
                } else if (response.status === 409) {
                    this.errors = {
                        registration: data.message || 'You have already registered for this event with your account.',
                    };
                    if (data.existing_ticket) {
                        this.existingTicket = data.existing_ticket;
                    }
                } else {
                    alert('An error occurred during submission. Please try again.');
                }
                this.isSubmitting = false;
                return;
            }

            this.ticket = data.ticket;
            this.successMessage = data.message;
            this.isSubmitting = false;
            this.showSuccessModal = true;
            if (this.isAuthenticated && data.ticket) {
                this.existingTicket = {
                    ticket_id: data.ticket.ticket_id,
                    view_url: data.ticket.view_url,
                    download_url: data.ticket.download_url,
                    confirmed: false,
                };
            }
            await this.generateTicketQR(this.ticket.ticket_id);
            this.fireConfetti();
            this.$nextTick(() => renderIcons());
        } catch (err) {
            this.isSubmitting = false;
            console.error(err);
            alert('Network error. Please verify your connection.');
        }
    },

    async generateTicketQR(ticketId) {
        try {
            const { default: QRCode } = await import('qrcode');
            const qrText = `TICKET:${ticketId}|EVENT:NOVA_HORIZON_2026|GATE:ALPHA-09`;
            this.qrDataUrl = await QRCode.toDataURL(qrText, {
                width: 320,
                margin: 2,
                color: {
                    dark: '#030303',
                    light: '#FFFFFF',
                },
            });
        } catch (err) {
            console.error('QR generation failed:', err);
        }
    },

    async fireConfetti() {
        try {
            const { default: confetti } = await import('canvas-confetti');
            const count = 200;
            const defaults = {
                origin: { y: 0.6 },
                zIndex: 9999,
            };

            const fire = (particleRatio, opts) => {
                confetti({
                    ...defaults,
                    ...opts,
                    particleCount: Math.floor(count * particleRatio),
                });
            };

            fire(0.25, {
                spread: 26,
                startVelocity: 55,
                colors: ['#7C3AED', '#06B6D4', '#EC4899'],
            });
            fire(0.2, {
                spread: 60,
                colors: ['#06B6D4', '#3B82F6', '#FFFFFF'],
            });
            fire(0.35, {
                spread: 100,
                decay: 0.91,
                scalar: 0.8,
                colors: ['#EC4899', '#7C3AED', '#A855F7'],
            });
            fire(0.1, {
                spread: 120,
                startVelocity: 25,
                decay: 0.92,
                colors: ['#38BDF8', '#C084FC', '#F472B6'],
            });
            fire(0.1, {
                spread: 120,
                startVelocity: 45,
                colors: ['#FFFFFF', '#06B6D4'],
            });
        } catch (err) {
            console.debug('Confetti skipped:', err);
        }
    },

    resetRegistration() {
        this.email = '';
        this.nickname = '';
        this.ageRange = '';
        this.country = '';
        this.favoriteGenres = [];
        this.referralSource = '';
        this.message = '';
        this.agreeAnonymous = false;
        this.showSuccessModal = false;
        this.successMessage = '';
        this.ticket = null;
        this.errors = {};

        const formCard = document.getElementById('registration-section');
        if (formCard) {
            formCard.scrollIntoView({ behavior: 'smooth' });
        }
    },

    downloadTicketPass() {
        if (!this.ticket) {
            return;
        }
        window.open(this.ticket.view_url || `/ticket/${this.ticket.ticket_id}`, '_blank');
    },
}));

// Countdown Timer Component
Alpine.data('countdownTimer', (targetIsoString) => ({
    targetDate: new Date(targetIsoString).getTime(),
    days: '00',
    hours: '00',
    minutes: '00',
    seconds: '00',
    timerInterval: null,

    init() {
        this.updateCountdown();
        this.timerInterval = setInterval(() => {
            this.updateCountdown();
        }, 1000);
    },

    updateCountdown() {
        const now = new Date().getTime();
        const difference = this.targetDate - now;

        if (difference <= 0) {
            this.days = '00';
            this.hours = '00';
            this.minutes = '00';
            this.seconds = '00';
            if (this.timerInterval) {
                clearInterval(this.timerInterval);
            }
            return;
        }

        const d = Math.floor(difference / (1000 * 60 * 60 * 24));
        const h = Math.floor((difference % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
        const m = Math.floor((difference % (1000 * 60 * 60)) / (1000 * 60));
        const s = Math.floor((difference % (1000 * 60)) / 1000);

        this.days = d < 10 ? `0${d}` : `${d}`;
        this.hours = h < 10 ? `0${h}` : `${h}`;
        this.minutes = m < 10 ? `0${m}` : `${m}`;
        this.seconds = s < 10 ? `0${s}` : `${s}`;
    },

    destroy() {
        if (this.timerInterval) {
            clearInterval(this.timerInterval);
            this.timerInterval = null;
        }
    },
}));

// Navbar Scroll Spy Component
Alpine.data('navBar', () => ({
    isScrolled: false,
    mobileMenuOpen: false,

    init() {
        window.addEventListener('scroll', () => {
            this.isScrolled = window.scrollY > 40;
        }, { passive: true });
    },
}));

function formatUtcTimestamp(isoString) {
    if (!isoString) {
        return 'Just now';
    }

    const parsed = new Date(isoString);

    if (Number.isNaN(parsed.getTime())) {
        return 'Just now';
    }

    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const pad = (value) => String(value).padStart(2, '0');

    return `${months[parsed.getUTCMonth()]} ${pad(parsed.getUTCDate())}, ${parsed.getUTCFullYear()} · ${pad(parsed.getUTCHours())}:${pad(parsed.getUTCMinutes())}:${pad(parsed.getUTCSeconds())} UTC`;
}

function parseFavoriteGenres(genres) {
    if (Array.isArray(genres)) {
        return genres;
    }

    if (typeof genres === 'string' && genres !== '') {
        try {
            const parsed = JSON.parse(genres);
            return Array.isArray(parsed) ? parsed : [];
        } catch {
            return [];
        }
    }

    return [];
}

// Live Applied / Confirmed Ticket Counter Component
Alpine.data('liveTicketStats', (initialApplied = 0, initialConfirmed = 0, isAuthenticated = false) => ({
    appliedCount: Number(initialApplied) || 0,
    confirmedCount: Number(initialConfirmed) || 0,
    isAuthenticated: Boolean(isAuthenticated),
    realtimeStatus: 'idle',
    justUpdated: false,
    client: null,
    channel: null,
    cleanupHandler: null,
    pulseTimeout: null,

    async init() {
        this.cleanupHandler = () => this.cleanup();
        window.addEventListener('beforeunload', this.cleanupHandler);
        window.addEventListener('pagehide', this.cleanupHandler);

        const { applyRealtimeAuth, getSupabaseClient } = await import('./supabase');
        const client = getSupabaseClient();

        if (!client) {
            this.realtimeStatus = 'offline';
            return;
        }

        this.client = client;

        if (this.isAuthenticated) {
            await applyRealtimeAuth(client);
        }

        this.channel = client
            .channel('public:ticket_stats')
            .on(
                'postgres_changes',
                {
                    event: '*',
                    schema: 'public',
                    table: 'ticket_stats',
                    filter: 'id=eq.1',
                },
                (payload) => {
                    const row = payload.new;

                    if (!row) {
                        return;
                    }

                    if (typeof row.applied_count === 'number') {
                        this.appliedCount = row.applied_count;
                    }

                    if (typeof row.confirmed_count === 'number') {
                        this.confirmedCount = row.confirmed_count;
                    }

                    this.triggerPulse();
                },
            )
            .subscribe((status) => {
                if (status === 'SUBSCRIBED') {
                    this.realtimeStatus = 'connected';
                } else if (status === 'CHANNEL_ERROR' || status === 'TIMED_OUT' || status === 'CLOSED') {
                    this.realtimeStatus = 'offline';
                }
            });
    },

    triggerPulse() {
        this.justUpdated = true;

        if (this.pulseTimeout) {
            clearTimeout(this.pulseTimeout);
        }

        this.pulseTimeout = setTimeout(() => {
            this.justUpdated = false;
        }, 1200);
    },

    formatCount(value) {
        return new Intl.NumberFormat().format(Number(value) || 0);
    },

    cleanup() {
        if (this.cleanupHandler) {
            window.removeEventListener('beforeunload', this.cleanupHandler);
            window.removeEventListener('pagehide', this.cleanupHandler);
            this.cleanupHandler = null;
        }

        if (this.pulseTimeout) {
            clearTimeout(this.pulseTimeout);
            this.pulseTimeout = null;
        }

        if (this.client && this.channel) {
            this.client.removeChannel(this.channel);
            this.channel = null;
        }
    },

    destroy() {
        this.cleanup();
    },
}));

// Live Authenticated Dashboard Passes Component
Alpine.data('liveDashboardPasses', (initialPasses = [], userId = null) => ({
    passes: Array.isArray(initialPasses) ? initialPasses : [],
    userId,
    realtimeStatus: 'idle',
    client: null,
    channel: null,
    cleanupHandler: null,

    async init() {
        this.cleanupHandler = () => this.cleanup();
        window.addEventListener('beforeunload', this.cleanupHandler);
        window.addEventListener('pagehide', this.cleanupHandler);

        const { applyRealtimeAuth, getSupabaseClient } = await import('./supabase');
        const client = getSupabaseClient();

        if (!client || !this.userId) {
            this.realtimeStatus = 'offline';
            return;
        }

        this.client = client;

        const authInfo = await applyRealtimeAuth(client);

        if (!authInfo.authenticated) {
            this.realtimeStatus = 'offline';
            return;
        }

        this.channel = client
            .channel(`dashboard:user:${this.userId}`)
            .on(
                'postgres_changes',
                {
                    event: '*',
                    schema: 'public',
                    table: 'anonymous_registrations',
                    filter: `user_id=eq.${this.userId}`,
                },
                (payload) => {
                    if (payload.eventType === 'INSERT' && payload.new) {
                        const formatted = this.formatPass(payload.new);

                        if (!this.passes.some((item) => item.id === formatted.id)) {
                            this.passes = [formatted, ...this.passes];
                            this.$nextTick(() => renderIcons());
                        }
                    } else if (payload.eventType === 'UPDATE' && payload.new) {
                        const existing = this.passes.find((item) => item.id === payload.new.id);
                        const formatted = this.formatPass(payload.new, existing);

                        this.passes = this.passes.map((item) => (item.id === formatted.id ? formatted : item));
                        this.$nextTick(() => renderIcons());
                    } else if (payload.eventType === 'DELETE' && payload.old) {
                        this.passes = this.passes.filter((item) => item.id !== payload.old.id);
                    }
                },
            )
            .subscribe((status) => {
                if (status === 'SUBSCRIBED') {
                    this.realtimeStatus = 'connected';
                } else if (status === 'CHANNEL_ERROR' || status === 'TIMED_OUT' || status === 'CLOSED') {
                    this.realtimeStatus = 'offline';
                }
            });
    },

    formatPass(row, existing = null) {
        const ticketId = row.anonymous_ticket_id || existing?.anonymous_ticket_id || '';
        const encodedTicketId = encodeURIComponent(ticketId);

        return {
            id: row.id,
            anonymous_ticket_id: ticketId,
            nickname: row.nickname || 'Anonymous Guest',
            favorite_genres: parseFavoriteGenres(row.favorite_genres),
            confirmed_at: row.confirmed_at || null,
            formatted_timestamp: existing?.formatted_timestamp || formatUtcTimestamp(row.created_at),
            show_url: `/ticket/${encodedTicketId}`,
            download_url: `/ticket/${encodedTicketId}/download`,
        };
    },

    passCountLabel() {
        return `${this.passes.length} ${this.passes.length === 1 ? 'pass' : 'passes'}`;
    },

    cleanup() {
        if (this.cleanupHandler) {
            window.removeEventListener('beforeunload', this.cleanupHandler);
            window.removeEventListener('pagehide', this.cleanupHandler);
            this.cleanupHandler = null;
        }

        if (this.client && this.channel) {
            this.client.removeChannel(this.channel);
            this.channel = null;
        }
    },

    destroy() {
        this.cleanup();
    },
}));

// Boot Alpine, icons, and standalone ticket QR
document.addEventListener('DOMContentLoaded', () => {
    renderIcons();
    renderStandaloneTicketQr();
    Alpine.start();
});
