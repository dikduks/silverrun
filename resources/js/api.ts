import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

const meta = (name: string) => document.querySelector<HTMLMetaElement>('meta[name="' + name + '"]')?.content ?? '';
export const base = meta('app-base').replace(/\/$/, '');
export const branding = base + '/assets/branding/';
export const banner = branding + 'silver-run-banner.webp';
export const stageUrl = base + '/stage';
let csrf = meta('csrf-token');

export class ApiError extends Error {
    constructor(public status: number, message: string) { super(message); }
}

export function apiUrl(path: string) { return base + '/api/' + path; }

export async function api<T>(path: string, method = 'GET', body?: unknown, retry = true): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json', 'X-CSRF-TOKEN': csrf };
    if (body && !(body instanceof FormData)) headers['Content-Type'] = 'application/json';
    const response = await fetch(apiUrl(path), {
        method, headers, credentials: 'same-origin', cache: 'no-store',
        body: body instanceof FormData ? body : body === undefined ? undefined : JSON.stringify(body),
    });
    if (response.status === 419 && retry) {
        await api('csrf', 'GET', undefined, false);
        return api<T>(path, method, body, false);
    }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = Object.values(data.errors ?? {}).flat()[0];
        throw new ApiError(response.status, String(first ?? data.message ?? 'Permintaan gagal. Periksa koneksi dan coba lagi.'));
    }
    if (data.csrf) csrf = data.csrf;
    return data as T;
}

export const message = (error: unknown) => error instanceof ApiError
    ? error.message : 'Server lokal tidak dapat dihubungi. Silakan coba lagi.';

export function uuid(): string {
    if (crypto.randomUUID) return crypto.randomUUID();
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

export function subscribe(event: number, refresh: () => void, connection: (online: boolean) => void) {
    const key = meta('reverb-key');
    if (!key) return () => undefined;
    const port = Number(meta('reverb-port')) || 8080;
    const tls = meta('reverb-scheme') === 'https';
    const client = new Pusher(key, {
        cluster: 'mt1', wsHost: meta('reverb-host') || location.hostname, wsPort: port, wssPort: port,
        forceTLS: tls, enabledTransports: ['ws', 'wss'], disableStats: true,
        channelAuthorization: {
            endpoint: apiUrl('stage/channel'), transport: 'ajax',
            customHandler: ({ socketId, channelName }, callback) => {
                api<{ auth: string }>('stage/channel', 'POST', { socket_id: socketId, channel_name: channelName })
                    .then(data => callback(null, data)).catch(error => callback(error, null));
            },
        },
    });
    const echo = new Echo({ broadcaster: 'reverb', key, client });
    const actions = ['PrizeSelected', 'DrawStarted', 'DrawStopped', 'WinnerRevealed', 'RevealAdvanced', 'WinnerHistoryPresented', 'AwardPresented',
        'WinnerConfirmed', 'WinnerRejected', 'StagePageChanged', 'StageReset'];
    let revision = -1;
    const channel = echo.private('silverrun.' + event).subscribed(() => { connection(true); refresh(); }).error(() => connection(false));
    actions.forEach(action => channel.listen('.' + action, (data: { revision: number }) => {
        if (data.revision > revision) { revision = data.revision; refresh(); }
    }));
    client.connection.bind('state_change', ({ current }: { current: string }) => { if (current !== 'connected') connection(false); });
    return () => { echo.disconnect(); };
}
