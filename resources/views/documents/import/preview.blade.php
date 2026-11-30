<x-app-layout>
    <x-slot name="header">Pratinjau Import Dokumen</x-slot>

    <div class="max-w-7xl mx-auto py-4" x-data="batchPreview({
        status: '{{ $batch->status }}',
        statusUrl: '{{ route('documents.import.status', $batch) }}',
        progressCount: {{ $processedRowsCount ?? 0 }},
        totalCount: {{ $totalRowsCount ?? 0 }},
        hasErrors: {{ $hasUnignoredErrors ? 'true' : 'false' }},
        requiresNonPublicToPublic: {{ ($batch->mode === 'update' && ($nonPublicToPublicCount ?? 0) > 0) ? 'true' : 'false' }},
        requiresPublicToNonPublic: {{ ($batch->mode === 'update' && ($publicToNonPublicCount ?? 0) > 0) ? 'true' : 'false' }}
    })">
        {{-- Breadcrumb --}}
        <nav class="flex items-center gap-1.5 text-sm text-slate-500 mb-4" aria-label="Breadcrumb">
            <a href="{{ route('documents.index') }}" class="hover:text-[#DA2D3B] font-medium">Dokumen</a>
            <span class="text-slate-300">/</span>
            <a href="{{ route('documents.create') }}" class="hover:text-[#DA2D3B] font-medium">Upload Dokumen</a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold">Pratinjau</span>
        </nav>

        {{-- Top Bar --}}
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div>
                <div class="flex items-center gap-2.5">
                    <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Pratinjau Import Dokumen</h2>
                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold {{ $batch->mode === 'upload' ? 'bg-amber-100 text-amber-800' : 'bg-blue-100 text-blue-800' }}">
                        MODE {{ strtoupper($batch->mode) }}
                    </span>
                    <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-bold {{ $batch->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($batch->status === 'processing' ? 'bg-indigo-100 text-indigo-800' : ($batch->status === 'cancelled' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-800')) }}">
                        STATUS: {{ strtoupper($batch->status) }}
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-1">Dibuat oleh {{ $batch->user->name ?? 'User' }} pada {{ $batch->created_at->format('d M Y, H:i') }}.</p>
            </div>

            <div class="flex items-center gap-2">
                @if (in_array($batch->status, ['staging', 'validated']))
                    <form action="{{ route('documents.import.cancel', $batch) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan pratinjau impor ini? Berkas sementara akan dibersihkan.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-secondary text-xs py-2 px-3 text-slate-600 hover:text-rose-600">
                            Batalkan
                        </button>
                    </form>

                    @php
                        $confirmSummaryText = "Apakah Anda yakin ingin memproses impor ini?";
                        if (!empty($categoryTransitions)) {
                            $lines = [];
                            foreach ($categoryTransitions as $t) {
                                $lines[] = "• {$t['count']} dokumen: {$t['label']}" . ($t['is_escalation'] ? " [PERHATIAN: Menaikkan keterbukaan ke Publik]" : "");
                            }
                            $confirmSummaryText = "Apakah Anda yakin ingin memproses impor ini?\\n\\nRingkasan Perubahan Kategori:\\n" . implode("\\n", $lines);
                        }
                    @endphp
                    <form id="confirm-batch-form" action="{{ route('documents.import.confirm', $batch) }}" method="POST" onsubmit="return confirm('{{ addslashes($confirmSummaryText) }}')">
                        @csrf
                        <input type="hidden" name="allow_non_public_to_public" :value="approvedNonPublicToPublic ? 1 : 0">
                        <input type="hidden" name="allow_public_to_non_public" :value="approvedPublicToNonPublic ? 1 : 0">
                        <button type="submit" :disabled="!canConfirm"
                                :title="!canConfirm ? (hasErrors ? 'Selesaikan error terlebih dahulu' : 'Persetujuan perubahan keterbukaan belum dicentang') : 'Konfirmasi & Proses'"
                                class="btn btn-primary inline-flex items-center gap-1.5 text-xs py-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            Konfirmasi & Proses
                        </button>
                    </form>
                @elseif ($batch->status === 'completed' || $batch->status === 'failed')
                    <a href="{{ route('documents.create') }}" class="btn btn-primary text-xs py-2 px-4 inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Selesai
                    </a>
                @endif
            </div>
        </div>

        @include('partials.flash')

        {{-- PROGRES PEMROSESAN (KETIKA STATUS PROCESSING) --}}
        @if ($batch->isProcessing())
            <div class="bg-white rounded-2xl border border-indigo-200 shadow-sm p-6 mb-8 bg-indigo-50/30">
                <div class="flex items-center gap-3 mb-4">
                    <svg class="w-6 h-6 text-[#DA2D3B] animate-spin" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Sedang Memproses Dokumen...</h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Memproses <span class="font-bold text-slate-800" x-text="progressCount"></span> dari <span class="font-bold text-slate-800" x-text="totalCount"></span> dokumen (<span x-text="percent + '%'"></span>).
                        </p>
                    </div>
                </div>

                {{-- Progress Bar --}}
                <div class="w-full bg-slate-200 rounded-full h-3 overflow-hidden border border-slate-200 mb-2">
                    <div class="bg-[#DA2D3B] h-3 rounded-full transition-all duration-300" :style="'width: ' + percent + '%'"></div>
                </div>
                <p class="text-[11px] text-slate-400">Proses berjalan di antrean background. Halaman akan diperbarui otomatis saat selesai.</p>
            </div>
        @endif

        {{-- KARTU RINGKASAN HASIL (HANYA MUNCUL SETELAH PROSES SELESAI / GAGAL) --}}
        @if ($batch->isCompleted() || $batch->isFailed())
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 mb-8">
                <div class="flex items-center gap-3 pb-4 border-b border-slate-100 mb-6">
                    <div class="w-12 h-12 rounded-2xl {{ $batch->isCompleted() ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600' }} flex items-center justify-center flex-shrink-0">
                        @if ($batch->isCompleted())
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        @else
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        @endif
                    </div>
                    <div>
                        <h2 class="text-xl font-bold text-slate-900">
                            {{ $batch->isCompleted() ? 'Proses Impor Selesai' : 'Proses Impor Mengalami Kendala' }}
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">Ringkasan hasil eksekusi batch dokumen.</p>
                    </div>
                </div>

                {{-- Grid Ringkasan Hasil --}}
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-xs text-slate-500 font-medium">Total Dokumen</div>
                        <div class="text-2xl font-bold text-slate-900 mt-1">{{ $summary['total'] ?? 0 }}</div>
                    </div>
                    <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200">
                        <div class="text-xs text-emerald-700 font-medium">
                            {{ $batch->mode === 'upload' ? 'Berhasil Dibuat' : 'Berhasil Diperbarui' }}
                        </div>
                        <div class="text-2xl font-bold text-emerald-800 mt-1">{{ $summary['applied'] ?? ($summary['ok'] ?? 0) }}</div>
                    </div>
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                        <div class="text-xs text-slate-500 font-medium">Dilewati</div>
                        <div class="text-2xl font-bold text-slate-700 mt-1">{{ $summary['skipped'] ?? 0 }}</div>
                    </div>
                    <div class="p-4 rounded-xl {{ ($summary['errors'] ?? ($summary['error'] ?? 0)) > 0 ? 'bg-rose-50/70 border border-rose-200' : 'bg-slate-50 border border-slate-200' }}">
                        <div class="text-xs {{ ($summary['errors'] ?? ($summary['error'] ?? 0)) > 0 ? 'text-rose-700' : 'text-slate-500' }} font-medium">Gagal</div>
                        <div class="text-2xl font-bold {{ ($summary['errors'] ?? ($summary['error'] ?? 0)) > 0 ? 'text-rose-800' : 'text-slate-700' }} mt-1">{{ $summary['errors'] ?? ($summary['error'] ?? 0) }}</div>
                    </div>
                </div>

                {{-- Daftar Baris Gagal (Bila Ada) --}}
                @if (!empty($failedRows) && $failedRows->isNotEmpty())
                    <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200">
                        <h4 class="text-xs font-bold text-rose-900 uppercase tracking-wider mb-2">Daftar Baris yang Gagal Diproses:</h4>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs text-rose-900">
                                <thead class="border-b border-rose-200 text-rose-700 font-semibold">
                                    <tr>
                                        <th class="py-2 px-2">Baris</th>
                                        <th class="py-2 px-2">Nama Berkas</th>
                                        <th class="py-2 px-2">Pesan Kesalahan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rose-100">
                                    @foreach ($failedRows as $fr)
                                        <tr>
                                            <td class="py-2 px-2 font-mono font-bold">{{ $fr->row_number }}</td>
                                            <td class="py-2 px-2">{{ $fr->original_name }}</td>
                                            <td class="py-2 px-2 text-rose-700">
                                                {{ collect($fr->messages)->pluck('message')->implode(', ') ?: 'Terjadi kesalahan saat memproses baris ini.' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                {{-- Tombol Aksi Selesai --}}
                <div class="flex items-center justify-end pt-4 border-t border-slate-100">
                    <a href="{{ route('documents.create') }}" class="btn btn-primary inline-flex items-center gap-2 px-6 py-2.5 font-semibold text-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Selesai
                    </a>
                </div>
            </div>
        @endif

        {{-- BAGIAN STAGING: HANYA TAMPIL SAAT STATUS STAGING ATAU VALIDATED --}}
        @if (in_array($batch->status, ['staging', 'validated']))
            @if (!empty($batch->summary['has_ignored_document_type']) || in_array('kolom Jenis Dokumen diabaikan', $batch->summary['notes'] ?? []))
                <div class="mb-5 p-3.5 rounded-xl bg-slate-100 border border-slate-200 text-xs text-slate-700 flex items-center gap-2.5">
                    <svg class="w-4 h-4 text-slate-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>Catatan: Kolom <strong>Jenis Dokumen</strong> pada template diabaikan.</span>
                </div>
            @endif

            @if ($hasUnignoredErrors)
                <div class="mb-6 p-4 bg-rose-50 border border-rose-200 rounded-2xl flex items-center gap-3">
                    <svg class="w-5 h-5 text-rose-600 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <div class="text-xs text-rose-900">
                        <span class="font-bold">Terdapat baris bermasalah (Error).</span> Tombol konfirmasi terkunci hingga seluruh baris error diperbaiki melalui tombol <em>Edit</em> atau diabaikan menggunakan tombol <em>Abaikan</em>.
                    </div>
                </div>
            @endif

            {{-- Summary Cards --}}
            <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 mb-6">
                <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                    <div class="text-xs text-slate-500 font-medium">Total Baris</div>
                    <div class="text-xl font-bold text-slate-900 mt-1">{{ $summary['total'] ?? 0 }}</div>
                </div>
                <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                    <div class="text-xs text-emerald-600 font-medium">Valid (OK)</div>
                    <div class="text-xl font-bold text-emerald-700 mt-1">{{ $summary['ok'] ?? 0 }}</div>
                </div>
                <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                    <div class="text-xs text-amber-600 font-medium">Peringatan</div>
                    <div class="text-xl font-bold text-amber-700 mt-1">{{ $summary['warning'] ?? 0 }}</div>
                </div>
                <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                    <div class="text-xs text-rose-600 font-medium">Error</div>
                    <div class="text-xl font-bold text-rose-700 mt-1">{{ $summary['error'] ?? 0 }}</div>
                </div>
                <div class="bg-white p-3.5 rounded-xl border border-slate-200">
                    <div class="text-xs text-slate-400 font-medium">Dilewati (Skip)</div>
                    <div class="text-xl font-bold text-slate-600 mt-1">{{ $summary['skipped'] ?? 0 }}</div>
                </div>
            </div>

            {{-- Ringkasan Perubahan Kategori di Mode Update --}}
            @if (!empty($categoryTransitions))
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 mb-6">
                    <div class="flex items-center gap-2 mb-3">
                        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                        <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Ringkasan Perubahan Kategori Dokumen</h3>
                    </div>
                    <div class="flex flex-wrap gap-2.5">
                        @foreach ($categoryTransitions as $trans)
                            <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-medium border {{ $trans['is_escalation'] ? 'bg-amber-50 border-amber-300 text-amber-900 font-semibold' : 'bg-slate-50 border-slate-200 text-slate-700' }}">
                                @if ($trans['is_escalation'])
                                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                                    <span class="font-bold text-amber-800">{{ $trans['count'] }} dokumen:</span>
                                    <span>{{ $trans['label'] }}</span>
                                    <span class="text-[10px] bg-amber-200/70 text-amber-900 px-1.5 py-0.5 rounded-md font-semibold">Menaikkan Keterbukaan</span>
                                @else
                                    <span class="font-bold text-slate-900">{{ $trans['count'] }} dokumen:</span>
                                    <span>{{ $trans['label'] }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Persetujuan Perubahan Keterbukaan Dokumen (Khusus Mode Update) --}}
            @if ($batch->mode === 'update' && (($nonPublicToPublicCount ?? 0) > 0 || ($publicToNonPublicCount ?? 0) > 0))
                <div class="mb-6 p-4 rounded-2xl bg-amber-50/90 border border-amber-300 space-y-3">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-amber-600 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <h3 class="text-xs font-bold text-amber-900 uppercase tracking-wider">Konfirmasi Persetujuan Perubahan Keterbukaan Dokumen</h3>
                    </div>
                    <p class="text-xs text-amber-800">
                        Terdapat dokumen yang mengalami perubahan tingkat keterbukaan akses. Anda wajib memberikan persetujuan eksplisit di bawah ini sebelum dapat melanjutkan konfirmasi impor.
                    </p>

                    <div class="space-y-2 pt-1">
                        @if (($nonPublicToPublicCount ?? 0) > 0)
                            <label class="flex items-start gap-3 p-3 rounded-xl bg-white border border-amber-200 cursor-pointer hover:bg-amber-50/40">
                                <input type="checkbox" x-model="approvedNonPublicToPublic"
                                       class="mt-0.5 w-4 h-4 rounded text-[#DA2D3B] focus:ring-[#DA2D3B]/20 border-amber-300">
                                <div class="text-xs text-amber-900">
                                    <span class="font-bold">Izinkan dokumen non-publik menjadi publik ({{ $nonPublicToPublicCount }} dokumen)</span>
                                    <p class="text-[11px] text-amber-700 mt-0.5">{{ $nonPublicToPublicText }}</p>
                                </div>
                            </label>
                        @endif

                        @if (($publicToNonPublicCount ?? 0) > 0)
                            <label class="flex items-start gap-3 p-3 rounded-xl bg-white border border-amber-200 cursor-pointer hover:bg-amber-50/40">
                                <input type="checkbox" x-model="approvedPublicToNonPublic"
                                       class="mt-0.5 w-4 h-4 rounded text-[#DA2D3B] focus:ring-[#DA2D3B]/20 border-amber-300">
                                <div class="text-xs text-amber-900">
                                    <span class="font-bold">Izinkan penurunan visibilitas dari publik ke non-publik ({{ $publicToNonPublicCount }} dokumen)</span>
                                    <p class="text-[11px] text-amber-700 mt-0.5">{{ $publicToNonPublicText }}</p>
                                </div>
                            </label>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Table Card --}}
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden mb-6">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-slate-600">
                        <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[11px] border-b border-slate-200">
                            <tr>
                                <th class="py-3 px-3">#</th>
                                <th class="py-3 px-3">Status</th>
                                <th class="py-3 px-3">Nama Lama</th>
                                <th class="py-3 px-3">Nama Baru</th>
                                <th class="py-3 px-3">Role</th>
                                <th class="py-3 px-3">Folder</th>
                                <th class="py-3 px-3">NIM</th>
                                <th class="py-3 px-3">Pesan Validasi</th>
                                <th class="py-3 px-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($rows as $row)
                                @php
                                    $d = $row->data['parsed_data'] ?? [];
                                    $diff = $row->data['diff'] ?? [];
                                    $messages = $row->messages ?? [];
                                @endphp
                                <tr class="hover:bg-slate-50/70 {{ $row->status === 'skipped' ? 'opacity-50 bg-slate-50/50' : '' }}">
                                    <td class="py-3 px-3 font-semibold text-slate-800">{{ $row->row_number }}</td>
                                    <td class="py-3 px-3">
                                        @if ($row->status === 'ok')
                                            <span class="inline-flex px-2 py-0.5 rounded font-semibold bg-emerald-100 text-emerald-800">OK</span>
                                        @elseif ($row->status === 'warning')
                                            <span class="inline-flex px-2 py-0.5 rounded font-semibold bg-amber-100 text-amber-800">WARNING</span>
                                        @elseif ($row->status === 'error')
                                            <span class="inline-flex px-2 py-0.5 rounded font-semibold bg-rose-100 text-rose-800">ERROR</span>
                                        @elseif ($row->status === 'skipped')
                                            <span class="inline-flex px-2 py-0.5 rounded font-semibold bg-slate-200 text-slate-700">SKIP</span>
                                        @endif

                                        @if ($row->data['will_become_public'] ?? false)
                                            <div class="mt-1">
                                                <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-900 border border-amber-300">
                                                    ↑ Ke Publik
                                                </span>
                                            </div>
                                        @elseif ($row->data['will_become_non_public'] ?? false)
                                            <div class="mt-1">
                                                <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-900 border border-purple-300">
                                                    ↓ Turun Akses
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 max-w-[150px] truncate" title="{{ $row->original_name }}">
                                        {{ $row->original_name ?: '-' }}
                                    </td>
                                    <td class="py-3 px-3 max-w-[180px]">
                                        <div class="font-medium text-slate-800 truncate" title="{{ $d['new_name'] ?? '' }}">
                                            {{ $d['new_name'] ?? '-' }}
                                        </div>
                                        @if (!empty($diff['title']))
                                            <div class="text-[10px] text-slate-400 mt-0.5 truncate" title="Lama: {{ $diff['title']['old'] }}">
                                                Lama: {{ $diff['title']['old'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3">
                                        <span class="inline-flex px-1.5 py-0.5 rounded text-[10px] bg-slate-100 text-slate-700">
                                            {{ $d['role'] ?? '-' }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-3 max-w-[140px] truncate" title="{{ $d['folder'] ?? '' }}">
                                        {{ $d['folder'] ?? '-' }}
                                        @if (!empty($diff['folder']))
                                            <div class="text-[10px] text-slate-400 mt-0.5 truncate" title="Lama: {{ $diff['folder']['old'] }}">
                                                Lama: {{ $diff['folder']['old'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 max-w-[120px] truncate" title="{{ is_array($d['nim'] ?? null) ? implode(', ', $d['nim']) : ($d['nim'] ?? '-') }}">
                                        {{ is_array($d['nim'] ?? null) ? implode(', ', $d['nim']) : ($d['nim'] ?? '-') }}
                                    </td>
                                    <td class="py-3 px-3 max-w-[200px]">
                                        @if (!empty($messages))
                                            <ul class="space-y-0.5">
                                                @foreach ($messages as $m)
                                                    <li class="text-[11px] {{ ($m['type'] ?? '') === 'error' ? 'text-rose-600 font-medium' : 'text-amber-600' }}">
                                                        • {{ $m['message'] ?? '' }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="py-3 px-3 text-right whitespace-nowrap space-x-1">
                                        <button type="button" @click="openEditModal({{ json_encode([
                                            'id' => $row->id,
                                            'row_number' => $row->row_number,
                                            'new_name' => $d['new_name'] ?? '',
                                            'role' => $d['role'] ?? '',
                                            'folder' => $d['folder'] ?? '',
                                            'nim' => is_array($d['nim'] ?? null) ? implode(';', $d['nim']) : ($d['nim'] ?? ''),
                                            'keywords' => is_array($d['keywords'] ?? null) ? implode(',', $d['keywords']) : ($d['keywords'] ?? ''),
                                            'update_url' => route('documents.import.row.update', [$batch, $row]),
                                        ]) }})" class="btn btn-secondary text-[11px] py-1 px-2">
                                            Edit
                                        </button>
                                        <form action="{{ route('documents.import.row.toggle-skip', [$batch, $row]) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="btn btn-secondary text-[11px] py-1 px-2 {{ $row->status === 'skipped' ? 'text-emerald-700' : 'text-slate-500' }}">
                                                {{ $row->status === 'skipped' ? 'Pulihkan' : 'Abaikan' }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="py-8 text-center text-slate-400">
                                        Tidak ada data baris pada batch ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($rows->hasPages())
                    <div class="p-4 border-t border-slate-100">
                        {{ $rows->links() }}
                    </div>
                @endif
            </div>

            {{-- Modal Edit Baris --}}
            <div x-show="editOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm px-4" @keydown.escape.window="editOpen = false">
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg border border-slate-200 p-6" @click.away="editOpen = false">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                        <h3 class="text-base font-bold text-slate-800">
                            Edit Data Baris #<span x-text="editForm.row_number"></span>
                        </h3>
                        <button type="button" @click="editOpen = false" class="text-slate-400 hover:text-slate-600">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="saveEditRow()" class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Baru</label>
                            <input type="text" x-model="editForm.new_name" class="campus-input w-full text-xs" placeholder="Nama dokumen baru">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Role Dokumen</label>
                            <select x-model="editForm.role" class="campus-input w-full text-xs">
                                <option value="Mahasiswa">Mahasiswa</option>
                                <option value="Dosen dan Staf">Dosen dan Staf</option>
                                <option value="Akademik">Akademik</option>
                                <option value="Publik">Publik</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Target Folder</label>
                            <input type="text" x-model="editForm.folder" class="campus-input w-full text-xs" placeholder="Contoh: Surat Keputusan/2026">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">NIM (pisahkan titik koma jika banyak)</label>
                            <input type="text" x-model="editForm.nim" class="campus-input w-full text-xs" placeholder="Contoh: 1202200001; 1202200002">
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Kata Kunci / Tag</label>
                            <input type="text" x-model="editForm.keywords" class="campus-input w-full text-xs" placeholder="Contoh: sk, rektor, beasiswa">
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                            <button type="button" @click="editOpen = false" class="btn btn-secondary text-xs py-1.5 px-3">Batal</button>
                            <button type="submit" :disabled="editSaving" class="btn btn-primary text-xs py-1.5 px-4 inline-flex items-center gap-1.5">
                                <span x-show="!editSaving">Simpan Perubahan</span>
                                <span x-show="editSaving" x-cloak>Menyimpan...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>

    <script>
        function batchPreview(config) {
            return {
                status: config.status,
                progressCount: config.progressCount || 0,
                totalCount: config.totalCount || 0,
                approvedNonPublicToPublic: false,
                approvedPublicToNonPublic: false,
                requiresNonPublicToPublic: config.requiresNonPublicToPublic,
                requiresPublicToNonPublic: config.requiresPublicToNonPublic,
                hasErrors: config.hasErrors,
                editOpen: false,
                editSaving: false,
                editForm: {
                    id: null,
                    row_number: '',
                    new_name: '',
                    role: '',
                    folder: '',
                    nim: '',
                    keywords: '',
                    update_url: '',
                },
                get percent() {
                    if (!this.totalCount || this.totalCount === 0) return 0;
                    return Math.min(100, Math.round((this.progressCount / this.totalCount) * 100));
                },
                get canConfirm() {
                    if (this.hasErrors) return false;
                    if (this.requiresNonPublicToPublic && !this.approvedNonPublicToPublic) return false;
                    if (this.requiresPublicToNonPublic && !this.approvedPublicToNonPublic) return false;
                    return true;
                },
                init() {
                    if (this.status === 'processing') {
                        this.pollStatus();
                    }
                },
                pollStatus() {
                    const timer = setInterval(() => {
                        fetch(config.statusUrl, {
                            headers: { 'Accept': 'application/json' }
                        })
                        .then(r => r.json())
                        .then(data => {
                            if (data.status === 'processing') {
                                this.progressCount = data.processed || 0;
                                this.totalCount = data.total || 0;
                            } else {
                                clearInterval(timer);
                                window.location.reload();
                            }
                        })
                        .catch(() => clearInterval(timer));
                    }, 2000);
                },
                openEditModal(data) {
                    this.editForm = Object.assign({}, data);
                    this.editOpen = true;
                },
                saveEditRow() {
                    this.editSaving = true;
                    fetch(this.editForm.update_url, {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            new_name: this.editForm.new_name,
                            role: this.editForm.role,
                            folder: this.editForm.folder,
                            nim: this.editForm.nim,
                            keywords: this.editForm.keywords
                        })
                    })
                    .then(r => r.json())
                    .then(data => {
                        this.editSaving = false;
                        if (data.ok) {
                            this.editOpen = false;
                            window.location.reload();
                        } else {
                            alert('Gagal menyimpan baris.');
                        }
                    })
                    .catch(err => {
                        this.editSaving = false;
                        alert('Terjadi kesalahan koneksi.');
                    });
                }
            };
        }
    </script>
</x-app-layout>
