import { createClient } from '@supabase/supabase-js';

let supabaseClient = null;

export function isSupabaseConfigured() {
    const url = (import.meta.env.VITE_SUPABASE_URL || '').trim();
    const anonKey = (import.meta.env.VITE_SUPABASE_ANON_KEY || '').trim();

    if (!url || !anonKey) {
        return false;
    }

    if (url.includes('<project-ref>') || anonKey.includes('your-supabase-anon-key')) {
        return false;
    }

    return true;
}

export function getSupabaseClient() {
    if (!isSupabaseConfigured()) {
        return null;
    }

    if (!supabaseClient) {
        supabaseClient = createClient(
            import.meta.env.VITE_SUPABASE_URL.trim(),
            import.meta.env.VITE_SUPABASE_ANON_KEY.trim(),
            {
                auth: {
                    persistSession: false,
                    autoRefreshToken: false,
                },
            },
        );
    }

    return supabaseClient;
}

export async function applyRealtimeAuth(client) {
    if (!client) {
        return { authenticated: false, userId: null };
    }

    try {
        const response = await fetch('/auth/realtime-token', {
            method: 'GET',
            headers: {
                Accept: 'application/json',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            return { authenticated: false, userId: null };
        }

        const data = await response.json();

        if (data?.access_token) {
            await client.realtime.setAuth(data.access_token);

            return {
                authenticated: true,
                userId: data.user_id ?? null,
            };
        }
    } catch (error) {
        console.debug('Realtime token check skipped:', error);
    }

    return { authenticated: false, userId: null };
}
