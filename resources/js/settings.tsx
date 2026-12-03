import { useEffect, useState } from 'react';
import { Save } from 'lucide-react';
import { api, message } from './api';
import { ErrorNotice, Field, Switch, Title } from './ui';
import type { Settings } from './types';
import { Accounts, AdminCredentials } from './accounts';

export function SettingsFields({ value, change, advanced = false, defaults = false, advancedOnly = false }: {
    value: Settings; change: (value: Settings) => void; advanced?: boolean; defaults?: boolean; advancedOnly?: boolean;
}) {
    const set = <K extends keyof Settings>(key: K, data: Settings[K]) => change({ ...value, [key]: data });
    return <>
        {defaults && <Field label="Lebar nomor undian"><input type="number" min={1} max={32} value={value.digit_count} onChange={e => set('digit_count', e.target.valueAsNumber || 1)}/><small>Atur sebelum menambahkan peserta pertama.</small></Field>}
        {!advancedOnly && <div className="form-grid">
            <Field label="Digit berhenti"><select value={value.animation_mode} onChange={e => set('animation_mode', e.target.value as Settings['animation_mode'])}><option value="sequential">Satu per satu</option><option value="simultaneous">Bersamaan</option></select></Field>
            <Field label="Tampilan pemenang"><select value={value.reveal_mode} onChange={e => set('reveal_mode', e.target.value as Settings['reveal_mode'])}><option value="together">Bersamaan</option><option value="individual">Bergantian</option></select></Field>
        </div>}
        {advanced && <div className="advanced-fields">
            <div className="form-grid">
                <Field label="Durasi spin (detik)" help="Lama setiap putaran sebelum nomor diumumkan."><input type="number" min={3} max={20} value={value.spin_duration} onChange={e => set('spin_duration', e.target.valueAsNumber || 0)}/></Field>
                <Field label="Jeda digit (detik)" help="Selang antara digit saat digit berhenti satu per satu. Aplikasi menyesuaikan jika durasi spin terlalu pendek."><input type="number" step={0.1} min={0.2} max={2} value={value.digit_delay} onChange={e => set('digit_delay', e.target.valueAsNumber || 0)}/></Field>
                <Field label="Arah berhenti" help="Menentukan sisi yang berhenti lebih dulu saat digit berhenti satu per satu."><select value={value.stop_direction} onChange={e => set('stop_direction', e.target.value as Settings['stop_direction'])}><option value="left_to_right">Kiri ke kanan</option><option value="right_to_left">Kanan ke kiri</option></select></Field>
                <Field label="Volume panggung (%)" help="Tingkat volume efek suara saat audio di layar panggung sudah diaktifkan."><input type="number" min={0} max={100} value={value.volume} onChange={e => set('volume', e.target.valueAsNumber || 0)}/></Field>
                <Field label="Pemenang per halaman" help="Jumlah maksimum nomor pada satu halaman dalam tampilan pemenang bersamaan. Mode berurutan menampilkan semua kartu pada satu layar."><input type="number" min={1} max={20} value={value.page_size} onChange={e => set('page_size', e.target.valueAsNumber || 0)}/></Field>
                <Field label="Jeda halaman (detik)" help="Waktu tunggu sebelum halaman atau nomor berikutnya tampil secara otomatis."><input type="number" min={3} max={60} value={value.page_interval} onChange={e => set('page_interval', e.target.valueAsNumber || 0)}/></Field>
            </div>
            {value.animation_mode === 'sequential' && value.digit_count > 1 && <small>Jeda efektif {Math.max(0, Math.min(value.digit_delay, (value.spin_duration - 1) / (value.digit_count - 1))).toLocaleString('id-ID', { maximumFractionDigits: 2 })} detik.</small>}
            <div className="switch-grid">
                <Switch label="Hitung mundur 3 detik" help="Tampilkan hitung mundur sebelum putaran dimulai." checked={value.countdown} onChange={v => set('countdown', v)}/>
                <Switch label="STOP manual" help="Izinkan operator mempercepat akhir spin pada mode undian biasa." checked={value.manual_stop} onChange={v => set('manual_stop', v)}/>
                <Switch label="Audio panggung" help="Izinkan efek suara setelah audio diaktifkan di layar panggung." checked={value.sound} onChange={v => set('sound', v)}/>
                <Switch label="Confetti" help="Tampilkan konfeti saat pemenang diumumkan dalam undian biasa." checked={value.confetti} onChange={v => set('confetti', v)}/>
                <Switch label="Fireworks digital" help="Tambahkan efek kembang api pada perayaan saat konfeti aktif." checked={value.fireworks} onChange={v => set('fireworks', v)}/>
                <Switch label="Efek lebih ringan" help="Kurangi efek gerakan dan perayaan untuk layar atau perangkat yang membutuhkan animasi lebih ringan." checked={value.reduced_effects} onChange={v => set('reduced_effects', v)}/>
                <Switch label="Halaman otomatis" help="Lanjutkan otomatis ke halaman berikutnya pada tampilan pemenang bersamaan." checked={value.auto_page} onChange={v => set('auto_page', v)}/>
                <Switch label="Nomor bergantian otomatis" help="Pada undian biasa dengan tampilan bergantian, lanjutkan otomatis ke nomor berikutnya." checked={value.auto_advance} onChange={v => set('auto_advance', v)}/>
                {defaults && <Switch label="Izinkan menang lagi di sesi lain" help="Peserta yang sudah dikonfirmasi menang dapat ikut lagi pada sesi berikutnya jika masih memenuhi syarat." checked={value.allow_repeat} onChange={v => set('allow_repeat', v)}/>}
            </div>
        </div>}
    </>;
}

export function SettingsPage({ changed, active, email, emailChanged }: { changed: () => void; active: boolean; email: string; emailChanged: (email: string) => void }) {
    const [settings, set] = useState<Settings>();
    const [error, setError] = useState('');
    const [saved, setSaved] = useState(false);
    const [busy, setBusy] = useState(false);
    useEffect(() => { api<Settings>('settings').then(set).catch(e => setError(message(e))); }, []);
    return <>
        <Title title="Pengaturan" detail="Atur format nomor, animasi panggung, dan kebijakan undian."/>
        <AdminCredentials email={email} changed={emailChanged}/>
        <section className="card manage-form"><div className="card-head"><h2>Default undian</h2></div>
            <ErrorNotice text={error}/>
            {settings && <form onSubmit={async e => {
                e.preventDefault(); setError(''); setSaved(false); setBusy(true);
                try { set(await api('settings', 'PUT', settings)); setSaved(true); changed(); } catch (error) { setError(message(error)); } finally { setBusy(false); }
            }}>
                <fieldset disabled={active || busy}><SettingsFields value={settings} change={value => { set(value); setSaved(false); }} advanced defaults/>
                    <button className="button primary"><Save size={17}/>Simpan pengaturan</button>
                </fieldset>
                {active && <p className="muted">Pengaturan terkunci selama sesi aktif.</p>}
                {saved && <p className="notice success" role="status">Pengaturan tersimpan.</p>}
            </form>}
        </section>
        <Accounts key={email} active={active} ownEmail={email}/>
    </>;
}

