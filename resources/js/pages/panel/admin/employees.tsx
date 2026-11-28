import { Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, MouseEvent, ReactNode } from 'react';
import { PanelPagination } from '@/components/panel/panel-pagination';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import PanelLayout from '@/layouts/panel-layout';
import type { PanelOvertimePage } from '@/types/panel-overtime';

type Department = { id: number; name: string; is_active: boolean };
type Employee = {
    id: number;
    nik: string;
    name: string;
    is_active: boolean;
    department: Department;
};
type Filters = {
    q: string | null;
    department_id: number | null;
    status: 'active' | 'inactive' | null;
};
type EmployeesPage = Pick<
    PanelOvertimePage,
    'current_page' | 'last_page' | 'prev_page_url' | 'next_page_url' | 'total'
> & { data: Employee[] };
type Action =
    | { kind: 'create' }
    | { kind: 'edit' | 'status'; employee: Employee };
type FieldName = 'nik' | 'name' | 'department_id';

const url = '/panel/admin/employees';
const control =
    'h-11 w-full min-w-0 rounded-sm border border-line-control bg-surface px-3 text-base text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary aria-invalid:border-danger aria-invalid:bg-danger-soft';

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <label htmlFor={id} className="text-sm font-semibold text-ink">
                {label}
            </label>
            {children}
            {error && (
                <p
                    id={id + '-error'}
                    role="alert"
                    className="text-sm text-danger"
                >
                    {error}
                </p>
            )}
        </div>
    );
}

function EmployeeDialog({
    action,
    departments,
    query,
    close,
    restoreFocus,
}: {
    action: Action;
    departments: Department[];
    query: string;
    close: () => void;
    restoreFocus: () => void;
}) {
    const employee = action.kind === 'create' ? null : action.employee;
    const changingStatus = action.kind === 'status';
    const deactivating = changingStatus && employee?.is_active;
    const form = useForm({
        nik: employee?.nik ?? '',
        name: employee?.name ?? '',
        department_id: employee?.department.id.toString() ?? '',
        is_active: !employee?.is_active,
    });
    const [networkError, setNetworkError] = useState('');
    const choices = departments.filter(
        (department) =>
            department.is_active || department.id === employee?.department.id,
    );
    const title = changingStatus
        ? deactivating
            ? 'Nonaktifkan karyawan'
            : 'Aktifkan karyawan'
        : employee
          ? 'Edit karyawan'
          : 'Tambah karyawan';

    function change(field: FieldName, value: string) {
        form.setData(field, value);
        form.clearErrors(field);
    }

    function fieldProps(field: FieldName) {
        const id = 'employee-' + field;
        return {
            id,
            value: form.data[field],
            className: control,
            'aria-invalid': !!form.errors[field],
            'aria-describedby': form.errors[field] ? id + '-error' : undefined,
        };
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing) return;
        const element = event.currentTarget;
        setNetworkError('');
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
                setNetworkError(
                    'Sambungan terputus. Periksa koneksi lalu coba lagi.',
                );
                return false;
            },
        };
        if (employee) {
            form.patch(
                url +
                    '/' +
                    employee.id +
                    (changingStatus ? '/status' : '') +
                    query,
                options,
            );
        } else {
            form.post(url + query, options);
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
                    {changingStatus
                        ? deactivating
                            ? employee?.name +
                              ' akan hilang dari pilihan input lembur. Riwayatnya tetap tersimpan.'
                            : employee?.name +
                              ' akan tersedia lagi untuk input lembur.'
                        : 'NIK harus unik. Mengubah departemen tidak memindahkan riwayat lembur lama.'}
                </DialogDescription>
                <form
                    onSubmit={submit}
                    noValidate
                    className="grid min-w-0 gap-4"
                >
                    {!changingStatus && (
                        <fieldset
                            disabled={form.processing}
                            className="grid min-w-0 gap-4"
                        >
                            <legend className="sr-only">Data karyawan</legend>
                            <Field
                                id="employee-nik"
                                label="NIK"
                                error={form.errors.nik}
                            >
                                <input
                                    {...fieldProps('nik')}
                                    maxLength={30}
                                    autoComplete="off"
                                    onChange={(event) =>
                                        change('nik', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="employee-name"
                                label="Nama karyawan"
                                error={form.errors.name}
                            >
                                <input
                                    {...fieldProps('name')}
                                    maxLength={150}
                                    autoComplete="off"
                                    onChange={(event) =>
                                        change('name', event.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                id="employee-department_id"
                                label="Departemen karyawan"
                                error={form.errors.department_id}
                            >
                                <select
                                    {...fieldProps('department_id')}
                                    onChange={(event) =>
                                        change(
                                            'department_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">Pilih departemen</option>
                                    {choices.map((department) => (
                                        <option
                                            key={department.id}
                                            value={department.id}
                                        >
                                            {department.name}
                                            {department.is_active
                                                ? ''
                                                : ' (nonaktif)'}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </fieldset>
                    )}
                    {(form.errors.is_active || networkError) && (
                        <p role="alert" className="text-sm text-danger">
                            {form.errors.is_active || networkError}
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

function EmployeeStatus({ active }: { active: boolean }) {
    return (
        <span
            className={
                'inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold ' +
                (active
                    ? 'bg-success-soft text-success'
                    : 'bg-surface-sunken text-ink-muted')
            }
        >
            {active ? 'Aktif' : 'Nonaktif'}
        </span>
    );
}

function Employees({
    employees,
    departments,
    filters,
}: {
    employees: EmployeesPage;
    departments: Department[];
    filters: Filters;
}) {
    const [action, setAction] = useState<Action | null>(null);
    const trigger = useRef<HTMLButtonElement | null>(null);
    const add = useRef<HTMLButtonElement | null>(null);
    const params = new URLSearchParams();
    if (filters.q) params.set('q', filters.q);
    if (filters.department_id)
        params.set('department_id', String(filters.department_id));
    if (filters.status) params.set('status', filters.status);
    if (employees.current_page > 1)
        params.set('page', String(employees.current_page));

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const fields = new FormData(event.currentTarget);
        const data: Record<string, string> = {};
        for (const field of ['q', 'department_id', 'status']) {
            const value = fields.get(field);
            if (typeof value === 'string' && value.trim())
                data[field] = value.trim();
        }
        router.get(url, data);
    }

    function open(event: MouseEvent<HTMLButtonElement>, next: Action) {
        trigger.current = event.currentTarget;
        setAction(next);
    }

    function actions(employee: Employee) {
        const label = employee.is_active ? 'Nonaktifkan' : 'Aktifkan';
        return (
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    size="lg"
                    aria-label={'Edit ' + employee.name}
                    onClick={(event) => open(event, { kind: 'edit', employee })}
                >
                    Edit
                </Button>
                <Button
                    type="button"
                    variant={employee.is_active ? 'danger' : 'secondary'}
                    size="lg"
                    aria-label={label + ' ' + employee.name}
                    onClick={(event) =>
                        open(event, { kind: 'status', employee })
                    }
                >
                    {label}
                </Button>
            </div>
        );
    }

    return (
        <section aria-label="Daftar karyawan" className="grid min-w-0 gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-ink-muted">
                    {employees.total} karyawan
                </p>
                <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" size="lg" asChild>
                        <Link href="/panel/admin/employees/import">
                            Impor Excel
                        </Link>
                    </Button>
                    <Button
                        ref={add}
                        size="lg"
                        type="button"
                        onClick={(event) => open(event, { kind: 'create' })}
                    >
                        Tambah karyawan
                    </Button>
                </div>
            </div>
            <form
                onSubmit={applyFilters}
                className="grid gap-3 rounded-md border border-line bg-surface p-4 sm:grid-cols-[repeat(3,minmax(0,1fr))_auto] sm:items-end"
            >
                <Field id="employee-search" label="Nama atau NIK">
                    <input
                        id="employee-search"
                        name="q"
                        type="search"
                        maxLength={150}
                        defaultValue={filters.q ?? ''}
                        className={control}
                    />
                </Field>
                <Field id="employee-filter-department" label="Departemen">
                    <select
                        id="employee-filter-department"
                        name="department_id"
                        defaultValue={filters.department_id ?? ''}
                        className={control}
                    >
                        <option value="">Semua departemen</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id="employee-filter-status" label="Status">
                    <select
                        id="employee-filter-status"
                        name="status"
                        defaultValue={filters.status ?? ''}
                        className={control}
                    >
                        <option value="">Semua status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                    </select>
                </Field>
                <Button type="submit" variant="secondary" size="lg">
                    Terapkan filter
                </Button>
            </form>
            {employees.data.length === 0 ? (
                <p className="rounded-md border border-line bg-surface p-4 text-sm text-ink-muted">
                    {params.size
                        ? 'Tidak ada karyawan yang cocok dengan filter.'
                        : 'Belum ada karyawan.'}
                </p>
            ) : (
                <>
                    <ul
                        aria-label="Karyawan"
                        className="grid min-w-0 gap-3 sm:hidden"
                    >
                        {employees.data.map((employee) => (
                            <li
                                key={employee.id}
                                className="grid min-w-0 gap-3 rounded-md border border-line bg-surface p-4"
                            >
                                <div className="flex min-w-0 flex-wrap items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words text-ink">
                                            {employee.name}
                                        </p>
                                        <p className="font-mono text-sm break-all text-ink-muted">
                                            {employee.nik}
                                        </p>
                                    </div>
                                    <EmployeeStatus
                                        active={employee.is_active}
                                    />
                                </div>
                                <p className="text-sm break-words text-ink-muted">
                                    {employee.department.name}
                                </p>
                                {actions(employee)}
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-auto rounded-md border border-line bg-surface sm:block">
                        <table
                            aria-label="Karyawan"
                            className="w-full text-left text-sm"
                        >
                            <thead className="bg-surface-sunken">
                                <tr>
                                    {[
                                        'NIK',
                                        'Nama',
                                        'Departemen',
                                        'Status',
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
                                {employees.data.map((employee) => (
                                    <tr
                                        key={employee.id}
                                        className="border-t border-line"
                                    >
                                        <td className="px-3 py-2 font-mono text-ink-muted">
                                            {employee.nik}
                                        </td>
                                        <th
                                            scope="row"
                                            className="max-w-64 px-3 py-2 text-left font-semibold break-words"
                                        >
                                            {employee.name}
                                        </th>
                                        <td className="max-w-48 px-3 py-2 break-words">
                                            {employee.department.name}
                                        </td>
                                        <td className="px-3 py-2">
                                            <EmployeeStatus
                                                active={employee.is_active}
                                            />
                                        </td>
                                        <td className="px-3 py-2">
                                            {actions(employee)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
            <PanelPagination
                page={employees}
                label="Halaman karyawan"
                busy={false}
            />
            {action && (
                <EmployeeDialog
                    action={action}
                    departments={departments}
                    query={params.size ? '?' + params.toString() : ''}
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

Employees.layout = [PanelLayout, { title: 'Karyawan' }];

export default Employees;
