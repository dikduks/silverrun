import { useCallback, useEffect, useRef, useState } from 'react';
import type { CSSProperties, ReactNode } from 'react';
import { GripVertical, Maximize, Minimize, Volume2, VolumeX } from 'lucide-react';
import gsap from 'gsap';
import confetti from 'canvas-confetti';
import { api, ApiError, banner, branding, message, subscribe } from './api';
import { centeredColumn, digitStop, resultColumns, winnerColumns } from './stage-layout';
import { FittedText } from './fitted-text';
import { ErrorNotice, Field } from './ui';
import type { StageSnapshot } from './types';

export function StageScreen() {
    const preview = new URLSearchParams(location.search).has('preview');
    const [frame, setFrame] = useState<{ stage: StageSnapshot; offset: number }>();
    const [pair, setPair] = useState(false);
    const [failure, setFailure] = useState('');
    const [busy, setBusy] = useState(false);
    const [fullscreen, setFullscreen] = useState(false);
    const [sound, setSound] = useState(false);
    const [realtime, setRealtime] = useState(false);
    const [slow, setSlow] = useState(false);
    const [clock, setClock] = useState(Date.now());
    const audio = useRef<AudioContext | null>(null);
    const lastTick = useRef('');
    const lastCelebration = useRef('');
    const frameRef = useRef(frame);
    const polling = useRef(false);
    const request = useCallback(async () => {
        if (polling.current) return;
        polling.current = true;
        const then = Date.now();
        try {
            const stage = await api<StageSnapshot>('stage/state');
            const current = frameRef.current;
            if (current && current.stage.revision > stage.revision) return;
            const offset = Date.parse(stage.server_time) - (then + Date.now()) / 2;
            const next = { stage, offset: current?.stage.revision === stage.revision ? current.offset : offset };
            frameRef.current = next;
            setFrame(next);
            setPair(false); setSlow(false); setFailure('');
        } catch (error) {
            if (error instanceof ApiError && error.status === 401) {
                setPair(true); setFrame(undefined); frameRef.current = undefined;
            } else {
                setSlow(true);
                if (!frameRef.current) setFailure(message(error));
            }
        } finally { polling.current = false; }
    }, []);

    useEffect(() => {
        if (pair) return;
        request();
        const timer = setInterval(request, slow ? 4500 : realtime ? 1800 : 1200);
        return () => clearInterval(timer);
    }, [request, slow, realtime, pair]);
    const event = frame?.stage.event_id;
    useEffect(() => event ? subscribe(event, request, setRealtime) : undefined, [event, request]);
    useEffect(() => {
        const change = () => setFullscreen(!!document.fullscreenElement);
        document.addEventListener('fullscreenchange', change);
        return () => document.removeEventListener('fullscreenchange', change);
    }, []);

    const stage = frame?.stage;
    const options = stage?.settings;
    const offset = frame?.offset ?? 0;
    const spinAt = stage?.spin_at ? Date.parse(stage.spin_at) - offset : 0;
    const revealAt = stage?.reveal_at ? Date.parse(stage.reveal_at) - offset : 0;
    const phase = stage?.phase === 'countdown' && clock >= spinAt ? 'spinning' : stage?.phase;
    const countdown = Math.max(1, Math.ceil((spinAt - clock) / 1000));
    useEffect(() => {
        if (stage?.phase !== 'countdown' && stage?.phase !== 'spinning' && stage?.phase !== 'batch') return;
        setClock(Date.now());
        const timer = setInterval(() => setClock(Date.now()), stage.phase === 'countdown' || stage.phase === 'batch' ? 100 : 350);
        const sync = setTimeout(request, Math.max(0, revealAt - Date.now() + 80));
        return () => { clearInterval(timer); clearTimeout(sync); };
    }, [stage?.phase, stage?.session_id, revealAt, request]);

    const reduced = !!options?.reduced_effects || matchMedia('(prefers-reduced-motion: reduce)').matches;
    const session = stage?.session_id;
    const page = stage?.page_index ?? 0;
    useEffect(() => {
        if (phase !== 'winner' || !session || lastCelebration.current === String(session)) return;
        lastCelebration.current = String(session);
        const fresh = Math.abs(Date.now() - revealAt) < 4500;
        if (!fresh || reduced || preview || !options?.confetti) return;
        const end = performance.now() + 5800;
        const colors = ['#c6d600', '#ffffff', '#109da5', '#ffd700', '#76eed4'];
        const shoot = () => {
            confetti({ particleCount: 22, spread: 65, startVelocity: 41, angle: 63, origin: { x: 0.1, y: 0.78 }, colors, disableForReducedMotion: true });
            confetti({ particleCount: 22, spread: 65, startVelocity: 41, angle: 117, origin: { x: 0.9, y: 0.78 }, colors, disableForReducedMotion: true });
            if (options.fireworks) confetti({ particleCount: 36, spread: 130, startVelocity: 28, origin: { x: 0.5, y: 0.44 }, colors });
        };
        shoot();
        const interval = setInterval(() => { if (performance.now() < end) shoot(); else clearInterval(interval); }, 950);
        return () => { clearInterval(interval); confetti.reset(); };
    }, [phase, session, revealAt, reduced, options?.confetti, options?.fireworks]);

    useEffect(() => {
        if (phase !== 'winner' || !session || !sound || !options?.sound || Math.abs(Date.now() - revealAt) > 4500) return;
        const key = 'fanfare-' + session;
        if (lastTick.current === key) return;
        lastTick.current = key;
        [392, 523.25, 659.25, 783.99, 1046.5].forEach((note, index) => tone(audio.current, note, index * .105, .35, options.volume / 100 * .12));
    }, [phase, session, revealAt, sound, options?.sound, options?.volume]);

    const tick = useCallback((id: string) => {
        if (!sound || !options?.sound || lastTick.current === id) return;
        lastTick.current = id;
        tone(audio.current, 720, 0, .075, options.volume / 100 * .1);
    }, [sound, options?.sound, options?.volume]);

    async function toggleSound() {
        if (sound) { setSound(false); await audio.current?.suspend(); return; }
        try {
            audio.current ??= new AudioContext();
            await audio.current.resume(); setSound(true);
            tone(audio.current, 550, 0, .13, .08);
        } catch { setSound(false); }
    }
    async function toggleFullscreen() {
        try {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await document.documentElement.requestFullscreen();
        } catch { /* Fullscreen may be disabled by the host browser. */ }
    }

    return <main className={'stage theme-' + (stage?.prize?.theme ?? 'normal') + (fullscreen ? ' is-fullscreen' : '') + (phase === 'winner' ? ' stage-winning' : '')}>
        <div className="stage-lines" aria-hidden="true"/><div className="stage-track" aria-hidden="true"/>
        {pair ? <div className="stage-pair">
            <img src={banner} alt="Banner resmi Polkesma Silver Run 2026"/>
            <h1>Pasangkan panggung</h1><p>Masukkan kode dari konsol operator.</p>
            <form onSubmit={async e => {
                e.preventDefault(); setBusy(true); setFailure('');
                const code = new FormData(e.currentTarget).get('code');
                try { await api('stage/pair', 'POST', { code }); await request(); }
                catch (error) { setFailure(message(error)); } finally { setBusy(false); }
            }}>
                <Field label="Kode panggung"><input name="code" inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{8}" maxLength={8} required/></Field>
                <ErrorNotice text={failure}/><button className="button spin" disabled={busy}>Sambungkan</button>
            </form>
        </div> : <>
            <header className="stage-header">
                <img className="stage-partners" src={branding + 'poltekkes.webp'} alt="Poltekkes Kemenkes Malang dan Ikatan Alumni"/>
                <div className="stage-brand-title">
                    <p>WELCOME <em>RUNNERS!</em></p>
                </div>
            </header>
            <div className={'stage-silver-logo' + (phase === 'idle' ? ' stage-logo-idle' : '')}
                role="img" aria-label="POLKESMA Silver Run 2026"
                style={{ maskImage: 'url(' + branding + 'silverrun-mask.png)' }}/>
            <time className={'stage-date' + (phase === 'idle' || !phase ? '' : ' stage-date-below-logo')}
                dateTime={stage?.event_date ?? '2026-12-05'}>
                {stage?.event_date?.split('-').reverse().join('.') ?? '05.12.2026'}
            </time>
            {phase === 'idle' && <p className="stage-idle-venue">KAMPUS UTAMA - POLTEKKES KEMENKES MALANG</p>}
            <div className="stage-layout">
            <div className="stage-content">
            {!stage && <div className="stage-idle"><h1>LUCKY DRAW</h1><p>{failure || 'Memuat layar panggung…'}</p></div>}
            {(phase === 'countdown' || phase === 'spinning' || (phase === 'batch' && !stage?.batch?.all_revealed)) &&
                <div className="stage-spin-intro" key={stage?.batch?.id ? 'batch-' + stage.batch.id : 'draw-' + session} aria-hidden="true">
                    <strong>LUCKY <em>DRAW</em></strong>
                </div>}
            {phase === 'history' && stage?.history && <section className="stage-history" aria-labelledby="stage-history-title">
                <p className="stage-kicker">Riwayat Pemenang</p>
                <div id="stage-history-title"><FittedText as="h1" className="result-title">{stage.history.category}</FittedText></div>
                <ResultCards entries={stage.history.entries.map(entry => ({ number: entry.ticket, label: entry.prize }))}/>
                <p className="stage-history-meta">{stage.history.total} pemenang{stage.page_count > 1 && ' · Halaman ' + (page + 1) + ' / ' + stage.page_count}</p>
            </section>}
            {phase === 'award' && stage?.award && <section className="stage-history stage-award" aria-labelledby="stage-award-title">
                <p className="stage-kicker">Awarding</p>
                <div id="stage-award-title"><FittedText as="h1" className="result-title">{stage.award.title}</FittedText></div>
                <ResultCards award entries={stage.award.entries.map(entry => ({ number: entry.bib, label: entry.label, name: entry.name }))}/>
                <p className="stage-history-meta">CONGRATULATIONS!{stage.page_count > 1 && ' · Halaman ' + (page + 1) + ' / ' + stage.page_count}</p>
            </section>}
            {phase === 'award' && failure && <p className="stage-action-error" role="alert">{failure}</p>}
            {phase === 'batch' && stage?.batch && <section className="stage-batch" aria-label="Undian beberapa hadiah">
                <p className="stage-kicker">UNDIAN DOORPRIZE</p>
                <div className="batch-stage-grid" style={{ '--batch-columns': Math.min(4, stage.batch.items.length) } as CSSProperties}>
                    {stage.batch.items.map((item, index) => {
                        const start = Date.parse(item.spin_at) - offset;
                        const end = Date.parse(item.reveal_at) - offset;
                        const state = clock < start ? 'waiting' : clock < end && !item.ticket ? 'rolling' : item.ticket ? 'done' : 'revealing';
                        return <div className={'batch-stage-card ' + state} key={item.session_id}>
                            <span className="batch-stage-index">{index + 1} / {stage.batch!.items.length}</span>
                            <FittedText className="batch-stage-prize">{item.prize.name}</FittedText>
                            <div className="batch-stage-number">
                                {state === 'rolling' && item.spin_number
                                    ? <div className="batch-stage-digits" style={{ '--batch-digits': item.spin_number.length } as CSSProperties}>{Array.from(item.spin_number).map((digit, position) =>
                                        <NumberReel key={position} digit={Number(digit)} spinning reduced={reduced} spinAt={start}
                                            stopAt={digitStop(end, options?.animation_mode === 'sequential' ? options.effective_digit_delay ?? 0 : 0, item.spin_number!.length, position, options?.stop_direction === 'right_to_left')}/>)}</div>
                                    : <FittedText as="strong">{item.ticket ?? (state === 'waiting' ? '—' : '…')}</FittedText>}
                            </div>
                            <FittedText className="batch-stage-category">{item.prize.category}</FittedText>
                        </div>;
                    })}
                </div>
                <p className="stage-history-meta">{stage.batch.all_revealed ? 'CONGRATULATIONS!' : 'HASIL TERSUSUN SETELAH SETIAP PUTARAN'}</p>
            </section>}
            {stage?.prize && <div className={'stage-show phase-' + phase}>
                <div className="stage-prize"><FittedText as="p" className="stage-kicker">{stage.prize.category}</FittedText><FittedText as="h1" className="prize-title">{stage.prize.name}</FittedText></div>
                {phase === 'prize' && <strong className="stage-ready">SIAP UNTUK DIUNDI</strong>}
                {phase === 'countdown' && <strong className="stage-countdown" aria-label={'Hitung mundur ' + countdown}>{countdown}</strong>}
                {(phase === 'spinning' || phase === 'winner') && stage.numbers.length > 0 && <WinnerGrid
                    numbers={stage.numbers} spinning={phase === 'spinning'} settings={options!} reduced={reduced}
                    spinAt={spinAt} revealAt={revealAt} stopped={!!stage.stopped} sessionKey={session + '-' + page} tick={tick}/>}
                {phase === 'winner' && <div className="winner-caption"><strong>CONGRATULATIONS!</strong><span>Selamat kepada pemenang{stage.page_count > 1 && ' · Hasil ' + (page + 1) + ' / ' + stage.page_count}</span></div>}
            </div>}
            </div>
            <footer className="stage-footer">
                <div className="stage-sponsor-panel">
                    <p className="stage-sponsor-title">THANK YOU TO OUR SPONSORS :</p>
                    <img className="stage-sponsors" src={branding + 'sponsors-footer.svg?v=2'} alt="Logo sponsor Polkesma Silver Run"/>
                </div>
            </footer>
            </div>
        </>}
        {!pair && !preview && <FloatingStageControls>
            {phase === 'award' && <button className="stage-button stage-idle-button" disabled={busy} onClick={async () => {
                setBusy(true); setFailure('');
                try { await api('stage/award/idle', 'POST'); await request(); }
                catch (error) { setFailure(message(error)); } finally { setBusy(false); }
            }} aria-label="Kembali ke sesi idle" title="Kembali ke sesi idle">Idle</button>}
            <button className="stage-button" onClick={toggleSound} aria-label={sound ? 'Bisukan audio panggung' : 'Aktifkan audio panggung'} title={sound ? 'Bisukan audio' : 'Aktifkan audio'}>{sound ? <Volume2 size={20}/> : <VolumeX size={20}/>}</button>
            <button className="stage-button" onClick={toggleFullscreen} aria-label={fullscreen ? 'Keluar layar penuh' : 'Layar penuh'} title="Layar penuh">{fullscreen ? <Minimize size={20}/> : <Maximize size={20}/>}</button>
        </FloatingStageControls>}
    </main>;
}

function FloatingStageControls({ children }: { children: ReactNode }) {
    const panel = useRef<HTMLDivElement>(null);
    const drag = useRef<{ id: number; x: number; y: number } | null>(null);
    const [position, setPosition] = useState<{ x: number; y: number }>();

    const move = useCallback((x: number, y: number) => {
        const element = panel.current;
        const stage = element?.parentElement;
        if (!element || !stage) return;
        setPosition({
            x: Math.max(0, Math.min(x, stage.clientWidth - element.offsetWidth)),
            y: Math.max(0, Math.min(y, stage.clientHeight - element.offsetHeight)),
        });
    }, []);

    useEffect(() => {
        const stage = panel.current?.parentElement;
        if (!stage) return;
        const observer = new ResizeObserver(() => {
            const element = panel.current;
            if (element?.style.left) move(element.offsetLeft, element.offsetTop);
        });
        observer.observe(stage);
        return () => observer.disconnect();
    }, [move]);

    return <div ref={panel} className="stage-buttons" role="group" aria-label="Kontrol panggung"
        style={position && { left: position.x, top: position.y, right: 'auto' }}>
        <button type="button" className="stage-button stage-grip" aria-label="Geser panel kontrol panggung" title="Geser panel atau gunakan tombol panah"
            onPointerDown={e => {
                const element = panel.current;
                if (!element || !e.isPrimary || e.button !== 0) return;
                drag.current = { id: e.pointerId, x: e.clientX - element.offsetLeft, y: e.clientY - element.offsetTop };
                e.currentTarget.setPointerCapture(e.pointerId);
            }}
            onPointerMove={e => {
                const start = drag.current;
                if (start?.id === e.pointerId) move(e.clientX - start.x, e.clientY - start.y);
            }}
            onLostPointerCapture={() => { drag.current = null; }}
            onKeyDown={e => {
                const element = panel.current;
                const directions: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
                const direction = directions[e.key];
                if (!element || !direction) return;
                e.preventDefault();
                move(element.offsetLeft + direction[0] * 16, element.offsetTop + direction[1] * 16);
            }}><GripVertical size={18}/></button>
        {children}
    </div>;
}

function ResultCards({ entries, award = false }: { entries: { number: string; label: string; name?: string | null }[]; award?: boolean }) {
    const columns = Math.min(resultColumns(entries.length), entries.some(entry => entry.number.length > 16 || entry.label.length > 50 || (entry.name?.length ?? 0) > 30) ? 2 : 3);
    const rows = Math.ceil(entries.length / columns);
    const style = { '--columns': columns, '--rows': rows } as CSSProperties;
    return <ol className={'result-cards' + (entries.length === 1 ? ' single' : '') + (award ? ' award-cards' : '')} style={style}>
        {entries.map((entry, index) => <li key={index} style={{ gridColumn: centeredColumn(index, entries.length, columns) }}>
            <FittedText className="result-label">{entry.label}</FittedText>
            <FittedText as="strong" className="result-number">{entry.number}</FittedText>
            {award && <><FittedText className="award-name">{entry.name || ' '}</FittedText><span className="award-bib-label">BIB</span></>}
        </li>)}
    </ol>;
}

export function WinnerGrid({ numbers, spinning, settings, reduced, spinAt, revealAt, stopped, sessionKey, tick }: {
    numbers: string[]; spinning: boolean; settings: NonNullable<StageSnapshot['settings']>; reduced: boolean; spinAt: number;
    revealAt: number; stopped: boolean; sessionKey: string; tick: (id: string) => void;
}) {
    const digits = Math.max(...numbers.map(number => number.length));
    const columns = winnerColumns(numbers.length, digits);
    const rows = Math.ceil(numbers.length / columns);
    const style = { '--columns': columns, '--rows': rows, '--digits': digits } as CSSProperties;
    const gap = settings.animation_mode === 'sequential' && !stopped ? settings.effective_digit_delay ?? 0 : 0;
    return <div className="winner-grid" style={style} data-testid="winner-grid" aria-label={spinning ? 'Nomor sedang berputar' : 'Nomor pemenang'}>
        {numbers.map((number, row) => <div className="number-reel" style={{ gridColumn: centeredColumn(row, numbers.length, columns) }} key={sessionKey + '-' + row} aria-label={spinning ? undefined : number}>
            {Array.from(number).map((char, index) => <NumberReel key={index} digit={Number(char)} spinning={spinning} reduced={reduced}
                spinAt={spinAt} stopAt={digitStop(revealAt, gap, number.length, index, settings.stop_direction === 'right_to_left')}
                onLock={row === 0 ? () => tick(sessionKey + '-' + (gap ? index : 'all')) : undefined}/>)}
        </div>)}
    </div>;
}

const strip = Array.from({ length: 40 }, (_, i) => i % 10);
export function NumberReel({ digit, spinning, reduced, spinAt, stopAt, onLock }: {
    digit: number; spinning: boolean; reduced: boolean; spinAt: number; stopAt: number; onLock?: () => void;
}) {
    const track = useRef<HTMLDivElement>(null);
    const cell = useRef<HTMLSpanElement>(null);
    const onLockRef = useRef(onLock);
    onLockRef.current = onLock;
    const [locked, setLocked] = useState(!spinning);
    useEffect(() => {
        if (!spinning || !track.current || !cell.current) {
            setLocked(true);
            return;
        }
        const reel = track.current;
        const height = cell.current;
        let tween: gsap.core.Tween | undefined;
        const now = Date.now();
        const elapsed = Math.max(0, (now - spinAt) / 1000);
        const remaining = Math.max(0, (stopAt - now) / 1000);
        function render(position: number) {
            const place = ((position % 10) + 10) % 10;
            gsap.set(reel, { y: -place * height.offsetHeight });
        }
        const model = { position: elapsed * 16 };
        const finalPosition = Math.ceil((model.position + 2) / 10) * 10 + digit;
        let timer: ReturnType<typeof setTimeout> | undefined;
        function settle() {
            render(digit);
            setLocked(true);
            if (remaining > 0) onLockRef.current?.();
        }
        if (remaining <= 0) settle();
        else if (reduced) {
            setLocked(false); render(0); timer = setTimeout(settle, remaining * 1000);
        } else {
            setLocked(false);
            const loopTime = Math.max(0, remaining - .5);
            if (loopTime) {
                tween = gsap.to(model, { position: model.position + loopTime * 19, duration: loopTime, ease: elapsed < .2 ? 'power1.in' : 'none', onUpdate: () => render(model.position) });
            }
            timer = setTimeout(() => {
                tween?.kill();
                tween = gsap.to(model, { position: Math.max(finalPosition, Math.ceil((model.position + 2) / 10) * 10 + digit),
                    duration: Math.min(.5, remaining), ease: 'power3.out', onUpdate: () => render(model.position), onComplete: settle });
            }, loopTime * 1000);
        }
        return () => { clearTimeout(timer); tween?.kill(); };
    }, [spinning, reduced, spinAt, stopAt, digit]);

    return <div className={'digit ' + (!spinning || locked ? 'locked' : 'rolling')} aria-hidden="true">
        {spinning ? <div className="digit-track" ref={track}>{strip.slice(0, 11).map((value, index) => <span ref={index === 0 ? cell : undefined} key={index}>{value}</span>)}</div> : <span>{digit}</span>}
    </div>;
}

function tone(audio: AudioContext | null, frequency: number, delay: number, duration: number, volume: number) {
    if (!audio || audio.state !== 'running' || volume <= 0) return;
    const oscillator = audio.createOscillator();
    const gain = audio.createGain();
    const time = audio.currentTime + delay;
    oscillator.type = 'triangle';
    oscillator.frequency.value = frequency;
    gain.gain.setValueAtTime(Math.max(.0001, volume), time);
    gain.gain.exponentialRampToValueAtTime(.0001, time + duration);
    oscillator.connect(gain).connect(audio.destination);
    oscillator.start(time);
    oscillator.stop(time + duration);
}
