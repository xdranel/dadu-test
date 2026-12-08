# Penyalinan Review Peminjaman Ruangan dan filter catatan sinkronisasi

- Sumber `dadu/` berada di branch `peminjamanRuangan` dengan HEAD dasar `648158f`.
- Tujuan `dadu-test/` berada di branch `main`. Salinan hanya memuat perubahan fitur di bawah ini.
- Perubahan tidak membutuhkan migrasi database baru. Deploy VPS mengikuti proses update `dadu-test` karena ada Blade dan kelas Tailwind yang berubah.

## File aplikasi

- `app/Http/Controllers/RoomBookingController.php` menambah detail untuk Tinjau, filter status, edit keperluan, persetujuan kembali, dan pemuatan riwayat petugas.
- `app/Http/Controllers/SyncController.php` dan `app/Support/SyncImportIssues.php` membentuk data kategori untuk catatan sinkronisasi. Pada `dadu-test`, detail impor ruangan menerima catatan lama berformat teks maupun objek yang menyimpan nomor record.
- `routes/web.php` menambah URL Tinjau Peminjaman dan rincian log impor jadwal ruangan dengan hak akses yang berlaku.
- `resources/views/room-bookings/review.blade.php`, `resources/views/room-bookings/edit.blade.php`, dan `resources/views/room-bookings/partials/review-card.blade.php` diperbarui.
- `resources/views/room-bookings/show.blade.php` adalah halaman baru untuk detail dan riwayat tindakan petugas.
- `resources/views/sync/index.blade.php` dan `resources/views/sync/issues-modal.blade.php` menampilkan pencarian NIM dan filter Berhasil, Gagal, serta Dilewati. Untuk log yang hanya menyimpan jumlah berhasil, modal menampilkan ringkasan.

## File pengujian

- `tests/Feature/RoomBookingAdminEditTest.php`
- `tests/Feature/RoomBookingFeatureCompleteTest.php`
- `tests/Feature/RoomBookingSharedAvailabilityTest.php`
- `tests/Feature/SyncImportDetailsTest.php`

Saat membawa perubahan ke branch lain, gabungkan penambahan pada `routes/web.php` dan `SyncImportDetailsTest.php` dengan versi branch tujuan. Di `dadu-test` kedua file tersebut sudah memiliki rute Aksi Khusus dan pengujian performa log yang dipertahankan.

## Filter Daftar Peminjaman Saya dan pengujian akses

- `app/Http/Controllers/RoomBookingController.php` memakai filter kode ruangan, tanggal sesi, dan status untuk daftar milik akun yang sedang login. Paginasi meneruskan parameter filter yang valid.
- `resources/views/room-bookings/index.blade.php` menampilkan filter dan membatasi tombol pembatalan pada pengajuan biasa yang masih menunggu.
- `app/Services/RoomBookingTransitionService.php` dan controller memeriksa kembali status pembatalan setelah pengajuan dikunci. Salinan pada branch `peminjamanRuangan` juga menambah pemeriksaan peran peminjam untuk URL detail kalender.
- Pengujian pada `tests/Feature/RoomBookingAdminAccessTest.php`, `tests/Feature/RoomBookingAdminEditTest.php`, dan `tests/Feature/RoomBookingFeatureCompleteTest.php` mencakup kepemilikan data, akses kalender, perubahan status saat pembatalan, dan pengiriman ulang persetujuan.
