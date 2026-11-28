import { Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import PanelLayout from '@/layouts/panel-layout';
import { formatOvertimeDate } from '@/lib/format-overtime-date';

type Holiday = { id: number; date: string; name: string };
type Action =
    | { kind: 'create' }
    | { kind: 'edit' | 'delete'; holiday: Holiday };

const url = '/panel/admin/holidays';
const weekdays = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];
const inputStyle =
    'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base aria-invalid:border-danger aria-invalid:bg-danger-soft';

function WeeklyRest({ days }: { days: number[] }) {
    const form = useForm({ days });
    const [connectionError, setConnectionError] = useState('');
    const error = Object.values(form.errors)[0] ?? connectionError;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setConnectionError('');
        form.patch(url + '/weekly-rest', {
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
        <form
            onSubmit={submit}
            className="grid gap-3 rounded-md border border-line bg-surface p-4"
        >
            <fieldset
                disabled={form.processing}
                aria-describedby="weekly-rest-help"
            >
                <legend className="font-semibold">
                    Hari istirahat mingguan
                </legend>
                <p
                    id="weekly-rest-help"
                    className="mt-1 text-sm text-ink-muted"
                >
                    Lembur pada hari ini dihitung sebagai lembur hari libur.
                    Perubahan memperbarui pengajuan Menunggu.
                </p>
                <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1">
                    {weekdays.map((label, index) => {
                        const day = index + 1;
                        return (
                            <label
                                key={label}
                                className="flex min-h-11 cursor-pointer items-center gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={form.data.days.includes(day)}
                                    className="size-5 accent-primary"
                                    onChange={(event) => {
                                        form.clearErrors();
                                        form.setData(
                                            'days',
                                            event.target.checked
                                                ? [...form.data.days, day].sort(
                                                      (a, b) => a - b,
                                                  )
                                                : form.data.days.filter(
                                                      (current) =>
                                                          current !== day,
                                                  ),
                                        );
                                    }}
                                />
                                {label}
                            </label>
                        );
                    })}
                </div>
            </fieldset>
            {error && (
                <p role="alert" className="text-sm text-danger">
                    {error}
                </p>
            )}
            <Button
                type="submit"
                variant="secondary"
                size="lg"
                className="justify-self-start"
                disabled={!form.isDirty || form.processing}
            >
                {form.processing ? 'Menyimpan…' : 'Simpan hari istirahat'}
            </Button>
        </form>
    );
}

function HolidayDialog({
    action,
    close,
    restoreFocus,
}: {
    action: Action;
    close: () => void;
    restoreFocus: () => void;
}) {
    const holiday = action.kind === 'create' ? null : action.holiday;
    const deleting = action.kind === 'delete';
    const title = deleting
        ? 'Hapus hari libur'
        : holiday
          ? 'Edit hari libur'
          : 'Tambah hari libur';
    const form = useForm({
        date: holiday?.date ?? '',
        name: holiday?.name ?? '',
    });
    const [connectionError, setConnectionError] = useState('');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        const element = event.currentTarget;
        setConnectionError('');
        const options = {
            preserveScroll: true,
            onSuccess: close,
            onError: () => {
                requestAnimationFrame(() =>
                    element
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                );
            },
            onNetworkError: () => {
                setConnectionError(
                    'Sambungan terputus. Periksa koneksi, lalu coba lagi.',
                );
                return false;
            },
        };
        if (deleting) {
            form.delete(url + '/' + action.holiday.id, options);
        } else if (holiday) {
            form.patch(url + '/' + holiday.id, options);
        } else {
            form.post(url, options);
        }
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => !open && !form.processing && close()}
        >
            <DialogContent
                className="max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-md bg-surface shadow-[var(--shadow-float)] [&>button]:hidden"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    restoreFocus();
                }}
                onEscapeKeyDown={(event) => {
                    if (form.processing) event.preventDefault();
                }}
                onPointerDownOutside={(event) => {
                    if (form.processing) event.preventDefault();
                }}
            >
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription className="break-words">
                    {deleting
                        ? `${action.holiday.name} (${formatOvertimeDate(action.holiday.date)}) akan dihapus dari daftar. SI-LEMBUR akan menghitung ulang jenis hari pengajuan Menunggu pada tanggal ini.`
                        : 'Gunakan satu nama untuk setiap tanggal libur.'}
                </DialogDescription>
                <form
                    onSubmit={submit}
                    noValidate
                    className="grid min-w-0 gap-4"
                >
                    {!deleting && (
                        <fieldset
                            disabled={form.processing}
                            className="grid min-w-0 gap-3"
                        >
                            <legend className="sr-only">Data hari libur</legend>
                            <div className="grid min-w-0 gap-1.5">
                                <label
                                    htmlFor="holiday-date"
                                    className="text-sm font-semibold"
                                >
                                    Tanggal
                                </label>
                                <input
                                    id="holiday-date"
                                    type="date"
                                    min="1000-01-01"
                                    max="9999-12-31"
                                    value={form.data.date}
                                    className={inputStyle}
                                    aria-invalid={!!form.errors.date}
                                    aria-describedby={
                                        form.errors.date
                                            ? 'holiday-date-error'
                                            : undefined
                                    }
                                    onChange={(event) => {
                                        form.setData(
                                            'date',
                                            event.target.value,
                                        );
                                        form.clearErrors('date');
                                    }}
                                />
                                {form.errors.date && (
                                    <p
                                        id="holiday-date-error"
                                        role="alert"
                                        className="text-sm text-danger"
                                    >
                                        {form.errors.date}
                                    </p>
                                )}
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <label
                                    htmlFor="holiday-name"
                                    className="text-sm font-semibold"
                                >
                                    Nama hari libur
                                </label>
                                <input
                                    id="holiday-name"
                                    value={form.data.name}
                                    maxLength={150}
                                    className={inputStyle}
                                    aria-invalid={!!form.errors.name}
                                    aria-describedby={
                                        form.errors.name
                                            ? 'holiday-name-error'
                                            : undefined
                                    }
                                    onChange={(event) => {
                                        form.setData(
                                            'name',
                                            event.target.value,
                                        );
                                        form.clearErrors('name');
                                    }}
                                />
                                {form.errors.name && (
                                    <p
                                        id="holiday-name-error"
                                        role="alert"
                                        className="text-sm text-danger"
                                    >
                                        {form.errors.name}
                                    </p>
                                )}
                            </div>
                        </fieldset>
                    )}
                    {connectionError && (
                        <p role="alert" className="text-sm text-danger">
                            {connectionError}
                        </p>
                    )}
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            size="lg"
                            disabled={form.processing}
                            onClick={close}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            size="lg"
                            variant={deleting ? 'danger' : 'default'}
                            disabled={form.processing}
                        >
                            {form.processing
                                ? deleting
                                    ? 'Menghapus…'
                                    : 'Menyimpan…'
                                : deleting
                                  ? title
                                  : 'Simpan hari libur'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Holidays({
    holidays,
    weeklyRestDays,
}: {
    holidays: Holiday[];
    weeklyRestDays: number[];
}) {
    const [action, setAction] = useState<Action | null>(null);
    const trigger = useRef<HTMLButtonElement>(null);
    const addButton = useRef<HTMLButtonElement>(null);

    function open(next: Action, button: HTMLButtonElement) {
        trigger.current = button;
        setAction(next);
    }

    function actions(holiday: Holiday) {
        return (
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    className="min-h-11 sm:min-h-9"
                    aria-label={`Edit ${holiday.name} (${formatOvertimeDate(holiday.date)})`}
                    onClick={(event) =>
                        open({ kind: 'edit', holiday }, event.currentTarget)
                    }
                >
                    Edit
                </Button>
                <Button
                    type="button"
                    variant="secondary"
                    className="min-h-11 sm:min-h-9"
                    aria-label={`Hapus ${holiday.name} (${formatOvertimeDate(holiday.date)})`}
                    onClick={(event) =>
                        open({ kind: 'delete', holiday }, event.currentTarget)
                    }
                >
                    Hapus
                </Button>
            </div>
        );
    }

    return (
        <div className="grid min-w-0 gap-6">
            <WeeklyRest days={weeklyRestDays} />
            <section
                aria-labelledby="holiday-list"
                className="grid min-w-0 gap-3"
            >
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="holiday-list" className="text-base font-semibold">
                        Tanggal libur
                    </h2>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="lg" variant="secondary">
                            <Link href={url + '/import'}>Impor Excel</Link>
                        </Button>
                        <Button
                            ref={addButton}
                            type="button"
                            size="lg"
                            onClick={(event) =>
                                open({ kind: 'create' }, event.currentTarget)
                            }
                        >
                            Tambah hari libur
                        </Button>
                    </div>
                </div>
                {holidays.length === 0 ? (
                    <p className="rounded-md border border-line bg-surface p-4 text-sm text-ink-muted">
                        Belum ada tanggal libur. Tambahkan satu tanggal atau
                        impor dari Excel.
                    </p>
                ) : (
                    <>
                        <ul
                            aria-label="Tanggal libur"
                            className="grid gap-2 sm:hidden"
                        >
                            {holidays.map((holiday) => (
                                <li
                                    key={holiday.id}
                                    className="grid min-w-0 gap-2 rounded-md border border-line bg-surface p-3"
                                >
                                    <p className="font-semibold break-words">
                                        {holiday.name}
                                    </p>
                                    <time
                                        dateTime={holiday.date}
                                        className="font-mono text-sm text-ink-muted"
                                    >
                                        {formatOvertimeDate(holiday.date)}
                                    </time>
                                    {actions(holiday)}
                                </li>
                            ))}
                        </ul>
                        <div className="hidden rounded-md border border-line bg-surface sm:block">
                            <table
                                aria-label="Tanggal libur"
                                className="w-full table-fixed text-left text-sm"
                            >
                                <thead className="bg-surface-sunken text-ink-muted">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="w-36 px-3 py-2"
                                        >
                                            Tanggal
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Nama hari libur
                                        </th>
                                        <th
                                            scope="col"
                                            className="w-48 px-3 py-2"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {holidays.map((holiday) => (
                                        <tr
                                            key={holiday.id}
                                            className="border-t border-line"
                                        >
                                            <td className="px-3 py-2 font-mono">
                                                <time dateTime={holiday.date}>
                                                    {formatOvertimeDate(
                                                        holiday.date,
                                                    )}
                                                </time>
                                            </td>
                                            <th
                                                scope="row"
                                                className="px-3 py-2 font-semibold break-words"
                                            >
                                                {holiday.name}
                                            </th>
                                            <td className="px-3 py-2">
                                                {actions(holiday)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </section>
            {action && (
                <HolidayDialog
                    action={action}
                    close={() => setAction(null)}
                    restoreFocus={() => {
                        if (trigger.current?.isConnected) {
                            trigger.current.focus();
                        } else {
                            addButton.current?.focus();
                        }
                    }}
                />
            )}
        </div>
    );
}

Holidays.layout = [PanelLayout, { title: 'Kalender libur' }];
export default Holidays;
