@php
    $sections = [
        'form' => [
            'title' => 'Manajemen Panduan Form',
            'summary' => 'Kelola petunjuk, contoh berkas, gambar, dan tautan pada form.',
            'icon' => 'edit',
        ],
        'akses' => [
            'title' => 'Aturan & Hak Akses (Role)',
            'summary' => 'Hak akses administrator, Pelaksana pada Unit Dosen, dan mahasiswa.',
            'icon' => 'eye',
            'steps' => [
                ['Administrator', 'Kelola operasional sesuai izin yang diberikan. Role Akademik dapat mendelegasikan izin IT Panel melalui Pengaturan Role. Periksa izin setiap modul sebelum menugaskan akun.'],
                ['Pelaksana · Unit Dosen', 'Cocokkan akun SSO dengan Data Akademik → Dosen dan pastikan prodi tercatat. Di Aksi Khusus, pilih Lihat Pengajuan dan Lihat Pelaksanaan secara terpisah untuk Sidang TA dan Yudisium. Akses ini hanya untuk melihat data prodi dosen pada semester aktif. Aktifkan Peminjaman Mandiri (Dosen) untuk peminjaman pribadi. Izin CRU umum berlaku pada level role Pelaksana.'],
                ['Mahasiswa', 'Mahasiswa mengisi pendaftaran dan revisi miliknya, memantau hasil peninjauan, serta melihat jadwal Sidang TA yang sudah ditetapkan.'],
            ],
        ],
        'admin' => [
            'title' => 'Panduan Operasional Admin',
            'summary' => 'Siapkan semester, impor data, dan jalankan layanan akademik.',
            'icon' => 'check',
            'steps' => [
                ['Aktifkan periode akademik', 'Buka Data Akademik → KRS Mahasiswa → Pengaturan Periode Akademik. Tambahkan periode baru untuk setiap tahun dan term, isi tanggal resmi, lalu aktifkan periode yang sedang digunakan.', ['student_read', 'academic_periods.index', 'Pengaturan Periode Akademik']],
                ['Sinkronkan data mahasiswa dan KRS', 'Di IT Panel → Sinkronisasi, impor Profil Mahasiswa terlebih dahulu, kemudian KRS Mahasiswa untuk tahun dan term yang sesuai. Gunakan daftar mata kuliah lengkap untuk impor KRS resmi yang mengganti daftar satu periode. Lanjutkan dengan Profil Akademik (iGracias + BASILA), termasuk BPP dan nilai bahasa bila tersedia. Gunakan Lihat Catatan untuk memeriksa data yang gagal atau dilewati.', ['sync_read', 'sync.index', 'Sinkronisasi']],
                ['Atur periode pendaftaran dan verifikasi', 'Di Review Sidang TA dan Review Yudisium, buka Kelola Periode. Isi waktu pendaftaran dan waktu verifikasi berkas. Aktifkan layanan sesuai jadwal dan centang opsi tampilkan jadwal ke mahasiswa jika jadwal sudah siap.'],
                ['Siapkan ruangan dan jadwal pelaksanaan', 'Perbarui Data Dosen dan Ruangan sebelum mengimpor Jadwal Ruangan iGracias untuk semester sumber. Atur tanggal pelaksanaan dari menu review pelaksanaan masing-masing layanan. Pada Sidang TA, periksa ruang yang tersedia sebelum menetapkan jadwal.'],
                ['Tinjau berkas dan catat hasil', 'Periksa berkas dan isi catatan ketika meminta revisi. Persetujuan pendaftaran membuat mahasiswa masuk ke proses pelaksanaan. Catat keputusan akhir dari halaman Review Pelaksanaan sesuai hasil resmi.'],
            ],
        ],
        'dosen' => [
            'title' => 'Panduan Operasional Dosen',
            'summary' => 'Panduan bagi admin untuk mendampingi dosen menggunakan akses prodi dan peminjaman.',
            'icon' => 'history',
            'steps' => [
                ['Masuk dengan SSO kampus', 'Gunakan akun SSO dan pilih role Pelaksana jika akun memiliki beberapa role. Jika menu belum muncul, periksa Aksi Khusus, keterkaitan akun dengan Data Dosen, dan prodi yang tercatat.'],
                ['Lihat peserta prodi', 'Buka menu Review atau Review Pelaksanaan yang sudah diberikan. Pilih Tinjau untuk melihat detail pengajuan atau hasil pelaksanaan yang tersedia. Peninjauan dan perubahan status dilakukan oleh petugas yang memiliki izin Review.'],
                ['Ajukan peminjaman ruangan', 'Gunakan Dashboard untuk melihat jadwal, lalu buat pengajuan Berurutan atau Berulang. Pantau persetujuan di Daftar Peminjaman Saya dan batalkan pengajuan sendiri selama masih menunggu persetujuan.'],
            ],
        ],
        'mahasiswa' => [
            'title' => 'Panduan Operasional Mahasiswa',
            'summary' => 'Panduan bagi admin untuk mendampingi mahasiswa dari pendaftaran hingga hasil.',
            'icon' => 'send',
            'steps' => [
                ['Periksa periode dan syarat', 'Masuk dengan akun SSO mahasiswa. Buka Pendaftaran Sidang TA atau Pendaftaran Yudisium pada periode yang terbuka, lalu periksa data akademik yang ditampilkan.'],
                ['Isi form dan kirim pengajuan', 'Lengkapi setiap tahap, unggah dokumen, simpan draft, lalu buka halaman Tinjau. Centang pernyataan dan kirim setelah seluruh isian dan berkas diperiksa.'],
                ['Pantau status dan revisi', 'Buka Riwayat Pengajuan untuk melihat status dan catatan petugas. Jika diminta revisi, perbaiki berkas yang diminta dan kirim ulang dalam waktu verifikasi.'],
                ['Periksa jadwal Sidang TA', 'Buka Pelaksanaan Sidang TA untuk melihat jadwal yang ditetapkan admin dan riwayat hasil sidang.'],
            ],
        ],
    ];

    $section = request()->query('bagian');
    if (! is_string($section) || ! isset($sections[$section])) {
        $section = 'form';
    }
    $active = $sections[$section];
    $guides = [
        ['graduation_form_guide_read', 'admin.graduation-form-guides.index', 'Panduan Form Yudisium'],
        ['sidang_ta_form_guide_read', 'admin.sidang-ta-guides.index', 'Panduan Form Sidang TA'],
    ];
    $guides = array_filter($guides, fn ($guide) => auth()->user()->can($guide[0]));
@endphp

<x-app-layout>
    <x-slot name="header">Pusat Panduan</x-slot>

    <div class="mx-auto grid max-w-6xl items-start gap-5 lg:grid-cols-[minmax(0,18rem)_minmax(0,1fr)] lg:gap-7">
        <nav class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1" aria-label="Bagian Pusat Panduan">
            @foreach($sections as $key => $item)
                <a href="{{ route('admin.guide-center', ['bagian' => $key]) }}#isi-panduan"
                   @if($section === $key) aria-current="page" @endif
                   @class([
                       'flex items-start gap-3 rounded-xl border px-4 py-4 text-left transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#DA2D3B]',
                       'border-[#DA2D3B] bg-[#DA2D3B] text-white shadow-md hover:bg-[#b92532]' => $section === $key,
                       'group border-slate-200 bg-white text-slate-800 shadow-sm hover:border-rose-300 hover:bg-rose-50/60 hover:shadow-md' => $section !== $key,
                   ])>
                    <span @class([
                        'grid size-9 shrink-0 place-items-center rounded-lg',
                        'bg-white/20 text-white' => $section === $key,
                        'bg-rose-50 text-rose-700 group-hover:bg-rose-100' => $section !== $key,
                    ])>
                        <x-action-icon :name="$item['icon']" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-semibold leading-snug">{{ $item['title'] }}</span>
                        <span @class(['mt-1 block text-xs leading-relaxed', 'text-white' => $section === $key, 'text-slate-500' => $section !== $key])>
                            {{ $item['summary'] }}
                        </span>
                    </span>
                </a>
            @endforeach
        </nav>

        <section id="isi-panduan" class="campus-card scroll-mt-4 p-5 sm:p-7" aria-labelledby="guide-section-heading">
            <div class="flex items-start gap-4 border-b border-slate-100 pb-5">
                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-rose-50 text-rose-700">
                    <x-action-icon :name="$active['icon']" class="size-5" />
                </span>
                <div>
                    <h2 id="guide-section-heading" class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $active['title'] }}</h2>
                    <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $active['summary'] }}</p>
                </div>
            </div>

            @if($section === 'form')
                <div class="mt-5 space-y-3">
                    @forelse($guides as [, $route, $label])
                        <a href="{{ route($route) }}"
                           class="group flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-4 py-4 text-sm font-semibold text-slate-800 transition hover:border-rose-300 hover:bg-rose-50/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#DA2D3B]">
                            {{ $label }} <x-action-icon name="arrow-right" class="text-rose-700" />
                        </a>
                    @empty
                        <p class="text-sm text-slate-600">Akun ini belum memiliki izin baca untuk pengelolaan panduan form.</p>
                    @endforelse
                </div>
            @else
                <ol class="mt-6 space-y-6">
                    @foreach($active['steps'] as $step)
                        <li class="relative flex gap-4">
                            @unless($loop->last)
                                <span aria-hidden="true" class="absolute bottom-[-1.25rem] left-[0.9375rem] top-8 w-px bg-rose-200"></span>
                            @endunless
                            <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full bg-rose-50 text-xs font-bold text-rose-700 ring-1 ring-rose-200">
                                {{ $loop->iteration }}
                            </span>
                            <div class="min-w-0 pt-0.5">
                                <h3 class="font-semibold text-slate-900">{{ $step[0] }}</h3>
                                <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $step[1] }}</p>
                                @if(isset($step[2]) && auth()->user()->can($step[2][0]))
                                    <a href="{{ route($step[2][1]) }}" class="mt-2 inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 hover:underline">
                                        {{ $step[2][2] }} <x-action-icon name="arrow-right" />
                                    </a>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</x-app-layout>
