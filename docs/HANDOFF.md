# Handoff — SI-LEMBUR

Updated: 2026-12-02 22:21 WIB by Codex

## Goal

Siapkan Fase 6 Export Excel sesuai PRD setelah Fase 5 ditutup. Tunggu template payroll asli dan persetujuan rencana Fase 6.

## Done

- Fase 1–3 selesai. Detail dan hasil verifikasi ada di [Roadmap](ROADMAP.md) serta [rencana Fase 3](superpowers/plans/2026-11-27-fase-3-form-publik.md). [CI Fase 3](https://github.com/DanarArrsyd/si-lembur/actions/runs/46030508425) lulus.
- Fase 4 selesai dan sudah di GitHub pada `964f662`. [Rencana Fase 4](superpowers/plans/2026-11-27-fase-4-area-supervisor.md) memuat hasil per task. [CI pada penutupan Fase 4](https://github.com/DanarArrsyd/si-lembur/actions/runs/46109090638) lulus.
- Fase 5 Task 1: Departemen (`3da0855`). Penonaktifan memeriksa tanggungan aktif setelah mengunci baris departemen.
- Task 2: Master Karyawan (`b6b9750`). Perpindahan departemen mengubah lookup aktif dan mempertahankan snapshot pengajuan.
- Task 3: Impor Karyawan (`6e45487`). Pratinjau .xlsx 2 MB/500 baris, token per Admin, validasi ulang, upsert NIK, dan audit atomik. Format diuji dengan data sintetis.
- Task 4: Akun Pengguna (`845fec4`). Admin dapat membuat, mengedit, menonaktifkan, mengaktifkan ulang, dan mereset kata sandi. Akun Admin aktif terakhir terlindungi. Reset kata sandi dan penonaktifan mencabut sesi database serta token Ingat saya.
- Verifikasi Task 4: build dan `composer ci:check` lulus. Pest SQLite 267 lulus, 3 tes khusus MySQL dilewati. MySQL 8 lulus 270 tes, termasuk tiga tes konkurensi. Vitest lulus 80 tes. Chromium 360/412/1280 px memverifikasi alur akun, 403 Supervisor, sesi dan cookie lama, fokus keyboard, serta axe pada daftar dan dialog yang diuji.
- Task 5: Kalender Libur (`f1b6a35`). Admin mengelola tanggal libur dan hari istirahat mingguan serta mengimpor .xlsx dengan pratinjau. Perubahan jadwal menghitung ulang jenis hari dan peringatan pengajuan Menunggu. Snapshot Disetujui tetap tersimpan.
- Verifikasi Task 5: build dan `composer ci:check` lulus. Pest SQLite 279 lulus, 3 tes khusus MySQL dilewati. MySQL 8 lulus 282 tes, termasuk tiga tes konkurensi. Vitest lulus 82 tes. Chromium 360/412/1280 px memverifikasi kalender, impor, 403 Supervisor, navigasi keyboard, serta axe pada layar yang diuji.
- Task 6: Pengaturan Lembur (`156a43e`). Admin dapat mengubah cutoff Kemarin, batas harian/mingguan, dan durasi maksimal. Perubahan batas menghitung ulang peringatan Menunggu per karyawan dan minggu. Snapshot Disetujui ikut dihitung sebagai akumulasi.
- Verifikasi Task 6: build dan `composer ci:check` lulus. Pest SQLite 294 lulus, 3 tes khusus MySQL dilewati. MySQL 8 lulus 297 tes. Vitest lulus 83 tes. Chromium 360/412/1280 px memverifikasi validasi, fokus, penyimpanan, penerapan pada form publik, 403 Supervisor, dan axe.
- Task 7: Audit Log (`c4a3377`). Admin dapat memfilter aksi, pelaku, dan tanggal WIB, lalu melihat snapshot sebelum/sesudah yang disaring. Pagination dan tautan kembali mempertahankan filter.
- Verifikasi Task 7: build dan `composer ci:check` lulus. Pest SQLite 299 lulus dan 3 tes khusus MySQL dilewati. MySQL 8 lulus 302 tes dan Vitest lulus 85 tes. Chromium 360/412/1280 px dan axe lulus untuk layar daftar serta detail yang diuji.

- Task 8: Fase 5 ditutup. Commit `b193905` memperbaiki masa berlaku pratinjau impor pada MariaDB. SQLite 299 lulus, MySQL 8 dan MariaDB 10.6 masing-masing 302 lulus, Vitest 85 lulus, dan browser lintas fitur lulus. [CI commit kode Fase 5](https://github.com/DanarArrsyd/si-lembur/actions/runs/46913215826) lulus.

## In progress

- Fase 6–7 masih terbuka. Fase 6 menunggu template asli dan persetujuan rencana.

## Next step

1. Minta template Excel payroll asli beserta contoh hasil yang diharapkan jika tersedia.
2. Petakan lembar, sel, format jam, dan perilaku formula. Susun rencana Fase 6 untuk persetujuan sebelum implementasi.

## Decisions

- Semua mutasi akun memakai rute Admin dengan Policy dan transaksi. Pengaktifan Supervisor mengunci baris departemen yang sama dengan alur penonaktifan departemen dan memakai constraint DB untuk satu Supervisor aktif per departemen.
- Live session di production menggunakan driver database pada database aplikasi sesuai `DEPLOY.md`. Audit akun menyimpan atribut administratif. Reset hanya mencatat aksi dan pelaku.
- Form publik dan panel memakai layout yang dinyatakan per halaman. Komponen publik memakai `clsx` agar `tailwind-merge` tetap di bundle panel.
- Status publik di `main` mengikuti keputusan tertulis di rencana Fase 3. Halaman sukses memakai tautan bertanda tangan 24 jam.
- Perubahan kalender memakai lock eksklusif dan mutasi lembur memakai lock bersama. Data kalender, rekalkulasi, dan audit disimpan atomik. Impor memakai pratinjau per Admin dengan masa berlaku 30 menit.
- Perubahan pengaturan memakai lock eksklusif yang sama dengan kalender. Pengaturan dibaca langsung dari DB di dalam transaksi, cache bersama dihapus setelah commit, dan audit mencatat nilai yang berubah.

## Open issues / risks

- HRD: file data karyawan untuk UAT impor, konfirmasi hari istirahat mingguan, dan template Excel payroll untuk Fase 6.
- Follow-up audit: konfirmasi privasi Cek Status sebelum data asli dipakai, terapkan keputusan Arial pada `main`, dan verifikasi retensi pratinjau serta konflik kode/nama departemen sebelum impor HRD.
- Anggaran awal form 90 KB gzip belum tercapai, dengan pengukuran Task 8 sebesar 148,6 kB. Lighthouse mobile mencapai Performance dan Accessibility 100 pada form dan Cek Status. Uji waktu pengisian karyawan di jaringan pabrik saat UAT.
- Teks UI Fase 3 yang menunggu konfirmasi tercatat di handoff sebelumnya (`6d6fb7e`). Temuan lintas fase tercatat di bagian akhir rencana Fase 3.

## Commands

- Dev: `composer run dev`. Build: `npm run build`.
- Cek lengkap lokal setelah build: `composer ci:check`. Untuk suite MySQL, gunakan database pengujian terisolasi.
- Jika Composer segfault di Mac, gunakan opsi PHP `-d disable_functions=curl_multi_exec`. `migrate:fresh` mengosongkan database yang dituju.
