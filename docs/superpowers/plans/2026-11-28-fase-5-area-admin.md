# Area Admin SI-LEMBUR — Rencana Implementasi Fase 5

> Gunakan `superpowers:executing-plans` untuk implementasi per task. Status rencana: disetujui pemilik proyek pada 2026-11-28.

**Tujuan.** Admin dapat memelihara master departemen, karyawan, akun, serta kalender dan pengaturan lembur, lalu menelusuri perubahan di audit log.

**Arsitektur.** Rute admin memakai middleware `auth` dan `role:ADMIN`, serta Policy untuk setiap aksi. Form Request memvalidasi input. Mutasi dan catatan audit memakai satu transaksi. Halaman Inertia memakai `PanelLayout` dan komponen panel yang relevan. Perhitungan tetap di workflow PHP.

**Stack.** Laravel 13, PHP 8.3, Inertia/React/TypeScript, Tailwind, MySQL 8/MariaDB 10.6+, PhpSpreadsheet, Pest, dan Vitest. Impor berjalan sinkron di shared hosting. PhpSpreadsheet sudah ditetapkan dalam arsitektur dan belum terpasang.

**Spesifikasi.** [PRD §5 dan §8](../../PRD.md), [Business Rules §1–4](../../BUSINESS_RULES.md), [Architecture §4–6](../../ARCHITECTURE.md), [DESIGN §5–9](../../../DESIGN.md), [Roadmap Fase 5](../../ROADMAP.md).

## Aturan lintas task

- Departemen dan karyawan yang sudah dipakai tetap dapat dirujuk dalam riwayat. Perubahan master tidak mengubah ID departemen pada pengajuan lama.
- Waktu server memakai `Asia/Jakarta`. Uji kartu mobile pada 360 dan 412 px, tabel pada 1280 px, navigasi keyboard, dan kontras WCAG AA.
- Setiap task fitur diawali tes gagal, diakhiri tes target, build produksi, `composer ci:check`, commit, dan pembaruan handoff. Tampilkan tautan sidebar setelah rute bersangkutan tersedia.
- Gunakan data sintetis untuk pengembangan dan browser. File data HRD diperlukan untuk memeriksa kecocokan format dan menjalankan impor awal. Template Excel payroll masuk Fase 6.

## Keputusan yang disetujui

| Topik | Keputusan |
|---|---|
| Departemen nonaktif | Tahan penonaktifan selama masih ada karyawan atau Supervisor aktif di departemen itu. Tampilkan jumlah yang perlu dipindahkan atau dinonaktifkan. |
| Impor karyawan | Gunakan `.xlsx`, kolom `NIK`, `Nama`, `Departemen`. Cocokkan departemen aktif menggunakan kode atau nama yang unik. Tolak nama ambigu dan minta kolom NIK berformat teks agar nol awal utuh. NIK baru aktif, sedangkan upsert mempertahankan status aktif yang sudah tersimpan. |
| Impor hari libur | Gunakan `.xlsx`, kolom `Tanggal` dan `Nama`. Terima tanggal ISO atau tanggal asli Excel. Tampilkan pratinjau dan error per baris, lalu perbarui berdasarkan tanggal. Perubahan nama saja tidak memicu hitung ulang. |
| Akun Admin | Cegah penonaktifan atau perubahan role Admin aktif terakhir. Reset password mengakhiri sesi akun yang direset, termasuk akses dari cookie Ingat saya lama. |
| Hari istirahat | Pertahankan default sistem Minggu selama jadwal aktual belum dikonfirmasi. Admin dapat memilih hari melalui kalender. |
| Perubahan batas jam | Perbarui penanda peringatan pada pengajuan Menunggu. Pengajuan Disetujui tetap ikut dijumlahkan menurut aturan bisnis, dengan snapshot yang tersimpan. Batas durasi maksimal dan cutoff berlaku untuk validasi berikutnya. |

## Fokus review

| Kasus | Bukti yang direncanakan |
|---|---|
| Supervisor membuka halaman Admin atau mengirim aksi langsung | Task 1–7 menguji 403 pada rute baca dan tulis terkait, termasuk konfirmasi impor. |
| Karyawan pindah unit atau master dinonaktifkan | Task 1–2 membuktikan lookup aktif berubah dan riwayat tetap memakai departemen tersimpan. |
| File impor berisi baris konflik, master berubah setelah pratinjau, atau konfirmasi dikirim ulang | Task 3 dan 5 menguji validasi ulang, penulisan semua baris sekaligus, serta pencegahan duplikasi. |
| Dua Admin mengaktifkan Supervisor untuk satu departemen | Task 4 menguji constraint dan respons konflik pada MySQL. Tes juga mencakup reset sesi dan Admin aktif terakhir. |
| Kalender berubah saat ada pengajuan lintas minggu | Task 5–6 menguji semua tanggal Menunggu yang terdampak dan snapshot Disetujui. Tes menahan rollback perubahan pengaturan agar tidak terlihat melalui cache. |

### Task 1 — Departemen

**File.** `tests/Feature/Panel/Admin/DepartmentTest.php`, `app/Http/Controllers/Panel/Admin/DepartmentController.php`, `app/Http/Requests/Panel/Admin/SaveDepartmentRequest.php`, `app/Policies/DepartmentPolicy.php`, `app/Services/Admin/DepartmentManagement.php`, `app/Models/Department.php`, `resources/js/pages/panel/admin/departments.tsx`, `routes/web.php`, dan `resources/js/components/panel/nav-items.ts`.

- [x] Tambahkan tes daftar, tambah, edit, status aktif, kode unik, penonaktifan dengan tanggungan, riwayat tetap terbaca, audit sebelum/sesudah, dan 403 untuk Supervisor. Jalankan `php artisan test tests/Feature/Panel/Admin/DepartmentTest.php` dan pastikan gagal pada rute yang belum tersedia.
- [x] Tambahkan rute `/panel/admin/departments` dengan Policy. Simpan kode unik, nama, dan status. Jalankan cek tanggungan serta simpan perubahan dan audit dalam transaksi. Aktivasi ulang memakai rekaman yang sama.
- [x] Tampilkan daftar kartu/tabel, tambah, edit, dan konfirmasi nonaktif. Jalankan build, tes target dan `composer ci:check`. Commit `feat(admin): manage departments`.

Commit `3da0855`. Build dan `composer ci:check` lulus. Pest SQLite 244 lulus dengan dua tes khusus MySQL dilewati, Vitest 77 lulus, dan enam tes Departemen lulus di MySQL 8. Browser 360, 412, dan 1280 px mengonfirmasi alur Admin, blokir penonaktifan saat ada tanggungan, pemulihan fokus, dan 403 untuk Supervisor. Audit axe lulus pada dialog tambah di mobile dan daftar desktop.

Mutasi status mengunci baris departemen sebelum memeriksa tanggungan aktif. Task 2–4 memakai penguncian baris yang sama sebelum menambahkan, memindahkan, atau mengaktifkan tanggungan pada departemen tujuan, lalu memeriksa ulang status aktif dalam transaksi.

### Task 2 — Master karyawan

**File.** `tests/Feature/Panel/Admin/EmployeeTest.php`, `app/Http/Controllers/Panel/Admin/EmployeeController.php`, `app/Http/Requests/Panel/Admin/SaveEmployeeRequest.php`, `app/Policies/EmployeePolicy.php`, `app/Services/Admin/EmployeeManagement.php`, `resources/js/pages/panel/admin/employees.tsx`, rute dan sidebar.

- [x] Tambahkan tes NIK unik, departemen aktif, pindah, nonaktif, aktivasi ulang, audit, 403, dan bukti bahwa perpindahan mengubah lookup publik tanpa mengubah departemen lama pada riwayat. Jalankan tes target sampai gagal.
- [x] Tambahkan rute `/panel/admin/employees`. Gunakan `EmployeePolicy` pada mutasi dan akses daftar master khusus Admin. Validasi relasi aktif ketika menambah, memindah, atau mengaktifkan karyawan. Pertahankan operasi lookup yang dipakai form Supervisor.
- [x] Tampilkan kartu/tabel dan filter karyawan yang relevan. Jalankan build, tes target dan `composer ci:check`. Commit `feat(admin): manage employees`.

Commit `b6b9750`. Build dan `composer ci:check` lulus. Pest SQLite 250 lulus dan dua tes khusus MySQL dilewati. Vitest 78 lulus. MySQL 8 lulus 12 tes Karyawan dan Departemen. Browser 360, 412, dan 1280 px mengonfirmasi NIK bernol awal, filter gabungan, pemindahan dan lookup publik, departemen riwayat tetap terbaca, penonaktifan, aktivasi ulang, dan 403 Supervisor. Audit axe lulus pada dialog tambah dan tabel.

`EmployeeManagement::save()` memakai baris departemen tujuan yang dikunci sebelum menambah atau memindahkan karyawan. Aktivasi ulang memakai penguncian yang sama. NIK disimpan sebagai teks dengan keunikan yang mengabaikan kapitalisasi. Untuk impor, pertahankan aturan ini, status aktif rekaman yang sudah ada, dan snapshot departemen riwayat.

### Task 3 — Impor karyawan

**File.** `tests/Feature/Panel/Admin/EmployeeImportTest.php`, `app/Http/Controllers/Panel/Admin/EmployeeImportController.php`, `app/Services/Admin/EmployeeSpreadsheetImport.php`, `app/Services/Admin/EmployeeImportWorkflow.php`, `app/Services/Admin/BoundedXlsxReader.php`, `app/Models/EmployeeImportPreview.php`, migrasi pratinjau, Form Request dan konfigurasi CI, `resources/js/pages/panel/admin/employee-import.tsx`, `composer.json`, `composer.lock`, rute dan tautan dari daftar karyawan.

- [x] Buat fixture sintetis untuk NIK teks bernol awal, file rusak, header salah, formula, baris duplikat, departemen ambigu atau nonaktif, perubahan setelah pratinjau, serta pengulangan konfirmasi. Tes pratinjau tanpa mutasi, upsert berdasarkan NIK dan audit hanya setelah commit berhasil. Jalankan tes sampai gagal.
- [x] Pasang PhpSpreadsheet sesuai PHP 8.3 dan ekstensi runtime lokal/CI. Tambah POST pratinjau dan konfirmasi di bawah `/panel/admin/employees/import`. Batasi ukuran file dan jumlah baris sebelum parsing penuh. Simpan pratinjau sementara di server dengan ikatan pengguna dan masa berlaku, validasi ulang saat konfirmasi, lalu tulis seluruh batch dan audit dalam satu transaksi. Kunci konfirmasi berdasarkan token agar permintaan ulang tidak menulis audit ganda.
- [x] Tampilkan jumlah tambah/ubah dan error dengan nomor baris. Nonaktifkan konfirmasi bila ada kesalahan. Jalankan build, tes target, dan `composer ci:check`. Commit `feat(admin): preview and import employees`.

Commit `6e45487`. Build dan `composer ci:check` lulus. Pest SQLite 258 lulus dan dua tes khusus MySQL dilewati. Vitest 79 lulus. MySQL 8 lulus 20 tes Admin, termasuk delapan tes impor. Browser 360, 412, dan 1280 px mengonfirmasi pratinjau invalid, konfirmasi, nol awal, perubahan lookup dan snapshot riwayat. Audit axe lulus pada pratinjau mobile dan desktop.

Impor menerima lembar pertama .xlsx dengan kolom NIK, Nama, Departemen. Batas unggahan 2 MB dan 500 baris. Pratinjau terikat akun Admin selama 30 menit, data sementara dihapus setelah konfirmasi atau dibersihkan saat unggahan berikutnya setelah kedaluwarsa. Konfirmasi memakai penguncian token dan validasi ulang di dalam transaksi bersama audit. `BoundedXlsxReader` dapat dipakai ulang untuk kalender pada Task 5. Validasi format memakai data sintetis sampai file HRD tersedia.

### Task 4 — Akun pengguna

**File.** `tests/Feature/Panel/Admin/UserTest.php`, `app/Http/Controllers/Panel/Admin/UserController.php`, `app/Http/Requests/Panel/Admin/SaveUserRequest.php`, `app/Http/Requests/Panel/Admin/ResetUserPasswordRequest.php`, `app/Policies/UserPolicy.php`, `app/Services/Admin/UserManagement.php`, `resources/js/pages/panel/admin/users.tsx`, rute dan sidebar.

- [x] Uji tambah/edit kedua role, transisi dan aktivasi ulang, username sesuai kanonisasi login, maksimum satu Supervisor aktif per departemen, Admin aktif terakhir, pengakhiran sesi saat reset, audit tanpa kredensial, serta 403 di setiap rute. Jalankan tes target sampai gagal.
- [x] Tambahkan rute `/panel/admin/users`, termasuk reset password dan status aktif. Validasi role dan relasi, gunakan penguncian transaksi dan constraint generated column yang ada untuk satu Supervisor aktif. Simpan password lewat cast `hashed`. Reset password merotasi token Ingat saya dan mencabut sesi database akun terkait. Batasi payload audit ke field administratif.
- [x] Tampilkan kartu/tabel dan aksi konfirmasi untuk perubahan akun. Jalankan build, tes target di SQLite dan MySQL, dan `composer ci:check`. Commit `feat(admin): manage panel accounts`.

Commit `845fec4`. Build dan `composer ci:check` lulus. Pest SQLite 267 lulus dengan tiga tes khusus MySQL dilewati, MySQL 8 lulus 270 tes, dan Vitest lulus 80 tes. Tes konkurensi mengonfirmasi dua Admin yang mencoba mengaktifkan Supervisor untuk departemen yang sama hanya menghasilkan satu aktivasi dan satu audit.

Chromium 360, 412, dan 1280 px mengonfirmasi tambah, edit, reset kata sandi, nonaktifkan, aktifkan kembali, 403 Supervisor, dan pencabutan sesi serta cookie Ingat saya lama. Uji keyboard mengonfirmasi fokus setelah dialog ditutup dan setelah validasi gagal. Axe lulus pada daftar mobile dan desktop serta dialog tambah. Toast panel sekarang memakai token warna dari sistem desain.

### Task 5 — Kalender libur

**File.** `tests/Feature/Panel/Admin/HolidayTest.php`, `tests/Feature/Panel/Admin/HolidayImportTest.php`, `app/Http/Controllers/Panel/Admin/HolidayController.php`, `app/Http/Controllers/Panel/Admin/HolidayImportController.php`, Form Request kalender, `app/Policies/HolidayPolicy.php`, `app/Services/Admin/HolidaySpreadsheetImport.php`, `app/Services/Admin/OvertimeCalendar.php`, `app/Services/OvertimeWorkflow.php`, `app/Services/OvertimeLimitChecker.php`, `app/Services/Settings.php`, halaman kalender dan impor di `resources/js/pages/panel/admin/`, rute dan sidebar.

- [x] Uji tanggal libur tambah/edit/hapus, perpindahan tanggal memproses tanggal lama dan baru, impor duplikat dan rollback, serta pemilihan hari istirahat yang menghitung ulang semua tanggal Menunggu yang terdampak. Uji jenis hari dan penanda Disetujui tetap tersimpan, serta 403 untuk Supervisor. Jalankan tes target sampai gagal.
- [x] Tambahkan `/panel/admin/holidays` beserta impor/pratinjau dan pengaturan hari istirahat. Gunakan `OvertimeWorkflow::recalculateDayTypes(array $dates): int`. Rekalkulasi hanya menulis pada Menunggu. Sertakan Disetujui sesuai aturan akumulasi. Periksa agar cache pengaturan tidak membaca atau memublikasikan nilai dari transaksi gagal. Satukan data kalender, rekalkulasi, dan audit dalam transaksi.
- [x] Tampilkan daftar libur, pilihan hari istirahat dan pratinjau impor. Jalankan build, tes target dan `composer ci:check`. Commit `feat(admin): manage the overtime calendar`.

Commit `f1b6a35`. Build dan `composer ci:check` lulus. Pest SQLite 279 lulus dan tiga tes khusus MySQL dilewati. MySQL 8 lulus 282 tes, termasuk tiga tes konkurensi. Vitest lulus 82 tes. Chromium 360, 412, dan 1280 px memverifikasi tambah, edit, hapus, hari istirahat, impor invalid dan valid, serta 403 Supervisor. Axe lulus pada daftar, dialog tambah, dan pratinjau impor yang diuji.

Impor menerima tanggal ISO dan tanggal berformat Excel, termasuk workbook kalender 1904. Pratinjau terikat Admin selama 30 menit dan diperiksa ulang saat konfirmasi. Pergantian nama saja tidak memicu rekalkulasi. Perubahan kalender menyimpan kalender, pembaruan Menunggu, dan audit dalam satu transaksi. Cache hanya dihapus setelah commit.

### Task 6 — Pengaturan lembur

**File.** `tests/Feature/Panel/Admin/OvertimeSettingsTest.php`, `app/Http/Controllers/Panel/Admin/OvertimeSettingsController.php`, `app/Http/Requests/Panel/Admin/SaveOvertimeSettingsRequest.php`, `app/Policies/SettingPolicy.php`, `app/Services/Settings.php`, `app/Services/OvertimeLimitChecker.php`, `resources/js/pages/panel/admin/settings.tsx`, rute dan sidebar.

- [x] Uji cutoff `HH:mm` dengan `12:00`, `24:00`, dan `12:60`, nilai jam nonpositif, durasi maksimum di bawah 24 jam, peringatan Menunggu pada batas yang berubah, audit sebelum/sesudah, dan 403. Jalankan tes sampai gagal.
- [x] Tambahkan `/panel/admin/settings`. Izinkan hanya `yesterday_cutoff_time`, `daily_limit_hours`, `weekly_limit_hours`, dan `max_gross_hours`. Untuk perubahan batas harian/mingguan, hitung ulang per karyawan/minggu yang memiliki pengajuan Menunggu. Pakai kontrak cache, transaksi dan rekalkulasi Task 5.
- [x] Tampilkan nilai pengaturan, satuan, dan error per field. Jalankan build, tes target dan `composer ci:check`. Commit `feat(admin): manage overtime settings`.

Commit `156a43e`. Build dan `composer ci:check` lulus. Pest SQLite 294 lulus dengan tiga tes khusus MySQL dilewati. MySQL 8 lulus 297 tes dan Vitest lulus 83 tes. Chromium 360, 412, dan 1280 px memverifikasi fokus saat validasi, nilai desimal, penyimpanan setelah reload, penerapan durasi ke form publik, serta 403 Supervisor. Axe lulus pada halaman pengaturan yang diuji.

Durasi menerima pecahan jam dengan koma atau titik dan dibulatkan ke menit. Durasi maksimal tetap di bawah 24 jam setelah pembulatan. Perubahan batas harian/mingguan menghitung ulang peringatan Menunggu per karyawan dan minggu dalam transaksi yang sama dengan nilai pengaturan dan audit. Cutoff dan durasi maksimal berlaku untuk validasi berikutnya.

### Task 7 — Audit log

**File.** `tests/Feature/Panel/Admin/AuditLogTest.php`, `app/Http/Controllers/Panel/Admin/AuditLogController.php`, `app/Policies/AuditLogPolicy.php`, `resources/js/pages/panel/admin/audit-logs.tsx`, rute dan sidebar.

- [x] Uji filter aksi, pelaku, dan rentang tanggal WIB, pagination stabil, log tanpa pelaku untuk aksi publik, detail sebelum/sesudah, data sensitif tidak terkirim, serta 403 untuk Supervisor. Jalankan tes target sampai gagal.
- [x] Tambahkan daftar dan detail baca-saja di `/panel/admin/audit-logs`. Urutkan `created_at` lalu ID dari terbaru. Gunakan representasi sebelum/sesudah yang aman untuk ditampilkan, termasuk log historis. Tampilkan teks melalui escaping bawaan React.
- [x] Tampilkan kartu/tabel, filter yang bertahan saat pagination, dan detail yang dapat diakses dengan keyboard. Jalankan build, tes target dan `composer ci:check`. Commit `feat(admin): browse the audit log`.

Commit `c4a3377`. Build dan `composer ci:check` lulus. Pest SQLite 299 lulus dan tiga tes khusus MySQL dilewati. MySQL 8 lulus 302 tes. Vitest lulus 85 tes. Chromium 360, 412, dan 1280 px memverifikasi filter WIB, pagination, navigasi detail dengan keyboard, tautan kembali, aksi publik, dan 403 Supervisor. Axe lulus pada daftar, detail, dan tabel yang diuji.

Snapshot diizinkan berdasarkan aksi, nama field, dan tipe nilai. Log autentikasi dan aksi lama yang tidak dikenali ditampilkan sebagai ringkasan. NIK, kredensial, IP, dan user agent tidak dikirim melalui props daftar maupun detail.

### Task 8 — Verifikasi dan penutupan

- [x] Jalankan build, `composer ci:check`, serta suite MySQL 8 lengkap dengan tes konkurensi. Pastikan implementasi juga sesuai batasan shared hosting.
- [x] Uji browser dengan Admin dan Supervisor pada 360, 412, dan 1280 px. Gunakan fixture sintetis untuk impor yang gagal dan berhasil, perpindahan karyawan, reset akun, perubahan kalender/batas, audit log, dan regresi alur publik.
- [x] Review diff, ukur ulang Lighthouse mobile form dan cek status, catat hasil di Roadmap/Handoff. Push dan verifikasi job CI. Ajukan rencana Fase 6 setelah laporan penutupan.

Fase 5 ditutup pada 2 Desember 2026. Commit kode terakhir `b193905` mengubah kolom masa berlaku kedua pratinjau impor menjadi `DATETIME`. MariaDB 10.6 sebelumnya menambahkan pembaruan waktu otomatis ke kolom pertama bertipe `TIMESTAMP`. Akibatnya, konfirmasi ulang bisa langsung dianggap kedaluwarsa. Tes konfirmasi ulang yang sudah ada membuktikan perbaikan.

- Build dan `composer ci:check` lulus. SQLite 299 lulus dan tiga tes khusus database dilewati. MySQL 8 dan MariaDB 10.6 masing-masing lulus 302 tes, termasuk tiga tes konkurensi. Vitest 85 lulus.
- Browser dengan data sintetis memverifikasi Admin dan Supervisor pada 360, 412, dan 1280 px. Regresi mencakup impor gagal dan berhasil, perpindahan karyawan dengan snapshot riwayat tetap terbaca, reset sesi, kalender dan batas, audit log, form publik hingga bukti bertanda tangan, persetujuan Supervisor, dan cek status.
- Lighthouse 13.6.0 mobile mencapai Performance dan Accessibility 100 pada form, Cek Status, dan Cek Status berisi riwayat. JS awal sekitar 148,6 kB gzip pada form dan 127,9 kB pada Cek Status. Target form 90 kB belum tercapai.
- Pemeriksaan platform Composer serta cache konfigurasi, rute, dan tampilan lulus pada lingkungan lokal. Impor berjalan sinkron dan memakai aset hasil build. MariaDB 10.6 diuji terpisah karena [Hostinger memakai MariaDB di Web dan Cloud Hosting](https://www.hostinger.com/support/1583226-which-database-management-system-is-used-at-hostinger/). Verifikasi akun Hostinger dan UAT jaringan pabrik tetap menjadi bagian Fase 7.
- Job `ci` dan `mysql` lulus pada commit kode `b193905` dengan PHP 8.3 dan Node 22. [GitHub Actions](https://github.com/DanarArrsyd/si-lembur/actions/runs/46913215826).

Usulan Fase 6. Setelah template asli tersedia, petakan lembar dan sel template, lalu implementasikan filter bulan kalender dan scope departemen. Ekspor mencakup pengajuan Disetujui. Tes memeriksa isi dan tipe sel, pembulatan jam, nama file, scope Supervisor/Admin, dan audit.
