import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import PanelLayout from '@/layouts/panel-layout';
import type { UserRole } from '@/types/auth';

type Account = {
    id: number;
    name: string;
    username: string;
    role: UserRole;
    department: { id: number; name: string } | null;
    is_active: boolean;
};

type Department = { id: number; name: string; is_active: boolean };

type Action =
    | { kind: 'create' }
    | { kind: 'edit' | 'status' | 'password'; account: Account };

const url = '/panel/admin/users';
const roles: Record<UserRole, string> = {
    ADMIN: 'Admin',
    SUPERVISOR: 'Supervisor',
};
const controlStyle =
    'h-11 w-full rounded-sm border border-line-control bg-surface px-3 text-base focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary aria-invalid:border-danger aria-invalid:bg-danger-soft';

function Field({
    name,
    label,
    error,
    hint,
    children,
}: {
    name: string;
    label: string;
    error?: string;
    hint?: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <label
                htmlFor={'account-' + name}
                className="text-sm font-semibold"
            >
                {label}
            </label>
            {children}
            {(error || hint) && (
                <p
                    id={'account-' + name + '-description'}
                    role={error ? 'alert' : undefined}
                    className={
                        error ? 'text-sm text-danger' : 'text-sm text-ink-muted'
                    }
                >
                    {error ?? hint}
                </p>
            )}
        </div>
    );
}

function AccountDialog({
    action,
    departments,
    close,
    restoreFocus,
}: {
    action: Action;
    departments: Department[];
    close: () => void;
    restoreFocus: () => void;
}) {
    const account = action.kind === 'create' ? null : action.account;
    const changingStatus = action.kind === 'status';
    const resettingPassword = action.kind === 'password';
    const deactivating = changingStatus && action.account.is_active;
    const editingProfile = !changingStatus && !resettingPassword;
    const form = useForm({
        name: account?.name ?? '',
        username: account?.username ?? '',
        role: account?.role ?? 'SUPERVISOR',
        department_id: account?.department?.id.toString() ?? '',
        is_active: !account?.is_active,
        password: '',
    });
    const [connectionError, setConnectionError] = useState('');
    const title = changingStatus
        ? deactivating
            ? 'Nonaktifkan akun'
            : 'Aktifkan akun'
        : resettingPassword
          ? 'Reset kata sandi'
          : account
            ? 'Edit pengguna'
            : 'Tambah pengguna';
    const description = changingStatus
        ? deactivating
            ? 'Akses ' +
              action.account.name +
              ' akan ditutup dan sesi aktif akan diakhiri.'
            : action.account.name +
              ' dapat masuk kembali setelah akunnya diaktifkan.'
        : resettingPassword
          ? action.account.name + ' perlu masuk kembali dengan kata sandi baru.'
          : 'Admin mengelola seluruh departemen. Supervisor hanya mengakses departemennya.';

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
                        .querySelector<HTMLElement>(
                            '[aria-invalid="true"], [data-error-focus]',
                        )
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

        if (changingStatus) {
            form.transform(({ is_active }) => ({ is_active }));
            form.patch(url + '/' + action.account.id + '/status', options);
        } else if (resettingPassword) {
            form.transform(({ password }) => ({ password }));
            form.patch(url + '/' + action.account.id + '/password', options);
        } else {
            form.transform(
                ({ name, username, role, department_id, password }) => ({
                    name,
                    username,
                    role,
                    department_id: role === 'SUPERVISOR' ? department_id : null,
                    ...(account ? {} : { password }),
                }),
            );
            if (account) {
                form.patch(url + '/' + account.id, options);
            } else {
                form.post(url, options);
            }
        }
    }

    function fieldProps(
        name: 'name' | 'username' | 'role' | 'department_id' | 'password',
    ) {
        return {
            id: 'account-' + name,
            'aria-invalid': !!form.errors[name],
            'aria-describedby':
                name === 'password' || form.errors[name]
                    ? 'account-' + name + '-description'
                    : undefined,
            className: controlStyle,
        };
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
                    {description}
                </DialogDescription>
                <form
                    onSubmit={submit}
                    noValidate
                    className="grid min-w-0 gap-4"
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 gap-3"
                    >
                        <legend className="sr-only">{title}</legend>
                        {editingProfile && (
                            <>
                                <Field
                                    name="name"
                                    label="Nama"
                                    error={form.errors.name}
                                >
                                    <input
                                        {...fieldProps('name')}
                                        value={form.data.name}
                                        maxLength={255}
                                        onChange={(event) =>
                                            form.setData(
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    name="username"
                                    label="Nama pengguna"
                                    error={form.errors.username}
                                >
                                    <input
                                        {...fieldProps('username')}
                                        value={form.data.username}
                                        maxLength={255}
                                        autoCapitalize="none"
                                        autoComplete="off"
                                        spellCheck={false}
                                        onChange={(event) =>
                                            form.setData(
                                                'username',
                                                event.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    name="role"
                                    label="Peran"
                                    error={form.errors.role}
                                >
                                    <select
                                        {...fieldProps('role')}
                                        value={form.data.role}
                                        onChange={(event) => {
                                            form.setData(
                                                'role',
                                                event.target.value === 'ADMIN'
                                                    ? 'ADMIN'
                                                    : 'SUPERVISOR',
                                            );
                                            form.clearErrors(
                                                'role',
                                                'department_id',
                                            );
                                        }}
                                    >
                                        <option value="SUPERVISOR">
                                            Supervisor
                                        </option>
                                        <option value="ADMIN">Admin</option>
                                    </select>
                                </Field>
                                {form.data.role === 'SUPERVISOR' && (
                                    <Field
                                        name="department_id"
                                        label="Departemen"
                                        error={form.errors.department_id}
                                    >
                                        <select
                                            {...fieldProps('department_id')}
                                            value={form.data.department_id}
                                            onChange={(event) =>
                                                form.setData(
                                                    'department_id',
                                                    event.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Pilih departemen
                                            </option>
                                            {departments
                                                .filter(
                                                    (department) =>
                                                        department.is_active ||
                                                        department.id ===
                                                            account?.department
                                                                ?.id,
                                                )
                                                .map((department) => (
                                                    <option
                                                        key={department.id}
                                                        value={department.id}
                                                        disabled={
                                                            !department.is_active
                                                        }
                                                    >
                                                        {department.name}
                                                        {!department.is_active &&
                                                            ' (nonaktif)'}
                                                    </option>
                                                ))}
                                        </select>
                                    </Field>
                                )}
                            </>
                        )}
                        {(action.kind === 'create' || resettingPassword) && (
                            <Field
                                name="password"
                                label="Kata sandi baru"
                                error={form.errors.password}
                                hint="Minimal 8 karakter."
                            >
                                <input
                                    {...fieldProps('password')}
                                    type="password"
                                    value={form.data.password}
                                    autoComplete="new-password"
                                    maxLength={72}
                                    onChange={(event) =>
                                        form.setData(
                                            'password',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        )}
                    </fieldset>
                    {form.errors.is_active && (
                        <p
                            role="alert"
                            data-error-focus
                            tabIndex={-1}
                            className="text-sm text-danger"
                        >
                            {form.errors.is_active}
                        </p>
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
                            className="min-h-11"
                            disabled={form.processing}
                            onClick={close}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            variant={deactivating ? 'danger' : 'default'}
                            className="min-h-11"
                            disabled={form.processing}
                        >
                            {form.processing
                                ? 'Menyimpan…'
                                : changingStatus
                                  ? title
                                  : resettingPassword
                                    ? title
                                    : 'Simpan pengguna'}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Status({ active }: { active: boolean }) {
    return (
        <span
            className={active ? 'font-semibold text-success' : 'text-ink-muted'}
        >
            {active ? 'Aktif' : 'Nonaktif'}
        </span>
    );
}

function Users({
    users,
    departments,
}: {
    users: Account[];
    departments: Department[];
}) {
    const [action, setAction] = useState<Action | null>(null);
    const trigger = useRef<HTMLButtonElement>(null);

    function open(next: Action, button: HTMLButtonElement) {
        trigger.current = button;
        setAction(next);
    }

    function accountActions(account: Account) {
        return (
            <div className="flex flex-wrap gap-2">
                {(
                    [
                        ['edit', 'Edit'],
                        ['password', 'Reset kata sandi'],
                        [
                            'status',
                            account.is_active ? 'Nonaktifkan' : 'Aktifkan',
                        ],
                    ] as const
                ).map(([kind, label]) => (
                    <Button
                        key={kind}
                        type="button"
                        variant="secondary"
                        className="min-h-11 sm:min-h-9"
                        aria-label={label + ' ' + account.name}
                        onClick={(event) =>
                            open({ kind, account }, event.currentTarget)
                        }
                    >
                        {label}
                    </Button>
                ))}
            </div>
        );
    }

    return (
        <div className="grid min-w-0 gap-4">
            <div className="flex justify-end">
                <Button
                    type="button"
                    className="min-h-11"
                    onClick={(event) =>
                        open({ kind: 'create' }, event.currentTarget)
                    }
                >
                    Tambah pengguna
                </Button>
            </div>
            {users.length === 0 ? (
                <p className="rounded-md border border-line bg-surface p-4 text-sm text-ink-muted">
                    Belum ada akun. Pilih Tambah pengguna untuk membuat akun.
                </p>
            ) : (
                <>
                    <ul
                        aria-label="Daftar pengguna"
                        className="grid gap-2 sm:hidden"
                    >
                        {users.map((account) => (
                            <li
                                key={account.id}
                                className="grid gap-3 rounded-md border border-line bg-surface p-3"
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="font-semibold break-words">
                                            {account.name}
                                        </p>
                                        <p className="text-sm break-all text-ink-muted">
                                            {account.username}
                                        </p>
                                    </div>
                                    <Status active={account.is_active} />
                                </div>
                                <p className="text-sm break-words text-ink-muted">
                                    {roles[account.role]}
                                    {account.department
                                        ? ' · ' + account.department.name
                                        : ''}
                                </p>
                                {accountActions(account)}
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-x-auto rounded-md border border-line bg-surface sm:block">
                        <table className="w-full text-left text-sm">
                            <caption className="sr-only">
                                Daftar pengguna
                            </caption>
                            <thead className="bg-surface-sunken text-ink-muted">
                                <tr>
                                    {[
                                        'Pengguna',
                                        'Peran',
                                        'Departemen',
                                        'Status',
                                        'Aksi',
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
                                {users.map((account) => (
                                    <tr
                                        key={account.id}
                                        className="border-t border-line align-middle"
                                    >
                                        <th
                                            scope="row"
                                            className="max-w-60 px-3 py-2 font-semibold"
                                        >
                                            <span className="block break-words">
                                                {account.name}
                                            </span>
                                            <span className="block font-normal break-all text-ink-muted">
                                                {account.username}
                                            </span>
                                        </th>
                                        <td className="px-3 py-2">
                                            {roles[account.role]}
                                        </td>
                                        <td className="max-w-52 px-3 py-2 break-words">
                                            {account.department?.name ??
                                                'Semua departemen'}
                                        </td>
                                        <td className="px-3 py-2">
                                            <Status
                                                active={account.is_active}
                                            />
                                        </td>
                                        <td className="px-3 py-2">
                                            {accountActions(account)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}
            {action && (
                <AccountDialog
                    action={action}
                    departments={departments}
                    close={() => setAction(null)}
                    restoreFocus={() => trigger.current?.focus()}
                />
            )}
        </div>
    );
}

Users.layout = [PanelLayout, { title: 'Pengguna' }];
export default Users;
