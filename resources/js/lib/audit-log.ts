import { formatOvertimeDate } from '@/lib/format-overtime-date';

export const auditLogUrl = '/panel/admin/audit-logs';

export type AuditRow = {
    id: number;
    action: string;
    created_at: string;
    actor: { id: number; name: string } | null;
    subject: { type: string; id: number } | null;
};

const labels = new Map([
    ['auth.login_succeeded', 'Berhasil masuk'],
    ['auth.login_failed', 'Gagal masuk'],
    ['overtime.submitted', 'Kirim lembur'],
    ['overtime.created_by_supervisor', 'Input lembur atas nama'],
    ['overtime.updated', 'Edit pengajuan'],
    ['overtime.approved', 'Setujui pengajuan'],
    ['overtime.rejected', 'Tolak pengajuan'],
    ['overtime.approval_cancelled', 'Batalkan persetujuan'],
    ['department.created', 'Tambah departemen'],
    ['department.updated', 'Edit departemen'],
    ['department.deactivated', 'Nonaktifkan departemen'],
    ['department.reactivated', 'Aktifkan departemen'],
    ['employee.created', 'Tambah karyawan'],
    ['employee.updated', 'Edit karyawan'],
    ['employee.deactivated', 'Nonaktifkan karyawan'],
    ['employee.reactivated', 'Aktifkan karyawan'],
    ['employee.imported', 'Impor karyawan'],
    ['user.created', 'Tambah pengguna'],
    ['user.updated', 'Edit pengguna'],
    ['user.deactivated', 'Nonaktifkan akun'],
    ['user.reactivated', 'Aktifkan akun'],
    ['user.password_reset', 'Reset kata sandi'],
    ['holiday.created', 'Tambah hari libur'],
    ['holiday.updated', 'Edit hari libur'],
    ['holiday.deleted', 'Hapus hari libur'],
    ['holiday.imported', 'Impor kalender libur'],
    ['calendar.weekly_rest_updated', 'Ubah hari istirahat'],
    ['settings.overtime_updated', 'Ubah pengaturan lembur'],
]);

export function actionLabel(action: string) {
    return labels.get(action) ?? action;
}

export function actorLabel(row: AuditRow) {
    return (
        row.actor?.name ??
        (row.action === 'overtime.submitted' ? 'Form publik' : 'Tanpa akun')
    );
}

export function auditTime(timestamp: string) {
    return (
        formatOvertimeDate(timestamp.slice(0, 10)) +
        ' · ' +
        timestamp.slice(11, 19) +
        ' WIB'
    );
}
