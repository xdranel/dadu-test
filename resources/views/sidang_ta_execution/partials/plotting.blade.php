<dl class="space-y-3 text-sm">
    <div class="grid gap-1 sm:grid-cols-2">
        <dt class="text-slate-500">Tipe TA</dt>
        <dd class="font-medium text-slate-800">{{ $info['ta_type'] ?? 'Individu' }}</dd>
    </div>
    @foreach(['weekday' => 'Hari', 'date' => 'Tanggal', 'start_time' => 'Jam Mulai (WIB)', 'end_time' => 'Jam Selesai (WIB)',
        'examiner_1_code' => 'Kode Penguji 1', 'examiner_2_code' => 'Kode Penguji 2'] as $key => $label)
        <div class="grid gap-1 sm:grid-cols-2">
            <dt class="text-slate-500">{{ $label }}</dt>
            <dd class="font-medium text-slate-800">{{ $info[$key] ?: '—' }}</dd>
        </div>
    @endforeach
    <div class="grid gap-1 sm:grid-cols-2">
        <dt class="text-slate-500">Ruang</dt>
        <dd class="font-medium text-slate-800">{{ $info['is_confirmed'] ? ($info['room'] ?: '—') : 'Belum ditetapkan' }}</dd>
    </div>
</dl>
@unless($info['is_confirmed'])
    <p class="mt-4 text-xs text-slate-500">Tanggal dan jam plotting merupakan rencana. Ruang ditampilkan setelah jadwal ditetapkan oleh petugas.</p>
@endunless
