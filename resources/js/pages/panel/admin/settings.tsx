import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PanelLayout from '@/layouts/panel-layout';

type OvertimeSettings = {
    yesterday_cutoff_time: string;
    daily_limit_hours: number;
    weekly_limit_hours: number;
    max_gross_hours: number;
};

type Field = {
    key: keyof OvertimeSettings;
    label: string;
    description: string;
    unit: 'WIB' | 'jam';
};

const entryFields: Field[] = [
    {
        key: 'yesterday_cutoff_time',
        label: 'Batas jam pengisian kemarin',
        description:
            'Pilihan Kemarin tersedia sebelum jam ini menurut waktu server.',
        unit: 'WIB',
    },
    {
        key: 'max_gross_hours',
        label: 'Durasi maksimal',
        description:
            'Durasi dari jam mulai sampai jam selesai, sebelum dikurangi istirahat. Isi kurang dari 24 jam.',
        unit: 'jam',
    },
];
const warningFields: Field[] = [
    {
        key: 'daily_limit_hours',
        label: 'Batas harian',
        description:
            'Tampilkan peringatan jika total lembur dalam satu tanggal melebihi batas ini.',
        unit: 'jam',
    },
    {
        key: 'weekly_limit_hours',
        label: 'Batas mingguan',
        description: 'Hitung total dari Senin sampai Minggu.',
        unit: 'jam',
    },
];

function Settings({ settings }: { settings: OvertimeSettings }) {
    const form = useForm({
        yesterday_cutoff_time: settings.yesterday_cutoff_time,
        daily_limit_hours: String(settings.daily_limit_hours).replace('.', ','),
        weekly_limit_hours: String(settings.weekly_limit_hours).replace(
            '.',
            ',',
        ),
        max_gross_hours: String(settings.max_gross_hours).replace('.', ','),
    });
    const [connectionError, setConnectionError] = useState('');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (form.processing || !form.isDirty) return;

        const element = event.currentTarget;
        setConnectionError('');
        form.patch('/panel/admin/settings', {
            preserveScroll: true,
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
        });
    }

    function renderField({ key, label, description, unit }: Field) {
        const error = form.errors[key];
        const helpId = key + '-help';
        const errorId = key + '-error';

        return (
            <div key={key} className="grid min-w-0 gap-1.5">
                <label htmlFor={key} className="text-sm font-semibold">
                    {label}
                </label>
                <div className="flex items-center gap-2">
                    <Input
                        id={key}
                        type={unit === 'WIB' ? 'time' : 'text'}
                        step={unit === 'WIB' ? 60 : undefined}
                        inputMode={unit === 'jam' ? 'decimal' : undefined}
                        value={form.data[key]}
                        aria-invalid={!!error}
                        aria-describedby={
                            error
                                ? unit +
                                  '-' +
                                  key +
                                  ' ' +
                                  errorId +
                                  ' ' +
                                  helpId
                                : unit + '-' + key + ' ' + helpId
                        }
                        className="h-11 w-full max-w-40"
                        onChange={(event) => {
                            form.setData(key, event.target.value);
                            form.clearErrors(key);
                        }}
                    />
                    <span
                        id={unit + '-' + key}
                        className="text-sm text-ink-muted"
                    >
                        {unit}
                    </span>
                </div>
                {error && (
                    <p
                        id={errorId}
                        role="alert"
                        className="text-sm text-danger"
                    >
                        {error}
                    </p>
                )}
                <p id={helpId} className="text-sm text-ink-muted">
                    {description}
                </p>
            </div>
        );
    }

    return (
        <form
            onSubmit={submit}
            noValidate
            className="grid max-w-3xl min-w-0 gap-5"
        >
            <div className="rounded-md border border-line bg-surface p-4 sm:p-5">
                <fieldset disabled={form.processing} className="min-w-0">
                    <legend className="font-semibold">Pengisian lembur</legend>
                    <div className="mt-3 grid gap-4 sm:grid-cols-2">
                        {entryFields.map(renderField)}
                    </div>
                </fieldset>
            </div>
            <div className="rounded-md border border-line bg-surface p-4 sm:p-5">
                <fieldset
                    disabled={form.processing}
                    className="min-w-0"
                    aria-describedby="warning-description"
                >
                    <legend className="font-semibold">
                        Peringatan batas lembur
                    </legend>
                    <p
                        id="warning-description"
                        className="mt-1 text-sm text-ink-muted"
                    >
                        Batas ini berlaku untuk hari kerja. Pengajuan yang
                        melewati batas tetap dapat dikirim. Perubahan ini
                        memperbarui peringatan pada pengajuan Menunggu.
                    </p>
                    <div className="mt-3 grid gap-4 sm:grid-cols-2">
                        {warningFields.map(renderField)}
                    </div>
                </fieldset>
            </div>
            {connectionError && (
                <p role="alert" className="text-sm text-danger">
                    {connectionError}
                </p>
            )}
            <Button
                type="submit"
                size="lg"
                className="justify-self-start"
                disabled={!form.isDirty || form.processing}
            >
                {form.processing ? 'Menyimpan…' : 'Simpan pengaturan'}
            </Button>
        </form>
    );
}

Settings.layout = [PanelLayout, { title: 'Pengaturan' }];

export default Settings;
