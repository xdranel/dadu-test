<x-app-layout>
    <x-slot name="header">Detail Jadwal Pengawas</x-slot>

    <div class="space-y-5">
        <a class="btn btn-secondary" href="{{ route('exams.proctor.index') }}">Kembali ke Jadwal Pengawas</a>

        @if (session('success'))
            <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-xl bg-rose-50 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <section class="campus-card space-y-4 p-5">
            <div>
                <h2 class="text-lg font-bold">{{ $schedule->course_name ?: $schedule->course_code }}</h2>
                <p class="text-sm text-slate-600">{{ strtoupper($schedule->period->type) }} · {{ $schedule->course_code }} · {{ $schedule->course_class }}</p>
            </div>
            <dl class="grid gap-4 sm:grid-cols-3">
                <div>
                    <dt class="campus-label">Tanggal dan Jam</dt>
                    <dd>{{ $booking->start_date->locale('id')->translatedFormat('l j F Y') }} · {{ $booking->examStartsAt()->format('H:i') }}–{{ $booking->examEndsAt()->format('H:i') }} WIB</dd>
                </div>
                <div>
                    <dt class="campus-label">Ruangan</dt>
                    <dd>{{ $booking->room->room_code }}</dd>
                </div>
                <div>
                    <dt class="campus-label">Dosen</dt>
                    <dd>{{ $lecturers ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="campus-label">Jenis Ujian</dt>
                    <dd>{{ $assessment['assessment'] ?? '—' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="campus-label">Aturan Ujian</dt>
                    <dd class="whitespace-pre-wrap break-words">{{ $assessment['rules'] ?? '—' }}</dd>
                </div>
            </dl>
        </section>

        <div class="space-y-5" x-data="{
            participants: @js($participants),
            search: '',
            picker: '',
            selected: null,
            editing: false,
            matches(person, query) {
                query = query.trim().toLocaleLowerCase('id');
                return person.nim.includes(query) || person.name.toLocaleLowerCase('id').includes(query);
            }
        }">
            <section class="campus-card space-y-4 p-5">
                <h2 class="font-semibold">Catatan Pengawas</h2>
                <form method="POST" action="{{ route('exams.proctor.notes.store', $booking) }}" class="space-y-3">
                    @csrf
                    <div class="flex items-end gap-2" x-show="!editing">
                        <label class="campus-label w-full sm:w-96">
                            Cari Peserta
                            <input type="search" class="campus-input mt-1" x-model="picker" maxlength="100"
                                   x-on:input="selected = null" x-on:keydown.enter.prevent>
                        </label>
                        <button type="button" class="btn btn-secondary" aria-label="Buat catatan untuk peserta terpilih"
                                disabled x-bind:disabled="!selected" x-on:click="editing = true; $nextTick(() => $refs.body.focus())">+</button>
                    </div>
                    <div x-show="!editing && picker.trim() && !selected" x-cloak
                         class="max-h-48 overflow-y-auto rounded-lg border border-slate-200">
                        <template x-for="person in participants.filter(person => matches(person, picker))" x-bind:key="person.nim">
                            <button type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-slate-100"
                                    x-on:click="selected = person; picker = person.nim + ' · ' + person.name"
                                    x-text="person.nim + ' · ' + person.name"></button>
                        </template>
                        <p x-show="!participants.some(person => matches(person, picker))" class="p-3 text-sm text-slate-500">Peserta tidak ditemukan.</p>
                    </div>
                    <div x-show="editing" x-cloak class="space-y-3">
                        <p class="text-sm font-medium" x-text="selected ? selected.nim + ' · ' + selected.name : ''"></p>
                        <input type="hidden" name="student_number" x-bind:value="selected?.nim">
                        <label class="campus-label block">
                            Catatan
                            <textarea name="body" class="campus-input mt-1" rows="3" maxlength="2000" x-ref="body"
                                      x-bind:disabled="!editing" x-bind:required="editing">{{ old('body') }}</textarea>
                        </label>
                        <div class="flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary" x-bind:disabled="!editing">Tambah Catatan</button>
                            <button type="button" class="btn btn-secondary"
                                    x-on:click="editing = false; selected = null; picker = ''; $refs.body.value = ''">Batalkan</button>
                        </div>
                    </div>
                </form>
                @forelse ($notes as $note)
                    <article class="flex flex-wrap justify-between gap-3 rounded-lg border border-slate-200 p-4">
                        <div class="min-w-0">
                            <h3 class="font-medium">{{ $note->student?->name ?? 'Nama belum tersedia' }} · {{ $note->student_number }}</h3>
                            <p class="mt-1 whitespace-pre-wrap break-words text-sm">{{ $note->body }}</p>
                        </div>
                        @if ($canCancel && $note->user_id === auth()->id())
                            <form method="POST" action="{{ route('exams.proctor.notes.destroy', [$booking, $note]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-sm font-semibold text-rose-700">Batalkan catatan</button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-slate-500">Belum ada catatan pengawas.</p>
                @endforelse
            </section>

            <section class="campus-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <h2 class="font-semibold">Peserta Ujian</h2>
                    <label class="campus-label">
                        NIM atau Nama
                        <input type="search" class="campus-input mt-1" maxlength="100" x-model="search">
                    </label>
                </div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                        <tr><th scope="col" class="px-5 py-3">NIM</th><th scope="col" class="px-5 py-3">Nama</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($participants as $participant)
                            <tr x-show="matches(@js($participant), search)">
                                <td class="px-5 py-3">{{ $participant['nim'] }}</td>
                                <td class="px-5 py-3">{{ $participant['name'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="px-5 py-6 text-center text-slate-500">Belum ada peserta untuk ruangan ini.</td></tr>
                        @endforelse
                        @if ($participants->isNotEmpty())
                            <tr x-cloak x-show="!participants.some(person => matches(person, search))">
                                <td colspan="2" class="px-5 py-6 text-center text-slate-500">Tidak ada peserta yang cocok.</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </section>
        </div>
    </div>
</x-app-layout>
