import { useEffect, useState } from 'react';
import { Monitor, Pencil, Plus, Trash2 } from 'lucide-react';
import { api, message } from './api';
import { Empty, ErrorNotice, Field, Modal, Title } from './ui';
import type { StageSnapshot } from './types';

interface Award { id: number; title: string; entries: { label: string; bib: string; name?: string | null }[] }

export function Awards({ active, revision, changed }: { active: boolean; revision: number; changed: () => void }) {
    const [awards, setAwards] = useState<Award[]>([]);
    const [editor, setEditor] = useState<Omit<Award, 'id'> & { id?: number }>();
    const [stage, setStage] = useState<StageSnapshot>();
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [version, setVersion] = useState(0);
    useEffect(() => {
        let live = true;
        Promise.all([api<Award[]>('awards'), api<StageSnapshot>('stage/state')])
            .then(([list, snapshot]) => { if (live) { setAwards(list); setStage(snapshot); } })
            .catch(error => { if (live) setError(message(error)); });
        return () => { live = false; };
    }, [revision, version]);

    async function present(id?: number, page = 0) {
        setBusy(true); setError('');
        try {
            setStage(id ? await api('awards/' + id + '/present', 'POST', { page_index: page }) : await api('stage/reset', 'POST'));
            changed();
        } catch (error) { setError(message(error)); } finally { setBusy(false); }
    }
    const showing = stage?.phase === 'award' ? stage.award : undefined;
    return <>
        <Title title="Awarding" detail="Masukkan penghargaan, nama, dan nomor BIB penerima untuk ditayangkan di panggung."
            action={<button className="button primary" disabled={active || busy} onClick={() => { setError(''); setEditor({ title: '', entries: [{ label: '', name: '', bib: '' }] }); }}><Plus size={17}/>Tambah awarding</button>}/>
        {!editor && <ErrorNotice text={error}/>}
        {active && <p className="notice">Selesaikan sesi undian aktif sebelum mengubah atau menayangkan awarding.</p>}
        {showing && stage && <section className="card project-history"><div className="actions">
            <strong>Sedang tayang · {showing.title} · Halaman {stage.page_index + 1} / {stage.page_count}</strong>
            {stage.page_count > 1 && <>
                <button className="button subtle" disabled={active || busy || stage.page_index === 0} onClick={() => present(showing.id, stage.page_index - 1)}>Halaman sebelumnya</button>
                <button className="button subtle" disabled={active || busy || stage.page_index + 1 === stage.page_count} onClick={() => present(showing.id, stage.page_index + 1)}>Halaman berikutnya</button>
            </>}
            <button className="button primary" disabled={active || busy} onClick={() => present()}>Kembali ke sesi idle</button>
        </div></section>}
        <section className="card table-card">
            {awards.length ? <div className="table-scroll"><table><thead><tr><th>Jenis awarding</th><th>Penerima</th><th>Tindakan</th></tr></thead>
                <tbody>{awards.map(award => <tr key={award.id}>
                    <td><strong>{award.title}</strong></td>
                    <td>{award.entries.map((entry, index) => <p key={index}>{entry.label}{entry.name && ' · ' + entry.name} · BIB <strong className="ticket">{entry.bib}</strong></p>)}</td>
                    <td><div className="actions">
                        <button className="button primary" disabled={active || busy} onClick={() => present(award.id)}><Monitor size={16}/>Tampilkan ke panggung</button>
                        <button className="button subtle" disabled={active || busy} onClick={() => { setError(''); setEditor({ ...award, entries: award.entries.map(entry => ({ ...entry })) }); }}><Pencil size={16}/>Edit</button>
                    </div></td>
                </tr>)}</tbody></table></div> : <Empty title="Belum ada awarding">Tambahkan Juara Putra, Juara Putri, Best Performance, atau penghargaan lainnya.</Empty>}
        </section>
        {editor && <Modal title={editor.id ? 'Edit awarding' : 'Tambah awarding'} close={() => !busy && setEditor(undefined)}>
            <form className="modal-body" onSubmit={async event => {
                event.preventDefault(); setBusy(true); setError('');
                try {
                    await api('awards' + (editor.id ? '/' + editor.id : ''), editor.id ? 'PATCH' : 'POST', { title: editor.title, entries: editor.entries });
                    setEditor(undefined); setVersion(value => value + 1);
                } catch (error) { setError(message(error)); } finally { setBusy(false); }
            }}>
                <ErrorNotice text={error}/>
                <Field label="Jenis awarding"><input required maxLength={180} value={editor.title} placeholder="Contoh: Juara Putra" onChange={event => setEditor({ ...editor, title: event.target.value })}/></Field>
                {editor.entries.map((entry, index) => <div className="award-entry-form" key={index}>
                    <Field label="Penghargaan / peringkat"><input required maxLength={100} placeholder="Contoh: Juara 1" value={entry.label}
                        onChange={event => setEditor({ ...editor, entries: editor.entries.map((row, i) => i === index ? { ...row, label: event.target.value } : row) })}/></Field>
                    <Field label="Nama penerima"><input maxLength={120} placeholder="Contoh: Andi Pratama" value={entry.name ?? ''}
                        onChange={event => setEditor({ ...editor, entries: editor.entries.map((row, i) => i === index ? { ...row, name: event.target.value } : row) })}/></Field>
                    <Field label="Nomor BIB"><input required inputMode="numeric" pattern="[0-9]{1,32}" maxLength={32} placeholder="Contoh: 0042" value={entry.bib}
                        onChange={event => setEditor({ ...editor, entries: editor.entries.map((row, i) => i === index ? { ...row, bib: event.target.value } : row) })}/></Field>
                    <button type="button" className="button icon danger" aria-label={'Hapus penerima ' + (index + 1)} disabled={editor.entries.length === 1 || busy}
                        onClick={() => setEditor({ ...editor, entries: editor.entries.filter((_, i) => i !== index) })}><Trash2 size={16}/></button>
                </div>)}
                <div className="actions"><button type="button" className="button subtle" disabled={editor.entries.length >= 100 || busy}
                    onClick={() => setEditor({ ...editor, entries: [...editor.entries, { label: '', name: '', bib: '' }] })}><Plus size={16}/>Tambah penerima</button>
                    <button className="button primary" disabled={busy}>Simpan awarding</button></div>
            </form>
        </Modal>}
    </>;
}
