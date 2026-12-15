# Rekomendasi ruang Pelaksanaan Sidang TA

## 1. Pemeriksaan awal

- Cari Ketersediaan dan impor dengan kolom ruang kosong memakai pengurutan ruang yang sama. Pencarian manual menerima tanggal dan jam dari admin. Impor mempertahankan tanggal dan jam Excel.
- Referensi lokal tersedia di `peminjamana_ruangan/`. Contoh plotting memakai `Template_Plotting_Sidang_TA(1).xlsx`. Master ruang memakai `DataRuanganFix.xlsx`. Prioritas lantai dan kedekatan memakai pemetaan denah yang digunakan dashboard peminjaman.
- Impor sudah mendahulukan baris yang menentukan ruang. Pemeriksaan bentrok, pengecualian jadwal kuliah untuk LAB dari Excel, serta sesi bersama untuk TA Kelompok tetap berlaku.

## 2. Aturan yang disepakati

- Periksa ketersediaan sepanjang tanggal dan jam yang dipilih. Prioritaskan Gedung A lantai 1, lalu Gedung A lantai 2.
- Kedua sayap lantai 1 boleh dipakai. Dekatkan peserta satu prodi pada tanggal dan periode yang sama menggunakan ruang yang sudah diplot. Ruang yang sama dapat digunakan lagi bila rentang waktunya kosong.
- Excel dengan ruang kosong langsung menetapkan kelas yang tersedia. Admin masih dapat memilih ruang lain pada pencarian manual. Kelas atau LAB yang sudah ditentukan di Excel mengikuti penetapan yang berlaku.

## 3. Implementasi

- Urutan rekomendasi membaca lantai dan jarak dari denah dashboard. Di lantai yang sama, ruang yang paling dekat dengan jadwal aktif prodi tersebut didahulukan. Ruang yang belum dipetakan tetap bisa muncul bila tersedia, setelah ruang yang lantainya diketahui pada gedung dengan prioritas yang sama.
- Sistem memakai peminjaman Sidang TA yang disetujui pada tanggal dan periode yang sama untuk menentukan kedekatan. Tanggal lain dihitung tersendiri. Admin tetap menentukan tanggal, jam, dan pilihan akhir saat menggunakan Cari Ketersediaan.
- Kedua jalur memakai pemeriksaan ketersediaan yang sudah ada. Baris Excel dengan ruang terisi tetap diproses dahulu. Penetapan eksplisit dan aturan berbagi satu sesi untuk TA Kelompok di LAB tetap berlaku.

## 4. Verifikasi dan rescan

- Dua tes baru gagal pada algoritma awal dan lulus setelah perubahan. Kasusnya mencakup ruang yang sama pada slot berbeda, kelas berdekatan, perpindahan sayap dan lantai, serta jam impor yang tetap.
- Sebanyak 31 tes domain dan edit plotting lulus dengan foreign key SQLite aktif. Rangkaian regresi yang lebih luas menghasilkan 86 lulus, 7 dilewati, dan 2 gagal. Kedua kegagalan juga muncul pada kode sebelum perubahan dan terkait ekspektasi label lama `Lulus terpilih` dan `Info Sidang`.
- Kode dan tes diperiksa ulang di `dadu/` branch `tugasAkhir` dan `dadu-test/`. Perubahan tidak memerlukan migrasi. Catatan disimpan di `dadu-test/docs/`.

## 5. Pengujian dan pengamanan akses

- Mahasiswa dan dosen dengan akses baca tidak dapat mencari, menetapkan, atau mengimpor jadwal lewat endpoint petugas, termasuk ketika sudah mempunyai token pratinjau yang valid. Token petugas terikat pada akun, pengajuan, dan keadaan jadwal saat pencarian.
- Respons JSON dan HTML pencarian menetapkan `Cache-Control: private, no-store`. Konfirmasi membatasi panjang token menjadi 20.000 karakter, menolak token tepat saat masa 15 menit berakhir, dan tidak menyimpan token sebagai input lama di sesi setelah validasi gagal.
- Jika sebuah ruang dipinjam setelah pratinjau, konfirmasi menolak pilihan lama dan pencarian ulang menawarkan ruang yang masih kosong. Pengujian impor mencakup izin berbagi LAB untuk sesi kelompok yang sama serta penolakan jika prodi berbeda atau rentang jam hanya bertumpang tindih.
- Sebanyak 40 tes terarah lulus di SQLite dengan foreign key aktif. Sebanyak 8 uji konkurensi lulus di MySQL 8.4 pada kontainer sementara, termasuk dua konfirmasi petugas terhadap slot yang sama. Hanya satu konfirmasi menghasilkan peminjaman. Kode dan tes disalin ke kedua checkout.
