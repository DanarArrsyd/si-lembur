import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import PanelLayout from '@/layouts/panel-layout';

type RowAction = 'create' | 'update' | 'unchanged' | 'invalid';
type PreviewRow = {
    row: number;
    nik: string;
    name: string;
    department: string;
    action: RowAction;
    errors: string[];
};
type Preview = {
    token: string;
    totals: Record<RowAction, number>;
    rows: PreviewRow[];
};

const url = '/panel/admin/employees/import';
const actionLabels: Record<RowAction, string> = {
    create: 'Tambah',
    update: 'Perbarui',
    unchanged: 'Tetap',
    invalid: 'Perlu diperbaiki',
};

function ReviewResult({ row }: { row: PreviewRow }) {
    return (
        <div className={row.errors.length > 0 ? 'text-danger' : 'text-ink'}>
            <p className="font-semibold">{actionLabels[row.action]}</p>
            {row.errors.length > 0 && (
                <ul className="mt-1 list-disc space-y-1 pl-5">
                    {row.errors.map((error) => (
                        <li key={error}>{error}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function ImportReview({
    preview,
    uploadPending,
    error,
}: {
    preview: Preview;
    uploadPending: boolean;
    error?: string;
}) {
    const confirm = useForm({ token: preview.token });
    const [networkError, setNetworkError] = useState('');
    const invalid = preview.totals.invalid > 0;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (invalid || uploadPending || confirm.processing) return;
        setNetworkError('');
        confirm.post(url + '/confirm', {
            preserveScroll: true,
            onNetworkError: () => {
                setNetworkError(
                    'Sambungan terputus. Periksa koneksi, lalu coba lagi.',
                );
                return false;
            },
        });
    }

    return (
        <section aria-labelledby="preview-title" className="grid min-w-0 gap-4">
            <h2 id="preview-title" className="text-lg font-semibold text-ink">
                Pratinjau impor
            </h2>
            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {(Object.entries(actionLabels) as [RowAction, string][]).map(
                    ([action, label]) => (
                        <div
                            key={action}
                            className="rounded-md border border-line bg-surface p-3"
                        >
                            <dt className="text-sm text-ink-muted">{label}</dt>
                            <dd className="font-mono text-xl font-semibold tabular-nums">
                                {preview.totals[action]}
                            </dd>
                        </div>
                    ),
                )}
            </dl>
            {invalid && (
                <p className="text-sm text-danger">
                    Perbaiki semua baris yang bermasalah di Excel, lalu unggah
                    kembali.
                </p>
            )}
            <ul aria-label="Baris impor" className="grid gap-2 sm:hidden">
                {preview.rows.map((row) => (
                    <li
                        key={row.row}
                        className="grid min-w-0 gap-2 rounded-md border border-line bg-surface p-3 text-sm"
                    >
                        <p className="font-semibold break-words">
                            {row.name || 'Nama kosong'}
                        </p>
                        <p className="break-words text-ink-muted">
                            Baris {row.row} · NIK {row.nik || '—'} ·{' '}
                            {row.department || 'Departemen kosong'}
                        </p>
                        <ReviewResult row={row} />
                    </li>
                ))}
            </ul>
            <div
                className="hidden max-h-[60vh] overflow-auto rounded-md border border-line bg-surface sm:block"
                tabIndex={0}
                role="region"
                aria-label="Pratinjau baris impor"
            >
                <table
                    aria-label="Baris impor"
                    className="w-full text-left text-sm"
                >
                    <thead className="sticky top-0 bg-surface-sunken">
                        <tr>
                            {[
                                'Baris',
                                'NIK',
                                'Nama',
                                'Departemen',
                                'Hasil',
                            ].map((label) => (
                                <th
                                    key={label}
                                    scope="col"
                                    className="px-3 py-2 font-semibold"
                                >
                                    {label}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {preview.rows.map((row) => (
                            <tr
                                key={row.row}
                                className="border-t border-line align-top"
                            >
                                <th
                                    scope="row"
                                    className="px-3 py-2 font-mono font-normal"
                                >
                                    {row.row}
                                </th>
                                <td className="px-3 py-2 font-mono break-all">
                                    {row.nik || '—'}
                                </td>
                                <td className="max-w-48 px-3 py-2 break-words">
                                    {row.name || '—'}
                                </td>
                                <td className="max-w-40 px-3 py-2 break-words">
                                    {row.department || '—'}
                                </td>
                                <td className="px-3 py-2">
                                    <ReviewResult row={row} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <form onSubmit={submit} className="grid justify-items-start gap-2">
                {(error || confirm.errors.token || networkError) && (
                    <p role="alert" className="text-sm text-danger">
                        {error || confirm.errors.token || networkError}
                    </p>
                )}
                <Button
                    type="submit"
                    size="lg"
                    disabled={invalid || uploadPending || confirm.processing}
                >
                    {confirm.processing ? 'Menyimpan…' : 'Simpan impor'}
                </Button>
            </form>
        </section>
    );
}

function EmployeeImport({
    preview,
    errors,
}: {
    preview: Preview | null;
    errors?: { file?: string; import?: string; token?: string };
}) {
    const upload = useForm({ file: null as File | null });
    const input = useRef<HTMLInputElement>(null);
    const [networkError, setNetworkError] = useState('');
    const fileError = upload.errors.file || errors?.file;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (upload.processing) return;

        setNetworkError('');
        upload.post(url + '/preview', {
            onSuccess: () => {
                upload.reset('file');
                if (input.current) input.current.value = '';
            },
            onError: () => input.current?.focus(),
            onNetworkError: () => {
                setNetworkError(
                    'Sambungan terputus. Periksa koneksi, lalu coba lagi.',
                );
                return false;
            },
        });
    }

    return (
        <div className="grid min-w-0 gap-6">
            <form
                onSubmit={submit}
                noValidate
                className="grid max-w-2xl gap-3 rounded-md border border-line bg-surface p-4"
            >
                <label
                    htmlFor="employee-import-file"
                    className="text-sm font-semibold text-ink"
                >
                    File Excel karyawan
                </label>
                <input
                    ref={input}
                    id="employee-import-file"
                    type="file"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    disabled={upload.processing}
                    className="min-h-11 w-full min-w-0 rounded-sm border border-line-control px-2 py-1.5 text-base file:mr-2 file:rounded-sm file:border-0 file:bg-surface-sunken file:px-2 file:py-1 file:font-semibold file:text-ink"
                    aria-invalid={!!fileError}
                    aria-describedby={
                        fileError
                            ? 'import-format import-file-error'
                            : 'import-format'
                    }
                    onChange={(event) => {
                        upload.setData('file', event.target.files?.[0] ?? null);
                        upload.clearErrors('file');
                    }}
                />
                <p id="import-format" className="text-sm text-ink-muted">
                    Gunakan .xlsx maksimal 2 MB dan 500 baris data. Lembar
                    pertama harus berisi NIK, Nama, dan Departemen. Format NIK
                    sebagai teks agar nol di depan tetap utuh.
                </p>
                {(fileError || networkError) && (
                    <p
                        id="import-file-error"
                        role="alert"
                        className="text-sm text-danger"
                    >
                        {fileError || networkError}
                    </p>
                )}
                {!preview && (errors?.import || errors?.token) && (
                    <p role="alert" className="text-sm text-danger">
                        {errors.import || errors.token}
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        size="lg"
                        variant={preview ? 'secondary' : 'default'}
                        disabled={upload.processing}
                    >
                        {upload.processing ? 'Memeriksa…' : 'Periksa file'}
                    </Button>
                    <Button asChild size="lg" variant="secondary">
                        <Link href="/panel/admin/employees">
                            Kembali ke Karyawan
                        </Link>
                    </Button>
                </div>
            </form>
            {preview && (
                <ImportReview
                    key={preview.token}
                    preview={preview}
                    uploadPending={
                        upload.processing || upload.data.file !== null
                    }
                    error={errors?.import}
                />
            )}
        </div>
    );
}

EmployeeImport.layout = [PanelLayout, { title: 'Impor karyawan' }];

export default EmployeeImport;
