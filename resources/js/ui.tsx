import { useEffect, useRef } from 'react';
import type { ReactNode } from 'react';
import { AlertCircle, ArrowLeft, ArrowRight, Inbox, X } from 'lucide-react';
import type { Page, ResultStatus } from './types';

export const statusLabels: Record<ResultStatus, string> = { pending: 'Menunggu', confirmed: 'Terkonfirmasi', rejected: 'Ditolak' };

export function ErrorNotice({ text }: { text: string }) {
    return text ? <div className="notice error" role="alert"><AlertCircle size={17}/><span>{text}</span></div> : null;
}

export function Empty({ title, children }: { title: string; children?: ReactNode }) {
    return <div className="empty"><span className="empty-icon"><Inbox size={24}/></span><strong>{title}</strong>{children && <p>{children}</p>}</div>;
}

export function Pagination<T>({ data, go }: { data: Page<T> | undefined; go: (page: number) => void }) {
    if (!data || data.last_page < 2) return null;
    return <div className="pagination"><span>Halaman {data.current_page} dari {data.last_page} · {data.total} data</span>
        <button aria-label="Halaman sebelumnya" className="button icon subtle" disabled={data.current_page <= 1} onClick={() => go(data.current_page - 1)}><ArrowLeft size={17}/></button>
        <button aria-label="Halaman berikutnya" className="button icon subtle" disabled={data.current_page >= data.last_page} onClick={() => go(data.current_page + 1)}><ArrowRight size={17}/></button>
    </div>;
}

export function Modal({ title, close, children }: { title: string; close: () => void; children: ReactNode }) {
    const ref = useRef<HTMLDialogElement>(null);
    useEffect(() => { ref.current?.showModal(); }, []);
    return <dialog ref={ref} onCancel={event => { event.preventDefault(); close(); }} aria-label={title}>
        <div className="modal-head"><h2>{title}</h2><button className="button icon subtle" aria-label="Tutup" onClick={close}><X size={18}/></button></div>
        {children}
    </dialog>;
}

export function Field({ label, children, help }: { label: string; children: ReactNode; help?: string }) {
    return <label className="field"><span>{label}{help && <SettingHelp text={help}/>}</span>{children}</label>;
}

export function Switch({ checked, onChange, label, disabled, help }: { checked: boolean; onChange: (value: boolean) => void; label: string; disabled?: boolean; help?: string }) {
    return <label className="switch"><input type="checkbox" checked={checked} disabled={disabled} onChange={e => onChange(e.target.checked)}/><span>{label}{help && <SettingHelp text={help}/>}</span></label>;
}

function SettingHelp({ text }: { text: string }) {
    return <span className="setting-help" tabIndex={0} onClick={e => { e.preventDefault(); e.currentTarget.focus(); }}>
        <span aria-hidden="true">?</span><span className="setting-tooltip" role="tooltip">{text}</span>
    </span>;
}

export function Title({ title, detail, action }: { title: string; detail: string; action?: ReactNode }) {
    return <div className="page-title"><div><h1>{title}</h1><p>{detail}</p></div>{action}</div>;
}
