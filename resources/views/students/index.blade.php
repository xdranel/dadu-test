<x-app-layout>
    <x-slot name="header">Manajemen Mahasiswa</x-slot>

    <!-- Filter & Actions -->
    <div class="filter-card">
        <form action="{{ route('students.index') }}" method="GET"
              class="flex flex-wrap gap-2.5 items-end">

            <div class="min-w-[140px] max-w-[220px] flex-1">
                <label class="campus-label">Cari NIM / Nama</label>
                <input type="text" name="search" value="{{ request('search') }}"
                    placeholder="Ketik NIM atau nama..."
                    class="campus-input">
            </div>

            <div class="min-w-[160px] flex-1 max-w-[260px]">
                <label class="campus-label">Program Studi <span class="text-rose-400">*</span></label>
                <select name="prodi" class="campus-select">
                    <option value="" disabled {{ !request('prodi') ? 'selected' : '' }}>Pilih Program Studi</option>
                    @foreach ($prodiList as $prodi)
                        <option value="{{ $prodi }}" {{ request('prodi') == $prodi ? 'selected' : '' }}>
                            {{ $prodi }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="min-w-[160px] max-w-[260px]">
                <label class="campus-label">Tahun Angkatan <span class="text-rose-400">*</span></label>
                <select name="angkatan" class="campus-select">
                    <option value="" disabled {{ !request('angkatan') ? 'selected' : '' }}>Pilih</option>
                    @foreach ($angkatanList as $tahun)
                        <option value="{{ $tahun }}" {{ request('angkatan') == $tahun ? 'selected' : '' }}>
                            {{ $tahun }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-1.5">
                <button type="submit" class="btn btn-primary">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    Filter
                </button>
                <a href="{{ route('students.index') }}" class="btn btn-secondary">Reset</a>
                @unless(auth()->user()->hasAnyRole(['Pelaksana', 'Pengamat']))
                <a href="{{ route('students.export', request()->query()) }}" class="btn btn-success">Export Excel</a>
                @endunless
            </div>

            @role('admin')
            <a href="{{ route('sync.index') }}" class="btn btn-secondary ml-auto">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                Sinkronisasi
            </a>
            @endrole

        </form>
    </div>

    @if ($hasFilter)
    <!-- Table -->
    <div class="campus-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="campus-table min-w-[2100px]">
                <thead>
                    <tr>
                        <th>NIM</th>
                        <th>Nama Mahasiswa</th>
                        <th>Prodi</th>
                        <th>Kode Doswal</th>
                        <th>Angkatan</th>
                        <th class="!text-center">Status</th>
                        <th class="!text-center">SKS Lulus</th>
                        <th class="!text-center">SKS Belum Lulus</th>
                        <th class="!text-center">IPK</th>
                        <th class="!text-center">Semester Aktif</th>
                        <th class="!text-center">EPRT</th>
                        <th class="!text-center">TAK</th>
                        <th class="!text-center">Sidang Tingkat 1</th>
                        <th class="!text-center">Sidang Tingkat 2</th>
                        <th class="!text-center">Sidang Tingkat 3</th>
                        <th class="!text-center">Sidang Tingkat 4</th>
                        <th>Status BPP</th>
                        <th class="!text-center">Status SKPI</th>
                        <th>No.HP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($students as $student)
                        <tr>
                            <td class="font-bold whitespace-nowrap">
                                <a href="{{ route('students.show', ['student' => $student->id, 'tab' => 'yudisium']) }}" class="text-blue-700 hover:text-blue-900 hover:underline" title="Buka Data Yudisium &amp; Tugas Akhir">
                                    {{ $student->student_number }}
                                </a>
                            </td>
                            <td>
                                <div class="font-semibold text-slate-800">
                                    {{ $student->name }}
                                </div>
                                <div class="text-xs text-slate-400 mt-0.5">{{ $student->class_name ?? '-' }}</div>
                            </td>
                            <td class="whitespace-nowrap">{{ $student->study_program ?: '-' }}</td>
                            <td class="whitespace-nowrap">{{ $student->advisor_code }}</td>
                            <td class="whitespace-nowrap">{{ $student->academic_year ?? '-' }}</td>
                            <td class="whitespace-nowrap text-center font-medium text-slate-600">
                                {{ $student->status }}
                            </td>
                            <td class="text-center whitespace-nowrap">{{ $student->total_credits ?? '-' }}</td>
                            @php $creditsRemaining = $student->courseIssues?->credits_remaining; @endphp
                            <td class="text-center whitespace-nowrap {{ $creditsRemaining === null ? 'text-slate-400' : ($creditsRemaining === 0 ? 'text-slate-900' : 'text-rose-600') }}">{{ $creditsRemaining ?? '-' }}</td>
                            <td class="text-center whitespace-nowrap">{{ $student->gpa ?? '-' }}</td>
                            <td class="text-center whitespace-nowrap">{{ $student->active_semester == 1 ? 'Ganjil' : ($student->active_semester == 2 ? 'Genap' : ($student->active_semester ?? '-')) }}</td>
                            <td class="text-center whitespace-nowrap">{{ $student->latest_eprt_score ?? '-' }}</td>
                            <td class="text-center whitespace-nowrap">{{ $student->tak?->total_points !== null ? (int) round((float) $student->tak->total_points) : '-' }}</td>
                            @php $bppStatus = mb_strtolower(trim((string) $student->bpp_status)); @endphp
                            @foreach(range(1, 4) as $level)
                                @php $levelPassed = $student->sidangTingkat?->{'tingkat_'.$level}; @endphp
                                <td class="text-center whitespace-nowrap">
                                    @if($levelPassed === true)
                                        <span class="badge badge-success">Ya</span>
                                    @elseif($levelPassed === false)
                                        <span class="badge badge-danger">Tidak</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                            @endforeach
                            <td class="whitespace-nowrap">
                                @if($bppStatus === 'lunas')
                                    <span class="badge badge-success">Lunas</span>
                                @elseif($bppStatus === 'kredit')
                                    <span class="badge bg-amber-100 text-amber-800">Kredit</span>
                                @else
                                    {{ $student->bpp_status ?: '-' }}
                                @endif
                            </td>
                            <td class="text-center whitespace-nowrap">
                                @if($student->skpi_approved === true)
                                    <span class="badge badge-success">Disetujui</span>
                                @elseif($student->skpi_approved === false)
                                    <span class="badge badge-danger">Tidak disetujui</span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ $student->contact_phone ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="19" class="empty-state">
                                <div class="empty-state-icon">
                                    <svg class="w-12 h-12 mx-auto text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                            d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
                                    </svg>
                                </div>
                                <p class="empty-state-text">Tidak ada data yang ditemukan dengan filter terpilih.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5">{{ $students->links() }}</div>

    @else
    {{-- State awal: belum ada filter --}}
    <div class="campus-card">
        <div class="px-6 py-16 text-center">
            <svg class="w-16 h-16 mx-auto text-slate-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                    d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <h3 class="text-lg font-semibold text-slate-600 mb-1">Pilih Filter untuk Menampilkan Data</h3>
            <p class="text-sm text-slate-400">Gunakan filter <strong>Program Studi</strong> dan/atau <strong>Tahun Angkatan</strong> di atas untuk mencari mahasiswa.</p>
        </div>
    </div>
    @endif

    <!-- Modal Konfirmasi Hapus -->
    <div x-data="{ openDelete: false, deleteUrl: '', studentName: '' }"
         x-show="openDelete"
         @open-delete-modal.window="openDelete = true; deleteUrl = $event.detail.url; studentName = $event.detail.name;"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm"
         style="display: none;"
         x-transition>
        <div class="bg-white rounded-2xl shadow-xl p-6 w-full max-w-sm mx-4 border border-slate-200"
             @click.away="openDelete = false">
            <div class="text-center">
                <div class="mx-auto flex items-center justify-center h-12 w-12 rounded-full bg-rose-100 text-rose-600 mb-4">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-slate-800 mb-2">Konfirmasi Hapus</h3>
                <p class="text-sm text-slate-500 mb-6 font-normal">Apakah Anda yakin ingin menghapus data mahasiswa <span class="font-semibold text-slate-800" x-text="studentName"></span>?</p>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" @click="openDelete = false"
                        class="btn btn-secondary w-full">Batal</button>
                <form :action="deleteUrl" method="POST" class="w-full">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-primary bg-rose-600 hover:bg-rose-700 w-full text-white">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>

</x-app-layout>
