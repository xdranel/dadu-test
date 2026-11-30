# Implementasi desain Yudisium

> Gunakan `superpowers:subagent-driven-development` atau `superpowers:executing-plans` untuk mengerjakan dan memeriksa setiap tahap.

**Tujuan** Menyelaraskan halaman Yudisium untuk mahasiswa dan petugas dengan pola visual Sidang TA.

**Arsitektur** Gunakan Blade, komponen DADU, Tailwind, dan Alpine yang sudah ada. Pertahankan kontrak form, rute, keputusan, hak akses, dan pemisahan pengajuan modern serta historis.

**Rancangan** [Penyelarasan desain Yudisium](../specs/2026-11-30-penyelarasan-desain-yudisium.md)

## Pekerjaan

- [x] **Review dan pengelolaan**. Sesuaikan `admin/graduation_registrations/modern-index`, `graduation_periods/index`, dan `graduation_form_guides/index`. Pakai `review-counts`, kartu filter, aksi ekspor hijau, pengaturan jadwal yang dapat dilipat, dan pola daftar panduan Sidang TA. Uji daftar, periode kosong, dan izin panduan lewat tes Review, Periode, dan Panduan Yudisium.
- [x] **Pendaftaran mahasiswa**. Sesuaikan `graduation_registrations/modern-index`, `modern-start`, `modern-wizard`, `modern-review`, serta partial jadwal dan akademik. Jadwal mengikuti visibilitas Yudisium. Form tiga tahap, conditional field, versi draft, serta modal pernyataan mengikuti kontrak yang berjalan. Uji alur halaman, simpan, tinjau, dan kirim pada `GraduationDraftFlowTest`.
- [x] **Detail modern**. Sesuaikan `admin/graduation_registrations/modern-show`, `graduation_registrations/modern-receipt`, dan `modern-revision`. Gunakan kartu data mahasiswa dan ringkasan, berkas per tahap, timeline, dan pratinjau. Metadata peristiwa tersedia untuk petugas dan riwayat mahasiswa memakai daftar peristiwa yang sudah diizinkan. Uji keputusan petugas, akses detail mahasiswa, dan catatan revisi.
- [x] **Pengajuan historis**. Selaraskan shell, kartu utama, dan aksi pada tampilan historis `admin/graduation_registrations/show`, `graduation_registrations/show`, dan `graduation_registrations/edit` sambil menjaga form, akses, dan data versi lama. Uji rute pengajuan historis.
- [x] **Integrasi**. Periksa layout layar kecil, kartu periode kosong atau selesai, tahap bersyarat, audit tersembunyi dari mahasiswa, dan jalur download. Jalankan tes PHP Yudisium dan Sidang TA, tes JavaScript, serta build aset. Selaraskan file aplikasi yang terverifikasi ke `dadu`.

## Verifikasi

- 113 tes PHP Yudisium dan Sidang TA lulus pada SQLite dan MySQL.
- 26 tes JavaScript dan build aset lulus.
- Review pada desktop 1366 × 900 dan form mahasiswa pada ponsel 390 × 850 diperiksa dengan data sintetis dan JavaScript aktif.
- File tampilan dan tes yang diubah cocok pada `dadu` dan `dadu-test`.
