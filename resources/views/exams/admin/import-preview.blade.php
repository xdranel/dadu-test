<x-app-layout>
    <x-slot name="header">Pratinjau Impor {{ $title }}</x-slot>

    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-slate-600">{{ $semester->label }} · {{ count($rows) }} baris</p>
            <a class="btn btn-secondary" href="{{ route('admin.exams.period.' . $type, ['academic_period_id' => $semester->id]) }}">
                Kembali ke {{ $title }}
            </a>
        </div>

        @if ($token)
            <button x-data x-on:click="$dispatch('open-modal', 'confirm-exam-import')" class="btn btn-primary" type="button">
                Konfirmasi Impor
            </button>
            <x-modal name="confirm-exam-import" maxWidth="md" focusable>
                <form method="POST" action="{{ route('admin.exams.period.confirm', $type) }}" class="space-y-4 p-6">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <h2 class="text-lg font-semibold">Simpan hasil impor jadwal ujian?</h2>
                    <p class="text-sm text-slate-600">
                        Periksa kembali {{ $draftCount }} baris yang dapat diproses. Jadwal mahasiswa mengikuti publikasi yang terakhir diterbitkan.
                    </p>
                    @can('exams_assign_room')
                        <label class="flex items-start gap-2 text-sm text-slate-700">
                            <input type="checkbox" name="assign_rooms" value="1" checked class="mt-1 rounded border-slate-300 text-red-600">
                            <span>
                                <span class="font-semibold">Tetapkan ruang saat impor</span>
                                <span class="mt-1 block text-slate-600">Gunakan ruang dari Excel atau cari ruang kosong pada slot yang sama. Jika ruang gagal ditetapkan, tanggal dan jam tetap tersimpan.</span>
                            </span>
                        </label>
                    @endcan
                    <div class="flex justify-end gap-3">
                        <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'confirm-exam-import')">
                            Kembali
                        </button>
                        <button class="btn btn-primary" type="submit">Konfirmasi Impor</button>
                    </div>
                </form>
            </x-modal>
        @endif

        <section class="campus-card overflow-hidden">
            <p class="border-b border-slate-200 px-5 py-3 text-sm text-slate-600">
                Pratinjau memeriksa data Excel dan jumlah peserta di KRS. Ruang dan peminjaman diperiksa saat jadwal ditetapkan.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-3">Baris</th>
                            <th scope="col" class="px-4 py-3">Mata Kuliah</th>
                            <th scope="col" class="px-4 py-3">Kelas</th>
                            <th scope="col" class="px-4 py-3">Peserta KRS</th>
                            <th scope="col" class="px-4 py-3">Jadwal Final</th>
                            <th scope="col" class="px-4 py-3">Hasil Pratinjau</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 align-top">
                        @foreach ($rows as $row)
                            @php($data = $row['values'])
                            <tr>
                                <td class="px-4 py-3">{{ $row['row'] }}</td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold">{{ $row['course_code'] ?: '—' }}</div>
                                    <div>{{ $data['course_name'] ?? '' }}</div>
                                    <div class="text-xs text-slate-500">{{ $data['program'] ?? '' }}</div>
                                    <details class="mt-2 text-xs text-slate-600">
                                        <summary class="cursor-pointer font-semibold">Isian dosen</summary>
                                        <dl class="mt-2 space-y-2">
                                            @foreach ([
                                                'lecturer_1' => 'Kode dosen 1', 'lecturer_2' => 'Kode dosen 2',
                                                'assessment' => 'Jenis asesmen', 'method' => 'Metode',
                                                'timing' => 'Waktu pelaksanaan', 'split' => 'Pembagian peserta',
                                                'question_type' => 'Soal', 'answer_type' => 'Lembar jawaban',
                                                'scratch_paper' => 'Kertas buram', 'proctor_type' => 'Pengawas',
                                                'proposed_date' => 'Usulan jadwal serentak', 'rules' => 'Aturan ujian',
                                            ] as $field => $label)
                                                @if (filled($data[$field] ?? null))
                                                    <div>
                                                        <dt class="font-semibold">{{ $label }}</dt>
                                                        <dd>{{ $data[$field] instanceof \DateTimeInterface ? $data[$field]->format('d/m/Y') : $data[$field] }}</dd>
                                                    </div>
                                                @endif
                                            @endforeach
                                            @if (filled($data['question_url'] ?? null))
                                                <div>URL soal tersedia</div>
                                            @endif
                                            @if (filled($data['answer_url'] ?? null))
                                                <div>URL lembar jawaban tersedia</div>
                                            @endif
                                        </dl>
                                    </details>
                                </td>
                                <td class="px-4 py-3">{{ $row['class'] ?: '—' }}</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    {{ $row['participants'] }}
                                    @if ($row['split'])
                                        <div class="text-xs text-slate-500">{{ $row['odd'] }} ganjil · {{ $row['even'] }} genap</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($row['date'])
                                        <div class="whitespace-nowrap">{{ \Carbon\Carbon::parse($row['date'])->format('d/m/Y') }}</div>
                                    @endif
                                    @if ($row['start'] && $row['end'])
                                        <div class="whitespace-nowrap">{{ $row['start'] }}–{{ $row['end'] }} WIB</div>
                                    @endif
                                    @if (! $row['date'] && ! $row['start'] && ! $row['end'])
                                        <div class="text-slate-500">Belum dijadwalkan</div>
                                    @endif
                                    @foreach (['room_1' => 'proctor_1', 'room_2' => 'proctor_2'] as $room => $proctor)
                                        @if (filled($data[$room] ?? null))
                                            <div>{{ $data[$room] }}</div>
                                        @endif
                                        @if (filled($data[$proctor] ?? null))
                                            <div class="text-xs text-slate-500">{{ $data[$proctor] }}</div>
                                        @endif
                                    @endforeach
                                </td>
                                <td class="min-w-56 px-4 py-3">
                                    <span @class([
                                        'inline-block rounded-full px-3 py-1 text-xs font-semibold',
                                        'bg-rose-50 text-rose-800' => $row['status'] === 'Gagal validasi',
                                        'bg-amber-50 text-amber-800' => $row['status'] === 'Perlu ditinjau',
                                        'bg-emerald-50 text-emerald-800' => $row['status'] === 'Siap dilanjutkan',
                                        'bg-slate-100 text-slate-700' => $row['status'] === 'Tanpa asesmen',
                                    ])>{{ $row['status'] }}</span>
                                    @if ($row['errors'] || $row['notes'])
                                        <ul class="mt-2 list-inside list-disc space-y-1 text-xs text-slate-600">
                                            @foreach ([...$row['errors'], ...$row['notes']] as $message)
                                                <li>{{ $message }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
