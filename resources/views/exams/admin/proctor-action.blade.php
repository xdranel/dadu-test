<div class="flex flex-wrap items-center gap-2">
    <span>{{ $booking->examProctor?->user?->name ?? 'Belum ditetapkan' }}</span>
    @can('exams_assign_proctor')
        <button type="button" class="btn btn-secondary" x-data
                x-on:click="$dispatch('open-modal', 'exam-proctor-{{ $booking->id }}')">
            {{ $booking->examProctor?->user ? 'Ubah' : 'Tetapkan' }}
        </button>
        <x-modal name="exam-proctor-{{ $booking->id }}" maxWidth="md" focusable>
            <div class="space-y-4 p-6" x-data="{
                q: '', choices: [], selected: null, message: '',
                async search(term) {
                    this.selected = null;
                    this.choices = [];
                    this.message = '';
                    if (term.trim().length < 2) return;
                    try {
                        const response = await fetch(@js(route('admin.exam-proctors.candidates')) + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        if (!response.ok) throw new Error();
                        const choices = await response.json();
                        if (this.q !== term) return;
                        this.choices = choices;
                        this.message = choices.length ? '' : 'Pengawas tidak ditemukan.';
                    } catch {
                        if (this.q === term) this.message = 'Pencarian gagal. Coba lagi.';
                    }
                }
            }">
                <h3 class="text-lg font-semibold">Pengawas · {{ $booking->room->room_code }}</h3>
                <label class="campus-label">
                    Nama, NIM, NIP, atau kode dosen
                    <input type="search" class="campus-input mt-1" maxlength="80" x-model="q"
                           x-on:input="selected = null; choices = []" x-on:input.debounce.250ms="search(q)">
                </label>
                <p class="text-sm text-slate-600" role="status" x-text="message"></p>
                <ul class="max-h-48 space-y-1 overflow-y-auto">
                    <template x-for="option in choices" :key="option.id">
                        <li><button type="button" class="btn btn-secondary w-full text-left"
                                    x-on:click="selected = option; choices = []" x-text="option.label"></button></li>
                    </template>
                </ul>
                <p class="text-sm font-semibold" x-show="selected" x-text="selected?.label"></p>
                <div class="flex flex-wrap justify-end gap-2">
                    @if ($booking->examProctor)
                        <form method="POST" action="{{ route('admin.exam-proctors.assign', $booking) }}" onsubmit="return confirm('Lepas penugasan pengawas untuk ruang ini?')">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="user_id" value="">
                            <button type="submit" class="btn btn-danger-outline">Lepas Pengawas</button>
                        </form>
                    @endif
                    <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'exam-proctor-{{ $booking->id }}')">Kembali</button>
                    <form method="POST" action="{{ route('admin.exam-proctors.assign', $booking) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="user_id" :value="selected?.id">
                        <button type="submit" class="btn btn-primary" :disabled="!selected">Simpan Pengawas</button>
                    </form>
                </div>
            </div>
        </x-modal>
    @endcan
</div>
