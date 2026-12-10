<details class="campus-card group p-5" @if($errors->has('file')) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-bold text-slate-800 [&::-webkit-details-marker]:hidden">
        Impor Validasi Surat Pernyataan
        <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
    </summary>
    <form method="POST" enctype="multipart/form-data"
          action="{{ route('admin.sidang-ta-registrations.statement-validation.import') }}"
          class="mt-4 grid items-end gap-3 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]">
        @csrf
        <label class="campus-label !mb-0">Periode <span class="text-rose-600">*</span>
            <select class="campus-select mt-1" name="period" required>
                <option value="">Pilih periode</option>
                @foreach($periods as $period)
                    <option value="{{ $period->getRouteKey() }}"
                            @selected(old('period', ($filters['period'] ?? null) == $period->id ? $period->getRouteKey() : null) === $period->getRouteKey())>
                        {{ $period->name }}
                    </option>
                @endforeach
            </select>
        </label>
        <label class="campus-label !mb-0 min-w-0">File Excel <span class="text-rose-600">*</span>
            <input type="file" name="file" accept=".xlsx" class="campus-input mt-1 block min-w-0 !py-1 file:mr-2 file:rounded file:border-0 file:bg-slate-100 file:px-2 file:py-1 file:text-slate-700" required>
        </label>
        <div class="flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary"><x-action-icon name="upload" /> Impor Validasi</button>
            <a class="btn btn-secondary" href="{{ route('admin.sidang-ta-registrations.statement-validation.template') }}">
                <x-action-icon name="download" /> Unduh Template
            </a>
        </div>
        <p class="text-xs text-slate-600 md:col-span-full">Ganti baris contoh dengan NIM mahasiswa. Isi Status dengan Sudah, Belum, atau Pending.</p>
    </form>
</details>

@if($result = session('statement_validation_import'))
    <section class="campus-card space-y-3 p-5">
        <h2 class="font-bold text-slate-800">Hasil Impor Validasi Surat Pernyataan</h2>
        <p class="text-sm">
            Diproses: {{ $result['processed'] }} · Dilewati: {{ count($result['skipped']) }} · Perlu diperiksa: {{ count($result['errors']) }}
        </p>
        @foreach(['errors' => 'Perlu diperiksa', 'skipped' => 'Dilewati'] as $category => $label)
            @if($result[$category])
                <details class="rounded-lg border border-slate-200 p-3">
                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">{{ $label }} ({{ count($result[$category]) }})</summary>
                    <ul class="mt-2 max-h-60 space-y-2 overflow-y-auto text-sm text-slate-600">
                        @foreach($result[$category] as $entry)
                            <li>Baris {{ $entry['row'] }} · NIM {{ $entry['nim'] ?: '—' }} · {{ $entry['message'] }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
    </section>
@endif
