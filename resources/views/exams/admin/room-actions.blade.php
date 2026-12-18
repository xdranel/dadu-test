@if ($schedule->activeRoomBookings->isNotEmpty())
    <button type="button" class="btn btn-danger-outline" x-data
            x-on:click="$dispatch('open-modal', 'cancel-exam-rooms-{{ $schedule->id }}')">
        Batalkan Ruang
    </button>
    <x-modal name="cancel-exam-rooms-{{ $schedule->id }}" maxWidth="md" focusable>
        <form method="POST" action="{{ route('admin.exams.period.rooms.cancel', [$type, $schedule]) }}"
              class="space-y-4 whitespace-normal p-6">
            @csrf
            @method('DELETE')
            <h3 class="text-lg font-semibold">Batalkan ruang {{ $schedule->course_code }}?</h3>
            <p class="text-sm text-slate-600">Seluruh ruang ujian untuk kelas ini dilepas. Data draft dan riwayat peminjaman tetap tersimpan.</p>
            <label class="campus-label">
                Alasan pembatalan
                <textarea class="campus-input mt-1" name="reason" required maxlength="1000" rows="3"></textarea>
            </label>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'cancel-exam-rooms-{{ $schedule->id }}')">Kembali</button>
                <button type="submit" class="btn btn-danger-outline">Batalkan Ruang</button>
            </div>
        </form>
    </x-modal>
@elseif ($schedule->usesPhysicalRoom() && ($schedule->followsTeachingSchedule() || ($schedule->proposed_starts_at && $schedule->proposed_ends_at)))
    <button type="button" class="btn btn-secondary" x-data
            x-on:click="$dispatch('open-modal', 'assign-exam-rooms-{{ $schedule->id }}')">
        Tetapkan Ruang
    </button>
    <x-modal name="assign-exam-rooms-{{ $schedule->id }}" maxWidth="md" focusable>
        <form method="POST" action="{{ route('admin.exams.period.rooms.assign', [$type, $schedule]) }}"
              class="space-y-4 whitespace-normal p-6">
            @csrf
            @method('PUT')
            <h3 class="text-lg font-semibold">Tetapkan ruang {{ $schedule->course_code }}?</h3>
            <p class="text-sm text-slate-600">
                @if ($schedule->proposed_starts_at && $schedule->proposed_ends_at)
                    {{ $schedule->proposed_starts_at->format('d/m/Y H:i') }}–{{ $schedule->proposed_ends_at->format('H:i') }} WIB.
                @endif
                @if ($schedule->followsTeachingSchedule())
                    Sistem mencocokkan slot kuliah iGracias jika tanggal, jam, atau ruang asal belum ditentukan.
                @else
                    Sistem memakai ruang dari Excel jika tersedia. Jika kolom ruang kosong, sistem mencari kelas sesuai kapasitas, dengan urutan Gedung A lantai 1, Gedung A lantai 2, lalu Gedung B.
                @endif
            </p>
            @if ($schedule->splitsParticipants())
                <p class="text-sm text-slate-600">Untuk peserta ganjil dan genap, sistem mencari ruang bersebelahan yang cukup untuk masing-masing kelompok.</p>
            @endif
            @foreach ($schedule->splitsParticipants() ? [1 => 'Ruang NIM ganjil', 2 => 'Ruang NIM genap'] : [1 => 'Ruangan'] as $position => $label)
                <label class="campus-label">
                    {{ $label }}
                    <select class="campus-input mt-1" name="room_{{ $position }}_id">
                        <option value="">
                            @if (filled($input['room_'.$position] ?? null) && $input['room_'.$position] !== '-')
                                Gunakan {{ $input['room_'.$position] }} dari Excel
                            @elseif ($schedule->followsTeachingSchedule())
                                Gunakan slot perkuliahan atau rekomendasi sistem
                            @else
                                Gunakan rekomendasi sistem
                            @endif
                        </option>
                        @foreach ($rooms as $room)
                            <option value="{{ $room->id }}">{{ $room->room_code }} · {{ $room->capacity }} peserta</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'assign-exam-rooms-{{ $schedule->id }}')">Kembali</button>
                <button type="submit" class="btn btn-primary">Tetapkan Ruang</button>
            </div>
        </form>
    </x-modal>
@else
    <span class="text-slate-400">—</span>
@endif
