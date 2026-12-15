# Revisi, riwayat, dan status Sidang TA dan Yudisium

## URL publik dan pengujian akses Yudisium

- Pendaftaran, riwayat, dokumen final dan draf, panduan, pengaturan periode, serta detail pelaksanaan memakai UUID acak pada tautan baru. Pilihan periode Yudisium pada filter juga memakai UUID. ID internal dan relasi basis data dipertahankan.
- Migrasi `2026_12_15_000001_add_public_ids_to_graduation_routes.php` mengisi UUID pada data yang sudah ada. Jalankan migrasi saat deploy. Permintaan GET angka lama dialihkan ke UUID hanya setelah pemeriksaan akses berhasil. Pemeriksaan pemilik, prodi, semester, dan hak tindakan tetap berlaku.
- Respons draf menyembunyikan lokasi penyimpanan dokumen. Pratinjau draf mengirim PDF, JPEG, dan PNG dengan `nosniff` dan `private, no-store`. Format lain dikirim sebagai lampiran.
- Sebanyak 163 pengujian Yudisium dan regresi URL Sidang TA lulus menggunakan SQLite sementara. Kompilasi Blade lulus. Patch kode dan tes diterapkan di `dadu/formYudisium` dan `dadu-test`. Pengujian dilakukan di workspace lokal.

## 1. Tenggat revisi mahasiswa

- Pengajuan berstatus **Perlu Revisi** tetap berstatus demikian ketika jadwal revisi berakhir. Scheduler berhenti menolak pengajuan otomatis.
- Setelah tenggat, halaman mahasiswa menampilkan status pengajuan. Tombol revisi dan tindakan draft revisi disembunyikan. Tautan form mengarah ke detail, dan server menolak usaha menyimpan atau mengirim revisi lewat tautan lama. Setelah rentang revisi dibuka kembali, tindakan mahasiswa tersedia lagi.
- Admin dapat meninjau berkas serta meminta revisi setelah tenggat mahasiswa. Selama mahasiswa sedang dalam jendela revisi, admin dapat mengembalikan pengajuan ke **Menunggu Peninjauan** melalui tabel sebelum mengubah dokumen.
- Pembersihan draft kedaluwarsa tetap berjalan dan mempertahankan pengajuan serta berkas finalnya. Sistem menyimpan riwayat penolakan otomatis yang pernah tercatat. Admin dapat membuka kembali pengajuan lama lewat tindakan yang tersedia.

## 2. Identitas petugas di riwayat

- Riwayat yang dapat dibaca mahasiswa atau dosen menggunakan **Akademik Kampus Telkom Surabaya** untuk tindakan petugas yang memiliki pelaku tercatat. Peristiwa mahasiswa di riwayat pengajuan memakai label tindakan tanpa nama.
- Petugas berwenang tetap dapat melihat identitas pada audit internal. Dosen tetap mengikuti batas program studi dan semester aktif. Hak peninjauan biasa yang terlanjur terpasang pada role Pelaksana tidak memberikan wewenang mengubah status Yudisium.

## 3. Perubahan status dari tabel admin

- **Pendaftaran Sidang TA** memakai satu form bulk untuk mengubah **Validasi Surat Pernyataan**, **Status Pengajuan**, atau keduanya. Pengaturan yang dibiarkan kosong mempertahankan nilai lama. Opsi status pengajuan tersedia per baris.
- **Pendaftaran Yudisium** menyediakan status pengajuan per baris dan bulk. Pilihan status di kedua pendaftaran adalah **Menunggu Peninjauan**, **Perlu Revisi**, dan **Ditolak**. Revisi dan penolakan memerlukan catatan. Revisi mengikuti pemeriksaan berkas yang sudah berlaku.
- **Pelaksanaan Sidang TA** dan **Pelaksanaan Yudisium** memakai proses pemeriksaan yang sama untuk hasil per baris dan bulk. Sidang TA mensyaratkan jadwal yang sudah ditetapkan. Yudisium meminta alasan jika hasilnya Pending. Pembatalan hasil final tetap melalui Tinjau.
- Server memeriksa wewenang, status yang dapat diubah, dan versi pengajuan. Jika satu baris dalam perubahan gabungan gagal, perubahan untuk seluruh pilihan dibatalkan.

## 4. Unggahan wisuda mahasiswa

- Tahap 3 Sidang TA memakai satu unggahan **Bukti Pembayaran Wisuda**. Mahasiswa dapat mengunggah surat pada input yang sama. Tanggal pembayaran opsional untuk pengajuan yang belum membayar.
- Admin tetap menandai surat dengan **Pending**. Yudisium mengikuti status pembayaran sampai admin mengonfirmasi pembayaran lewat Data Akademik.

## 5. Label periode

- **Tanggal Revisi Mahasiswa** menggantikan **Tanggal Verifikasi Berkas** di pengaturan periode dan ringkasan jadwal Sidang TA serta Yudisium.

## Verifikasi

- Uji menggunakan database SQLite sementara. Skema dan data produksi tidak berubah.
- Sebanyak 190 pengujian terarah lulus. Build aset dan kompilasi Blade berhasil.
- Rangkaian pengujian yang lebih luas menghasilkan 853 lulus, 8 dilewati, dan 80 gagal. Seluruh nama pengujian yang gagal juga gagal pada commit awal `c87c3b5` dalam konfigurasi yang sama. Commit awal menghasilkan 112 kegagalan.
- Sebanyak 62 file kode dan pengujian diperiksa di kedua checkout. Isinya selaras. Catatan ini disimpan di `dadu-test`.

## Pemeriksaan keamanan lanjutan

- Jalur Yudisium lama untuk sinkronisasi, penghapusan pengajuan, dan pengaturan periode sekarang memakai pembatasan petugas. Dosen dengan izin lama yang tertinggal tetap terbatas pada tampilan baca sesuai prodi dan semester.
- Sinkronisasi oleh pemilik pengajuan lama hanya dapat berjalan pada semester aktif saat revisi terbuka. Penghapusan berkas lama memeriksa kembali status selama transaksi. Penghapusan draft Yudisium memerlukan izin sesuai jenis draft.
- Sidang TA dan Yudisium menolak pembukaan pengajuan lama jika mahasiswa sudah mempunyai persetujuan yang berlaku atau sudah lulus. Ini juga berlaku untuk perubahan status dari tabel.
- Unduhan final dan draft Sidang TA memakai `Cache-Control: private, no-store` dan `X-Content-Type-Options: nosniff`. Pengujian mencakup pemilik, dosen, petugas, privasi riwayat, versi pengajuan, serta kontrol revisi.
- Sebanyak 209 pengujian terarah lulus. Pengujian Yudisium memakai foreign key SQLite aktif. Pengujian TA yang menyertakan skema KRS memakai foreign key SQLite nonaktif karena fixture lama. Pemeriksaan dilakukan di workspace lokal. Deploy dan konfigurasi production berada di luar pemeriksaan.
- Audit lockfile menemukan 55 advisori Composer pada 12 paket, termasuk tiga berlevel tinggi. Audit npm menemukan tiga advisori, termasuk satu berlevel tinggi. Pembaruan dependency masih terbuka. Prioritas paket berlevel tinggi mencakup Laravel, Symfony HTTP Kernel, Symfony YAML dan `follow-redirects`. [Advisori Laravel](https://github.com/laravel/framework/security/advisories/GHSA-c25c-x5r7-2v5m), [advisori Symfony HTTP Kernel](https://symfony.com/cve-2026-133743), [advisori Symfony YAML](https://github.com/symfony/symfony/security/advisories/GHSA-hwfg-qwvh-2wfx), [advisori follow-redirects](https://github.com/advisories/GHSA-mrwp-f3q8-3g9p).

## Penyesuaian tampilan dan validasi mahasiswa

- Beranda menampilkan jadwal pendaftaran Sidang TA dan Yudisium sesuai keadaan periode. Saat terbuka, mahasiswa yang memiliki pengajuan masuk ke daftar pengajuan dan riwayat melalui **Lihat pengajuan**. Saat ditutup, jadwal milik pengajuan pada semester aktif tetap dapat terlihat dan riwayat dapat diakses dari sidebar.
- Tanggal Tahap 3 wajib terisi sebelum tahap berikutnya dan pengiriman. Validasi menolak tanggal kosong yang dikirim dari form. Form tetap memakai input dan label yang sama tanpa petunjuk tambahan. Pengajuan lama yang tanggalnya kosong dapat melengkapi tanggal ketika menjalani revisi.
- Setelah tenggat revisi, **Detail** dan **Riwayat** tersedia untuk dibaca. Tombol **Mulai revisi**, **Detail Revisi**, dan tindakan revisi di halaman detail hanya tersedia selama revisi boleh dilakukan.
- Sebanyak 140 pengujian terarah lulus, termasuk pengajuan ditolak atau disetujui ketika periode dibuka kembali, akses riwayat setelah tenggat, serta pengisian tanggal pada revisi lama. Build aset dan kompilasi Blade lulus. Kode dan pengujian diselaraskan ke kedua checkout.

## Audit penyesuaian mahasiswa

- Pengujian memastikan parameter NIM di URL Beranda tidak mengubah identitas mahasiswa, dan akses langsung ke Detail atau Riwayat mahasiswa lain menghasilkan 403 untuk kedua layanan.
- Server Sidang TA memeriksa tanggal saat menyimpan dan mengirim form. Pemeriksaan menggunakan format tanggal kalender `YYYY-MM-DD`, rentang yang dapat disimpan database, dan batas hari ini. Draf yang sudah ditinjau tetap diperiksa ulang saat pengiriman.
- Setelah tenggat Yudisium, URL lama untuk menyimpan, meninjau, mengirim, dan menyinkronkan revisi milik mahasiswa ditolak. Jalur Yudisium lama memeriksa ulang pengajuan dan periode di dalam transaksi, serta mempertahankan periode asal dari database.
- Sebanyak 205 pengujian terarah lulus, terdiri dari 132 tes Sidang TA dan 73 tes Yudisium. Pengujian SQLite TA memakai foreign key nonaktif karena fixture KRS lama. Yudisium memakai foreign key aktif. Kode dan pengujian diselaraskan ke kedua checkout. Audit ini berfokus pada perubahan mahasiswa terakhir.

## Pembayaran wisuda untuk lulusan Sidang TA sebelum DADU

- Petugas yang sudah memeriksa pembayaran membuka **Data Akademik → Mahasiswa → Edit Data Yudisium & Tugas Akhir**, memilih **LUNAS**, mencentang **Konfirmasi pembayaran wisuda untuk Yudisium**, lalu menyimpan. Checkbox tersedia saat memilih LUNAS pada form yang sama.
- Jalur ini memenuhi syarat pembayaran Yudisium jika mahasiswa lulus Sidang Tingkat 3 dan belum punya pengajuan Sidang TA di DADU. Sistem menyimpan konfirmasi eksplisit melalui migrasi baru. Data LUNAS dari impor atau edit dropdown saja belum memenuhi syarat jalur ini. Pembayaran yang berubah menjadi belum lunas membatalkan konfirmasi.
- Mahasiswa dengan pengajuan Sidang TA di DADU tetap menggunakan bukti yang terverifikasi atau konfirmasi setelah dokumen ditandai Pending pada pengajuan yang disetujui.
- Sinkronisasi menerima `mk_belum_lulus: []` sebagai daftar kosong yang terkonfirmasi. Field yang tidak disertakan mempertahankan data yang sudah tercatat. Jika belum ada data, status tetap belum terkonfirmasi. Petugas dapat mengisikan `-` sesudah memeriksa bahwa mahasiswa memang tidak memiliki mata kuliah belum lulus.
- Pengujian menghasilkan 95 tes inti lulus dan 37 tes impor lulus. Satu tes lama untuk penghapusan otomatis profil akademik gagal juga pada versi awal dengan konfigurasi SQLite tanpa foreign key. Build Vite dan kompilasi Blade lulus.
- Migrasi baru diuji di basis data SQLite sementara. Jalankan migrasi ketika perubahan ini dideploy.

### Audit keamanan konfirmasi wisuda

- Regression test memastikan mahasiswa dan dosen dengan izin edit mahasiswa yang tertinggal tetap tidak bisa mengonfirmasi pembayaran. Impor boleh memperbarui nilai status sesuai aturan, tetapi field konfirmasi yang disertakan di JSON tidak dapat mencatat konfirmasi petugas. Form lama juga ditolak jika status pembayaran sudah diubah sejak form dibuka.
- Jalur revisi Yudisium lama sekarang membaca pemeriksaan pembayaran dan MK Belum Lulus yang sama dengan form baru sebelum mengirim. Aksi simpan tetap mempertahankan status Perlu Revisi.
- Impor akademik resmi memperlakukan teks kosong sebagai data mata kuliah yang belum terkonfirmasi. Daftar eksplisit `[]` dan tanda `-` tetap berarti kosong terkonfirmasi.
- Sebanyak 150 tes terarah lulus. Rangkaian impor menggunakan SQLite dengan foreign key nonaktif dan mengecualikan satu tes penghapusan profil yang telah gagal pada baseline dalam konfigurasi tersebut.

## Riwayat konfirmasi pembayaran dan catatan koreksi

- Checkbox **Konfirmasi pembayaran wisuda untuk Yudisium** kembali kosong setelah penyimpanan berhasil. Status pembayaran dan waktu konfirmasi yang sudah dicatat tetap tersimpan. Centang ulang jika petugas ingin mencatat konfirmasi baru.
- Di kartu **Pembayaran Wisuda**, buka **Riwayat konfirmasi pembayaran wisuda** untuk melihat waktu dan petugas. Riwayat membedakan konfirmasi lewat checkbox dari perubahan status ke LUNAS dan membaca catatan lama dari audit yang tersedia.
- **Catatan koreksi (opsional)** tersimpan di `student_academic_data_edits.note`. Kartu **Catatan koreksi** menampilkan isi catatan, waktu, dan petugas. Kedua riwayat menampilkan entri terbaru terlebih dahulu dan tertutup pada pembukaan awal.
- Riwayat hanya ditampilkan kepada petugas berwenang. Perubahan ini memakai tabel audit yang sudah ada dan tidak menambah migrasi. Sebanyak 102 tes terarah lulus.

### Audit privasi riwayat akademik

- Riwayat konfirmasi wisuda dan catatan koreksi hanya dimuat untuk role aktif `admin` atau `Akademik` yang dapat membuka Edit Data Yudisium & Tugas Akhir. Izin `student_update` pada role lain tidak mengungkap riwayat, meski URL edit dibuka langsung.
- Panel persyaratan di Form Pendaftaran Yudisium hanya menampilkan status pembayaran. Tes memastikan nama petugas, isi catatan koreksi, dan riwayat konfirmasi tidak ada pada respons form mahasiswa.
- Pengujian mencakup perpindahan role aktif, pemisahan riwayat antar mahasiswa, output catatan dan nama sebagai teks, dan pelarangan cache. Sebanyak 107 tes terarah lulus.
