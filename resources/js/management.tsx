import { useEffect, useRef, useState } from 'react';
import { Ban, Download, FileSpreadsheet, Gift, Monitor, Pencil, Plus, Search, Trash2, Upload } from 'lucide-react';
import { api, apiUrl, message, uuid } from './api';
import type { DrawSession, Exclusion, HistoryRow, Page, Participant, Prize, PrizeType, StageSnapshot } from './types';
import { Empty, ErrorNotice, Field, Modal, Pagination, statusLabels, Switch, Title } from './ui';

function useList<T>(path: string, version: number) {
    const [data, setData] = useState<T>();
    const [error, setError] = useState('');
    useEffect(() => {
        let mounted = true;
        api<T>(path).then(value => { if (mounted) { setData(value); setError(''); } }).catch(e => { if (mounted) setError(message(e)); });
        return () => { mounted = false; };
    }, [path, version]);
    return { data, error };
}

function query(values: Record<string, string | number>) {
    return new URLSearchParams(Object.entries(values).filter(([, value]) => value !== '').map(([key, value]) => [key, String(value)])).toString();
}

export function Participants({ active, changed }: { active: boolean; changed: () => void }) {
    const [view, setView] = useState<'participants' | 'exclusions'>('participants');
    const [version, bump] = useState(0);
    const [page, setPage] = useState(1);
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('');
    const [checked, setChecked] = useState<number[]>([]);
    const [deleting, setDeleting] = useState(false);
    const [deleteError, setDeleteError] = useState('');
    const [dialog, setDialog] = useState<'import' | 'exclusion' | null>(null);
    const [editor, setEditor] = useState<Participant | null>();
    const [toggle, setToggle] = useState<Exclusion>();
    const close = () => { setDialog(null); setEditor(undefined); setToggle(undefined); };
    const refresh = () => { close(); setChecked([]); bump(v => v + 1); changed(); };
    const { data: list, error: listError } = useList<Page<Participant>>('participants?' + query({ page, q: search, filter }), version);
    const { data: exclusions, error: exclusionError } = useList<Page<Exclusion>>('exclusions?' + query({ page: view === 'exclusions' ? page : 1 }), version);
    const pageIds = list?.data.map(p => p.id) ?? [];
    const allPageChecked = pageIds.length > 0 && pageIds.every(id => checked.includes(id));
    async function deleteSelected() {
        if (!checked.length || !confirm('Hapus ' + checked.length + ' nomor undian terpilih? Tindakan ini tidak dapat dibatalkan.')) return;
        setDeleting(true); setDeleteError('');
        try {
            await api('participants/delete', 'POST', { ids: checked });
            if (list && list.data.length === checked.length && page > 1) setPage(page - 1);
            refresh();
        } catch (error) { setDeleteError(message(error)); }
        finally { setDeleting(false); }
    }

    return <>
        <Title title="Data Nomor Undian" detail="Kelola nomor peserta dan daftar pengecualian."
            action={<div className="actions"><a className="button subtle" href={apiUrl('participants/export')}><Download size={17}/>Ekspor</a>
                <button className="button primary" disabled={active} onClick={() => setDialog('import')}><Upload size={17}/>Impor Excel</button></div>}/>
        {active && <p className="notice">Perubahan data terkunci selama sesi aktif.</p>}
        <div className="tabs" aria-label="Data undian">
            <button className={view === 'participants' ? 'current' : ''} onClick={() => { setView('participants'); setPage(1); }}>Peserta</button>
            <button className={view === 'exclusions' ? 'current' : ''} onClick={() => { setView('exclusions'); setPage(1); }}>Pengecualian</button>
        </div>
        <section className="card table-card">
            <div className="table-tools">
                {view === 'participants' ? <>
                    <label className="search"><Search size={17}/><input aria-label="Cari nomor peserta" placeholder="Cari nomor, nama, kategori" value={search} onChange={e => { setSearch(e.target.value); setPage(1); }}/></label>
                    <select aria-label="Filter peserta" value={filter} onChange={e => { setFilter(e.target.value); setPage(1); }}><option value="">Semua status</option><option value="active">Aktif</option><option value="inactive">Nonaktif</option><option value="excluded">Dikecualikan</option></select>
                    <button className="button subtle" disabled={active} onClick={() => setEditor(null)}><Plus size={17}/>Tambah nomor</button>
                    <button className="button danger" disabled={active || deleting || !checked.length} onClick={deleteSelected}><Trash2 size={16}/>Hapus pilihan ({checked.length})</button>
                </> : <h2>Daftar pengecualian</h2>}
                <button className="button subtle" disabled={active} onClick={() => setDialog('exclusion')}><Ban size={16}/>{checked.length ? 'Kecualikan pilihan (' + checked.length + ')' : 'Kecualikan nomor'}</button>
            </div>
            <ErrorNotice text={deleteError || (view === 'participants' ? listError : exclusionError)}/>
            {view === 'participants' && <>
                {list?.data.length ? <div className="table-scroll"><table><thead><tr><th><input type="checkbox" aria-label="Pilih semua nomor pada halaman ini" title="Pilih semua pada halaman ini" disabled={active || deleting} checked={allPageChecked} onChange={e => setChecked(current => e.target.checked ? [...new Set([...current, ...pageIds])] : current.filter(id => !pageIds.includes(id)))}/></th><th>Nomor</th><th>Nama</th><th>Kategori</th><th>Status</th><th>Tindakan</th></tr></thead>
                    <tbody>{list.data.map(p => <tr key={p.id}>
                        <td><input type="checkbox" aria-label={'Pilih ' + p.ticket_number} disabled={active || deleting} checked={checked.includes(p.id)} onChange={e => setChecked(e.target.checked ? [...checked, p.id] : checked.filter(id => id !== p.id))}/></td>
                        <td className="ticket">{p.ticket_number}</td><td>{p.name || '—'}</td><td>{p.category || '—'}</td>
                        <td><span className={'badge ' + (p.excluded ? 'rejected' : p.is_active ? 'confirmed' : 'pending')}>{p.excluded ? 'Dikecualikan' : p.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                        <td><button className="button subtle small" disabled={active} onClick={() => setEditor(p)}><Pencil size={14}/>Edit</button></td>
                    </tr>)}</tbody></table></div> : <Empty title={list ? 'Tidak ada nomor peserta' : 'Memuat peserta…'}>{list && 'Impor Excel atau tambahkan nomor secara manual.'}</Empty>}
                <Pagination data={list} go={setPage}/>
            </>}
            {view === 'exclusions' && <>
                {exclusions?.data.length ? <div className="table-scroll"><table><thead><tr><th>Nomor</th><th>Alasan</th><th>Status</th><th>Tindakan</th></tr></thead>
                    <tbody>{exclusions.data.map(item => <tr key={item.id}><td className="ticket">{item.ticket_number}</td><td>{item.reason}</td>
                        <td><span className={'badge ' + (item.is_active ? 'rejected' : 'confirmed')}>{item.is_active ? 'Dikecualikan' : 'Dipulihkan'}</span></td>
                        <td><button className="button subtle small" disabled={active} onClick={() => setToggle(item)}>{item.is_active ? 'Pulihkan nomor' : 'Kecualikan lagi'}</button></td></tr>)}</tbody>
                </table></div> : <Empty title={exclusions ? 'Belum ada pengecualian' : 'Memuat pengecualian…'}/>}
                <Pagination data={exclusions} go={setPage}/>
            </>}
        </section>
        {dialog === 'import' && <ExcelImport close={close} changed={refresh}/>}
        {dialog === 'exclusion' && <ExclusionEditor checked={checked} close={close} changed={refresh}/>}
        {editor !== undefined && <ParticipantForm value={editor} close={close} changed={refresh}/>}
        {toggle && <ExclusionToggle value={toggle} close={close} changed={refresh}/>}
    </>;
}

function ParticipantForm({ value, close, changed }: { value: Participant | null; close: () => void; changed: () => void }) {
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    return <Modal title={value ? 'Edit nomor undian' : 'Tambah nomor undian'} close={close}>
        <form className="modal-body" onSubmit={async e => {
            e.preventDefault(); setError(''); setBusy(true);
            const form = new FormData(e.currentTarget);
            try { await api('participants' + (value ? '/' + value.id : ''), value ? 'PATCH' : 'POST', {
                ticket_number: form.get('ticket_number'), name: form.get('name'), category: form.get('category'), is_active: form.get('is_active') === 'on',
            }); changed(); } catch (error) { setError(message(error)); } finally { setBusy(false); }
        }}>
            <ErrorNotice text={error}/>
            <Field label="Nomor undian"><input name="ticket_number" inputMode="numeric" pattern="[0-9]+" maxLength={32} defaultValue={value?.ticket_number} required/></Field>
            <Field label="Nama peserta (opsional)"><input name="name" maxLength={255} defaultValue={value?.name ?? ''}/></Field>
            <Field label="Kategori (opsional)"><input name="category" maxLength={255} defaultValue={value?.category ?? ''}/></Field>
            <label className="switch"><input name="is_active" type="checkbox" defaultChecked={value ? !!value.is_active : true}/> Peserta aktif</label>
            <button className="button primary" disabled={busy}>Simpan nomor</button>
        </form>
    </Modal>;
}

interface ImportPreview {
    token: string | null; total: number; valid: number; empty: number; duplicates: number; conflicts: number; invalid: number; numeric_warning: boolean;
    errors: { line: number; message: string }[]; sample: { line: number; original: string; ticket_number: string }[];
}

export function ExcelImport({ close, changed }: { close: () => void; changed: () => void }) {
    const [preview, setPreview] = useState<ImportPreview>();
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    return <Modal title="Impor Excel peserta" close={close}>
        <form className="modal-body" onChange={() => setPreview(undefined)} onSubmit={async e => {
            e.preventDefault(); setBusy(true); setError('');
            const values = new FormData(e.currentTarget);
            for (const [key, value] of [...values.entries()]) if (value === '') values.delete(key);
            try { setPreview(await api('participants/import/preview', 'POST', values)); } catch (error) { setError(message(error)); } finally { setBusy(false); }
        }}>
            <a className="button subtle" href={apiUrl('participants/template')}><Download size={16}/>Unduh template Excel</a>
            <p className="muted">Gunakan sheet pertama, format sel Text untuk nomor, dan ukuran maksimum 10 MB.</p>
            <Field label="Spreadsheet peserta"><input type="file" name="file" accept=".xlsx,.xls,.csv" required/></Field>
            <details className="advanced"><summary>Sesuaikan header kolom</summary>
                <div className="form-grid">{[['nomor_undian', 'Nomor undian'], ['nama_peserta', 'Nama peserta'], ['kategori', 'Kategori'], ['status', 'Status']].map(([key, label]) => <Field key={key} label={label}><input placeholder={key} name={'mapping[' + key + ']'}/></Field>)}</div>
            </details>
            <ErrorNotice text={error}/>
            <button className="button secondary" disabled={busy}><FileSpreadsheet size={17}/>Periksa file</button>
            {preview && <div className="preview-box">
                <strong>{preview.total} baris · {preview.valid} valid · {preview.empty} kosong</strong>
                <p>{preview.duplicates} duplikat · {preview.conflicts} sudah terdaftar · {preview.invalid} bermasalah</p>
                {preview.numeric_warning && <p className="notice">Nomor dari sel numerik dinormalisasi. Periksa nol depan dan presisi berdasarkan data asli.</p>}
                {!!preview.errors.length && <ul className="preview-errors">{preview.errors.map(item => <li key={item.line}>Baris {item.line} · {item.message}</li>)}</ul>}
                {!!preview.sample.length && <div className="table-scroll"><table><thead><tr><th>Baris</th><th>Asli</th><th>Normalisasi</th></tr></thead><tbody>{preview.sample.map(item => <tr key={item.line}><td>{item.line}</td><td>{item.original}</td><td className="ticket">{item.ticket_number}</td></tr>)}</tbody></table></div>}
                <button type="button" disabled={!preview.token || busy} className="button primary" onClick={async () => {
                    setBusy(true); setError('');
                    try { await api('participants/import/commit', 'POST', { token: preview.token }); changed(); } catch (error) { setError(message(error)); } finally { setBusy(false); }
                }}>Impor {preview.valid} nomor</button>
            </div>}
        </form>
    </Modal>;
}

interface ExclusionPreview { token: string | null; matched: number; count: number; already: number; numeric_warning: boolean; sample: string[]; errors: string[]; missing: string[]; duplicates: string[] }

export function ExclusionEditor({ checked, close, changed }: { checked: number[]; close: () => void; changed: () => void }) {
    const [preview, setPreview] = useState<ExclusionPreview>();
    const [reason, setReason] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    return <Modal title="Kecualikan nomor undian" close={close}>
        <div className="modal-body">
            <form onChange={() => setPreview(undefined)} onSubmit={async e => {
                e.preventDefault(); setBusy(true); setError('');
                const values = new FormData(e.currentTarget);
                if (!(values.get('file') as File).size) values.delete('file');
                checked.forEach(id => values.append('participants[]', String(id)));
                try { setPreview(await api('exclusions/preview', 'POST', values)); } catch (error) { setError(message(error)); } finally { setBusy(false); }
            }}>
                {!!checked.length && <p>{checked.length} nomor dipilih dari tabel.</p>}
                <Field label="Nomor atau rentang"><textarea name="input" maxLength={100000} placeholder="0001, 0042, 0100-0150"/></Field>
                <Field label="File pengecualian (opsional, nomor di kolom A)"><input name="file" type="file" accept=".xlsx,.xls,.csv"/></Field>
                <button className="button secondary" disabled={busy}>Periksa nomor</button>
            </form>
            <ErrorNotice text={error}/>
            {preview && <form className="preview-box" onSubmit={async e => {
                e.preventDefault(); setBusy(true); setError('');
                try { await api('exclusions', 'POST', { token: preview.token, reason }); changed(); } catch (error) { setError(message(error)); } finally { setBusy(false); }
            }}>
                <strong>{preview.matched} cocok · {preview.count} akan dikecualikan · {preview.already} sudah dikecualikan</strong>
                {preview.numeric_warning && <p className="notice">Periksa nomor numerik yang dinormalisasi dari spreadsheet.</p>}
                {!!preview.sample.length && <p className="ticket">{preview.sample.join(', ')}</p>}
                {!!preview.duplicates.length && <p>Duplikat dihitung sekali · {preview.duplicates.join(', ')}</p>}
                {!!preview.missing.length && <ErrorNotice text={'Tidak ditemukan: ' + preview.missing.join(', ')}/>}
                {!!preview.errors.length && <ul className="preview-errors">{preview.errors.map((error, index) => <li key={index}>{error}</li>)}</ul>}
                {preview.token && <><Field label="Alasan pengecualian"><textarea required maxLength={500} value={reason} onChange={e => setReason(e.target.value)}/></Field><button className="button primary" disabled={busy}>Terapkan pengecualian</button></>}
            </form>}
        </div>
    </Modal>;
}

function ExclusionToggle({ value, close, changed }: { value: Exclusion; close: () => void; changed: () => void }) {
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    return <Modal title={(value.is_active ? 'Pulihkan ' : 'Kecualikan ') + value.ticket_number} close={close}>
        <form className="modal-body" onSubmit={async e => {
            e.preventDefault(); setBusy(true); setError('');
            try { await api('exclusions/' + value.id, 'PATCH', { reason: new FormData(e.currentTarget).get('reason'), is_active: !value.is_active }); changed(); }
            catch (error) { setError(message(error)); } finally { setBusy(false); }
        }}>
            <ErrorNotice text={error}/><Field label="Alasan perubahan"><textarea name="reason" maxLength={500} required/></Field>
            <button className="button primary" disabled={busy}>Simpan perubahan</button>
        </form>
    </Modal>;
}

export function Prizes({ editable, changed }: { editable: boolean; changed: () => void }) {
    const [view, setView] = useState<'prizes' | 'types'>('prizes');
    const [editor, setEditor] = useState<{ kind: 'prize'; value?: Prize } | { kind: 'type'; value?: PrizeType }>();
    const [version, bump] = useState(0);
    const { data: prizes, error } = useList<Prize[]>('prizes', version);
    const { data: types, error: typesError } = useList<PrizeType[]>('prize-types', version);
    return <>
        <Title title="Doorprize" detail="Kelola kategori, nama hadiah, dan stok yang tersedia." action={editable &&
            <div className="actions"><button className="button subtle" onClick={() => setEditor({ kind: 'type' })}><Plus size={17}/>Kategori</button>
                <button className="button primary" disabled={!types?.length} onClick={() => setEditor({ kind: 'prize' })}><Gift size={17}/>Tambah hadiah</button></div>}/>
        <div className="tabs"><button className={view === 'prizes' ? 'current' : ''} onClick={() => setView('prizes')}>Daftar hadiah</button>
            <button className={view === 'types' ? 'current' : ''} onClick={() => setView('types')}>Kategori</button></div>
        <section className="card table-card"><ErrorNotice text={error || typesError}/>
            {view === 'prizes' && (prizes?.length ? <div className="table-scroll"><table><thead><tr><th>Hadiah</th><th>Kategori</th><th>Unit</th><th>Terpakai</th><th>Reservasi</th><th>Tersedia</th><th>Status</th>{editable && <th>Tindakan</th>}</tr></thead>
                <tbody>{prizes.map(p => <tr key={p.id}><td><strong>{p.name}</strong>{p.sponsor && <small className="table-secondary">{p.sponsor}</small>}</td><td>{p.category}</td>
                    <td>{p.quantity}</td><td>{p.confirmed}</td><td>{p.reserved}</td><td><strong>{p.available}</strong></td><td><span className={'badge ' + (p.is_active && p.category_active ? 'confirmed' : 'pending')}>{p.is_active && p.category_active ? 'Aktif' : 'Nonaktif'}</span></td>
                    {editable && <td><button className="button subtle small" onClick={() => setEditor({ kind: 'prize', value: p })}><Pencil size={14}/>Edit</button></td>}</tr>)}</tbody>
            </table></div> : <Empty title="Belum ada hadiah">{editable && 'Buat kategori lalu tambahkan hadiah.'}</Empty>)}
            {view === 'types' && (types?.length ? <div className="table-scroll"><table><thead><tr><th>Kategori</th><th>Tema panggung</th><th>Status</th>{editable && <th>Tindakan</th>}</tr></thead>
                <tbody>{types.map(type => <tr key={type.id}><td><strong>{type.name}</strong></td><td>{type.animation_theme}</td><td><span className={'badge ' + (type.is_active ? 'confirmed' : 'pending')}>{type.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
                    {editable && <td><button className="button subtle small" onClick={() => setEditor({ kind: 'type', value: type })}><Pencil size={14}/>Edit</button></td>}</tr>)}</tbody></table></div> : <Empty title="Belum ada kategori"/>)}
        </section>
        {editor && <PrizeForm editor={editor} types={types ?? []} close={() => setEditor(undefined)} changed={() => { setEditor(undefined); bump(v => v + 1); changed(); }}/>}
    </>;
}

export function PrizeForm({ editor, types, close, changed }: {
    editor: { kind: 'prize'; value?: Prize } | { kind: 'type'; value?: PrizeType }; types: PrizeType[]; close: () => void; changed: () => void;
}) {
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [active, setActive] = useState(editor.value ? !!editor.value.is_active : true);
    const prize = editor.kind === 'prize';
    return <Modal title={(editor.value ? 'Edit ' : 'Tambah ') + (prize ? 'hadiah' : 'kategori')} close={close}>
        <form className="modal-body" onSubmit={async e => {
            e.preventDefault(); setBusy(true); setError('');
            const input: Record<string, FormDataEntryValue | boolean | number> = Object.fromEntries(new FormData(e.currentTarget));
            input.is_active = active;
            if (prize) { input.quantity = Number(input.quantity); input.sort_order = Number(input.sort_order); input.prize_type_id = Number(input.prize_type_id); }
            try { await api((prize ? 'prizes' : 'prize-types') + (editor.value ? '/' + editor.value.id : ''), editor.value ? 'PATCH' : 'POST', input); changed(); }
            catch (error) { setError(message(error)); } finally { setBusy(false); }
        }}>
            <ErrorNotice text={error}/>
            <Field label={prize ? 'Nama hadiah' : 'Nama kategori'}><input required name="name" maxLength={180} defaultValue={editor.value?.name}/></Field>
            {editor.kind === 'prize' ? <>
                <Field label="Kategori hadiah"><select name="prize_type_id" defaultValue={editor.value?.prize_type_id ?? ''} required><option value="">Pilih kategori</option>{types.map(type => <option value={type.id} key={type.id}>{type.name}{type.is_active ? '' : ' (nonaktif)'}</option>)}</select></Field>
                <div className="form-grid"><Field label="Jumlah unit"><input type="number" name="quantity" min={1} required defaultValue={editor.value?.quantity ?? 1}/></Field>
                    <Field label="Urutan"><input name="sort_order" type="number" min={0} defaultValue={editor.value?.sort_order ?? 0}/></Field></div>
                <Field label="Sponsor (opsional)"><input name="sponsor" maxLength={180} defaultValue={editor.value?.sponsor ?? ''}/></Field>
            </> : <Field label="Tema panggung"><select name="animation_theme" defaultValue={editor.value?.animation_theme ?? 'normal'}><option value="normal">Normal</option><option value="special">Spesial</option><option value="grand">Grand Prize</option></select></Field>}
            <Switch label="Aktif" checked={active} onChange={setActive}/>
            <button className="button primary" disabled={busy}>Simpan {prize ? 'hadiah' : 'kategori'}</button>
        </form>
    </Modal>;
}

export function WinnerHistory({ prizes, active, revision, changed, onRedraw }: {
    prizes: Prize[]; active: boolean; revision: number; changed: () => void; onRedraw: (value: DrawSession) => void;
}) {
    const [filters, setFilters] = useState({ ticket: '', status: '', prize_id: '', session_id: '', category: '' });
    const [page, setPage] = useState(1);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [lastAction, setLastAction] = useState<StageSnapshot>();
    const request = useRef<{ id: number; key: string } | null>(null);
    const { data, error: listError } = useList<Page<HistoryRow>>('draw/history?' + query({ ...filters, page }), revision);
    const { data: categories, error: categoriesError } = useList<{ category: string; total: number }[]>('draw/history/categories', revision);
    const { data: projection, error: projectionError } = useList<StageSnapshot>('stage/state', revision);
    const stage = lastAction && lastAction.revision > (projection?.revision ?? -1) ? lastAction : projection;
    const shown = stage?.phase === 'history' ? stage.history : undefined;
    const filter = (key: keyof typeof filters, value: string) => { setFilters(old => ({ ...old, [key]: value })); setPage(1); };
    async function present(category?: string, pageIndex = 0) {
        setBusy(true); setError('');
        try {
            setLastAction(category ? await api<StageSnapshot>('stage/history', 'POST', { category, page_index: pageIndex })
                : await api<StageSnapshot>('stage/reset', 'POST'));
            changed();
        } catch (error) { setError(message(error)); } finally { setBusy(false); }
    }
    async function redraw(entry: HistoryRow) {
        if (!confirm('Undi pengganti untuk nomor ' + entry.ticket + '?')) return;
        if (request.current?.id !== entry.id) request.current = { id: entry.id, key: uuid() };
        setBusy(true); setError('');
        try { onRedraw(await api('draw/sessions/' + entry.session_id + '/redraw', 'POST', { result_ids: [entry.id], idempotency_key: request.current.key })); request.current = null; }
        catch (error) { setError(message(error)); } finally { setBusy(false); }
    }
    return <>
        <Title title="Riwayat Pemenang" detail="Periksa hasil, penolakan, dan penggantian dari seluruh sesi."
            action={<a className="button primary" href={apiUrl('draw/export?' + query(filters))}><Download size={17}/>Ekspor Excel</a>}/>
        <section className="card project-history">
            <div className="card-head"><div className="section-icon"><Monitor size={20}/></div><div><h2>Tayangkan riwayat pemenang</h2><p>Panggung menampilkan nomor undian dan hadiah pemenang terkonfirmasi dari kategori yang dipilih.</p></div></div>
            <div className="actions">
                <select aria-label="Kategori pemenang" value={filters.category} onChange={e => filter('category', e.target.value)}>
                    <option value="">{categories?.length ? 'Semua kategori' : 'Belum ada kategori dengan pemenang'}</option>
                    {categories?.map(group => <option key={group.category} value={group.category}>{group.category} ({group.total})</option>)}
                </select>
                <button className="button primary" disabled={active || busy || !filters.category} onClick={() => present(filters.category)}>
                    <Monitor size={17}/>Tampilkan ke panggung
                </button>
            </div>
            {active && <p className="muted">Selesaikan sesi undian aktif sebelum menayangkan riwayat.</p>}
            {shown && stage && <div className="actions project-history-live" aria-live="polite">
                <strong>{shown.category} · Halaman {stage.page_index + 1} dari {stage.page_count}</strong>
                {stage.page_count > 1 && <>
                    <button className="button subtle" disabled={busy || active || stage.page_index === 0} onClick={() => present(shown.category, stage.page_index - 1)}>Halaman sebelumnya</button>
                    <button className="button subtle" disabled={busy || active || stage.page_index + 1 >= stage.page_count} onClick={() => present(shown.category, stage.page_index + 1)}>Halaman berikutnya</button>
                </>}
                <button className="button subtle" disabled={busy || active} onClick={() => present()}>Akhiri tayangan</button>
            </div>}
            <ErrorNotice text={error || categoriesError || projectionError}/>
        </section>
        <section className="card table-card">
            <div className="table-tools">
                <label className="search"><Search size={17}/><input aria-label="Nomor undian" placeholder="Cari nomor undian" value={filters.ticket} inputMode="numeric" onChange={e => filter('ticket', e.target.value.replace(/\D/g, '').slice(0, 32))}/></label>
                <select aria-label="Filter hadiah" value={filters.prize_id} onChange={e => filter('prize_id', e.target.value)}><option value="">Semua hadiah</option>{prizes.map(p => <option key={p.id} value={p.id}>{p.name}</option>)}</select>
                <select aria-label="Filter hasil" value={filters.status} onChange={e => filter('status', e.target.value)}><option value="">Semua status</option>{Object.entries(statusLabels).map(([key, label]) => <option key={key} value={key}>{label}</option>)}</select>
                <input className="session-search" aria-label="Filter sesi" placeholder="Nomor sesi" type="number" min={1} value={filters.session_id} onChange={e => filter('session_id', e.target.value)}/>
            </div>
            <ErrorNotice text={listError}/>
            {data?.data.length ? <div className="table-scroll"><table><thead><tr><th>Waktu (WIB)</th><th>Sesi</th><th>Hadiah</th><th>Nomor</th><th>Status</th><th>Operator</th><th>Keterangan</th></tr></thead>
                <tbody>{data.data.map(row => <tr key={row.id}><td>{row.date}</td><td>#{row.session_id}</td><td><strong>{row.prize}</strong><small className="table-secondary">{row.category}</small></td>
                    <td className="ticket">{row.ticket ?? '—'}</td><td><span className={'badge ' + row.status}>{statusLabels[row.status]}</span></td><td>{row.operator}</td>
                    <td>{row.reason && <p>{row.reason}</p>}{row.replacement_for_result_id && <p>Mengganti hasil #{row.replacement_for_result_id}</p>}
                        {row.replaceable && <button className="button subtle small" disabled={active || busy} onClick={() => redraw(row)}>Undi pengganti</button>}
                        {!row.reason && !row.replacement_for_result_id && !row.replaceable && '—'}</td></tr>)}</tbody>
            </table></div> : <Empty title={data ? 'Tidak ada hasil undian' : 'Memuat riwayat…'}/>}
            <Pagination data={data} go={setPage}/>
        </section>
    </>;
}
