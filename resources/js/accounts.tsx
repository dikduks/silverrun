import { useEffect, useState } from 'react';
import { KeyRound, Pencil, UserPlus } from 'lucide-react';
import { api, message } from './api';
import { ErrorNotice, Field, Modal } from './ui';
import type { Operator } from './types';

type Account = Pick<Operator, 'id' | 'name' | 'email' | 'role'>;
const minimumPasswordLength = 4;

export function AdminCredentials({ email, changed }: { email: string; changed: (email: string) => void }) {
    const [editing, setEditing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [saved, setSaved] = useState(false);
    return <section className="card manage-form">
        <div className="actions accounts-header">
            <div><h2>Akun administrator saya</h2><p className="muted">{email}</p></div>
            <button className="button subtle" onClick={() => { setError(''); setSaved(false); setEditing(true); }}>
                <KeyRound size={17}/>Ubah email dan kata sandi
            </button>
        </div>
        {saved && <p className="notice success" role="status">Perubahan akun tersimpan.</p>}
        {editing && <Modal title="Ubah email dan kata sandi admin" close={() => !busy && setEditing(false)}>
            <form className="modal-body" onSubmit={async event => {
                event.preventDefault(); setBusy(true); setError('');
                try {
                    const updated = await api<{ email: string }>('me/credentials', 'PATCH', Object.fromEntries(new FormData(event.currentTarget)));
                    changed(updated.email); setEditing(false); setSaved(true);
                } catch (error) { setError(message(error)); } finally { setBusy(false); }
            }}>
                <ErrorNotice text={error}/>
                <Field label="Email admin"><input name="email" type="email" autoComplete="username" maxLength={255} defaultValue={email} required/></Field>
                <Field label="Kata sandi saat ini"><input name="current_password" type="password" autoComplete="current-password" required/></Field>
                <Field label="Kata sandi baru (opsional)"><input name="password" type="password" autoComplete="new-password" minLength={minimumPasswordLength} maxLength={72}/></Field>
                <Field label="Ulangi kata sandi baru"><input name="password_confirmation" type="password" autoComplete="new-password" minLength={minimumPasswordLength} maxLength={72}/></Field>
                <p className="muted">Minimal {minimumPasswordLength} karakter untuk kata sandi baru.</p>
                <button className="button primary" disabled={busy}>Simpan perubahan akun</button>
            </form>
        </Modal>}
    </section>;
}

export function Accounts({ active, ownEmail }: { active: boolean; ownEmail: string }) {
    const [accounts, setAccounts] = useState<Account[]>([]);
    const [editor, setEditor] = useState<Account | null>();
    const [version, update] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    useEffect(() => { api<Account[]>('accounts').then(setAccounts).catch(error => setError(message(error))); }, [version]);
    const editingOwnAccount = editor?.email === ownEmail;

    return <section className="card manage-form">
        <div className="actions accounts-header"><h2>Akun panitia</h2><button className="button subtle" disabled={active} onClick={() => { setError(''); setEditor(null); }}><UserPlus size={17}/>Tambah akun</button></div>
        {editor === undefined && <ErrorNotice text={error}/>}
        <div className="table-scroll"><table><thead><tr><th>Nama</th><th>Email</th><th>Role</th><th>Tindakan</th></tr></thead>
            <tbody>{accounts.map(account => <tr key={account.id}><td>{account.name}</td><td>{account.email}</td>
                <td>{account.role === 'admin' ? 'Administrator' : 'Operator'}</td>
                <td><button className="button subtle small" disabled={active} onClick={() => { setError(''); setEditor(account); }}><Pencil size={14}/>Edit</button></td>
            </tr>)}</tbody>
        </table></div>
        {editor !== undefined && <Modal title={editor ? 'Edit akun panitia' : 'Tambah akun panitia'} close={() => !busy && setEditor(undefined)}>
            <form className="modal-body" onSubmit={async event => {
                event.preventDefault(); setBusy(true); setError('');
                const values = Object.fromEntries(new FormData(event.currentTarget));
                try {
                    await api('accounts' + (editor ? '/' + editor.id : ''), editor ? 'PATCH' : 'POST', values);
                    setEditor(undefined); update(value => value + 1);
                } catch (error) { setError(message(error)); } finally { setBusy(false); }
            }}>
                <ErrorNotice text={error}/>
                <Field label="Nama"><input name="name" maxLength={255} defaultValue={editor?.name} required/></Field>
                <Field label="Email"><input name="email" type="email" maxLength={255} defaultValue={editor?.email} readOnly={editingOwnAccount} required/></Field>
                <Field label="Role"><select name="role" defaultValue={editor?.role ?? 'operator'}><option value="operator">Operator</option><option value="admin">Administrator</option></select></Field>
                {editingOwnAccount ? <p className="muted">Buka Akun administrator saya untuk mengubah email atau kata sandi.</p> : <>
                    <Field label={editor ? 'Kata sandi baru (opsional)' : 'Kata sandi'}><input name="password" type="password" autoComplete="new-password" minLength={minimumPasswordLength} maxLength={72} required={!editor}/></Field>
                    <Field label="Ulangi kata sandi"><input name="password_confirmation" type="password" autoComplete="new-password" minLength={minimumPasswordLength} maxLength={72} required={!editor}/></Field>
                </>}
                <button className="button primary" disabled={busy}>Simpan akun</button>
            </form>
        </Modal>}
    </section>;
}
