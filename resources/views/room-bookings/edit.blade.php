<x-app-layout>
    <x-slot name="header">Edit Peminjaman Ruangan</x-slot>

    @php
        $oldStartAt = old('start_at');
        $oldEndAt = old('end_at');
        $selectedStartDate = $oldStartAt ? substr($oldStartAt, 0, 10) : $initialStartDate;
        $selectedEndDate = $oldEndAt ? substr($oldEndAt, 0, 10) : $initialEndDate;
        $selectedStartTime = $oldStartAt ? substr($oldStartAt, 11, 5) : $initialStartTime;
        $selectedEndTime = $oldEndAt ? substr($oldEndAt, 11, 5) : $initialEndTime;
        $startTimeSlots = collect($timeSlots)->filter(fn ($slot) => $slot <= '20:30')->values();
    @endphp

    <div class="mx-auto max-w-3xl space-y-6 p-4 sm:p-6">
        <div>
            <h1 class="text-xl font-bold text-slate-900">{{ $booking->status === 'rejected' ? 'Edit dan Setujui Kembali' : 'Edit Peminjaman Ruangan' }}</h1>
            <p class="mt-1 text-sm text-slate-600">Jenis peminjaman mengikuti pengajuan. Perubahan tanggal, jam, dan ruangan berlaku untuk seluruh tanggal yang dipilih.</p>
        </div>

        @if($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
            </div>
        @endif

        <form id="bookingEditForm" method="POST" action="{{ route('admin.room-bookings.update', $booking) }}"
              data-availability-url="{{ route('admin.room-bookings.availability', $booking) }}"
              data-today="{{ $todayDate }}" data-old-room="{{ old('room_id', $booking->room_id) }}"
              data-booking-mode="{{ $initialMode }}"
              class="campus-card space-y-5 p-4 sm:p-6">
            @csrf
            @method('PUT')
            <input type="hidden" name="edit_action" value="{{ $booking->status === 'rejected' ? 'approve' : 'save' }}">
            <input type="hidden" id="booking_mode" name="booking_mode" value="{{ $initialMode }}">

            <p class="font-semibold text-slate-900">{{ $booking->user->name }}</p>
            <label class="campus-label" for="purpose">Keperluan <span class="text-rose-500">*</span>
                <textarea id="purpose" name="purpose" rows="2" maxlength="255" required
                          class="campus-input mt-1 w-full">{{ old('purpose', $booking->purpose) }}</textarea>
            </label>
            @error('purpose') <p class="text-sm text-rose-700" role="alert">{{ $message }}</p> @enderror

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="campus-label" for="start_date">Tanggal Mulai <span class="text-rose-500">*</span>
                    <input id="start_date" type="date" required min="{{ $todayDate }}" value="{{ $selectedStartDate }}" class="campus-input mt-1 w-full">
                </label>
                <label class="campus-label" for="end_date">Tanggal Selesai <span class="text-rose-500">*</span>
                    <input id="end_date" type="date" required min="{{ $selectedStartDate }}" value="{{ $selectedEndDate }}" class="campus-input mt-1 w-full">
                </label>
                <label class="campus-label" for="start_time_select">Waktu Mulai <span class="text-rose-500">*</span>
                    <select id="start_time_select" class="campus-select mt-1 w-full" required>
                        @if(!$startTimeSlots->contains($selectedStartTime))
                            <option value="{{ $selectedStartTime }}" selected>{{ $selectedStartTime }} WIB (Jadwal saat ini)</option>
                        @endif
                        @foreach($startTimeSlots as $slot)
                            <option value="{{ $slot }}" @selected($slot === $selectedStartTime)>{{ $slot }} WIB</option>
                        @endforeach
                    </select>
                </label>
                <label class="campus-label" for="end_time_select">Waktu Selesai <span class="text-rose-500">*</span>
                    <select id="end_time_select" class="campus-select mt-1 w-full" required>
                        @if(!in_array($selectedEndTime, $timeSlots->all(), true))
                            <option value="{{ $selectedEndTime }}" selected>{{ $selectedEndTime }} WIB (Jadwal saat ini)</option>
                        @endif
                        @foreach($timeSlots as $slot)
                            <option value="{{ $slot }}" @selected($slot === $selectedEndTime)>{{ $slot }} WIB</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p id="booking-hours" class="text-xs text-slate-600">Jam peminjaman 06.30–21.30 WIB. Durasi minimal 1 jam; jam yang sama berlaku untuk setiap tanggal pemakaian.</p>

            @if($initialMode === 'recurring')
                <fieldset id="weekdayField" class="space-y-2">
                    <legend class="campus-label">Hari pemakaian berulang <span class="text-rose-500">*</span></legend>
                    <p class="text-xs text-slate-600">Pilih minimal satu hari dalam rentang tanggal.</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach($weekdays as $value => $label)
                            <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                                <input type="checkbox" name="weekdays[]" value="{{ $value }}"
                                       @checked(in_array((string) $value, old('weekdays', $selectedWeekdays), true)) class="size-4 rounded border-slate-300">
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <input type="hidden" id="start_at" name="start_at">
            <input type="hidden" id="end_at" name="end_at">

            <div class="flex flex-wrap items-center gap-3">
                <button id="checkAvailability" type="button" class="btn btn-secondary">Cek Ketersediaan</button>
                <p id="availabilityMessage" class="text-sm text-slate-600" aria-live="polite"></p>
            </div>
            @error('availability') <p class="text-sm text-rose-700" role="alert">{{ $message }}</p> @enderror

            <div id="roomField" hidden>
                <label class="campus-label" for="room_id">Pilih Ruangan <span class="text-rose-500">*</span></label>
                <select id="room_id" name="room_id" class="campus-select w-full" required disabled>
                    <option value="">Klik Cek Ketersediaan terlebih dahulu</option>
                </select>
            </div>
            @error('room_id') <p class="text-xs text-rose-700">{{ $message }}</p> @enderror

            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
                <a href="{{ route('admin.room-bookings.show', $booking) }}" class="btn btn-secondary">Kembali</a>
                <button id="submitBooking" type="submit" class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" disabled>{{ $booking->status === 'rejected' ? 'Simpan dan Setujui' : 'Simpan Perubahan' }}</button>
            </div>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('bookingEditForm');
            const mode = form.dataset.bookingMode;
            const startDate = document.getElementById('start_date');
            const endDate = document.getElementById('end_date');
            const startTime = document.getElementById('start_time_select');
            const endTime = document.getElementById('end_time_select');
            const weekdays = [...form.querySelectorAll('input[name="weekdays[]"]')];
            const roomField = document.getElementById('roomField');
            const room = document.getElementById('room_id');
            const submit = document.getElementById('submitBooking');
            const checkButton = document.getElementById('checkAvailability');
            const message = document.getElementById('availabilityMessage');
            let pendingCheck = null;
            let checkedSchedule = null;
            let previousStartDate = startDate.value;

            const schedule = () => {
                const values = {
                    booking_mode: mode,
                    start_at: startDate.value && startTime.value ? startDate.value + 'T' + startTime.value : '',
                    end_at: endDate.value && endTime.value ? endDate.value + 'T' + endTime.value : '',
                };
                if (mode === 'recurring') values.weekdays = weekdays.filter(day => day.checked).map(day => Number(day.value));
                return values;
            };
            const setMessage = (text, isError = false) => {
                message.textContent = text;
                message.classList.toggle('text-rose-700', isError);
                message.classList.toggle('text-slate-600', !isError);
            };
            const canSubmit = () => checkedSchedule === JSON.stringify(schedule()) && room.value;
            const updateSubmit = () => { submit.disabled = !canSubmit(); };
            const resetAvailability = () => {
                pendingCheck?.abort();
                pendingCheck = null;
                checkedSchedule = null;
                roomField.hidden = true;
                room.disabled = true;
                room.replaceChildren(new Option('Klik Cek Ketersediaan terlebih dahulu', ''));
                updateSubmit();
            };
            const updateEndTimes = () => {
                const earliestEnd = (Number(startTime.value.slice(0, 2)) * 60 + Number(startTime.value.slice(3, 5))) + 60;
                [...endTime.options].forEach(option => {
                    if (option.value) {
                        const minute = Number(option.value.slice(0, 2)) * 60 + Number(option.value.slice(3, 5));
                        option.disabled = minute < earliestEnd || minute > 1290;
                    }
                });
                const currentEnd = Number(endTime.value.slice(0, 2)) * 60 + Number(endTime.value.slice(3, 5));
                if (currentEnd < earliestEnd) {
                    const next = [...endTime.options].find(option => option.value && !option.disabled);
                    if (next) endTime.value = next.value;
                }
            };
            const validateSchedule = values => {
                if (!values.start_at || !values.end_at) return 'Isi tanggal dan waktu mulai serta selesai.';
                if (startDate.value < form.dataset.today) return 'Tanggal mulai tidak boleh berada di masa lalu.';
                if (endDate.value < startDate.value) return 'Tanggal selesai tidak boleh sebelum tanggal mulai.';
                const startMinutes = Number(startTime.value.slice(0, 2)) * 60 + Number(startTime.value.slice(3, 5));
                const endMinutes = Number(endTime.value.slice(0, 2)) * 60 + Number(endTime.value.slice(3, 5));
                if (startMinutes < 390 || endMinutes > 1290 || endMinutes - startMinutes < 60) return 'Pilih jam antara 06.30–21.30 WIB dengan durasi minimal 1 jam.';
                if (values.weekdays?.length === 0) return 'Pilih minimal satu hari pemakaian untuk jadwal berulang.';
                const selectedDates = [];
                const cursor = new Date(startDate.value + 'T12:00:00');
                const last = new Date(endDate.value + 'T12:00:00');
                while (cursor <= last) {
                    const weekday = cursor.getDay() || 7;
                    const dateKey = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}-${String(cursor.getDate()).padStart(2, '0')}`;
                    if (mode !== 'recurring' || values.weekdays.includes(weekday)) selectedDates.push(dateKey);
                    cursor.setDate(cursor.getDate() + 1);
                }
                const currentTime = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Jakarta', hourCycle: 'h23', hour: '2-digit', minute: '2-digit' }).format(new Date());
                if (selectedDates.includes(form.dataset.today) && startTime.value <= currentTime) return 'Jam mulai pada hari ini harus berada setelah waktu sekarang.';
                return '';
            };

            endDate.min = startDate.value || form.dataset.today;
            updateEndTimes();
            startDate.addEventListener('change', () => {
                if (endDate.value === previousStartDate) endDate.value = startDate.value;
                previousStartDate = startDate.value;
                endDate.min = startDate.value || form.dataset.today;
                resetAvailability();
                setMessage('');
            });
            [endDate, startTime, endTime, ...weekdays].forEach(control => control.addEventListener('change', () => {
                updateEndTimes();
                resetAvailability();
                setMessage('');
            }));

            checkButton.addEventListener('click', async () => {
                resetAvailability();
                const values = schedule();
                const error = validateSchedule(values);
                if (error) { setMessage(error, true); return; }

                const controller = new AbortController();
                const requestKey = JSON.stringify(values);
                pendingCheck = controller;
                setMessage('Memeriksa jadwal…');
                try {
                    const response = await fetch(form.dataset.availabilityUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                        signal: controller.signal,
                        body: requestKey,
                    });
                    const result = await response.json().catch(() => null);
                    if (pendingCheck !== controller || requestKey !== JSON.stringify(schedule())) return;
                    const validation = Object.values(result?.errors || {}).flat().join(' ');
                    if (!response.ok || !Array.isArray(result?.rooms)) {
                        setMessage(validation || result?.message || 'Jadwal belum bisa diperiksa. Coba lagi.', true);
                        return;
                    }
                    if (result.rooms.length === 0) {
                        setMessage('Tidak ada ruangan yang tersedia untuk seluruh tanggal dan jam yang dipilih.', true);
                        return;
                    }

                    result.rooms.forEach(item => {
                        const label = [item.code, item.building || 'Lokasi belum diisi', 'Kapasitas ' + (item.capacity || '—')].join(' · ');
                        room.append(new Option(label, item.id));
                    });
                    if ([...room.options].some(option => option.value === form.dataset.oldRoom)) room.value = form.dataset.oldRoom;
                    checkedSchedule = requestKey;
                    room.disabled = false;
                    roomField.hidden = false;
                    updateSubmit();
                    setMessage('Pilih ruangan yang tersedia untuk ' + (result.dates?.length || 'semua') + ' tanggal pemakaian.');
                } catch {
                    if (pendingCheck === controller) setMessage('Jadwal belum bisa diperiksa. Coba lagi.', true);
                } finally {
                    if (pendingCheck === controller) pendingCheck = null;
                }
            });

            room.addEventListener('change', updateSubmit);
            form.addEventListener('submit', event => {
                if (!canSubmit()) {
                    event.preventDefault();
                    setMessage('Cek ketersediaan dan pilih ruangan yang tersedia terlebih dahulu.', true);
                    return;
                }
                const values = schedule();
                document.getElementById('start_at').value = values.start_at;
                document.getElementById('end_at').value = values.end_at;
                submit.disabled = true;
                submit.textContent = 'Menyimpan…';
            });
        });
    </script>
</x-app-layout>
