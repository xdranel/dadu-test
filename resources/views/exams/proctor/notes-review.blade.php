<section class="campus-card space-y-4 p-5">
    <h2 class="font-semibold">Catatan Pengawas</h2>
    @forelse ($proctorNotes as $note)
        <article class="space-y-2 rounded-lg border border-slate-200 p-4">
            <h3 class="font-medium">{{ $note->student?->name ?? 'Nama belum tersedia' }} · {{ $note->student_number }}</h3>
            <p class="text-sm text-slate-600">{{ $note->booking->room->room_code }} · {{ $note->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
            <p class="whitespace-pre-wrap break-words text-sm">{{ $note->body }}</p>
            @if ($canEditSlot)
                <details>
                    <summary class="cursor-pointer text-sm font-medium text-slate-700">Ubah catatan</summary>
                    <form class="mt-2 space-y-2" method="POST" action="{{ route('admin.exams.period.notes.update', [$type, $schedule, $note]) }}">
                        @csrf
                        @method('PATCH')
                        @if ($returnToProctor ?? false)
                            <input type="hidden" name="return_to" value="proctor">
                        @endif
                        <label class="campus-label">
                            Catatan
                            <textarea class="campus-input mt-1" name="body" rows="3" required maxlength="2000">{{ $note->body }}</textarea>
                        </label>
                        <button type="submit" class="btn btn-secondary">Simpan catatan</button>
                    </form>
                </details>
                <form method="POST" action="{{ route('admin.exams.period.notes.destroy', [$type, $schedule, $note]) }}">
                    @csrf
                    @method('DELETE')
                    @if ($returnToProctor ?? false)
                        <input type="hidden" name="return_to" value="proctor">
                    @endif
                    <button type="submit" class="text-sm font-semibold text-rose-700">Batalkan catatan</button>
                </form>
            @endif
        </article>
    @empty
        <p class="text-sm text-slate-500">Belum ada catatan pengawas.</p>
    @endforelse
</section>
