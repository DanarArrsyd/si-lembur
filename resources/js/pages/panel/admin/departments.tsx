import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, MouseEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import PanelLayout from '@/layouts/panel-layout';

type Department = {
    id: number;
    code: string;
    name: string;
    is_active: boolean;
    active_employees_count: number;
    active_supervisors_count: number;
};

type Action =
    | { kind: 'create' }
    | { kind: 'edit' | 'status'; department: Department };

const url = '/panel/admin/departments';
const inputStyle =
    'h-11 w-full rounded-sm border border-line-control bg-surface px-3 text-base focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary aria-invalid:border-danger aria-invalid:bg-danger-soft';

function DepartmentDialog({
    action,
    close,
    restoreFocus,
}: {
    action: Action;
    close: () => void;
    restoreFocus: () => void;
}) {
    const department = action.kind === 'create' ? null : action.department;
    const changingStatus = action.kind === 'status';
    const deactivating = changingStatus && department?.is_active;
    const form = useForm({
        code: department?.code ?? '',
        name: department?.name ?? '',
        is_active: !department?.is_active,
    });
    const [connectionError, setConnectionError] = useState('');
    const title = changingStatus
        ? deactivating
            ? 'Nonaktifkan departemen'
            : 'Aktifkan departemen'
        : department
          ? 'Edit departemen'
          : 'Tambah departemen';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;

        const dialogForm = event.currentTarget;
        setConnectionError('');
        const options = {
            preserveScroll: true,
            onSuccess: close,
            onError: () => {
                requestAnimationFrame(() =>
                    dialogForm
                        .querySelector<HTMLElement>('[aria-invalid="true"]')
                        ?.focus(),
                );
            },
            onNetworkError: () => {
                setConnectionError(
                    'Sambungan terputus. Periksa koneksi lalu coba lagi.',
                );
                return false;
            },
        };
        if (department) {
            form.patch(
                url + '/' + department.id + (changingStatus ? '/status' : ''),
                options,
            );
        } else {
            form.post(url, options);
        }
    }

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) close();
            }}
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
                    {deactivating
                        ? department?.name +
                          ' akan hilang dari pilihan input lembur. Riwayatnya tetap tersimpan.'
                        : changingStatus
                          ? department?.name +
                            ' akan tersedia lagi di pilihan input lembur.'
                          : 'Kode departemen harus unik.'}
                </DialogDescription>
                <form
                    onSubmit={submit}
                    noValidate
                    className="grid min-w-0 gap-4"
                >
                    {changingStatus ? (
                        <div className="grid gap-1 text-sm text-ink-muted">
                            <p>
                                {department?.active_employees_count} karyawan
                                aktif · {department?.active_supervisors_count}{' '}
                                Supervisor aktif
                            </p>
                            {form.errors.is_active && (
                                <p role="alert" className="text-danger">
                                    {form.errors.is_active}
                                </p>
                            )}
                        </div>
                    ) : (
                        <fieldset
                            disabled={form.processing}
                            className="grid min-w-0 gap-4"
                        >
                            <legend className="sr-only">Data departemen</legend>
                            <div className="grid min-w-0 gap-1.5">
                                <label
                                    htmlFor="department-code"
                                    className="text-sm font-semibold"
                                >
                                    Kode departemen
                                </label>
                                <input
                                    id="department-code"
                                    value={form.data.code}
                                    maxLength={20}
                                    autoCapitalize="characters"
                                    autoComplete="off"
                                    aria-invalid={!!form.errors.code}
                                    aria-describedby={
                                        form.errors.code
                                            ? 'department-code-error'
                                            : undefined
                                    }
                                    className={inputStyle}
                                    onChange={(event) => {
                                        form.setData(
                                            'code',
                                            event.target.value,
                                        );
                                        form.clearErrors('code');
                                    }}
                                />
                                {form.errors.code && (
                                    <p
                                        id="department-code-error"
                                        role="alert"
                                        className="text-sm text-danger"
                                    >
                                        {form.errors.code}
                                    </p>
                                )}
                            </div>
                            <div className="grid min-w-0 gap-1.5">
                                <label
                                    htmlFor="department-name"
                                    className="text-sm font-semibold"
                                >
                                    Nama departemen
                                </label>
                                <input
                                    id="department-name"
                                    value={form.data.name}
                                    maxLength={100}
                                    autoComplete="off"
                                    aria-invalid={!!form.errors.name}
                                    aria-describedby={
                                        form.errors.name
                                            ? 'department-name-error'
                                            : undefined
                                    }
                                    className={inputStyle}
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
                                        id="department-name-error"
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
                            variant={deactivating ? 'danger' : 'default'}
                            size="lg"
                            disabled={form.processing}
                        >
                            {form.processing
                                ? 'Menyimpan…'
                                : changingStatus
                                  ? deactivating
                                      ? 'Nonaktifkan'
                                      : 'Aktifkan'
                                  : 'Simpan'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DepartmentStatus({ active }: { active: boolean }) {
    return (
        <span
            className={
                active
                    ? 'inline-flex rounded-full bg-success-soft px-2.5 py-0.5 text-xs font-semibold text-success'
                    : 'inline-flex rounded-full bg-surface-sunken px-2.5 py-0.5 text-xs font-semibold text-ink-muted'
            }
        >
            {active ? 'Aktif' : 'Nonaktif'}
        </span>
    );
}

function Departments({ departments }: { departments: Department[] }) {
    const [action, setAction] = useState<Action | null>(null);
    const trigger = useRef<HTMLButtonElement | null>(null);
    const add = useRef<HTMLButtonElement | null>(null);

    function open(event: MouseEvent<HTMLButtonElement>, next: Action) {
        trigger.current = event.currentTarget;
        setAction(next);
    }

    function actions(department: Department) {
        const label = department.is_active ? 'Nonaktifkan' : 'Aktifkan';
        return (
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    size="lg"
                    aria-label={'Edit ' + department.name}
                    onClick={(event) =>
                        open(event, { kind: 'edit', department })
                    }
                >
                    Edit
                </Button>
                <Button
                    type="button"
                    variant={department.is_active ? 'danger' : 'secondary'}
                    size="lg"
                    aria-label={label + ' ' + department.name}
                    onClick={(event) =>
                        open(event, { kind: 'status', department })
                    }
                >
                    {label}
                </Button>
            </div>
        );
    }

    return (
        <section aria-label="Daftar departemen" className="grid min-w-0 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-ink-muted">
                    {departments.length} departemen
                </p>
                <Button
                    ref={add}
                    size="lg"
                    type="button"
                    onClick={(event) => open(event, { kind: 'create' })}
                >
                    Tambah departemen
                </Button>
            </div>

            {departments.length === 0 ? (
                <p className="rounded-md border border-line bg-surface p-4 text-sm text-ink-muted">
                    Belum ada departemen. Tambah departemen untuk mulai
                    mengelola karyawan.
                </p>
            ) : (
                <>
                    <ul
                        aria-label="Departemen"
                        className="grid min-w-0 gap-3 sm:hidden"
                    >
                        {departments.map((department) => (
                            <li
                                key={department.id}
                                className="grid min-w-0 gap-3 rounded-md border border-line bg-surface p-4"
                            >
                                <div className="flex min-w-0 flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words text-ink">
                                            {department.name}
                                        </p>
                                        <p className="font-mono text-sm break-all text-ink-muted">
                                            {department.code}
                                        </p>
                                    </div>
                                    <DepartmentStatus
                                        active={department.is_active}
                                    />
                                </div>
                                <p className="text-sm text-ink-muted">
                                    {department.active_employees_count} karyawan
                                    aktif ·{' '}
                                    {department.active_supervisors_count}{' '}
                                    Supervisor aktif
                                </p>
                                {actions(department)}
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-auto rounded-md border border-line bg-surface sm:block">
                        <table
                            aria-label="Departemen"
                            className="w-full text-left text-sm"
                        >
                            <thead className="bg-surface-sunken">
                                <tr>
                                    {[
                                        'Kode',
                                        'Departemen',
                                        'Status',
                                        'Karyawan aktif',
                                        'Supervisor aktif',
                                        'Aksi',
                                    ].map((heading) => (
                                        <th
                                            key={heading}
                                            scope="col"
                                            className="px-3 py-2 font-semibold"
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {departments.map((department) => (
                                    <tr
                                        key={department.id}
                                        className="border-t border-line"
                                    >
                                        <td className="px-3 py-2 font-mono text-ink-muted">
                                            {department.code}
                                        </td>
                                        <th
                                            scope="row"
                                            className="max-w-64 px-3 py-2 text-left font-semibold break-words"
                                        >
                                            {department.name}
                                        </th>
                                        <td className="px-3 py-2">
                                            <DepartmentStatus
                                                active={department.is_active}
                                            />
                                        </td>
                                        <td className="px-3 py-2 font-mono tabular-nums">
                                            {department.active_employees_count}
                                        </td>
                                        <td className="px-3 py-2 font-mono tabular-nums">
                                            {
                                                department.active_supervisors_count
                                            }
                                        </td>
                                        <td className="px-3 py-2">
                                            {actions(department)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {action && (
                <DepartmentDialog
                    action={action}
                    close={() => setAction(null)}
                    restoreFocus={() => {
                        if (trigger.current?.isConnected)
                            trigger.current.focus();
                        else add.current?.focus();
                    }}
                />
            )}
        </section>
    );
}

Departments.layout = [PanelLayout, { title: 'Departemen' }];

export default Departments;
