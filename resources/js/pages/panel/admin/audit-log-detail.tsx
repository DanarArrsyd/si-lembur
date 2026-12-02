import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import PanelLayout from '@/layouts/panel-layout';
import { actionLabel, actorLabel, auditTime } from '@/lib/audit-log';
import type { AuditRow } from '@/lib/audit-log';

type Scalar = string | number | boolean | null;
type Snapshot = Record<string, Scalar | number[] | Record<string, Scalar>[]>;
type Detail = AuditRow & {
    before: Snapshot | null;
    after: Snapshot | null;
    reason: string | null;
};

const fields: Record<string, string> = {
    number: 'Nomor pengajuan',
    status: 'Status',
    overtime_date: 'Tanggal lembur',
    start_at: 'Mulai',
    end_at: 'Selesai',
    break_minutes: 'Istirahat (menit)',
    total_minutes: 'Total (menit)',
    day_type: 'Jenis hari',
    description: 'Kegiatan',
    approved_by: 'ID penyetuju',
    code: 'Kode',
    name: 'Nama',
    is_active: 'Aktif',
    username: 'Nama pengguna',
    role: 'Peran',
    department_id: 'ID departemen',
    date: 'Tanggal',
    created: 'Ditambahkan',
    create: 'Ditambahkan',
    updated: 'Diperbarui',
    update: 'Diperbarui',
    unchanged: 'Tetap',
    invalid: 'Bermasalah',
    holidays: 'Tanggal libur',
    weekly_rest_days: 'Hari istirahat',
    yesterday_cutoff_time: 'Batas pengisian kemarin (WIB)',
    daily_limit_hours: 'Batas harian (jam)',
    weekly_limit_hours: 'Batas mingguan (jam)',
    max_gross_hours: 'Durasi maksimal (jam)',
};
const values = new Map([
    ['PENDING', 'Menunggu'],
    ['APPROVED', 'Disetujui'],
    ['REJECTED', 'Ditolak'],
    ['HARI_KERJA', 'Hari kerja'],
    ['HARI_LIBUR', 'Hari libur'],
    ['ADMIN', 'Admin'],
    ['SUPERVISOR', 'Supervisor'],
]);
const weekdays = [
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
    'Minggu',
];
const numbers = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 10 });

function scalar(field: string, value: Scalar) {
    if (value === null) return '—';
    if (typeof value === 'boolean') return value ? 'Ya' : 'Tidak';
    if (typeof value === 'number') return numbers.format(value);
    return ['status', 'day_type', 'role'].includes(field)
        ? (values.get(value) ?? value)
        : value;
}

function SnapshotCard({
    title,
    snapshot,
}: {
    title: string;
    snapshot: Snapshot | null;
}) {
    return (
        <section className="min-w-0 rounded-md border border-line bg-surface p-4">
            <h2 className="font-semibold">{title}</h2>
            {snapshot === null ? (
                <p className="mt-2 text-sm text-ink-muted">
                    Tidak ada rincian untuk tahap ini.
                </p>
            ) : (
                <dl className="mt-2 divide-y divide-line text-sm">
                    {Object.entries(snapshot).map(([field, value]) => (
                        <div key={field} className="grid min-w-0 gap-1 py-2">
                            <dt className="text-ink-muted">
                                {fields[field] ?? field}
                            </dt>
                            <dd className="min-w-0 break-words whitespace-pre-wrap">
                                {Array.isArray(value) ? (
                                    value.length === 0 ? (
                                        '—'
                                    ) : field === 'weekly_rest_days' ? (
                                        value
                                            .map((day) =>
                                                typeof day === 'number'
                                                    ? weekdays[day - 1]
                                                    : '',
                                            )
                                            .join(', ')
                                    ) : (
                                        <ul className="list-disc space-y-1 pl-5">
                                            {value.map(
                                                (holiday, index) =>
                                                    typeof holiday ===
                                                        'object' && (
                                                        <li key={index}>
                                                            {[
                                                                holiday.date,
                                                                holiday.name,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}
                                                        </li>
                                                    ),
                                            )}
                                        </ul>
                                    )
                                ) : (
                                    scalar(field, value)
                                )}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}
        </section>
    );
}

function AuditLogDetail({ log, backUrl }: { log: Detail; backUrl: string }) {
    return (
        <div className="grid max-w-4xl min-w-0 gap-4">
            <div>
                <Button asChild size="lg" variant="secondary">
                    <Link href={backUrl}>Kembali ke Audit log</Link>
                </Button>
            </div>
            <section className="min-w-0 rounded-md border border-line bg-surface p-4">
                <h2 className="font-semibold break-words">
                    {actionLabel(log.action)}
                </h2>
                <dl className="mt-3 grid min-w-0 gap-3 text-sm sm:grid-cols-3">
                    <div>
                        <dt className="text-ink-muted">Waktu</dt>
                        <dd className="font-mono">
                            {auditTime(log.created_at)}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-ink-muted">Pelaku</dt>
                        <dd className="break-words">{actorLabel(log)}</dd>
                    </div>
                    <div>
                        <dt className="text-ink-muted">Objek</dt>
                        <dd>
                            {log.subject
                                ? `${log.subject.type} #${log.subject.id}`
                                : '—'}
                        </dd>
                    </div>
                </dl>
                {log.reason && (
                    <div className="mt-3 border-t border-line pt-3 text-sm">
                        <p className="text-ink-muted">Alasan</p>
                        <p className="break-words whitespace-pre-wrap">
                            {log.reason}
                        </p>
                    </div>
                )}
            </section>
            <div className="grid min-w-0 gap-4 sm:grid-cols-2">
                <SnapshotCard title="Sebelum" snapshot={log.before} />
                <SnapshotCard title="Sesudah" snapshot={log.after} />
            </div>
        </div>
    );
}

AuditLogDetail.layout = [PanelLayout, { title: 'Detail audit log' }];
export default AuditLogDetail;
