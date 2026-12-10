<section class="campus-card space-y-3 p-5">
    <h2 class="font-bold text-slate-800">Impor Validasi Surat Pernyataan</h2>
    <form method="POST" enctype="multipart/form-data"
          action="{{ route('admin.sidang-ta-registrations.statement-validation.import') }}"
          class="grid items-end gap-3 md:grid-cols-[1fr_1fr_auto]">
        @csrf
        <label class="campus-label">Periode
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
        <label class="campus-label">File Excel
            <input type="file" name="file" accept=".xlsx" class="campus-input mt-1" required>
        </label>
        <button type="submit" class="btn btn-primary">Impor Validasi</button>
    </form>
</section>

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
