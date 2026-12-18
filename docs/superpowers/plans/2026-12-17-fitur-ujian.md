# Rencana implementasi Ujian UTS dan UAS

> Eksekusi bertahap. Gunakan alur `superpowers:executing-plans` per tahap dan catat hasil rescan serta pengujiannya pada bagian tahap tersebut.

Dokumen ini mencatat spesifikasi dari `/home/xdranel/Desktop/Fitur_Ujian.txt`, referensi Excel, CSV, tangkapan layar, dan klarifikasi tentang modul baru serta akun SSO. Rescan awal dilakukan pada branch `ujian` di `dadu/`, commit `8b40db6`. Catatan disimpan di workspace `dadu-test/docs/`.

## 1. Ruang lingkup

- Buat menu tersendiri **Ujian** dengan submenu **Ulangan Tengah Semester**, **Ulangan Akhir Semester**, dan **Jadwal Pengawas** menurut peran, unit, jadwal aktif, dan penugasan. Nama periode UTS/UAS di sidebar ditulis lengkap.
- Modul ini terpisah dari **Data Akademik → Jadwal Ujian**. Penghapusan modul lama menjadi pekerjaan tersendiri di kemudian hari. Modul baru mengambil data rujukan yang diperlukan dari master akademik dan memanfaatkan komponen UI yang cocok.
- Pengguna mencakup Admin, Pelaksana unit Staff/Pegawai/Dosen, dan Student. Tentukan izin per aksi. Rekomendasinya memberi Dosen aksi khusus untuk jadwal mata kuliah yang diampu dan memberi hak pengawasan berdasarkan penugasan.
- Hubungkan UTS dan UAS dengan semester di **Data Akademik → KRS Mahasiswa**. Spesifikasi menetapkan satu UTS dan satu UAS per semester. Pola tampilan, periode, filter, Ekspor, Terapkan, Reset, dan aksi bulk mengikuti Sidang TA/Yudisium bila relevan.
- Kontrol publikasi terpisah dari jadwal plotting dosen dan jadwal pelaksanaan. Admin menentukan kapan jadwal siap tampil untuk mahasiswa.
- Gunakan desain DADU untuk warna, kartu, input, dan tabel. Tampilkan pesan kosong sesuai konteks. Tindakan penting memakai modal pemeriksaan ulang sebelum dikirim.
- Tanggal tampil dengan hari dan nama bulan dalam bahasa Indonesia dan jam 24 jam, seperti `Senin 30 November 2026` dan `09:00`. Nama hari dihitung dari tanggal. Dosen ditampilkan dengan nama lengkap dan gelar jika data tersebut tersedia.

## 2. File referensi yang dibaca

File sumber berada di `/home/xdranel/Downloads/data_dadu/ulangan/`. Kolom dan struktur dicatat untuk keperluan desain.

| Referensi | Isi dan implikasi |
| --- | --- |
| `Pendataan Assessmen Bersama Pekan ke-8 2627 Ganjil.xlsx` | Dua sheet, `DATA MASTER` dan `VARIABEL`. Kolom H–O berisi delapan bidang formulir dan tujuh aturan validasi Excel karena M–N memakai daftar pilihan yang sama. Blok awal memberi prodi, kode/nama MK, kelas, jumlah peserta, dan maksimal dua kode dosen. Kolom jadwal serentak, jadwal final, ruang, pengawas, dan URL juga terdapat di lembar kerja. |
| `281026_RAW MASTER.xlsx` | Tujuh sheet. `DATA MASTER` berisi identitas kelas, pengaturan asesmen, jadwal final, hari, jam mulai/selesai, ruang NIM ganjil/genap, dua pengawas ruang, URL soal/jawaban, dan aturan. `KRS MHS` memuat NIM, kelas MK, kode MK, tahun/semester serta hasil rumus alokasi. Sheet lain memberi kode/nama dosen, kapasitas/kendala ruang, jadwal kuliah, slot ruang per shift, dan daftar pilihan. Kolom `UNIK` hanya untuk pelacakan dalam workbook. Header soal dan lembar jawaban menyebut Share Drive **view only** ke akun akademik yang disebut di template. |
| `DATA PENGAWAS UJIAN SEMESTER TUS(UTS GANJIL 2627).csv` | CSV bertanda pemisah titik koma, 16 kolom, dua baris awal sebagai header. Tanggal muncul sebagai subjudul kolom jadwal. Data mencakup nama pengawas, jadwal per hari, total, WA, NIM/NIP, rekening, bank, nama pemegang, keterangan, dan kolom tautan Drive KTM/KTP. Ini rujukan formulir dan daftar pengawas. Penggunaan CSV sebagai file impor masih perlu keputusan. |
| `Template Presensi Ganjil 2627.xlsx` | Sembilan sheet. Sheet cetak menampilkan Nama MK, Kode Dosen, Kelas, Tanggal, Ruangan, Jam, lalu No, NIM, Nama, Kelas, dan Tandatangan. Ada presensi ruang 1 dan 2. Sheet `INPUT` mengolah pilihan MK, kelas, dan hingga empat baris sesi berdasarkan data sumber. Format cetak contoh A4 portrait. |
| `291026 JADWAL UJIAN MHS.xlsx` | Referensi tambahan di folder. `CEK JADWAL` adalah tampilan pencarian NIM. `ALL DATA` berisi NIM, nama, kelas MK, nama MK, jadwal ujian, jam, ruang, jenis ujian, dan catatan. Ada baris yang meminta konfirmasi ke dosen tanpa slot pasti. Ini contoh keluaran mahasiswa dan kandidat sumber peserta bila disetujui. |
| `011126 Daftar Pengawas.xlsx` | Rujukan plotting pengawas. Lembar `Jadwal Pengawas` dan `Sheet1` menampilkan pasangan ruang dan pengawas, bersama MK, kelas, tanggal dan jam. Ruang 1 untuk NIM ganjil dan Ruang 2 untuk NIM genap. Kedua kolom pengawas mewakili dua ruang berbeda pada jadwal yang dipecah. |
| `ss/001.jpeg`, `ss/002.jpeg` | Contoh hasil pencarian NIM/nama real-time dan tampilan orang yang sudah dipilih. Terapkan pola itu ke peserta sesi ujian. |
| `Screenshot_20261217_143548.png` | Sketsa cetak kartu identitas berurutan dari kiri ke kanan lalu ke bawah. Beberapa KTM/KTP dalam satu halaman, tanpa judul atau teks tambahan pada hasil akhir. |

Workbook admin dan presensi berisi rumus dan contoh data historis. Contoh data dan tautan dokumen pribadi tetap di sumber lokal. Gunakan fixture sintetis untuk pengujian. Satu perbedaan penting ialah `DATA MASTER` dosen menerapkan pilihan Lembar Jawaban dari `VARIABEL!F2:F6` pada Lembar Jawaban sekaligus Kertas Buram, sedangkan kolom khusus Kertas Buram di `VARIABEL!I2:I3` berisi **TIDAK PERLU** dan **PERLU**.

## 3. Spesifikasi menurut peran

### Admin

- **Jadwal Ujian** untuk seluruh peserta dengan Kelola Pelaksanaan dan Tambah Jadwal Ujian. Kelola Pelaksanaan menentukan rentang plotting dosen dan rentang pelaksanaan ujian. Admin dapat menambah jadwal kapan pun sesuai izin, termasuk setelah plotting dosen ditutup.
- Impor XLSX jadwal final di halaman admin **Pelaksanaan Jadwal Ujian**. File yang sudah dibaca menjadi referensi. Template impor mengikuti berkas aktual setelah diterima. Pengembangan berikutnya dapat mencari ruang kosong secara otomatis ketika kolom ruang dikosongkan dan tanggal serta jam sesi onsite lengkap. Periksa kapasitas dan bentrok, lalu minta admin menangani sesi yang belum mendapat ruang. Interpretasi “kelas kosong” sebagai ruang ujian yang belum ditetapkan masih perlu dicocokkan dengan XLSX aktual.
- Urutan tabel yang direkomendasikan **Tanggal, Jam, Mata Kuliah, Ruangan, Dosen, Jenis Ujian, Catatan, Bulk, Aksi**. Dosen disebut dalam rincian format sumber sehingga ditempatkan setelah Ruangan sebagai asumsi desain.
- **Detail Jadwal Ujian** menampilkan seluruh informasi jadwal, termasuk catatan pengawas dalam keadaan sebelum maupun sesudah ada catatan. Aturan ujian yang ditulis dosen tampil terpisah dari catatan pengawas. Admin dapat mencetak presensi satu sesi dari halaman ini.
- Bulk cetak presensi untuk pilihan sebagian/semua, serta cetak satu jadwal dari Detail, mengikuti template. Data daftar hadir dicetak untuk peserta yang mengikuti sesi/ruang yang dipilih.
- **Jadwal Pengawas** memakai urutan **Tanggal, Jam, Mata Kuliah, Ruangan, Dosen, Jenis Ujian, Catatan, Pengawas, Bulk, Aksi**, dengan Catatan dosen sebelum Pengawas sesuai rekomendasi.
- **Detail Jadwal Pengawas** menampilkan seluruh informasi penugasan. Admin bisa menetapkan pengawas dari Detail atau langsung dari kolom Pengawas melalui pencarian NIM/nama. Pencarian juga dapat mendukung NIP atau kode dosen sesuai jenis pengawas.
- Satu pengawas per sesi dan ruang. Saat peserta dipecah, ruang 1 menerima NIM dengan digit terakhir ganjil dan ruang 2 menerima digit terakhir genap. Contoh akhiran `1` dan `21` ganjil, `2` dan `0` genap. Simpan NIM sebagai teks dan tandai NIM yang tidak berakhir dengan digit untuk ditinjau. Kehadiran dan penugasan tetap terpisah per ruang.
- Bulk pada Jadwal Pengawas mencetak KTM/KTP pengawas non-dosen dalam beberapa kartu per lembar, dari kiri atas ke kanan lalu ke bawah. Dosen tidak perlu mengisi Data Diri dan tidak masuk cetak identitas.

### Dosen pengampu

- **Jadwal Ujian** menampilkan mata kuliah yang diampu. Urutan yang dipakai sebagai asumsi desain **Tanggal, Jam, Mata Kuliah, Ruangan, Jenis Ujian, Catatan, Aksi**. Nama pengampu tersedia di Detail.
- Filter Semester Akademik, Cakupan Periode, dan dropdown Ulangan Tengah/Akhir Semester. Data diambil dari kelas yang diampu, sehingga filter prodi terpisah tidak diperlukan. Detail dapat dibuka sebelum ujian mulai, menampilkan daftar peserta sesi yang dapat dicari berdasarkan NIM/nama dan kartu catatan pengawas.
- Tombol **Tambahkan Ujian** di atas daftar dikunci setelah tenggat plotting dosen. Perubahan setelah tenggat diajukan melalui admin.
- Form menampilkan kartu info berheading ungu dengan Program Studi, Kode MK, Nama MK, Kelas, Jumlah Mahasiswa, Kode Dosen 1 dan 2. Kolom `UNIK` diabaikan. Bagian input memakai heading oranye.

Pilihan **TIDAK ADA ASSESSMEN BERSAMA** muncul sebagai opsi bersama pada kategori dropdown di bawah. Ejaan dan kapitalisasi dapat dinormalkan saat impor agar variasi label Excel tetap dikenali.

| Input | Pilihan lain |
| --- | --- |
| Jenis Assessment | MENGERJAKAN SOAL UJIAN · UJIAN LISAN / PRESENTASI / PROJECT BASED |
| Metode Pelaksanaan | DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS) · TAKE HOME ATAU DIKERJAKAN FROM ANYWHERE |
| Waktu Pelaksanaan | SESUAI JADWAL PERKULIAHAN, dengan varian Excel SESUAI JADWAL KELAS PERKULIAHAN · JADWAL SERENTAK se-TUS per MK Prodi · JADWAL SERENTAK se-TUNC · SESUAI KETENTUAN DOSEN PENGAMPU |
| Pembagian Peserta | DIBAGI 2 (JIKA PESERTA > 30), dengan varian Excel PESERTA KELAS > 30 · SEMUA PESERTA DIGABUNG DALAM 1 RUANGAN |
| Soal Ujian | PERLU PENGGANDAAN FISIK (HARDCOPY) · SOAL TERSEDIA DI LMS |
| Lembar Jawaban | MENGGUNAKAN LEMBAR JAWABAN STANDAR AKADEMIK · LEMBAR JAWABAN CUSTOM (PERLU PENGGANDAAN) · MENJAWAB DI LMS · TIDAK PERLU LEMBAR JAWABAN |
| Kebutuhan Kertas Buram | Spesifikasi dan dropdown workbook memakai daftar Lembar Jawaban. Sheet `VARIABEL` menyediakan `PERLU` dan `TIDAK PERLU`. Rekomendasi memakai daftar khusus Kertas Buram setelah dikonfirmasi. |
| Pengawas | DOSEN PENGAMPU · ASPRAK / ASLAB / ASDOS (PRODI SETOR NAMA) · TLH / STUDENT STAFF UNIT (DICARIKAN AKADEMIK) · TIDAK PERLU PENGAWAS |

Tanggal **Jadwal Ujian Serentak se-TUNC** dipilih dari kalender pada rentang pelaksanaan yang diatur admin. Input lain ialah **URL Soal Ujian**, **URL Lembar Jawaban Custom** dan **Aturan Ujian** seperti open book, catatan, atau kalkulator. Kedua URL menggunakan Share Drive dengan akses **view only**, termasuk dokumen dari kampus pusat. Petunjuk template menyebut akun akademik tujuan. Kondisi wajib isi masih perlu dipastikan.

### Student

- **Jadwal UTS/UAS** hanya menampilkan jadwal milik mahasiswa yang login pada periode yang diaktifkan admin. Kolom **Tanggal, Jam, Mata Kuliah, Ruangan, Dosen, Jenis Ujian, Catatan**. Mahasiswa tidak memerlukan filter periode pada tampilan ini.
- **Jadwal Pengawas** muncul hanya saat mahasiswa ditugaskan. Daftar hanya miliknya. Urutannya **Tanggal, Jam, Mata Kuliah, Ruangan, Dosen, Aksi**. Jenis Ujian dan Catatan ditampilkan di Detail pada daftar khusus pengawas mahasiswa/dosen.

### Pelaksana Staff/Pegawai dan pengalaman semua pengawas

- Staff/Pegawai melihat **Jadwal Pengawas** hanya saat ditugaskan. Tabel berisi **Tanggal, Jam, Mata Kuliah, Ruangan, Dosen, Jenis Ujian, Catatan, Aksi** dan hanya memuat penugasan orang itu. Dosen yang ditugaskan juga mendapat submenu ini dengan daftar penugasannya sendiri dan tanpa form Data Diri.
- Staff/Pegawai dan Student mendapatkan tombol **Isi Data Diri** di atas tabel yang menuju form terpisah. Field umum **Nomor WA, Nomor Rekening, Nama Bank, Nama Pemegang Rekening**. Staff/Pegawai mengisi **NIP dan KTP**. Student melihat **NIM dari Data Akademik** pada input terkunci dan mengunggah **KTM**. Data ini disimpan khusus pengawasan. Perubahan tidak menimpa master akademik atau profil akun.
- WA diawali `08` seperti validasi Sidang TA. NIP dan rekening diperlakukan sebagai teks digit dengan placeholder `1234567890` agar nol awal tetap ada. Bank berupa teks kapital, misalnya MANDIRI/BCA, dengan petunjuk dan penolakan nama dompet digital seperti GOPAY/DANA. Nama pemegang kapital dengan placeholder JOHN DOE. Foto identitas menerima JPEG/JPG/PNG. Normalisasi huruf kapital untuk field teks dilakukan di server.
- Sebelum menetapkan Data Diri, tampilkan modal pemeriksaan ulang dengan dua tombol. Setelah disimpan, tampilkan ringkasan di atas tabel dan sembunyikan atau kunci aksi pengisian. Tata cara koreksi setelah penetapan perlu keputusan.
- Data Diri diisi tersendiri untuk setiap UTS dan UAS pada semester terkait. Foto KTM/KTP menjadi bukti untuk pembayaran honor oleh divisi Keuangan. Pengingat kelengkapan dilakukan manual melalui grup WA.
- **Detail pengawas** tersedia setelah waktu mulai. Sesudah selesai detail tetap terbuka dan catatan baru masih dapat ditambahkan sesuai spesifikasi awal. Saat sesi berlangsung pengawas dapat membatalkan catatan miliknya. Setelah sesi selesai, edit atau pembatalan dilakukan admin.
- Detail memuat daftar mahasiswa untuk sesi/ruang tersebut dan filter NIM/nama. Untuk catatan, pencarian real-time menampilkan hanya peserta sesi. Pilih peserta, tekan tombol **+**, isi catatan, lalu Tambah Catatan atau Batalkan. Catatan tercatat pada kartu peserta. Tombol pembatalan ada di sisi kanan kartu selama pengawas masih boleh membatalkan. Catatan pengawas terpisah dari aturan/catatan dosen.

## 4. Akun SSO dan Data Pegawai

Kode `app/Http/Requests/Auth/LoginRequest.php` membuat entri `users` saat akun kampus pertama kali login ke DADU. Jika akun sudah ada, login memperbarui nama, email bila valid, nomor dari `numberid`, telepon, dan foto sewaktu tersedia. Kode menyimpan `numberid` non-mahasiswa sebagai `sso_staff_number` bila valid. Pelaksana merupakan peran SSO awal untuk profil tanpa prodi mahasiswa. Sinkronisasi master saat login di kode itu dikhususkan untuk `students`. Data Akademik → Dosen dibaca dari `lecturers` dan diisi melalui alur Data Dosen, termasuk impor. Login bisa membuat akun dosen muncul di daftar akun atau mengisi identitas yang cocok dengan master dosen yang sudah ada. Jika yang muncul adalah baris master di halaman Dosen, perlu dilacak alur aktual yang menulis baris itu.

**Keputusan tahap awal.** Isi **Data Akademik → Pegawai** dari login SSO pertama untuk akun yang teridentifikasi sebagai pegawai. Daftar boleh kosong sampai akun pertama tercatat. Pegawai yang diperlukan dapat diminta login melalui WA secara manual, lalu admin memilih akun tersebut sebagai pengawas. Pada UTS sebelumnya, sebagian besar pengawas adalah mahasiswa.

Gunakan identitas akun SSO yang sudah diverifikasi dan data unit aplikasi yang tersedia. Role Pelaksana dapat dipakai beberapa unit, sehingga perlu mengenali unit atau jenis pegawai sebelum membuat baris master. NIP disimpan sebagai teks. KTP, rekening, dan data dari formulir pengawas disimpan di Data Diri per UTS/UAS. Pengawas mahasiswa dan dosen memakai identitas akademik yang sudah dikenal.

### Tata letak cetak KTM/KTP

Rekomendasi awal **8 kartu per lembar A4 portrait** dengan **2 kolom × 4 baris**. Bidang sekitar 85 × 54 mm per kartu dan jarak 8 mm memberi ruang agar nama serta nomor tetap terbaca. Pertahankan proporsi foto dan tampilkan seluruh kartu. Urutkan dari kiri ke kanan lalu ke bawah, lanjutkan ke halaman berikutnya, dan gunakan hasil cetak tanpa judul sesuai sketsa. Jika uji cetak menunjukkan foto terpotret vertikal atau teks kecil sulit dibaca, gunakan tata letak 6 kartu sebagai cadangan.

Cetak satu kartu per pengawas non-dosen untuk satu UTS/UAS, termasuk ketika orang itu dipilih dari beberapa jadwal. Rekomendasi pada layar admin ialah menampilkan jumlah foto lengkap dan siapa yang belum mengunggah sebelum cetak bulk. Keputusan untuk memblokir cetak ketika masih ada foto yang belum lengkap masih terbuka.

## 5. Rekomendasi desain dan tahapan

Rescan branch `ujian` **sebelum setiap tahap** untuk memastikan keadaan git, namespace modul lama/baru, model rujukan, konfigurasi peran/sidebar, jalur masuk, serta fixture yang disentuh tahap itu. Simpan hasil sebelum perubahan. **Sesudah setiap tahap**, cek diff, jalur HTTP normal dan akses langsung, regresi, migrasi di database uji bila relevan, serta hasil UI/file yang berubah. Catat daftar perubahan, hasil uji, dan keputusan yang masih ditunggu sebelum lanjut. Gunakan pola DADU yang sudah ada untuk izin, filter, konfirmasi, pencarian, dan PDF. Pakai data sintetis saat uji.

| Tahap | Hasil yang bisa diperiksa dan syarat lanjut |
| --- | --- |
| 0 · Spesifikasi dan referensi | Rescan branch dan baca semua referensi. Sepakati sumber final jadwal/peserta, model rilis, dan cakupan Data Pegawai sebelum tahap terkait mulai. |
| 1 · Kalender dan akses modul baru | Buat periode ujian unik menurut semester dan jenis, rentang plotting dosen, rentang pelaksanaan, serta jadwal draft/terbit sesuai keputusan. Tambahkan menu Ujian dan aturan akses endpoint. Uji dua semester, UTS/UAS terpisah, pengaturan plotting/admin, serta endpoint langsung oleh pengguna tanpa izin. |
| 2 · Impor admin dan daftar peserta | Preview XLSX RAW Master dan validasi per baris. Cocokkan semester, kode MK, kelas, prodi, ruang, dan kode dosen dengan identitas stabil. Bentuk roster dari KRS DADU dan simpan roster per sesi ketika diterbitkan agar riwayat tidak berubah saat KRS berubah. Pertahankan NIM sebagai teks. Uji unggahan ulang, header bervariasi, formula tanpa nilai, duplikat lintas semester, slot tidak lengkap, serta peserta ganjil/genap sesuai keputusan. |
| 3 · Form dosen dan pengelolaan jadwal | Implementasikan kartu info, asesmen, syarat URL, kalender, detail, filter, hak admin, dan tenggat plotting. Jadwal final memuat satu atau beberapa sesi, masing-masing dengan ruang, jam, peserta, pengampu dan pengawas. Pencarian ruang pada rentang ujian melewati jadwal kuliah rutin dan tetap memeriksa peminjaman. Opsi Sesuai Jadwal Perkuliahan mengambil slot kelas pengampu. Uji kelas bukan milik dosen, jadwal serentak, tenggat, dan perubahan admin. |
| 4 · Publikasi dan jadwal Student/Dosen | Tampilkan periode yang dipublikasikan dan jadwal mahasiswa sesuai roster. Dosen melihat daftar dan detail kelas yang benar-benar diampu. Beri keadaan tampilan terpisah untuk slot tanpa jadwal dan instruksi konfirmasi ke dosen sesuai keputusan. Uji kelas paralel dengan kode MK sama, perpindahan semester, draft yang belum diterbitkan, dan akses silang mahasiswa. |
| 5 · Identitas dan penugasan pengawas | Tambah Data Pegawai yang terisi dari login SSO pertama. Tambah penetapan satu pengawas per sesi/ruang dari tabel dan Detail, lalu menu sesuai penugasan. Uji daftar kosong sebelum login, login ulang tanpa baris ganda, pemilihan akun per unit, identitas ambigu, serta bentrok penugasan. |
| 6 · Data Diri dan catatan pengawas | Tambah Data Diri untuk pengawas non-dosen, konfirmasi, penyimpanan dokumen privat, dan aturan pencarian serta catatan per sesi. Gunakan izin pemilik untuk membaca Data Diri dan izin admin/keuangan untuk akses operasional. Tampilkan rekening tersamar pada ringkasan, dan gunakan akses terotorisasi untuk KTM/KTP. Uji WA yang tidak valid, nol awal, dompet digital, jenis berkas palsu, akses foto lintas pengawas, serta batas tepat sebelum mulai/saat mulai/tepat selesai. |
| 7 · Presensi, ekspor dan bukti keuangan | PDF presensi per sesi/ruang, cetak satuan dan bulk, serta PDF grid foto identitas pengawas non-dosen. Uji pilihan lintas sesi, pengulangan header saat pindah halaman, posisi tanda tangan, foto orientasi berbeda, penugasan pengawas berulang, dan izin akses cetak. Verifikasi sampel keluaran terhadap template dan sketsa. |
| 8 · Rekomendasi ruang Ujian | Prioritaskan Gedung A lantai 1 dan 2, lalu Gedung B. Kelompokkan pemakaian ruang menurut prodi pada hari yang sama. Gunakan denah untuk pasangan ganjil/genap dan cek kedua kapasitas. Pertahankan slot final, ruang eksplisit, pengecualian perkuliahan, dan perlindungan terhadap bentrok booking. |
| 9 · Tambah Jadwal dan Edit Asesmen oleh admin | Admin memilih kelas KRS sesuai semester dan dapat membuat jadwal setelah tenggat plotting dosen. Admin dapat mengoreksi asesmen terpisah dari data awal dosen. Penempatan ruang dan publikasi mengikuti alur yang sudah ada. |
| 10 · Tetapkan ruang dari RAW Master | Konfirmasi impor dapat memesan ruang untuk slot onsite yang lengkap. Ruang eksplisit didahulukan, ruang kosong memakai rekomendasi, dan kegagalan ditampilkan per baris. Izin impor dan izin penetapan ruang diuji terpisah. |
| 11 · Detail Jadwal Pengawas admin | Lengkapi tabel admin dan tampilkan detail per ruang, daftar pesertanya, catatan pengawas, serta aksi penugasan dan cetak sesuai hak akses. |

Rekomendasi lintas tahap ialah membedakan tipe ujian UTS/UAS, pengajuan asesmen kelas, sesi aktual, dan penugasan pengawas. Ini menampung satu kelas yang dipisah menurut ruang atau waktu dan mencegah mahasiswa di ruang lain ikut muncul di daftar pengawas. Logika pembacaan Excel sebaiknya dinormalisasi eksplisit. Nama pengawas dalam workbook bukan identitas stabil. Nilai formula yang belum memiliki hasil, kode ambigu dan referensi yang hilang perlu muncul dalam laporan pratinjau. Hindari membuka atau mengunduh otomatis tautan soal/KTP dari file sumber. Tautan soal dan jawaban hanya tersedia bagi pengampu/admin sesuai hak akses. Status dari spreadsheet dapat disajikan sebagai instruksi atau status aplikasi.

### Catatan rescan 0

- Repo `dadu/` berada di branch `ujian` pada `8b40db6`. File lokal `.gitignore`, `package-lock.json`, dan `phpunit.xml` sudah memiliki perubahan sebelum pemeriksaan.
- Modul lama ada di route `exam_schedules`, `ExamScheduleController`, `ExamSchedulingService`, view `exam_schedules`, dan `exports/exam-attendance.blade.php`. Model lama menyimpan dua ruang dan pengawas berupa nama. Filter mahasiswa lama berdasarkan kode MK dan tidak membatasi daftar dari kombinasi kelas serta semester ujian. Gunakan pengujian `ExamScheduleTest.php` sebagai regresi saat suatu tahap menyentuh komponen bersama.
- Rujukan modul baru mencakup `AcademicPeriod::current()`, `StudentCourse` dengan kode MK, kelas, dan periode akademik, `RoomAvailabilityService` untuk jadwal kuliah/peminjaman, `LecturerProgramAccess`, `RoomBookingIdentity`, dan alur SSO di `LoginRequest`.
- Enam spreadsheet/CSV rujukan dan tiga gambar sudah dibaca, termasuk workbook plotting pengawas. Bagian Admin pada `Fitur_Ujian.txt` dibaca ulang untuk mencatat kedua halaman Detail. Tahap ini menghasilkan catatan dan rencana.

## 6. Keputusan dan pertanyaan lanjutan

Delapan jawaban dicatat pada bagian terkait. Data Pegawai terisi melalui SSO. XLSX aktual akan diimpor melalui admin. Publikasi dikendalikan terpisah. Split memakai digit terakhir NIM. Tautan Drive memakai akses lihat saja. Satu pengawas ditetapkan per ruang/sesi. Penempatan kolom mengikuti rekomendasi pada spesifikasi per peran. Data Diri diisi per UTS/UAS, dengan rekomendasi cetak delapan kartu per halaman.

1. **Impor dan peserta.** RAW Master disetujui sebagai format awal. KRS DADU adalah sumber peserta. Cocokkan kembali header saat XLSX aktual diterima. Konfirmasi apakah plotting pengawas perlu jalur impor massal.
2. **Publikasi dan sesi.** Tentukan apakah UTS dan UAS dapat tampil bersamaan. Tentukan tampilan sesi take-home, tanpa asesmen, atau tanpa slot pasti. Konfirmasi apakah split bisa berkembang ke lebih dari dua sesi untuk satu kelas.
3. **Input dosen.** Konfirmasi pilihan Kertas Buram `PERLU/TIDAK PERLU`, URL Soal wajib untuk hardcopy, serta URL Lembar Jawaban Custom wajib untuk lembar custom.
4. **Pengawas dan Detail.** Tentukan apakah opsi DOSEN PENGAMPU langsung menetapkan pengawas dan cara memilih jika ada dua pengampu. Konfirmasi apakah kelengkapan Data Diri memengaruhi akses Detail serta tenggat pengisian catatan setelah ujian.
5. **Data Diri dan cetak.** Tentukan petugas yang boleh mengoreksi Data Diri setelah ditetapkan dan mencetak bukti keuangan. Konfirmasi perilaku cetak saat ada foto yang belum lengkap.

## 7. Catatan implementasi

### Tahap 1 · Kalender dan akses admin

- Rescan awal menemukan branch `ujian` pada `8b40db6` dengan tiga perubahan lokal yang sudah ada pada `.gitignore`, `package-lock.json`, dan `phpunit.xml`. Pemeriksaan mencakup rute modul lama, konfigurasi sidebar, pengelolaan Periode Akademik KRS, dan aturan akses admin.
- Tambah tabel dan model `exam_periods`. Kombinasi jenis ujian dan semester akademik unik. Saat semester telah dipakai untuk ujian, identitas tahun/term dilindungi oleh aturan yang sama dengan data akademik lain.
- Tambah menu **Ujian** dengan halaman **Ulangan Tengah Semester** dan **Ulangan Akhir Semester** untuk role `admin` dan `Akademik`. Pilihan awal mengikuti semester KRS aktif. Admin bisa membuka kalender semester lain lewat filter semester.
- Kalender menyimpan dua rentang terpisah. Kontrol **Terbitkan Jadwal** dan **Tarik Publikasi** mengubah status kalender secara mandiri. Draft dan publikasi diatur per jenis ujian dan semester. Tampilan jadwal mahasiswa, dosen, dan pengawas dikerjakan setelah data sesi dan peserta siap.
- Implementasi dilakukan di `dadu/`. Tahap impor menunggu contoh XLSX jadwal aktual dan penetapan sumber resmi daftar peserta. Format rujukan yang dibaca pada tahap spesifikasi tersedia untuk membandingkan perbedaan setelah berkas aktual diterima.
- Rescan akhir memeriksa sintaks PHP, diff, dan keempat rute baru. Pengujian MySQL lokal menghasilkan 36 lulus dan 4 gagal. Keempat tes kalender baru dan kelima tes Periode Akademik lulus, termasuk penyimpanan lintas semester, kontrol publikasi, validasi rentang, akses langsung, dan perlindungan identitas semester. Empat kegagalan ada di tes autocomplete modul Jadwal Ujian lama. Tes memanggil `/api/search/...` dan menerima 404. Pemeriksaan rute di commit awal menunjukkan rute mata kuliah sudah ada di bawah `/dashboard/api/search/courses` dan rute pencarian dosen tersebut belum ada.
- Penyelarasan ke checkout lokal `dadu-test/` membawa lima berkas baru dan perubahan terbatas di tiga berkas bersama. Pemeriksaan pascasalin mengonfirmasi isi berkas baru dan diff bersama sesuai dengan `dadu/`. Keempat rute kalender terdaftar dengan pembatasan role `admin` dan `Akademik`.
- Verifikasi di `dadu-test/` dengan MySQL lokal menyelesaikan sembilan tes dan 64 asersi tanpa kegagalan. Runner memberi peringatan karena checkout itu tidak punya `.env`. Koneksi basis data uji dan kunci sementara disediakan hanya pada proses pengujian. Pengujian SQLite bawaan terbentur foreign key lama pada `student_courses`.

### Tahap 2 · Rescan data impor dan peserta

- Kalender tahap 1 sudah masuk commit `88071cb` pada branch `ujian` dan `3c706e1` pada `dadu-test/`. Rescan folder rujukan menemukan enam file yang sudah tercatat. File aktual untuk impor produksi belum teridentifikasi dari nama file yang tersedia.

| Data | Pemetaan pada workbook RAW |
| --- | --- |
| Identitas kelas | `DATA MASTER` A (prodi), C (kode MK), D (nama MK), E (kelas), G–H (kode dosen). Gunakan semester UTS/UAS yang dipilih admin. Perlakukan UNIK sebagai penanda internal workbook. |
| Jadwal final | R (tanggal final), T–U (jam mulai/selesai). Kalender serentak pada Q menjadi data usulan. S (hari) dapat dihitung dari tanggal final. |
| Ruangan dan split | J (metode), L (pembagian peserta), V–W (ruang pertama/kedua). Mode satu ruang memasukkan semua peserta. Mode split memakai digit terakhir NIM. Ruang yang kosong diperlakukan sesuai metode pelaksanaan dan kelengkapan waktu. |
| Pengawas | X–Y berpasangan dengan V–W. Nama atau label pengawas di workbook perlu dicocokkan dengan identitas yang unik sebelum penugasan dapat dibuat. |
| Peserta | Jika sumbernya KRS DADU, cocokkan `academic_period_id`, `course_code`, dan `course_class`. Jika sumbernya Excel, rujukan `KRS MHS` memiliki NIM di A, kelas MK di E, kode MK di K, tahun akademik di N, dan term di O. |

- Lembar `DATA MASTER` memiliki 504 baris data. Tanggal final memuat 481 sel numerik dan 23 sel teks. Jam mulai dan selesai masing-masing memuat 442 sel numerik dan 62 sel teks. Pratinjau perlu membaca tipe dan format sel Excel. Untuk nilai teks tanpa tanggal/jam yang sah, tampilkan alasan di baris terkait sebelum admin menyimpan jadwal.
- Kolom ruang kedua dan pengawas kedua memiliki sel formula. Parser perlu menangani nilai sel yang tersimpan dan menandai hasil formula yang kosong atau error. Hitung pembagian NIM dari digit akhir saat membentuk roster. Jumlah mahasiswa pada header kelas dapat dipakai untuk rekonsiliasi.
- Rekomendasi pratinjau. Kelompokkan hasil per baris menjadi Siap diimpor, Perlu dilengkapi, dan Gagal validasi. Tampilkan kode MK dan kelas pada tiap masalah. Gunakan kunci periode ujian dan identitas kelas untuk mengenali unggahan ulang. Setelah publikasi, presensi memakai roster sesi yang tersimpan agar impor KRS berikutnya tidak menggeser peserta lama.

### Keputusan lanjutan · Header RAW Master dan penjadwalan

- **Identitas kelas di A–H.** Rekomendasi membaca kode MK dan kelas untuk mencocokkan KRS pada semester ujian. Baca prodi jika diperlukan untuk membedakan kelas. Nama MK, jumlah mahasiswa, dan kode dosen membantu pratinjau atau pengecekan dengan master DADU. Kolom `UNIK` boleh diabaikan. Gunakan nama header sebagai dasar pemetaan agar pengubahan warna atau urutan kolom tidak menggagalkan impor.
- **Jawaban dosen di I–Q dan Z–AB.** Baca metode ujian, pembagian peserta, kebutuhan bahan, preferensi waktu, link Drive, dan aturan ujian. Tanggal serentak di Q adalah preferensi dosen. Pertahankan konteks tersebut ketika admin mengesahkan jadwal.
- **Jadwal final di R–Y.** Baca tanggal final, jam, ruang, dan pengawas yang ditetapkan. Tanggal, jam, dan ruang final yang lengkap dari blok ini menjadi sumber jadwal impor setelah validasi. Sistem menghitung nama hari dari tanggal. Jika nilai final ruang kosong tetapi tanggal dan jam valid untuk ujian onsite, sistem boleh mencari ruang yang tersedia pada slot tersebut. Kelas mata kuliah tetap harus teridentifikasi. Jika waktu final kosong, sisakan sebagai draft yang bisa dilengkapi admin.
- **Sumber peserta dan jalur input.** KRS DADU menjadi sumber peserta berdasarkan semester, kode MK, dan kelas. Daftar ini dipakai untuk jadwal mahasiswa, pembagian ruang, dan presensi. Data jadwal dapat berasal dari impor Excel, plotting dosen di DADU, atau perubahan admin. Ketiganya mengarah ke jadwal periode dan kelas yang sama. Rekomendasi pratinjau menampilkan perbedaan terhadap jadwal lama, terutama bila jadwal sudah diedit admin atau ditetapkan.

| Kondisi | Aturan ruang untuk UTS/UAS |
| --- | --- |
| Sesi onsite dengan slot ujian final | Untuk tanggal dalam rentang pelaksanaan, pencarian dapat memakai `RoomAvailabilityService::freeRooms` dengan `ignoreTeaching`. Cek kapasitas, status ruang, dan bentrok dengan peminjaman pending/approved serta sesi ujian lain yang sudah menempati ruang. |
| Dosen memilih Sesuai Jadwal Perkuliahan | Gunakan jadwal perkuliahan kelas itu sebagai sumber hari, jam, dan ruang dalam rentang UTS/UAS. Booking yang bentrok tetap ditandai. Jika data jadwal kurang atau ambigu, minta admin memeriksa sebelum menetapkan. |
| Jadwal final ditetapkan atau diubah | Tautkan sesi ke peminjaman ruangan. Periksa ketersediaan ulang saat menyimpan. Perubahan atau pembatalan sesi memperbarui atau melepas slot terkait. Asal peminjaman harus dapat dibedakan agar pengubahan sesi dan booking tetap konsisten. |
| Plotting dosen terlambat | Permintaan baru dari dosen mengikuti alur Peminjaman Ruangan biasa di luar plotting UTS/UAS. |

Bypass dibatasi pada proses penjadwalan UTS/UAS di rentang pelaksanaan. Data jadwal perkuliahan yang diimpor tetap diperlukan untuk opsi Sesuai Jadwal Perkuliahan dan untuk penggunaan di luar pengecualian tersebut.

### Tahap 2A · Pratinjau RAW Master

- Rescan awal mendapati kalender tahap 1 sudah tercatat di kedua checkout. Pada `dadu/`, tiga perubahan lokal `.gitignore`, `package-lock.json`, dan `phpunit.xml` sudah ada sejak awal.
- Keputusan dikonfirmasi. `UNIK` merupakan penanda internal kepala bidang akademik. Pratinjau melewatinya sepenuhnya, termasuk ketika selnya berisi formula. Pemetaan memakai nama header pada lembar `DATA MASTER`.
- Tambah form **Pratinjau Impor** pada kalender UTS/UAS yang sudah disimpan untuk semester terpilih. Endpoint memakai pembatasan role `admin` dan `Akademik` yang sama dengan pengaturan kalender. Halaman memisahkan isian dosen dan jadwal final, menampilkan jumlah peserta KRS dan pembagian ganjil/genap tanpa menampilkan NIM.
- Pratinjau memeriksa baris duplikat, format serta rentang tanggal dan jam, sel yang error, kursus tanpa peserta KRS, perbedaan jumlah mahasiswa, dan ruang yang belum diisi. Formula yang relevan pada ruang/pengawas kedua dibaca dari hasil yang tersimpan dalam XLSX. Berkas contoh menghasilkan 504 baris, 481 tanggal final terbaca, dan 442 pasangan jam terbaca saat diuji dengan basis data sementara.
- Rescan akhir membandingkan keenam berkas perubahan antara `dadu/` dan `dadu-test/`, mengecek sintaks, serta memastikan rute pratinjau terdaftar dengan pembatasan role. Pengujian MySQL mencatat 10 tes lulus dan 74 asersi. Kasus pratinjau meliputi header yang diurutkan ulang, formula yang diabaikan pada UNIK, hasil formula ruang kedua, penolakan Pelaksana, ruang ganjil/genap, dan isolasi KRS dari kelas serta semester lain.
- Tahap pratinjau hanya membaca file dan KRS. Penyimpanan jadwal, konfirmasi admin, pencarian ruang, serta tautan peminjaman tetap menjadi pekerjaan lanjutan tahap 2.

### Tahap 2B · Halaman utama dan simpan draft

- Rescan awal menemukan pratinjau sudah masuk commit `f3c80d6` pada `dadu-test/` dan salinan kode yang sama masih di working tree branch `ujian`. Tiga perubahan lokal sebelumnya di `dadu/` berada di luar lingkup tahap ini.
- Submenu UTS dan UAS sekarang membuka tabel **Jadwal Ujian**. Filter semester dan pencarian mata kuliah/kelas ada di halaman utama. Tombol **Kelola Pelaksanaan** membuka pengaturan kalender pada halaman terpisah dan membawa pilihan semester. Kartu impor tersedia di halaman utama setelah rentang pelaksanaan disimpan.
- Setelah pratinjau, admin dapat mengonfirmasi **Simpan Draft**. Baris gagal validasi dan tanpa asesmen dilewati. Baris dengan informasi yang masih perlu ditinjau dapat menjadi draft. Pratinjau kedaluwarsa setelah 20 menit, terikat pada akun dan jenis ujian, serta harus diulang jika rentang pelaksanaan berubah.
- Draft tersimpan satu per kombinasi periode ujian, kode MK, dan kelas. Impor ulang hanya menambah kelas yang belum tersimpan. Angka peserta pada tahap ini menunjukkan hasil pembacaan KRS saat impor. Roster resmi per sesi akan disimpan saat jadwal siap diterbitkan.
- Ruang yang tertulis di Excel tampil sebagai data draft. Penetapan ruang dan sinkronisasi Peminjaman Ruangan mengikuti tahap berikutnya.
- Rescan akhir memeriksa delapan rute Ujian, pembatasan role, dan kesesuaian sebelas berkas tahap ini di kedua checkout. Pengujian MySQL lokal lulus 10 tes dan 102 asersi, termasuk pemisahan halaman daftar dan kalender, pemilihan KRS, penolakan akses konfirmasi dari akun/jenis ujian lain, penolakan pratinjau setelah rentang berubah, dan perlindungan jadwal yang sudah tersimpan.

### Tahap 2C · Penetapan dan pembatalan ruang

- Rescan awal menemukan tahap daftar dan simpan draft pada commit `593f82b` di `dadu-test/`, dengan salinan kode tahap sebelumnya masih di working tree branch `ujian`. Pemeriksaan mencakup model booking, riwayat, batas kalender, dan urutan lock yang dipakai Peminjaman Ruangan.
- Tambah aksi **Tetapkan Ruang** pada draft onsite yang memiliki tanggal dan jam final. Sistem memakai ruang dari Excel jika terisi. Untuk kolom ruang yang kosong, sistem memilih kelas berstatus Dapat Dipakai, berkapasitas cukup, dan dengan kode ruang terawal di antara pilihan yang masih kosong. Admin dapat memilih ruang lain dari daftar dan server memeriksa ulang pilihan tersebut saat penyimpanan.
- Hitung ulang peserta KRS semester terpilih saat penetapan. Mode split memesan ruang berbeda untuk kelompok NIM ganjil dan genap yang ada. Peminjaman pending, approved, dan ruang dari ujian lain tetap menghalangi alokasi. Jadwal kuliah rutin dilewati dalam penetapan UTS/UAS pada tanggal dan jam final.
- Penetapan disimpan atomik sebagai peminjaman approved dengan asal `exam`. Jika satu ruang gagal diperoleh, seluruh penetapan kelas itu dibatalkan. Status **Terjadwal** tampil setelah ruang tersimpan. Pengubahan kalender ditolak jika rentang baru mengeluarkan slot ujian yang ruangnya masih aktif.
- Aksi **Batalkan Ruang** dari Ujian membatalkan peminjaman terkait dalam satu transaksi, mencatat alasan dan menyimpan riwayat. Draft kelas tetap tersimpan dan dapat ditetapkan kembali. Penetapan ruang dibuat dan dibatalkan dari menu Ujian. Impor pola perkuliahan rutin melewati peminjaman ujian yang sudah sah ketika mengecek bentrok jadwal perkuliahan.
- Untuk opsi **Sesuai Jadwal Perkuliahan**, tahap ini dapat memakai tanggal/jam dan ruang yang sudah difinalkan pada Excel. Jika ruang asal kosong, admin memilih ruang kelas yang sesuai. Berkas rujukan JSON iGracias `rekap_igracias_2026-11-13 JADWAL PERKULIAHAN.json` memuat `kode_mk` dan `kelas`, tetapi normalisasi yang ada belum menyimpannya ke pola mingguan. Gunakan kedua field tersebut bersama semester ketika menambah pengambilan slot kuliah otomatis.
- Rescan akhir mengonfirmasi sebelas berkas perubahan identik di kedua checkout, sepuluh rute admin Ujian, dan diff bebas masalah spasi. Pengujian MySQL lokal lulus 38 tes dengan 286 asersi, termasuk split KRS, penolakan peran dan jenis ujian yang salah, rollback saat ruang kedua gagal, perlindungan booking lain, batas kalender, pembatalan, dan regresi impor jadwal ruangan.

### Tahap 3A · Aksi Khusus dan Form Plotting Dosen

- Rescan awal menemukan penetapan ruang sudah tercatat pada commit `ae1a264` di `dadu-test/` dan tersedia di working tree branch `ujian`. Pemeriksaan mencakup aturan penautan akun Dosen, kode dosen di KRS, konfigurasi Pengaturan Role, dan pemisahan rute admin.
- Tambah **IT Panel → Pengaturan Role → Ujian → Kelola Ujian Kelas Sendiri (Dosen)**. Migrasi menyiapkan permission tanpa memberi secara otomatis ke role Pelaksana. Akses memerlukan role Pelaksana, aksi khusus, dan identitas yang cocok dengan Data Dosen menggunakan aturan SSO yang sudah berlaku. Kelas dicocokkan berdasarkan kode dosen, mata kuliah, kelas, dan semester pada KRS.
- Submenu UTS/UAS dosen menampilkan kelas yang diampu dan filter Semester Akademik. Aksi **Tambahkan Ujian** atau **Ubah Plotting** ada pada baris kelas. Dosen dapat menyimpan saat semester aktif dan rentang plotting terbuka. Server juga menolak pembukaan form dan pengiriman langsung untuk kelas lain, periode yang salah, atau kelas yang ruangnya sudah ditetapkan.
- Form memuat informasi kelas dan pilihan asesmen dari spesifikasi. Untuk TUNC, tanggal wajib berada dalam rentang pelaksanaan. Pilihan Kertas Buram sementara memakai **PERLU/TIDAK PERLU** dari sheet VARIABEL. Tautan soal dan jawaban bersifat opsional saat ini. Jika diisi, tautan harus HTTPS dari Google Drive atau Google Docs. Hak lihat di Drive tetap diatur oleh pemilik berkas.
- Jawaban dosen tersimpan pada kelas ujian yang sama dengan draft admin. Impor RAW Master dapat melengkapi draft dosen yang belum memiliki data Excel, sambil mempertahankan jawaban dosen. Penetapan ruang membaca pilihan asesmen terbaru dari kelas tersebut. Plotting dosen belum menerbitkan jadwal ataupun memesan ruang.
- Tahap berikutnya mencakup pengaturan izin admin per aksi, halaman Detail Ujian, pengambilan otomatis slot untuk opsi Sesuai Jadwal Perkuliahan, dan penetapan jadwal final melalui pengelolaan admin.
- Rescan akhir mengonfirmasi 16 berkas identik di kedua checkout dan empat rute dosen berada di bawah middleware Pelaksana. Pengujian MySQL lulus 39 tes dan 313 asersi, termasuk akses tanpa izin, Pelaksana tanpa identitas Dosen, kelas lain melalui URL/POST langsung, validasi tanggal dan domain tautan, tenggat plotting, dan regresi impor serta peminjaman.

### Tahap 3B · Detail Ujian dan izin operasional

- Rescan awal menemukan tahap plotting dosen sudah tercatat pada `9c8070d` di branch `ujian` dan `85b4b52` di `dadu-test/`. Pemeriksaan mencakup registry Pengaturan Role, migrasi dan seeder role, rute admin serta dosen, dan cakupan kelas pada KRS.
- Tambah izin **Ujian** untuk baca, ubah jadwal, kelola periode, impor, penetapan/pembatalan ruang, dan publikasi. Akses admin melewati pemeriksaan role `admin` atau `Akademik`, izin baca dasar, serta izin aksi tertentu. Migrasi mempertahankan akses yang sebelumnya dimiliki role admin dengan memberikan keenam izin tersebut. Akademik tetap mengikuti mekanisme akses penuh DADU. Hak plotting Pelaksana tetap terpisah.
- Detail Ujian tersedia untuk admin yang memiliki izin baca dan dosen kelas pengampu. Detail menampilkan slot, ruang, asesmen, tautan Drive yang valid, dan peserta KRS semester serta kelas tersebut. Pencarian **NIM atau Nama** tidak memperluas cakupan kelas. Pembagian NIM ditampilkan jika kelas memakai mode split. Pada tahap ini peserta diambil dari KRS terkini, sebelum penyimpanan roster publikasi.
- Admin berizin mengubah tanggal dan jam dari Detail selama slot berada dalam rentang pelaksanaan. Bila ruang sudah ditetapkan, admin perlu membatalkan penetapan sebelum mengubah waktu. Jika impor kemudian melengkapi plotting dosen, slot yang sudah diisi admin tetap dipertahankan.
- Pengambilan slot otomatis dari **Sesuai Jadwal Perkuliahan** dan penugasan/catatan pengawas ditangani pada tahap berikutnya.
- Rescan akhir memastikan 15 berkas perubahan identik di kedua checkout. Pengujian MySQL lulus 40 tes dan 349 asersi. Pengujian mencakup admin baca-saja, pemisahan izin publikasi dari pengaturan periode, validasi slot, detail dosen untuk kelas sendiri, isolasi peserta lintas kelas/semester, dan regresi penetapan serta peminjaman ruang.

### Tahap 3C · Sesuai Jadwal Perkuliahan

- Rescan awal menemukan Detail Ujian dan izin operasional pada commit `75e71ac` di `dadu-test/` dan sebagai perubahan lokal branch `ujian`. Berkas JSON iGracias rujukan memiliki 827 baris. Seluruh baris memiliki `kode_mk` dan `kelas` berbentuk teks.
- Impor **Jadwal Ruangan iGracias** sekarang menyimpan kode MK dan kelas pada pola mingguan bila tersedia. Jadwal yang diimpor sebelumnya tetap tersedia untuk kalender ruang. Impor ulang snapshot semester terkait diperlukan agar pencocokan ujian dapat memakai dua kolom baru.
- Jika opsi **Sesuai Jadwal Perkuliahan** dipilih, **Tetapkan Ruang** dapat mencari jadwal berdasarkan semester, kode MK, dan kelas. Pengisian otomatis hanya memakai satu slot unik dalam rentang semester dan pelaksanaan UTS/UAS. Dua pengampu di ruang dan waktu yang sama dihitung sebagai satu slot. Jika ada beberapa slot atau tidak ada kecocokan, admin dapat mengisi tanggal dan jam dari Detail Ujian dan memilih ruang secara manual.
- Slot final yang sudah dilengkapi admin atau impor tetap dapat dipakai. Penetapan dari iGracias memeriksa bentrok peminjaman dan kapasitas ruang saat menyimpan. Tanggal serta jam baru disimpan bersamaan dengan booking yang berhasil.
- Rescan akhir mengonfirmasi delapan berkas perubahan identik di kedua checkout. Pengujian MySQL lulus 41 tes dan 368 asersi, mencakup sumber yang belum diimpor, kelas paralel, slot dengan dua pengampu, rentang lebih dari satu minggu, peminjaman yang bentrok, penetapan yang berhasil, serta regresi sinkronisasi dan Peminjaman Ruangan.

### Tahap 4 · Publikasi dan jadwal mahasiswa

- Rescan awal menemukan pencocokan iGracias tercatat pada commit `9ad4691` di `dadu-test/` dan `8a19576` di branch `ujian`. Pemeriksaan mencakup kontrol publikasi, penautan akun mahasiswa, sidebar, identitas KRS, serta status booking kelas ujian.
- **Terbitkan Jadwal** menyimpan salinan sesi dan daftar peserta KRS secara atomik. Sesi onsite memerlukan slot dalam rentang pelaksanaan, ruang approved yang masih aktif dan berkapasitas cukup, serta pemetaan peserta yang lengkap. Jadwal take-home memakai tanggal dan jam final. Kelas tanpa asesmen atau belum siap dilewati dan jumlahnya tampil setelah publikasi.
- **Perbarui Publikasi** membangun ulang salinan dari jadwal dan KRS saat tombol ditekan. Perubahan KRS biasa tidak langsung menggeser peserta yang sudah diterbitkan. **Tarik Publikasi** menyembunyikan jadwal jenis dan semester itu. Membatalkan booking ruang langsung menyembunyikan sesi ruang terkait. Soal, lembar jawaban, dan tautan Drive tidak disalin ke data jadwal mahasiswa.
- Role `mahasiswa` mendapat **Lihat Jadwal Ujian Sendiri (Mahasiswa)** melalui migrasi. Rute juga membutuhkan role mahasiswa, kecocokan akun dengan satu mahasiswa, dan NIM pemilik pada salinan daftar peserta. Kata kunci atau parameter NIM dari URL tidak menentukan pemilik jadwal.
- Sidebar hanya memunculkan jenis ujian yang diterbitkan pada semester akademik aktif. Keputusan sementara, UTS dan UAS dapat tampil bersamaan jika admin menerbitkan keduanya. Kedua publikasi tetap dapat ditarik secara terpisah. Mahasiswa melihat tanggal, jam, mata kuliah dan kelas, ruang miliknya, dosen, jenis ujian, dan catatan.
- Rescan akhir mengonfirmasi 17 berkas identik di kedua checkout dan kedua rute mahasiswa memakai role serta izin khusus mahasiswa. Pengujian MySQL lulus 42 tes dan 402 asersi. Kasus publikasi mencakup pemisahan kelas dan ruang ganjil/genap, penolakan jadwal sebelum terbit, parameter NIM lain, perubahan KRS, publikasi ulang, pembatalan booking, semester nonaktif, penarikan publikasi, dan penyembunyian tautan soal.

### Tahap 5 · Pegawai dan penugasan pengawas

- Rescan awal menemukan publikasi pada commit `1dded41` di `dadu-test/` dan working tree branch `ujian`.
- **Data Akademik → Pegawai** mengambil akun Pelaksana aktif yang telah login lewat SSO dan memiliki nomor pegawai SSO, dengan mengecualikan mahasiswa dan identitas yang cocok dengan master Dosen. Data berasal dari akun yang sudah tersimpan, sehingga login berikutnya tidak membuat baris pegawai ganda. Izin baca Pegawai dapat diatur terpisah.
- Admin dapat menetapkan, mengganti, atau melepas satu pengawas per ruang dari **Ujian → Jadwal Pengawas** atau **Detail Ujian**. Pencarian memakai akun aktif yang cocok dengan identitas akademik atau SSO. Penugasan dari Excel tetap berupa rujukan dan memerlukan konfirmasi admin. Penugasan pengawas yang bertumpang tindih ditolak.
- Penugasan mengacu pada booking ujian. Pembaruan publikasi tidak memindahkan pengawas. Booking yang dibatalkan langsung hilang dari jadwal pengawas aktif. Mahasiswa, dosen, dan pegawai hanya melihat penugasannya sendiri. Data Diri, Detail pengawas saat ujian, dan catatan pengawas masuk tahap berikutnya.
- Pengujian MySQL lulus 5 tes dengan 151 asersi. Tes baru mencakup Data Pegawai dari akun SSO, pencarian pengawas, izin admin, akses pemilik, penolakan jadwal bentrok, pembatalan ruang, serta pelepasan tugas.

### Catatan pekerjaan lanjutan · Rekomendasi ruang UTS/UAS

- Jadwalkan sebagai penyempurnaan **Tetapkan Ruang**. Saat dicatat, pencarian otomatis Ujian masih mengambil kode ruang terawal dari ruang kelas kosong yang cukup kapasitasnya.
- Ikuti pola Sidang TA dengan urutan gedung yang eksplisit untuk Ujian. Cari pilihan yang memenuhi syarat di Gedung A lantai 1, lalu Gedung A lantai 2. Gunakan Gedung B sebagai pilihan terakhir setelah pilihan yang layak di Gedung A habis. Pada lantai yang sedang dicari, dahulukan ruang yang belum dipakai prodi lain pada hari itu, lalu ruang yang sudah dipakai prodi tersebut atau berdekatan menurut denah. Kedua sayap dapat digunakan. Jika pilihan otomatis yang sesuai habis, tampilkan alasan dan biarkan admin memeriksa ruang lain secara manual, termasuk ruang yang dipakai prodi lain pada jam berbeda.
- Pertahankan tanggal dan jam final dari Excel atau Detail Ujian. Jika ruang sudah ditentukan, validasi ruang itu. Jika kolom ruang kosong, rekomendasikan ruang untuk slot yang sama. Untuk dua ruang ganjil/genap, cek kapasitas tiap kelompok, usahakan ruang berdekatan, dan simpan kedua penetapan dalam satu transaksi. Untuk kelas lintas prodi, perlakukan identitas prodi secara eksplisit sebelum menerapkan prioritas prodi. Fixture 11 akun pada kelas `DEMO75-TA2` adalah contoh lintas prodi yang tidak boleh diasumsikan milik satu prodi.
- Dalam rentang UTS/UAS, abaikan jadwal kuliah rutin saat memeriksa bentrok ruang ujian. Peminjaman pending/approved dan booking ujian lain tetap diperiksa, serta penetapan ulang tetap memvalidasi ketersediaan dan kapasitas saat disimpan. Opsi **Sesuai Jadwal Perkuliahan** memakai slot iGracias dari semester, kode MK, dan kelas yang sama ketika slot final belum lengkap. Jika slot ambigu, admin menentukan jadwalnya. Dosen yang melewati tenggat plotting memakai alur Peminjaman Ruangan biasa.
- Cakupan pengujian saat implementasi mencakup pilihan lintas sayap/lantai/gedung, pemakaian prodi lain di jam berbeda, kelas lintas prodi, split dengan kapasitas berbeda, prioritas ruang eksplisit, bentrok booking, dan pengecualian iGracias.

### Tahap 6A · Data Diri Pengawas

- Rescan awal memeriksa alur penugasan aktif, identitas mahasiswa dan pegawai, serta penyimpanan berkas DADU. Tahap 5 tersedia pada kedua checkout.
- Pengawas mahasiswa dan pegawai dapat mengisi satu Data Diri per akun dan periode UTS/UAS dari Jadwal Pengawas. NIM diisi dari identitas akademik. Pegawai mengonfirmasi NIP dan mengunggah KTP. Mahasiswa mengunggah KTM. Dosen melewati formulir.
- Konfirmasi diperlukan untuk menyimpan. Nama bank dan pemegang rekening disimpan dengan huruf kapital. Nomor rekening dan identitas tetap berupa teks agar nol awal terjaga. Ringkasan hanya menampilkan empat digit terakhir rekening. Data formulir berada di tabel Ujian dengan kolom terenkripsi.
- Foto JPG/JPEG/PNG maksimal 5 MB tersimpan di disk privat. Unduhan pada tahap ini memerlukan akun pemilik dan penugasan aktif. Setelah data disimpan, pengiriman ulang ditolak. Tata cara koreksi dan akses cetak untuk petugas menyusul. Detail setelah ujian mulai dan catatan pengawas dikerjakan di tahap 6B.
- Verifikasi MySQL mencakup 5 tes dengan 170 asersi, termasuk akses formulir dan foto antar akun, penyimpanan terenkripsi, ringkasan rekening, dan penolakan pengiriman ulang.

### Tahap 6B · Detail Sesi dan Catatan Pengawas

- Rescan awal memeriksa alur penugasan, publikasi peserta, perincian dosen dan admin, serta akses Data Diri. Detail Pengawas terbuka mulai jam ujian dalam WIB berdasarkan booking aktif yang ditugaskan ke akun. Kelengkapan Data Diri tidak mengunci detail, dan keputusan mengenai tenggat penambahan catatan setelah ujian masih dapat dikonfirmasi.
- Pencarian NIM/nama dan pilihan peserta untuk catatan mengambil daftar di ruang tersebut. Saat ada snapshot publikasi, daftar memakai snapshot. Jika belum tersedia, daftar memakai KRS kelas dari semester ujian dan pembagian berdasarkan digit terakhir NIM.
- Pengawas dapat menulis catatan sejak ujian mulai dan sesudah selesai. Pembatalan oleh penulis hanya tersedia sebelum jam selesai. Admin dengan hak ubah Ujian dapat mengoreksi atau membatalkan catatan dari Detail Ujian. Dosen pengampu membaca catatan kelas yang dia ampu. Aturan ujian dosen tampil terpisah.
- Verifikasi MySQL lulus 5 tes dengan 215 asersi. Cakupannya termasuk batas mulai/selesai, akses tanpa penugasan dan setelah pembatalan booking, validasi peserta lintas ruang, penggunaan snapshot, dan koreksi oleh admin.

### Tahap 7 · Cetak Presensi dan Bukti Identitas

- Rescan awal memeriksa PDF ujian lama, jadwal/penugasan Ujian, sumber snapshot peserta, penyimpanan foto privat, workbook presensi, dan sketsa KTM/KTP.
- Dari Detail Ujian, admin dapat mencetak PDF presensi per ruang. Dari daftar UTS/UAS, pilih beberapa jadwal dengan ruang aktif atau pilih semua pada halaman tersebut. Setiap ruang memulai halaman baru. Kop, kolom tanda tangan, dan nomor peserta mengikuti format presensi. Data peserta memakai snapshot sesi setelah publikasi dan KRS sebelum snapshot tersedia.
- Di Jadwal Pengawas, pilih satu semester dan jenis UTS/UAS lalu centang penugasan mahasiswa atau pegawai. Foto dicetak mengikuti urutan jadwal, maksimal delapan per lembar dalam dua kolom. Foto mempertahankan proporsinya. Satu pengawas dicetak sekali per periode ujian walaupun dipilih dari beberapa penugasan. Jika ada foto terpilih yang hilang atau tidak terbaca, pencetakan menampilkan nama pengawas terkait. Berkas PDF hanya berisi foto identitas.
- Hak Cetak Presensi Ujian dan Cetak Bukti Identitas Pengawas terpisah. Keduanya tersedia untuk admin atau Akademik, dengan pemeriksaan akses pada endpoint. PDF dikirim dengan kebijakan privat tanpa cache. Batas pilihan per cetak adalah 20 baris pada halaman yang sama.
- Verifikasi MySQL lulus 7 tes dengan 256 asersi. Pemeriksaan sampel PDF A4 memastikan kop dan nomor urut presensi berlanjut di halaman kedua, peserta genap terpisah dari peserta ganjil, serta sembilan foto tersebar delapan dan satu dengan orientasi potret/lanskap yang terjaga.

### Tahap 8 · Rekomendasi Ruang Ujian

- Rescan awal memeriksa denah ruang yang juga dipakai Sidang TA, penetapan UTS/UAS, peminjaman ruang, sumber KRS dan normalisasi prodi, slot perkuliahan iGracias, serta alur konfirmasi RAW Master. Impor saat ini menghasilkan draft. Rekomendasi bekerja saat admin memilih **Tetapkan Ruang**.
- Untuk slot final, sistem mencari ruang KELAS yang dapat dipakai, cukup kapasitasnya, dan bebas dari peminjaman pending/approved. Urutannya Gedung A lantai 1 pada kedua sayap, Gedung A lantai 2, ruang Gedung A tanpa posisi lantai pada denah, lalu Gedung B. Pencarian reguler ujian melewati perkuliahan rutin. Opsi Sesuai Jadwal Perkuliahan tetap mengambil slot kelas iGracias.
- Sistem memakai prodi peserta KRS, termasuk gabungan beberapa prodi. Pada lantai yang sama, urutan rekomendasi mendahulukan penggunaan ulang oleh prodi yang sama dan kedekatan dengan ruang prodi itu. Ruang dengan pemakaian ujian prodi lain pada hari yang sama dikeluarkan dari rekomendasi. Admin tetap dapat memilih ruang tersebut secara eksplisit untuk jam yang bebas.
- Pasangan otomatis ganjil/genap harus bersebelahan pada denah dan masing-masing cukup kapasitas. Jika hanya satu ruang ditetapkan di Excel atau oleh admin, sistem mencari tetangganya. Jika tidak ada pasangan valid, admin dapat menetapkan kedua ruang secara eksplisit atau mengubah slot. Kedua booking disimpan dalam transaksi yang sama.
- Rescan akhir memastikan enam file kode dan tes identik di kedua checkout. Regresi MySQL modul Ujian dan peminjaman Sidang TA lulus 29 tes dengan 432 asersi. Empat tes autocomplete modul Jadwal Ujian lama menghasilkan 404 yang sama pada checkout bersih sebelum perubahan Tahap 8.

### Tahap 9 · Tambah Jadwal dan Edit Asesmen oleh Admin

- Rescan awal menemukan Detail Ujian sudah mendukung pengubahan tanggal dan jam, sementara pembuatan jadwal kelas dan koreksi isi asesmen oleh admin belum tersedia. Checkout `dadu/` kembali ke branch `ujian`. Implementasi dikerjakan di salinan terisolasi sebelum diselaraskan.
- **Tambah Jadwal Ujian** mengambil kelas dari KRS semester yang dipilih. Kelas yang sudah mempunyai jadwal pada UTS/UAS yang sama tidak dapat ditambahkan lagi. Admin dapat menyimpan asesmen dan slot lengkap sekaligus, atau menentukan slot dari Detail Ujian. Tanggal dan jam final harus berada dalam rentang Kelola Pelaksanaan. Tenggat plotting dosen tetap berlaku untuk dosen.
- **Edit Asesmen** menyimpan koreksi admin di data terpisah dan mempertahankan input dosen serta rujukan Excel. Setelah admin menetapkan asesmen, dosen dapat membaca detail tetapi koreksi berikutnya melalui admin. Dengan booking aktif, aturan ujian dan tautan tetap dapat dikoreksi. Perubahan jenis, metode, penentuan waktu, atau pembagian peserta memerlukan pembatalan penetapan ruang terlebih dahulu.
- Tambah memakai izin **Tambah Jadwal Ujian**. Edit memakai izin **Ubah Jadwal Ujian**. Perubahan berlaku pada data pengelolaan dan tampil untuk mahasiswa setelah publikasi diperbarui. Pemeriksaan independen menemukan variasi kapitalisasi asesmen kosong masih dapat menerima slot lewat endpoint lama atau impor. Keduanya kini mengikuti aturan tanpa asesmen.
- Regresi MySQL lulus 30 tes dengan 483 asersi, termasuk pembuatan jadwal setelah tenggat dosen, akses per peran dan periode, pencegahan jadwal ganda, perlindungan booking aktif, serta impor ulang tanpa mengisi slot untuk kelas tanpa asesmen.

### Tahap 10 · Tetapkan Ruang dari Impor RAW Master

- Rescan awal memeriksa konfirmasi RAW Master, penetapan ruang manual, rekomendasi denah, dan penjagaan input dosen/admin dari Tahap 9. Pratinjau tetap aman untuk diperiksa sebelum melakukan penyimpanan.
- Opsi **Tetapkan ruang saat impor** dicentang secara default untuk admin dengan izin impor dan penetapan ruang. Jika dilepas atau admin hanya memiliki izin impor, konfirmasi menyimpan draft. Saat opsi aktif, proses penetapan mengambil jadwal onsite dengan asesmen, tanggal, dan jam final, lalu mendahulukan ruang yang tercantum di Excel. Ruang kosong memakai rekomendasi Tahap 8. Opsi Sesuai Jadwal Perkuliahan tetap menggunakan slot iGracias yang cocok bila perlu.
- Tiap jadwal diperiksa dan ditetapkan dengan transaksi penempatan ruang yang sudah ada. Kegagalan satu baris mempertahankan tanggal dan jam sebagai rencana dan hasil menampilkan nomor baris, kode MK, kelas, dan alasan. Jadwal yang pernah mendapatkan booking dipertahankan. Impor ulang file yang sama dapat mencoba lagi baris belum terjadwal selama draf dan slotnya cocok dengan file. Untuk mengubah slot yang sudah tersimpan, gunakan Detail Ujian.
- Penetapan tercatat di Peminjaman Ruangan. Publikasi ke mahasiswa tetap dilakukan melalui Kelola Pelaksanaan.
- Regresi MySQL lulus 31 tes dengan 511 asersi. Skenario XLSX menguji prioritas ruang eksplisit, rekomendasi yang turun ke lantai berikutnya, slot bentrok tetap tersimpan, impor ulang setelah ruang bebas, dan pemeriksaan izin dengan POST langsung.

### Tahap 11 · Detail Jadwal Pengawas Admin

- Rescan awal menemukan tautan dari tabel Jadwal Pengawas masih membuka Detail Ujian untuk seluruh kelas. Penugasan, cetak identitas, dan catatan pengawas sudah tersedia. Perubahan Tahap 10 yang belum dikomit tetap disertakan pada regresi.
- Tabel admin menampilkan nama dan gelar dosen, jenis ujian, dan aturan ujian. Tombol **Detail** mengarah ke satu sesi dan ruang. Halaman menampilkan pengawas yang tercatat, daftar peserta ruang dari snapshot publikasi atau KRS, serta catatan yang ditulis untuk ruang tersebut. Pencarian NIM/nama tetap di dalam daftar ruang.
- Admin dapat menetapkan pengawas, memperbaiki catatan, dan mencetak presensi atau KTM/KTP sesuai izin masing-masing. Detail dapat dibuka petugas sebelum ujian dimulai selama booking aktif. Catatan ruang yang booking-nya dibatalkan tetap tersedia di Detail Ujian kelas. Nomor rekening, nomor WA, dan berkas foto identitas tidak dimuat pada halaman detail.
- Regresi MySQL lulus 31 tes dengan 545 asersi. Pengujian mencakup pembatasan detail untuk admin, penolakan booking biasa dan booking batal, pemisahan peserta serta catatan antarruang, koreksi catatan dengan arah kembali yang terikat sesi, dan admin hanya-baca.
