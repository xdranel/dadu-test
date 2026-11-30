# Penyelarasan desain Yudisium dengan Sidang TA

## Tujuan

Petugas dan mahasiswa memakai pola halaman yang sudah dikenal dari Sidang TA. Label, data akademik, dokumen, predikat, jadwal, dan keputusan memakai istilah serta aturan Yudisium. Gunakan komponen DADU yang sudah tersedia untuk kartu, filter, tombol, penghitung, modal, dan riwayat. Masukan, tautan, serta tombol mengikuti hak akses dan status pengajuan Yudisium.

## Admin dan petugas

| Halaman | Acuan | Rancangan |
| --- | --- | --- |
| Review Yudisium | Review Sidang TA dan Review Pelaksanaan Sidang TA | Judul **Review Yudisium** pada header aplikasi. Kartu periode aktif selebar konten dengan tombol **Kelola Periode**. Kartu filter, penghitung dalam satu kartu, dan tabel berada di bawahnya. |
| Tinjau pengajuan | Peninjauan Pendaftaran Sidang TA dan Detail Pelaksanaan Sidang TA | Kartu periode, identitas mahasiswa, dan tombol kembali di posisi yang familiar. Ringkasan peserta berisi dua subkartu **Data Mahasiswa** dan **Ringkasan Pengajuan**. Sesudahnya tampil persyaratan akademik, berkas per tahap, koreksi plagiasi, keputusan, dan riwayat status. |
| Kelola Periode | Pengaturan Periode Sidang TA | Form tambah periode dan kartu periode yang dapat dibuka atau dilipat. Kelompokkan tanggal pendaftaran dan verifikasi/revisi secara terpisah. Tiga pengaturan tetap ditampilkan, yaitu pendaftaran aktif, revisi aktif, dan tampilkan jadwal ke mahasiswa. |
| Panduan Form Yudisium | IT Panel → Panduan Form Sidang TA | Gunakan pola daftar panduan, kartu/form tambah, pratinjau, dan aksi edit/hapus. Pertahankan slot panduan Yudisium sesuai tahapan form. |

### Review Yudisium

```text
Review Yudisium
┌ Periode aktif ─────────────────────────────────────────── [Kelola Periode] ┐
│  Pendaftaran Yudisium                 Verifikasi Berkas                    │
└───────────────────────────────────────────────────────────────────────────┘
┌ Filter ───────────────────────────────────────────────────────────────────┐
│  Nama atau NIM   Periode   Status   Program Studi                           │
│  Mengajukan predikat       Kriteria prestasi                                │
│  [Terapkan] [Reset] [Export Excel]                                          │
└───────────────────────────────────────────────────────────────────────────┘
   Total   Menunggu peninjauan   Perlu revisi   Disetujui   Ditolak   Dibatalkan
   Mahasiswa | Periode / Prodi | Predikat | Status | Dikirim | Aksi
```

- Kartu periode mengikuti kalender Yudisium. Pakai tampilan hitung mundur yang sama untuk masing-masing jadwal. Jika periode terpilih sudah selesai, kartu dapat dibuka untuk mengecek tanggalnya.
- Gunakan `filter-card`, `campus-label`, dan input DADU yang sama dengan Review Sidang TA. Pertahankan enam filter, termasuk predikat dan kriteria. **Export Excel** berwarna hijau, memakai ikon, dan mengikuti filter yang diterapkan.
- Pakai komponen penghitung Review Sidang TA, termasuk angka **Total** merah. Paginasi, status kosong, dan tampilan periode historis berada dalam kartu tabel. Tombol **Tinjau** membuka pengajuan mahasiswa tersebut.

### Detail peninjauan

- Tampilkan nama, NIM, prodi, periode, waktu kirim, dan status dari data yang sudah ada. Ringkasan pengajuan memuat predikat dan kriteria bila diajukan. Angka plagiasi mahasiswa dan hasil koreksi petugas dibedakan melalui labelnya.
- Susun berkas mengikuti tiga tahap Yudisium. Setiap kartu berkas berisi nama berkas, status berlabel, tombol pratinjau, dan tindakan yang tersedia. Gunakan pola modal pratinjau dan warna verifikasi Sidang TA.
- Kelompokkan keputusan pengajuan dalam satu kartu. Tempatkan **Riwayat Status** di bawah keputusan dan gunakan komponen timeline Sidang TA dengan label tindakan Yudisium. Petugas dapat membuka detail peristiwa untuk melihat transisi dan metadata audit yang tersedia. Riwayat mahasiswa memakai jenis peristiwa dan catatan yang memang ditujukan untuk mahasiswa.

## Mahasiswa

| Halaman | Acuan | Rancangan |
| --- | --- | --- |
| Pendaftaran Yudisium | Pendaftaran Sidang TA | Jadwal periode yang ditampilkan, kartu pengajuan aktif atau draft sesuai kondisi, lalu tabel **Riwayat Pengajuan**. |
| Pilih periode dan isi form | Form Pendaftaran Sidang TA | Gunakan input dan tombol DADU. Penanda tahap serta form ada di kiri, panel data mahasiswa dan persyaratan di kanan. Pada layar sempit, panel ikut tersusun di bawah form. |
| Tinjau sebelum kirim | Tinjau Pendaftaran Sidang TA | Ringkasan sesuai tahap, pratinjau berkas, tindakan kembali dan kirim, serta modal pernyataan. Tampilkan alasan pengiriman terblokir dekat tindakan kirim. |
| Detail pengajuan | Detail Pelaksanaan Sidang TA | Kartu **Info Pengajuan** dengan dua subkartu **Data Mahasiswa** dan **Ringkasan Yudisium**, lalu kartu berkas. Riwayat pengajuan memakai timeline pendaftaran Yudisium agar mahasiswa dapat melihat perkembangan dan catatan yang ditujukan kepadanya. |
| Perbaikan pengajuan | Rekap perbaikan Pendaftaran Sidang TA | Tampilkan catatan petugas dan berkas yang harus diganti. Tombol **Mulai/Lanjutkan Perbaikan** mengikuti kondisi draft revisi dan jadwal verifikasi. |

### Halaman pendaftaran dan form

```text
Pendaftaran Yudisium
┌ Jadwal pendaftaran ─────────────┐  ┌ Jadwal verifikasi berkas ─────────────┐
└────────────────────────────────┘  └─────────────────────────────────────┘
┌ Tindakan sesuai kondisi pengajuan ───────────────────────────────────────┐
│ Mulai Pendaftaran / Lanjutkan Draft / Lihat Pengajuan / Detail Revisi      │
└──────────────────────────────────────────────────────────────────────────┘
┌ Riwayat Pengajuan ────────────────────────────────────────────────────────┐
│ Periode | Dikirim | Status | Aksi                                          │
└───────────────────────────────────────────────────────────────────────────┘

┌ Tahap form Yudisium ───────────────────────┐  ┌ Data mahasiswa & TA ────────┐
│ 1 Data Dasar · 2 Dokumen · 3 Predikat       │  │ Persyaratan Yudisium        │
│ Input tahap dan berkas                     │  │ Daftar mata kuliah          │
│ [Kembali] [Simpan / Lanjutkan]              │  │ mengulang dan belum lulus   │
└───────────────────────────────────────────┘  └────────────────────────────┘
```

- Tampilkan kartu jadwal dengan aturan `visibleToStudents()` dan tombol mulai pendaftaran dengan `openForRegistration()`. Pengaturan tampilan jadwal dapat ditentukan terpisah dari akses pendaftaran. Tampilkan **Draft Tersimpan** bila ada draft aktif. Ketika ada pengajuan yang sedang ditinjau, tampilkan **Lihat Pengajuan**. Saat mahasiswa diminta memperbaiki berkas, tampilkan **Detail Revisi** sebagai tindakan utama.
- Pertahankan tiga tahap, yaitu **Data Dasar**, **Kelengkapan Dokumen**, dan **Predikat Kelulusan**. Masukan bersyarat seperti perubahan judul TA, PDM, surat pemakluman EPRT, dan kriteria predikat tetap tampil sesuai data dan pilihan mahasiswa.
- Pisahkan ringkasan data kampus dari input mahasiswa. Pakai hijau untuk syarat terpenuhi, merah untuk syarat yang gagal dengan data tersedia, abu-abu untuk data yang belum tersedia, dan kuning untuk kondisi tindak lanjut seperti berkas menunggu verifikasi atau EPRT yang memerlukan surat pemakluman. Tampilkan label status dan pesan validasi dekat input atau berkas yang perlu diperbaiki.
- Modal pengiriman membawa pernyataan Yudisium. Tombol konfirmasi aktif setelah mahasiswa mencentang pernyataan. Kartu detail menempatkan status dan periode setelah nama mahasiswa, dengan tombol kembali seragam seperti detail Sidang TA.

## Cara menggunakan komponen

Pakai gaya `campus-card`, `filter-card`, `campus-input`, `campus-select`, dan varian `btn` dari DADU. Gunakan kembali penghitung `review-counts`, hitung mundur periode, serta pola timeline dan modal dari Sidang TA melalui data Yudisium. Komponen yang menerima data berkaitan dengan berkas atau riwayat harus tetap menerima rute, label, dan hak akses modul pemanggil. Referensi Pelaksanaan Sidang TA diterapkan pada susunan kartu ringkasan, tabel, dan detail di halaman Yudisium yang tersedia. Halaman historis yang masih terbuka lewat **Tinjau**, **Lihat**, atau **Perbaiki** mengikuti gaya header, kartu, status, dan tombol yang sama serta memakai data dan alur versi pengajuannya.

## Pemeriksaan rancangan saat implementasi

1. Bandingkan tampilan desktop dan ponsel untuk daftar review, detail petugas, beranda mahasiswa, form tiga tahap, dan tinjau sebelum kirim.
2. Periksa periode kosong, beberapa periode, draft aktif, menunggu peninjauan, perlu revisi, disetujui, dan ditolak. Sertakan pengajuan historis.
3. Pastikan pencarian, reset, paginasi, ekspor, pratinjau, simpan draft, kirim, koreksi plagiasi, dan keputusan masih berjalan lewat rute Yudisium yang sesuai.
4. Periksa fokus keyboard pada modal dan navigasi, keterbacaan badge, serta kemunculan pesan validasi dan pernyataan persetujuan.
