# Plotting dan hasil Pelaksanaan Sidang TA

- Admin dapat menentukan lama sidang dari jam mulai dan selesai dalam rentang pelaksanaan yang aktif. Pencarian menggunakan interval tersebut secara utuh dan memeriksa bentrok jadwal kelas serta peminjaman ruangan. Gedung A mendapat prioritas untuk ruang kelas.
- XLSX menerima tanggal `dd/mm/yyyy` dan memakai jam mulai dan selesai dari file. LAB untuk TA individu dapat ditetapkan dari Excel pada interval yang dicantumkan. Impor langsung menetapkan ruang yang lolos pemeriksaan dan menyimpan slot sisanya sebagai rencana.
- Daftar menampilkan kode ruangan di kolom Ruangan. Aksi Lulus/Gagal massal tersedia untuk peserta dengan penetapan ruang, tanggal, dan jam. Pembatalan hasil dilakukan dari detail peserta.
- Kartu Plotting Jadwal memiliki Edit Data untuk tanggal, jam, ruang, dan dua kode penguji. Hari dihitung dari tanggal. Koreksi booking memeriksa bentrok dan dicatat di riwayat. Admin juga dapat mengoreksi jadwal lampau dalam rentang periode yang masih diaktifkan, sesudah membatalkan hasil yang sudah tercatat jika ada.

Kode aplikasi dan tes diselaraskan di `dadu` dan `dadu-test`. Build aset berhasil. Sebanyak 153 tes terkait jadwal, hasil, impor, dan peminjaman ruang lulus masing-masing pada SQLite dan MySQL. Suite lengkap MySQL mencatat 1.326 lulus, 46 gagal, dan 2 dilewati. Salah satu kegagalan ada pada tes ekspor pendaftaran Sidang TA yang mengharapkan 57 kolom dan mendapat 46 kolom.

[Panduan pemakaian Pelaksanaan Sidang TA](../panduan-pemakaian/pelaksanaan-sidang-ta.md)

## Impor ulang setelah bentrok

- File koreksi diperiksa berdasarkan NIM dan periode. Baris impor yang belum memiliki booking dapat memuat tanggal dan jam baru. Jadwal yang pernah ditetapkan, sudah memiliki hasil, atau sedang ditangani lewat penjadwalan manual dipertahankan.
- Jika slot valid tetapi ruang bentrok, tidak aktif, atau tidak ditemukan, tanggal dan jam tetap disimpan sebagai rencana. Tabel admin menandainya sebagai **Rencana**. Ekspor memuat tanggal dan jam tersebut dengan kolom ruang kosong sampai penetapan berhasil.
- Rescan impor terkait menemukan Validasi Surat Pernyataan memakai NIM dan status saja. Pelaksanaan Yudisium belum memiliki impor plotting atau alokasi ruang. Sinkronisasi akademik tetap memakai aturan pembaruan data akademik.
- Verifikasi MySQL lulus 98 tes dengan 951 asersi. Skenario XLSX melalui endpoint admin menguji satu baris bentrok dan satu baris berhasil dalam file yang sama. Impor ulang hanya menggeser baris bentrok. Skenario lain memeriksa ekspor tanggal/jam rencana, ruang tidak valid, serta perlindungan jadwal manual.

## Ruang yang dikonfirmasi di luar DADU

- Impor Plotting melewati jadwal perkuliahan untuk ruang KELAS atau LAB yang ditulis di Excel. Pengecualian dicatat pada ruang, tanggal, dan jam yang ditetapkan, sehingga impor ulang jadwal iGracias tetap dapat berjalan untuk slot tersebut.
- Peminjaman pending atau approved serta jadwal Sidang TA lain tetap diperiksa. Jika kode ruang kosong, rekomendasi kelas tetap memeriksa perkuliahan.
- Regresi MySQL lulus 73 tes dengan 529 asersi, termasuk pengecualian ruang KELAS dan LAB, bentrok peminjaman, serta pemeriksaan ulang saat waktu booking berubah.
