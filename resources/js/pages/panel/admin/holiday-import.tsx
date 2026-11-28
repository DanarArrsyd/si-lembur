import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import PanelLayout from '@/layouts/panel-layout';

type RowAction = 'create' | 'update' | 'unchanged' | 'invalid';
type Preview = {
    token: string;
    totals: Record<RowAction, number>;
    rows: {
        row: number;
        date: string | null;
        name: string;
        action: RowAction;
        errors: string[];
    }[];
};
const calendarUrl = '/panel/admin/holidays';
const labels: Record<RowAction, string> = {
    create: 'Tambah',
    update: 'Perbarui',
    unchanged: 'Tetap',
    invalid: 'Perlu diperbaiki',
};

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
    const [connectionError, setConnectionError] = useState('');
    const blocked =
        preview.totals.invalid > 0 || uploadPending || confirm.processing;
    const feedback = error || confirm.errors.token || connectionError;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (blocked) return;

        setConnectionError('');
        confirm.post(calendarUrl + '/import/confirm', {
            preserveScroll: true,
            onNetworkError: () => {
                setConnectionError(
                    'Sambungan terputus. Periksa koneksi, lalu coba lagi.',
                );
                return false;
            },
        });
    }

    return (
        <section
            aria-labelledby="import-review-title"
            className="grid min-w-0 gap-4"
        >
            <h2 id="import-review-title" className="font-semibold">
                Pratinjau impor
            </h2>
            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {(Object.keys(labels) as RowAction[]).map((action) => (
                    <div
                        key={action}
                        className="rounded-md border border-line bg-surface p-3"
                    >
                        <dt className="text-sm text-ink-muted">
                            {labels[action]}
                        </dt>
                        <dd className="font-mono text-lg font-semibold">
                            {preview.totals[action]}
                        </dd>
                    </div>
                ))}
            </dl>
            {preview.totals.invalid > 0 && (
                <p className="text-sm text-danger">
                    Perbaiki baris yang bermasalah di Excel, lalu unggah
                    kembali.
                </p>
            )}
            <ul aria-label="Baris impor" className="grid gap-2">
                {preview.rows.map((row) => (
                    <li
                        key={row.row}
                        className="grid min-w-0 gap-1 rounded-md border border-line bg-surface p-3 text-sm sm:grid-cols-[8rem_minmax(0,1fr)_minmax(10rem,1fr)] sm:gap-3"
                    >
                        <p className="text-ink-muted">
                            Baris <span className="font-mono">{row.row}</span>
                        </p>
                        <div className="min-w-0">
                            <p className="font-semibold break-words">
                                {row.name || 'Nama kosong'}
                            </p>
                            {row.date && (
                                <time
                                    dateTime={row.date}
                                    className="font-mono text-ink-muted"
                                >
                                    {row.date}
                                </time>
                            )}
                        </div>
                        <div
                            className={
                                row.errors.length ? 'text-danger' : 'text-ink'
                            }
                        >
                            <p className="font-semibold">
                                {labels[row.action]}
                            </p>
                            {row.errors.length > 0 && (
                                <ul className="list-disc space-y-1 pl-5">
                                    {row.errors.map((message) => (
                                        <li key={message}>{message}</li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    </li>
                ))}
            </ul>
            <form onSubmit={submit} className="grid justify-items-start gap-2">
                {feedback && (
                    <p role="alert" className="text-sm text-danger">
                        {feedback}
                    </p>
                )}
                <Button type="submit" size="lg" disabled={blocked}>
                    {confirm.processing ? 'Menyimpan…' : 'Simpan impor'}
                </Button>
            </form>
        </section>
    );
}

function HolidayImport({
    preview,
    errors,
}: {
    preview: Preview | null;
    errors?: { file?: string; import?: string; token?: string };
}) {
    const upload = useForm({ file: null as File | null });
    const input = useRef<HTMLInputElement>(null);
    const [connectionError, setConnectionError] = useState('');
    const fileError = upload.errors.file || errors?.file;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (upload.processing) return;

        setConnectionError('');
        upload.post(calendarUrl + '/import/preview', {
            onSuccess: () => {
                upload.reset('file');
                if (input.current) input.current.value = '';
            },
            onError: () => input.current?.focus(),
            onNetworkError: () => {
                setConnectionError(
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
                    htmlFor="holiday-import-file"
                    className="text-sm font-semibold"
                >
                    File Excel kalender libur
                </label>
                <input
                    ref={input}
                    id="holiday-import-file"
                    type="file"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    disabled={upload.processing}
                    className="min-h-11 w-full min-w-0 rounded-sm border border-line-control px-2 py-1.5 text-base file:mr-2 file:rounded-sm file:border-0 file:bg-surface-sunken file:px-2 file:py-1 file:font-semibold file:text-ink aria-invalid:border-danger"
                    aria-invalid={!!fileError}
                    aria-describedby={
                        fileError
                            ? 'holiday-import-help holiday-import-error'
                            : 'holiday-import-help'
                    }
                    onChange={(event) => {
                        upload.setData('file', event.target.files?.[0] ?? null);
                        upload.clearErrors('file');
                    }}
                />
                <p id="holiday-import-help" className="text-sm text-ink-muted">
                    Gunakan .xlsx maksimal 2 MB dan 500 baris data. Tulis
                    Tanggal dan Nama pada baris pertama lembar pertama. Gunakan
                    tanggal Excel atau format YYYY-MM-DD.
                </p>
                {(fileError || connectionError) && (
                    <p
                        id="holiday-import-error"
                        role="alert"
                        className="text-sm text-danger"
                    >
                        {fileError || connectionError}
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
                        <Link href={calendarUrl}>
                            Kembali ke Kalender libur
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

HolidayImport.layout = [PanelLayout, { title: 'Impor kalender libur' }];
export default HolidayImport;
