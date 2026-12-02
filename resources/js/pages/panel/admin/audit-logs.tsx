import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { PanelPagination } from '@/components/panel/panel-pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PanelLayout from '@/layouts/panel-layout';
import {
    actionLabel,
    actorLabel,
    auditLogUrl,
    auditTime,
} from '@/lib/audit-log';
import type { AuditRow } from '@/lib/audit-log';

type Filters = Record<'action' | 'actor' | 'from' | 'to', string | null>;
type Page = {
    data: AuditRow[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
type FilterProps = {
    filters: Filters;
    actions: string[];
    actors: { id: number; name: string }[];
    errors?: Partial<Record<keyof Filters | 'page', string>>;
};
const selectStyle =
    'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base aria-invalid:border-danger aria-invalid:bg-danger-soft';

function AuditFilters({ filters, actions, actors, errors }: FilterProps) {
    const [busy, setBusy] = useState(false);
    const [connectionError, setConnectionError] = useState('');
    const active = Object.values(filters).some(Boolean);
    const queryFields = ['action', 'actor', 'from', 'to'] as const;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (busy) return;

        const form = new FormData(event.currentTarget);
        const query: Record<string, string> = {};
        for (const key of queryFields) {
            const value = form.get(key);
            if (typeof value === 'string' && value !== '') query[key] = value;
        }

        setBusy(true);
        setConnectionError('');
        router.get(auditLogUrl, query, {
            preserveState: 'errors',
            onFinish: () => setBusy(false),
            onNetworkError: () => {
                setConnectionError(
                    'Sambungan terputus. Periksa koneksi, lalu coba lagi.',
                );
                return false;
            },
        });
    }

    return (
        <form
            onSubmit={submit}
            className="grid gap-3 rounded-md border border-line bg-surface p-4"
            noValidate
        >
            <fieldset
                disabled={busy}
                className="grid min-w-0 gap-3 sm:grid-cols-2 xl:grid-cols-4"
            >
                <legend className="sr-only">Filter audit log</legend>
                <div className="grid min-w-0 content-start gap-1">
                    <label
                        htmlFor="audit-action"
                        className="text-sm font-semibold"
                    >
                        Aksi
                    </label>
                    <select
                        id="audit-action"
                        name="action"
                        className={selectStyle}
                        defaultValue={filters.action ?? ''}
                        aria-invalid={!!errors?.action}
                        aria-describedby={
                            errors?.action ? 'audit-action-error' : undefined
                        }
                    >
                        <option value="">Semua aksi</option>
                        {actions.map((action) => (
                            <option key={action} value={action}>
                                {actionLabel(action)}
                            </option>
                        ))}
                    </select>
                    {errors?.action && (
                        <p
                            id="audit-action-error"
                            role="alert"
                            className="text-sm text-danger"
                        >
                            {errors.action}
                        </p>
                    )}
                </div>
                <div className="grid min-w-0 content-start gap-1">
                    <label
                        htmlFor="audit-actor"
                        className="text-sm font-semibold"
                    >
                        Pelaku
                    </label>
                    <select
                        id="audit-actor"
                        name="actor"
                        className={selectStyle}
                        defaultValue={filters.actor ?? ''}
                        aria-invalid={!!errors?.actor}
                        aria-describedby={
                            errors?.actor ? 'audit-actor-error' : undefined
                        }
                    >
                        <option value="">Semua pelaku</option>
                        <option value="none">Tanpa akun / form publik</option>
                        {actors.map((actor) => (
                            <option key={actor.id} value={actor.id}>
                                {actor.name} · #{actor.id}
                            </option>
                        ))}
                    </select>
                    {errors?.actor && (
                        <p
                            id="audit-actor-error"
                            role="alert"
                            className="text-sm text-danger"
                        >
                            {errors.actor}
                        </p>
                    )}
                </div>
                {(
                    [
                        ['from', 'Tanggal awal (WIB)'],
                        ['to', 'Tanggal akhir (WIB)'],
                    ] as const
                ).map(([field, label]) => (
                    <div
                        key={field}
                        className="grid min-w-0 content-start gap-1"
                    >
                        <label
                            htmlFor={'audit-' + field}
                            className="text-sm font-semibold"
                        >
                            {label}
                        </label>
                        <Input
                            id={'audit-' + field}
                            name={field}
                            type="date"
                            min="1000-01-01"
                            max="9999-12-31"
                            className="h-11"
                            defaultValue={filters[field] ?? ''}
                            aria-invalid={!!errors?.[field]}
                            aria-describedby={
                                errors?.[field]
                                    ? 'audit-' + field + '-error'
                                    : undefined
                            }
                        />
                        {errors?.[field] && (
                            <p
                                id={'audit-' + field + '-error'}
                                role="alert"
                                className="text-sm text-danger"
                            >
                                {errors[field]}
                            </p>
                        )}
                    </div>
                ))}
            </fieldset>
            {(connectionError || errors?.page) && (
                <p role="alert" className="text-sm text-danger">
                    {connectionError || errors?.page}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button type="submit" size="lg" disabled={busy}>
                    {busy ? 'Memuat…' : 'Terapkan filter'}
                </Button>
                {active && (
                    <Button asChild size="lg" variant="secondary">
                        <Link href={auditLogUrl}>Hapus filter</Link>
                    </Button>
                )}
            </div>
        </form>
    );
}

function AuditLogs({ logs, ...props }: FilterProps & { logs: Page }) {
    const query = new URLSearchParams();
    for (const [name, value] of Object.entries(props.filters)) {
        if (value !== null) query.set(name, value);
    }
    if (logs.current_page > 1) query.set('page', String(logs.current_page));
    const search = query.toString();

    function details(row: AuditRow) {
        return (
            <Button asChild variant="secondary" className="min-h-11 sm:min-h-9">
                <Link
                    href={
                        auditLogUrl +
                        '/' +
                        row.id +
                        (search ? '?' + search : '')
                    }
                    aria-label={`Lihat detail ${actionLabel(row.action)} #${row.id}`}
                >
                    Lihat detail
                </Link>
            </Button>
        );
    }

    return (
        <div className="grid min-w-0 gap-4">
            <AuditFilters key={JSON.stringify(props.filters)} {...props} />
            {logs.data.length === 0 ? (
                <p className="rounded-md border border-line bg-surface p-4 text-sm text-ink-muted">
                    {search
                        ? 'Tidak ada catatan yang cocok. Ubah atau hapus filter untuk melihat catatan lain.'
                        : 'Belum ada aktivitas yang tercatat.'}
                </p>
            ) : (
                <>
                    <ul
                        aria-label="Catatan audit"
                        className="grid gap-2 sm:hidden"
                    >
                        {logs.data.map((row) => (
                            <li
                                key={row.id}
                                className="grid min-w-0 gap-2 rounded-md border border-line bg-surface p-3"
                            >
                                <p className="font-semibold break-words">
                                    {actionLabel(row.action)}
                                </p>
                                <p className="font-mono text-sm text-ink-muted">
                                    {auditTime(row.created_at)}
                                </p>
                                <p className="text-sm break-words">
                                    {actorLabel(row)}
                                </p>
                                {row.subject && (
                                    <p className="text-sm break-words text-ink-muted">
                                        {row.subject.type} #{row.subject.id}
                                    </p>
                                )}
                                <div>{details(row)}</div>
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-x-auto rounded-md border border-line bg-surface sm:block">
                        <table
                            aria-label="Catatan audit"
                            className="w-full text-left text-sm"
                        >
                            <thead className="bg-surface-sunken text-ink-muted">
                                <tr>
                                    {[
                                        'Waktu',
                                        'Aksi',
                                        'Pelaku',
                                        'Objek',
                                        'Detail',
                                    ].map((heading) => (
                                        <th
                                            key={heading}
                                            scope="col"
                                            className="px-3 py-2"
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {logs.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-line"
                                    >
                                        <td className="px-3 py-2 font-mono">
                                            {auditTime(row.created_at)}
                                        </td>
                                        <th
                                            scope="row"
                                            className="max-w-52 px-3 py-2 font-semibold break-words"
                                        >
                                            {actionLabel(row.action)}
                                        </th>
                                        <td className="max-w-48 px-3 py-2 break-words">
                                            {actorLabel(row)}
                                        </td>
                                        <td className="px-3 py-2">
                                            {row.subject
                                                ? `${row.subject.type} #${row.subject.id}`
                                                : '—'}
                                        </td>
                                        <td className="px-3 py-2">
                                            {details(row)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <PanelPagination
                        page={logs}
                        label="Navigasi halaman audit log"
                        busy={false}
                    />
                </>
            )}
        </div>
    );
}

AuditLogs.layout = [PanelLayout, { title: 'Audit log' }];
export default AuditLogs;
