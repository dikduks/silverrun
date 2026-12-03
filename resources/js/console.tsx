import { useCallback, useEffect, useRef, useState } from 'react';
import { Activity, CalendarDays, ChevronDown, CircleSlash, ClipboardList, DoorOpen, Gift, History, LayoutDashboard, Menu, Monitor, Play, Settings2, Shield, Square, Ticket, Trophy, Zap } from 'lucide-react';
import { api, ApiError, banner, message, stageUrl, subscribe, uuid } from './api';
import type { BatchDraw, Dashboard, DrawResult, DrawSession, Operator, Settings } from './types';
import { Empty, ErrorNotice, Field, Modal, statusLabels, Title } from './ui';
import { SettingsFields, SettingsPage } from './settings';
import { Participants, Prizes, WinnerHistory } from './management';
import { Awards } from './awards';

const menu = [
    { id: 'dashboard', label: 'Dashboard', icon: LayoutDashboard },
    { id: 'participants', label: 'Data Nomor Undian', icon: Ticket, admin: true },
    { id: 'prizes', label: 'Doorprize', icon: Gift },
    { id: 'settings', label: 'Pengaturan', icon: Settings2, admin: true },
    { id: 'history', label: 'Riwayat Pemenang', icon: History },
    { id: 'awards', label: 'Awarding', icon: Trophy },
] as const;
type Screen = typeof menu[number]['id'];
const currentScreen = (): Screen => menu.find(item => '#' + item.id === location.hash)?.id ?? 'dashboard';
const format = new Intl.NumberFormat('id-ID');

function Brand() { return <div className="brand"><div className="brand-icon"><Activity size={25} strokeWidth={2.5}/></div><div><strong>SILVER RUN</strong><span>POLKESMA 2026</span></div></div>; }

function Login({ signedIn, initialError }: { signedIn: (user: Operator) => void; initialError: string }) {
    const [failure, error] = useState(initialError);
    const [busy, pending] = useState(false);
    return <main className="login-layout">
        <div className="login-art"><Brand/><div><p className="eyebrow">POLKESMA SILVER RUN 2026</p><h1>LUCKY<br/><em>DRAW.</em></h1><p>5 Desember 2026 · Kampus Utama Poltekkes Kemenkes Malang</p></div><img src={banner} alt="Banner resmi Polkesma Silver Run 2026"/></div>
        <div className="login-side"><div className="login-form"><div className="tile-icon"><Shield size={25}/></div>
            <h2>Masuk ke konsol</h2><p>Gunakan akun panitia untuk mengelola undian.</p>
            <ErrorNotice text={failure}/>
            <form onSubmit={async e => {
                e.preventDefault(); pending(true); error('');
                const fields = new FormData(e.currentTarget);
                try { signedIn(await api('login', 'POST', Object.fromEntries(fields))); }
                catch (err) { error(message(err)); } finally { pending(false); }
            }}>
                <Field label="Email"><input type="email" name="email" autoComplete="username" placeholder="email@contoh.id" required/></Field>
                <Field label="Kata sandi"><input type="password" name="password" autoComplete="current-password" required/></Field>
                <button className="button primary" disabled={busy}>{busy ? 'Memeriksa…' : 'Masuk'}</button>
            </form>
            <a className="quiet-link" href={stageUrl}><Monitor size={16}/>Buka layar panggung</a>
        </div></div>
    </main>;
}

export function App() {
    const [user, setUser] = useState<Operator | null>();
    const [initialError, setError] = useState('');
    useEffect(() => {
        api<Operator>('me').then(setUser).catch(error => {
            if (!(error instanceof ApiError && error.status === 401)) setError(message(error));
            setUser(null);
        });
    }, []);
    if (user === undefined) return <div className="loading">Memuat Silver Run…</div>;
    return user ? <Console user={user} emailChanged={email => setUser(current => current ? { ...current, email } : current)} signedOut={() => setUser(null)}/> : <Login signedIn={setUser} initialError={initialError}/>;
}

function Console({ user, signedOut, emailChanged }: { user: Operator; signedOut: () => void; emailChanged: (email: string) => void }) {
    const [screen, setScreen] = useState(currentScreen);
    const [mobile, setMobile] = useState(false);
    const [dash, setDash] = useState<Dashboard>();
    const [session, setSession] = useState<DrawSession>();
    const [batch, setBatch] = useState<BatchDraw>();
    const [online, setOnline] = useState(true);
    const [realtime, setRealtime] = useState(false);
    const [failure, setError] = useState('');
    const [pair, setPair] = useState(false);
    const running = useRef(false);
    const queued = useRef(false);
    const sessionRevision = useRef<{ id: number | null; revision: number } | undefined>(undefined);
    const refreshRef = useRef<() => void>(() => undefined);
    const authLost = useRef(signedOut);
    authLost.current = signedOut;
    const refresh = useCallback(async () => {
        if (running.current) { queued.current = true; return; }
        running.current = true;
        try {
            const data = await api<Dashboard>('dashboard');
            setDash(current => current && current.revision > data.revision ? current : data);
            setBatch(data.batch_id ? await api<BatchDraw>('draw/batch/current') : undefined);
            if (sessionRevision.current?.id !== data.session_id || sessionRevision.current?.revision !== data.revision) {
                const next = data.session_id ? await api<DrawSession>('draw/sessions/' + data.session_id) : undefined;
                sessionRevision.current = { id: next?.session_id ?? null, revision: next?.revision ?? data.revision };
                setSession(current => current && current.revision > (next?.revision ?? data.revision) ? current : next);
            }
            setOnline(true);
        } catch (error) {
            if (error instanceof ApiError && error.status === 401) authLost.current();
            else setOnline(false);
        } finally {
            running.current = false;
            if (queued.current) { queued.current = false; refreshRef.current(); }
        }
    }, []);
    refreshRef.current = refresh;
    useEffect(() => {
        const handle = () => { setScreen(currentScreen()); setMobile(false); };
        addEventListener('hashchange', handle);
        return () => removeEventListener('hashchange', handle);
    }, []);
    useEffect(() => {
        refresh();
        const timer = setInterval(refresh, realtime ? 2500 : online ? 1500 : 4000);
        return () => clearInterval(timer);
    }, [refresh, realtime, online]);
    useEffect(() => subscribe(user.event_id, refresh, setRealtime), [user.event_id, refresh]);

    const allowed = menu.filter(item => !('admin' in item) || user.role === 'admin');
    const selected = allowed.find(item => item.id === screen) ?? allowed[0];
    return <div className="console">
        {mobile && <button className="sidebar-scrim" aria-label="Tutup navigasi" onClick={() => setMobile(false)}/>}
        <aside className={'sidebar' + (mobile ? ' open' : '')}>
            <Brand/>
            <nav aria-label="Menu utama">
                <p>KONSOL UNDIAN</p>
                {allowed.map(({ id, label, icon: Icon }) => <a href={'#' + id} key={id} className={selected.id === id ? 'selected' : ''} aria-current={selected.id === id ? 'page' : undefined}><Icon size={19}/>{label}</a>)}
            </nav>
            <div className="sidebar-bottom">
                <button className="stage-pair-link" onClick={() => setPair(true)}><Monitor size={18}/>Pasangkan layar</button>
                <div className="event-chip"><CalendarDays size={18}/><div><strong>Hari acara</strong><span>5 Desember 2026</span></div></div>
                <div className="identity"><div className="avatar">{user.name.slice(0, 2).toUpperCase()}</div><div><strong>{user.name}</strong><span>{user.role === 'admin' ? 'Administrator' : 'Operator'}</span></div>
                    <button className="button icon logout" title="Keluar" aria-label="Keluar" onClick={() => api('logout', 'POST').then(signedOut).catch(e => setError(message(e)))}><DoorOpen size={18}/></button></div>
            </div>
        </aside>
        <div className="workspace">
            <header className="topbar"><div><button aria-label="Buka navigasi" className="button icon subtle mobile-menu" onClick={() => setMobile(!mobile)}><Menu size={20}/></button><span>Konsol undian</span><span className="crumb-slash">/</span><strong>{selected.label}</strong></div>
                <div><span className={'connection' + (online ? '' : ' lost')} title={realtime ? 'Sinkronisasi Reverb' : 'Sinkronisasi polling'}><i/>{online ? 'Server terhubung' : 'Koneksi terputus'}</span>
                    <a className="button stage-link" href={stageUrl} target="_blank" rel="noopener"><Monitor size={17}/><span>Buka Layar Panggung</span></a></div></header>
            <main className="content">
                <ErrorNotice text={failure || (!online ? 'Server lokal tidak terhubung. Tampilan terakhir dipertahankan.' : '')}/>
                {selected.id === 'dashboard' && dash && <DrawControlPanel dash={dash} session={session} batch={batch} updated={value => { setSession(value); refresh(); }}/>} 
                {selected.id === 'dashboard' && !dash && <div className="loading">Memuat dashboard…</div>}
                {selected.id === 'participants' && <Participants active={!!dash?.active} changed={refresh}/>}
                {selected.id === 'prizes' && <Prizes editable={user.role === 'admin' && !dash?.active} changed={refresh}/>}
                {selected.id === 'settings' && <SettingsPage active={!!dash?.active} changed={refresh} email={user.email} emailChanged={emailChanged}/>}
                {selected.id === 'awards' && <Awards active={!!dash?.active} revision={dash?.revision ?? 0} changed={refresh}/>}
                {selected.id === 'history' && <WinnerHistory prizes={dash?.prizes ?? []} active={!!dash?.active} revision={dash?.revision ?? 0} changed={refresh} onRedraw={value => { setSession(value); location.hash = 'dashboard'; refresh(); }}/>}
            </main>
        </div>
        {pair && <PairDialog close={() => setPair(false)}/>}
    </div>;
}

function PairDialog({ close }: { close: () => void }) {
    const [code, setCode] = useState<string | null>(null);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [revoked, setRevoked] = useState(false);
    const localHost = ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname);
    const pairingAddress = localHost ? location.protocol + '//<IP-LAN-server>' + (location.port ? ':' + location.port : '') + stageUrl : location.origin + stageUrl;
    async function request(revoke: boolean) {
        if (revoke && !confirm('Cabut akses seluruh perangkat panggung yang dipasangkan?')) return;
        setError(''); setBusy(true); setRevoked(false);
        try {
            const data = await api<{ code: string | null }>('stage/credential', 'POST', { revoke });
            setCode(data.code); setRevoked(revoke);
        } catch (e) { setError(message(e)); } finally { setBusy(false); }
    }
    return <Modal title="Pasangkan layar panggung" close={close}>
        <div className="modal-body"><p>Buka <strong>{pairingAddress}</strong> pada perangkat di jaringan panitia, lalu masukkan kode sekali pakai.</p>
            <ErrorNotice text={error}/>
            {code && <p className="pair-code">{code}<small>Berlaku selama 5 menit.</small></p>}
            {revoked && <p className="notice success">Akses perangkat panggung dicabut.</p>}
            <div className="actions"><button className="button primary" disabled={busy} onClick={() => request(false)}>Buat kode</button>
                <button className="button subtle" disabled={busy} onClick={() => request(true)}>Cabut akses</button></div>
        </div>
    </Modal>;
}

function BatchResults({ batch, busy, setBusy, setError, refreshed, startBatch, reset }: {
    batch: BatchDraw; busy: boolean; setBusy: (value: boolean) => void; setError: (value: string) => void;
    refreshed: () => void; startBatch: (items: object[]) => Promise<void>; reset: () => Promise<boolean>;
}) {
    const pending = batch.items.filter(item => item.ticket && item.status === 'pending');
    const rejected = batch.items.filter(item => item.replaceable);
    const resolved = batch.all_revealed && batch.items.every(item => item.status !== 'pending');
    async function decide(item: BatchDraw['items'][number], status: 'confirm' | 'reject') {
        const reason = status === 'reject' ? prompt('Alasan nomor ' + item.ticket + ' tidak memenuhi syarat:') : undefined;
        if (status === 'reject' && !reason?.trim()) return;
        setBusy(true); setError('');
        try {
            await api('draw/sessions/' + item.session_id + '/' + status, 'POST', {
                result_ids: [item.result_id], ...(reason ? { reason: reason.trim() } : {}),
            });
            refreshed();
        } catch (error) { setError(message(error)); }
        finally { setBusy(false); }
    }
    return <section className="card results-card"><div className="card-head"><div className="section-icon"><ClipboardList size={20}/></div>
        <div><h2>Hasil undian kelompok</h2><p>{batch.all_revealed ? 'Semua angka telah diacak. Konfirmasi peserta yang hadir.' : 'Tunggu seluruh hadiah selesai diundi sebelum konfirmasi.'}</p></div></div>
        <div className="table-scroll"><table><thead><tr><th>Hadiah</th><th>Nomor</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
            {batch.items.map(item => <tr key={item.session_id}><td>{item.prize.category} · {item.prize.name}</td>
                <td className="ticket">{item.ticket ?? 'Berputar / menunggu'}</td>
                <td><span className={'badge ' + item.status}>{item.ticket ? statusLabels[item.status] : 'Belum diumumkan'}</span></td>
                <td>{item.ticket && item.status === 'pending' ? <div className="actions">
                    <button className="button subtle small" disabled={busy || !batch.all_revealed} onClick={() => decide(item, 'confirm')}>Konfirmasi</button>
                    <button className="button danger small" disabled={busy || !batch.all_revealed} onClick={() => decide(item, 'reject')}>Tidak hadir</button>
                </div> : item.reason || '—'}</td></tr>)}
        </tbody></table></div>
        <div className="actions result-tools">
            {batch.all_revealed && pending.length > 0 && <button className="button primary" disabled={busy} onClick={async () => {
                if (!confirm('Konfirmasi semua ' + pending.length + ' peserta yang hadir?')) return;
                setBusy(true); setError('');
                try {
                    for (const item of pending) await api('draw/sessions/' + item.session_id + '/confirm', 'POST', { result_ids: [item.result_id] });
                    refreshed();
                } catch (error) { setError(message(error)); refreshed(); }
                finally { setBusy(false); }
            }}>Konfirmasi semua yang hadir ({pending.length})</button>}
            {resolved && rejected.length > 0 && <button className="button primary" disabled={busy} onClick={() => {
                if (confirm('Undi ulang ' + rejected.length + ' hadiah yang belum memiliki pemenang?'))
                    startBatch(rejected.map(item => ({ parent_session_id: item.session_id, result_id: item.result_id })));
            }}>Undi pengganti ({rejected.length})</button>}
            {resolved && <button className="button subtle" disabled={busy} onClick={reset}>Sesi baru / Panggung idle</button>}
        </div>
    </section>;
}

function StagePreview() {
    const frame = useRef<HTMLDivElement>(null);
    const [scale, setScale] = useState(1);
    useEffect(() => {
        if (!frame.current) return;
        const observer = new ResizeObserver(([entry]) => setScale(entry.contentRect.width / 1280));
        observer.observe(frame.current);
        return () => observer.disconnect();
    }, []);
    return <section className="card stage-preview-card" aria-label="Pratinjau layar panggung">
        <div className="stage-preview-head"><strong><Monitor size={17}/> PRATINJAU PANGGUNG</strong><a href={stageUrl} target="_blank" rel="noopener">Buka layar penuh</a></div>
        <div className="stage-preview-frame" ref={frame}>
            <iframe title="Tampilan langsung layar panggung" src={stageUrl + '?preview=1'} style={{ transform: `scale(${scale})` }} tabIndex={-1}/>
        </div>
        <p className="stage-preview-note">Tampilan langsung yang sedang ditayangkan di layar panggung.</p>
    </section>;
}

export function DrawControlPanel({ dash, session, batch, updated }: { dash: Dashboard; session?: DrawSession; batch?: BatchDraw; updated: (value?: DrawSession) => void }) {
    const [prizeId, setPrize] = useState<number | ''>(dash.selected_prize_id ?? '');
    const [batchMode, setBatchMode] = useState(false);
    const [search, setSearch] = useState('');
    const [quantity, setQuantity] = useState('1');
    const [override, setOverride] = useState<Settings>();
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [reject, setReject] = useState<DrawResult>();
    const [reason, setReason] = useState('');
    const [select, setSelect] = useState<number[]>([]);
    const [resultPage, setResultPage] = useState(0);
    const attempts = useRef<{ body: string; key: string } | undefined>(undefined);
    const options = override ?? dash.settings;
    const prizes = dash.prizes.filter(p => p.is_active && p.category_active);
    const prize = prizes.find(p => p.id === prizeId);
    const available = Math.min(Number(prize?.available ?? 0), dash.eligible, batchMode ? 8 : Infinity);
    const validCount = /^\d+$/.test(quantity) && Number(quantity) >= 1 && Number(quantity) <= available;
    const spinning = session?.status === 'spinning';
    const active = dash.active || !!session && session.status !== 'completed';
    const shown = session?.results.filter(r => r.shown) ?? [];
    const pending = shown.filter(r => r.status === 'pending');
    const maxPage = Math.max(0, Math.ceil(shown.length / 12) - 1);
    const page = Math.min(resultPage, maxPage);
    const stageCanPage = session && !spinning && session.stage_session === session.session_id;
    useEffect(() => { setSelect([]); setResultPage(0); }, [session?.session_id]);
    const fields = (settings: Settings) => {
        const { digit_count, allow_repeat, effective_digit_delay, ...value } = settings;
        return value;
    };

    async function action(path: string, input?: unknown, returnSession = true) {
        setBusy(true); setError('');
        try {
            const next = await api<DrawSession>(path, 'POST', input);
            updated(returnSession ? next : undefined);
            return true;
        } catch (e) { setError(message(e)); return false; } finally { setBusy(false); }
    }
    async function start(path: string, input: object) {
        const body = JSON.stringify([path, input]);
        if (attempts.current?.body !== body) attempts.current = { body, key: uuid() };
        if (await action(path, { ...input, idempotency_key: attempts.current.key })) attempts.current = undefined;
    }
    async function startBatch(items: object[]) {
        const input = { items, ...fields(options) };
        const body = JSON.stringify(input);
        if (attempts.current?.body !== body) attempts.current = { body, key: uuid() };
        setBusy(true); setError('');
        try {
            await api('draw/batch/start', 'POST', { ...input, idempotency_key: attempts.current.key });
            attempts.current = undefined; updated(undefined);
        } catch (error) { setError(message(error)); }
        finally { setBusy(false); }
    }
    const batchValid = validCount && Number(quantity) >= 2;

    const stats = [
        { label: 'Total nomor', value: dash.total, icon: Ticket, color: 'mint' },
        { label: 'Dikecualikan', value: dash.exclusions, icon: CircleSlash, color: 'peach' },
        { label: 'Sudah menang', value: dash.won, icon: Trophy, color: 'gold' },
        { label: 'Siap diundi', value: dash.eligible, icon: Zap, color: 'lime' },
    ];
    return <>
        <Title title="Dashboard Undian" detail="Atur doorprize dan jalankan undian langsung dari konsol panitia."
            action={<span className="date-pill"><CalendarDays size={16}/>5 Desember 2026</span>}/>
        <figure className="official-banner"><img src={banner} alt="Banner resmi Polkesma Silver Run 2026. Welcome Runners, 5 Desember 2026."/></figure>
        <div className="stats">{stats.map(({ label, value, icon: Icon, color }) => <div className="card stat" key={label}>
            <span className={'stat-icon ' + color}><Icon size={19}/></span><div><span>{label}</span><strong>{format.format(value)}</strong></div>
        </div>)}</div>
        <ErrorNotice text={error}/>
        <div className="control-grid">
            <section className="card control-card">
                <div className="card-head"><div className="section-icon"><Gift size={20}/></div><div><h2>Pengaturan sesi</h2><p>Pilih hadiah dan cara menampilkan pemenang.</p></div></div>
                <form onSubmit={e => { e.preventDefault(); if (active || busy) return; if (batchMode && batchValid && prize) startBatch(Array.from({ length: Number(quantity) }, () => ({ prize_id: prize.id }))); else if (!batchMode && prize && validCount) start('draw/start', { prize_id: prize.id, winner_count: Number(quantity), ...fields(options) }); }}>
                    <fieldset disabled={busy || active}>
                        <label className="switch"><input type="checkbox" checked={batchMode} onChange={e => setBatchMode(e.target.checked)}/> Undi pemenang satu per satu dalam satu layar</label>
                        <div className="form-grid prize-count">
                            <div className="field">
                                {prizes.length > 6 && <input aria-label="Cari doorprize" placeholder="Cari hadiah atau kategori" value={search} onChange={e => setSearch(e.target.value)}/>}
                                <Field label="Doorprize">
                                <select value={prizeId} onChange={e => setPrize(Number(e.target.value) || '')} required>
                                    <option value="">{prizes.length ? 'Pilih doorprize' : 'Belum ada hadiah aktif'}</option>
                                    {prizes.filter(p => p.id === prizeId || (p.name + ' ' + p.category).toLowerCase().includes(search.toLowerCase())).map(p =>
                                        <option key={p.id} value={p.id}>{p.category} · {p.name} ({p.available} tersedia)</option>)}
                                </select>
                                </Field>
                            </div>
                            <Field label="Jumlah pemenang"><input type="number" min={batchMode ? 2 : 1} max={Math.max(available, batchMode ? 2 : 1)} step={1} required value={quantity} onChange={e => setQuantity(e.target.value)}/></Field>
                        </div>
                        {prize && <small className={validCount ? 'muted' : 'invalid'}>Stok {prize.available} unit · Maksimal {available} pemenang untuk sesi ini.</small>}
                        <SettingsFields value={options} change={setOverride}/>
                        <details className="advanced"><summary><Settings2 size={17}/>Pengaturan lanjutan<ChevronDown size={16}/></summary>
                            <SettingsFields value={options} change={setOverride} advanced advancedOnly/>
                        </details>
                    </fieldset>
                    <div className="spin-actions">
                        <button className="button spin" disabled={active || busy || (batchMode ? !batchValid : !validCount)}><Play fill="currentColor" size={20}/>{batchMode ? 'SPIN BERURUTAN' : 'SPIN NOW'}</button>
                        <button type="button" className="button stop" disabled={busy || !spinning || session.stopped || !session.settings_snapshot.manual_stop} onClick={() => session && action('draw/sessions/' + session.session_id + '/stop')}><Square size={16} fill="currentColor"/> STOP</button>
                        {!batchMode && <button type="button" className="button preview-prize" disabled={busy || active || !prize} onClick={() => prize && action('stage/select-prize', { prize_id: prize.id }, false)}><Monitor size={17}/>Pratinjau hadiah</button>}
                    </div>
                </form>
            </section>
            <StagePreview/>
        </div>
        {batch?.id && <BatchResults batch={batch} busy={busy} setBusy={setBusy} setError={setError} refreshed={() => updated(undefined)} startBatch={startBatch} reset={() => action('stage/reset', undefined, false)}/>}
        {!batch?.id && <section className="card results-card">
            <div className="card-head"><div className="section-icon"><ClipboardList size={20}/></div><div><h2>Hasil sesi</h2><p>Konfirmasi nomor yang sudah ditampilkan di panggung.</p></div></div>
            {!shown.length && <Empty title={spinning ? 'Menunggu pengumuman' : 'Belum ada hasil sesi'}>{spinning ? 'Hasil muncul setelah putaran selesai.' : 'Nomor pemenang akan muncul di sini.'}</Empty>}
            {!!shown.length && session && <div className="results-body">
                {stageCanPage && session.page_count > 1 && <div className="actions stage-pagination">
                    <button className="button subtle" disabled={busy || session.page_index === 0} onClick={() => action('stage/page', { session_id: session.session_id, page_index: session.page_index - 1 })}>Sebelumnya</button>
                    <span>Panggung {session.page_index + 1} / {session.page_count}</span>
                    <button className="button subtle" disabled={busy || session.page_index + 1 >= session.page_count} onClick={() => action('draw/sessions/' + session.session_id + '/advance')}>Tampilkan berikutnya</button>
                </div>}
                <div className="table-scroll"><table><thead><tr><th>Nomor undian</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>
                    {shown.slice(page * 12, page * 12 + 12).map(result => <tr key={result.id}>
                        <td className="ticket">{session.replaceable_ids.includes(result.id) && <input type="checkbox" aria-label={'Pilih pengganti untuk ' + result.ticket} checked={select.includes(result.id)} onChange={e => setSelect(e.target.checked ? [...select, result.id] : select.filter(id => id !== result.id))}/>} {result.ticket}</td>
                        <td><span className={'badge ' + result.status}>{statusLabels[result.status]}</span></td>
                        <td>{result.status === 'pending' ? <div className="actions"><button className="button subtle small" disabled={busy} onClick={() => action('draw/sessions/' + session.session_id + '/confirm', { result_ids: [result.id] })}>Konfirmasi</button>
                            <button className="button danger small" disabled={busy} onClick={() => { setReject(result); setReason(''); }}>Tidak hadir / tidak memenuhi syarat</button></div> : result.reason || '—'}</td>
                    </tr>)}
                </tbody></table></div>
                {maxPage > 0 && <div className="pagination"><button className="button subtle" disabled={page === 0} onClick={() => setResultPage(page - 1)}>Sebelumnya</button><span>Daftar {page + 1} / {maxPage + 1}</span><button className="button subtle" disabled={page >= maxPage} onClick={() => setResultPage(page + 1)}>Berikutnya</button></div>}
                <div className="actions result-tools">
                    {!!pending.length && <button className="button primary" disabled={busy} onClick={() => {
                        if (confirm('Konfirmasi ' + pending.length + ' nomor yang sudah ditampilkan?')) action('draw/sessions/' + session.session_id + '/confirm', { result_ids: pending.map(r => r.id) });
                    }}>Konfirmasi semua yang hadir ({pending.length})</button>}
                    {session.status === 'completed' && <>
                        {!!session.replaceable_ids.length && <button className="button primary" disabled={busy} onClick={() => {
                            const ids = select.length ? select : session.replaceable_ids;
                            if (confirm('Undi ' + ids.length + ' pengganti untuk ' + session.prize.name + '?')) start('draw/sessions/' + session.session_id + '/redraw', { result_ids: ids, ...fields(options) });
                        }}>Undi pengganti ({select.length || session.replaceable_ids.length})</button>}
                        <button className="button subtle" disabled={busy} onClick={async () => { if (await action('stage/reset', undefined, false)) { setQuantity('1'); setPrize(''); setOverride(undefined); } }}>Sesi baru / Panggung idle</button>
                    </>}
                </div>
            </div>}
        </section>}
        {reject && session && <Modal title={'Tolak nomor ' + reject.ticket} close={() => !busy && setReject(undefined)}>
            <form className="modal-body" onSubmit={async e => {
                e.preventDefault();
                if (await action('draw/sessions/' + session.session_id + '/reject', { result_ids: [reject.id], reason })) setReject(undefined);
            }}>
                <p>Nomor akan dikecualikan dari undian berikutnya sampai diaktifkan kembali oleh admin.</p>
                <ErrorNotice text={error}/>
                <Field label="Alasan penolakan"><textarea required maxLength={500} value={reason} onChange={e => setReason(e.target.value)} placeholder="Contoh: peserta tidak hadir"/></Field>
                <button className="button danger" disabled={busy}>Tolak hasil</button>
            </form>
        </Modal>}
    </>;
}

