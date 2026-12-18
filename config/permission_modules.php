<?php

/**
 * Registry modul & permission (sumber tunggal untuk halaman Edit Role).
 *
 * Konvensi nama permission proyek: "{modul}_{aksi}" (underscore), mis. student_read.
 * Pola ini dipertahankan agar permission yang sudah tersimpan tetap valid.
 *
 * Struktur modul:
 *   'label'     => nama tampil
 *   'group'     => pengelompokan baris pada tabel
 *   'sensitive' => true  => HANYA role Akademik (superadmin) yang boleh memberi/mencabut
 *                  permission modul ini (IT PANEL). Role lain tidak otomatis memilikinya.
 *   'actions'   => aksi yang BENAR-BENAR relevan secara fungsional untuk modul tsb.
 *                  Kunci baku (create/read/update/delete/review) tampil di kolom C/R/U/D/Review.
 *                  Kunci lain = aksi khusus (kolom "Aksi Khusus").
 *                  Nama permission default "{modul}_{aksi}", dapat ditimpa lewat 'permission'.
 *
 * Aksi yang tidak didaftarkan ditampilkan sebagai strip (tidak relevan / tidak ada fiturnya).
 * Permission lama di DB yang tidak ada di registry (mis. student_review) tidak disentuh.
 */
return [

    'standard_actions' => [
        'create' => 'C',
        'read' => 'R',
        'update' => 'U',
        'delete' => 'D',
        'review' => 'Review',
    ],

    'modules' => [

        // ── Data Akademik ───────────────────────────────────────────────
        'employee' => ['label' => 'Pegawai', 'group' => 'Data Akademik', 'actions' => ['read' => []]],
        'student' => ['label' => 'Mahasiswa',    'group' => 'Data Akademik', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'lecturer' => ['label' => 'Dosen',        'group' => 'Data Akademik', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'course' => ['label' => 'Mata Kuliah',  'group' => 'Data Akademik', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'room' => ['label' => 'Ruangan',      'group' => 'Data Akademik', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'jadwal' => ['label' => 'Jadwal Ujian', 'group' => 'Data Akademik', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],

        // ── Dokumen ─────────────────────────────────────────────────────
        'document_category' => ['label' => 'Kategori Dokumen', 'group' => 'Dokumen', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'document' => ['label' => 'Dokumen',          'group' => 'Dokumen', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'public_document' => ['label' => 'Dokumen Publik',   'group' => 'Dokumen', 'actions' => ['read' => []]],

        // ── Layanan & Form ──────────────────────────────────────────────
        'queue_ticket' => [
            'label' => 'Antrian Layanan',
            'group' => 'Layanan & Form',
            'actions' => [
                'read' => [],
                'update' => [],
                'force_release' => ['label' => 'Paksa Keluar / Ambil Alih Loket', 'permission' => 'queue_ticket_force_release'],
            ],
        ],
        'graduation_registration' => ['label' => 'Pendaftaran Yudisium', 'group' => 'Layanan & Form', 'actions' => [
            'create' => [], 'read' => [], 'update' => [], 'delete' => [], 'review' => [],
            'view_program' => ['label' => 'Lihat Pengajuan (Prodi Dosen)'],
            'view_execution' => ['label' => 'Lihat Pelaksanaan Yudisium (Prodi Dosen)'],
        ]],
        'sidang_ta_registration' => ['label' => 'Pendaftaran Sidang TA', 'group' => 'Layanan & Form', 'actions' => [
            'create' => [], 'read' => [], 'update' => [], 'review' => [],
            'view_program' => ['label' => 'Lihat Pengajuan (Prodi Dosen)'],
            'view_execution' => ['label' => 'Lihat Pelaksanaan Sidang TA (Prodi Dosen)'],
        ]],
        'sidang_ta_period' => ['label' => 'Periode Sidang TA', 'group' => 'Layanan & Form', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []]],
        'grade_appeal' => ['label' => 'Form Banding Nilai',   'group' => 'Layanan & Form', 'actions' => ['create' => [], 'read' => [], 'update' => [], 'review' => []]],
        'exams' => ['label' => 'Ujian', 'group' => 'Layanan & Form', 'actions' => [
            'create' => ['label' => 'Tambah Jadwal Ujian'],
            'read' => [],
            'update' => ['label' => 'Ubah Jadwal Ujian'],
            'manage_period' => ['label' => 'Kelola Periode Ujian'],
            'import' => ['label' => 'Impor Jadwal Ujian'],
            'assign_room' => ['label' => 'Tetapkan / Batalkan Ruang Ujian'],
            'publish' => ['label' => 'Publikasi Jadwal Ujian'],
            'plot_lecturer' => ['label' => 'Kelola Ujian Kelas Sendiri (Dosen)'],
            'assign_proctor' => ['label' => 'Tetapkan Pengawas Ujian'],
            'print_attendance' => ['label' => 'Cetak Presensi Ujian'],
            'print_identities' => ['label' => 'Cetak Bukti Identitas Pengawas'],
            'view_student' => ['label' => 'Lihat Jadwal Ujian Sendiri (Mahasiswa)'],
        ]],
        'room_booking' => ['label' => 'Peminjaman Ruangan', 'group' => 'Layanan & Form', 'actions' => [
            'create' => [], 'read' => [], 'update' => [], 'review' => [],
            'borrow_lecturer' => ['label' => 'Peminjaman Mandiri (Dosen)'],
        ]],



        // ── IT PANEL (hanya Akademik yang boleh mendelegasikan) ──────────
        'graduation_form_guide' => [
            'label' => 'Panduan Form Yudisium', 'group' => 'IT Panel', 'sensitive' => true,
            'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []],
        ],
        'sidang_ta_form_guide' => [
            'label' => 'Panduan Form Sidang TA', 'group' => 'IT Panel', 'sensitive' => true,
            'actions' => ['create' => [], 'read' => [], 'update' => [], 'delete' => []],
        ],
        'sync' => [
            'label' => 'Sinkronisasi', 'group' => 'IT Panel', 'sensitive' => true,
            'actions' => [
                'read' => [], // melihat halaman, status, statistik & pengaturan sinkronisasi
                'update' => [], // mengubah pengaturan sinkronisasi
                'execute' => ['label' => 'Jalankan Sinkronisasi / Impor'], // scrape, dispatch, import JSON/profil
            ],
        ],
        'role' => [
            'label' => 'Pengaturan Role', 'group' => 'IT Panel', 'sensitive' => true,
            'actions' => [
                'read' => [], // melihat daftar role & permission
                'update' => [], // mengubah permission suatu role
                'assign_user' => ['label' => 'Beri Role ke Pengguna'],
                'revoke_user' => ['label' => 'Cabut Role dari Pengguna'],
            ],
        ],
        'manual_user' => [
            'label' => 'Kelola Akun Manual', 'group' => 'IT Panel', 'sensitive' => true,
            'actions' => [
                'create' => [], 'read' => [], 'update' => [], 'delete' => [], // delete = nonaktifkan akun
                'reset_password' => ['label' => 'Reset Password', 'permission' => 'user_reset_password'], // nama lama dipertahankan
            ],
        ],
    ],
];
