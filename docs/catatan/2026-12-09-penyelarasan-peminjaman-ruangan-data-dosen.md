# Penyelarasan Peminjaman Ruangan dan Data Dosen

Sumber `dadu/` berada di branch `formYudisium` pada commit `9f7dbab`. Tujuan `dadu-test/` berada di branch `main`. Penyelarasan mencakup perubahan dari merge `peminjamanRuangan` dan `dataDosen`, serta tampilan KRS yang terbawa dari commit `64d4cf4`.

| Bagian | File yang berubah |
| --- | --- |
| Data Dosen | `app/Http/Controllers/LecturerController.php`, `app/Http/Requests/StoreLecturerRequest.php`, `app/Http/Requests/UpdateLecturerRequest.php`, `app/Models/Lecturer.php`, `resources/views/lecturers/{create,edit,show}.blade.php`, dan `tests/Feature/LecturerManagementTest.php` |
| Peminjaman Ruangan | `resources/views/room-bookings/review.blade.php` dan `tests/Feature/{RoomBookingFeatureCompleteTest,SidangTaLecturerBookingLinkTest}.php` |
| Detail mahasiswa dan KRS | `app/Http/Controllers/StudentController.php`, `resources/views/students/show.blade.php`, `resources/views/students/partials/study-records.blade.php`, dan `tests/Feature/StudentAcademicDetailTest.php` |

`dadu-test` tetap menerima catatan sinkronisasi ruangan dalam bentuk teks maupun objek. Konfigurasi lokal, Docker, dan artefak khusus tes tetap memakai versi `dadu-test`. Penyelarasan ini tidak menambah migrasi.

Bagian pencarian dan filter Data Dosen mengikuti perubahan sumber. Impor ulang serta kolom No HP, COE, dan KK pada impor, ekspor, dan template tetap memakai dukungan yang sudah ada di `dadu-test`. Menyalin controller sumber secara utuh membuat tiga tes regresi impor gagal karena dosen yang sudah ada dilewati dan beberapa kolom tidak dibaca.

## Tindak lanjut 10 Desember 2026

Branch `tugasAkhir` di `dadu/` menerima commit `485f190` dari `develop`. Commit ini mengembalikan dukungan impor ulang dan kolom No HP, COE, serta KK di sumber. `app/Http/Controllers/LecturerController.php` sekarang disalin utuh ke `dadu-test/main` dari commit tersebut.
