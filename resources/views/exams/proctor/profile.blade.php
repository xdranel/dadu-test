<x-app-layout>
    <x-slot name="header">Data Diri Pengawas</x-slot>

    <div class="mx-auto max-w-3xl space-y-4">
        <a class="btn btn-secondary" href="{{ route('exams.proctor.index') }}">Kembali ke Jadwal Pengawas</a>

        <form method="POST" action="{{ route('exams.proctor.profile.store', $booking) }}"
              enctype="multipart/form-data" class="campus-card space-y-4 p-5" x-data>
            @csrf
            <h2 class="font-semibold">{{ \App\Models\ExamPeriod::LABELS[$period->type] }}</h2>
            @if ($errors->any())
                <ul role="alert" class="list-inside list-disc rounded-lg bg-rose-50 p-3 text-sm text-rose-800">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="campus-label">
                    Nomor WhatsApp
                    <input name="phone" type="tel" inputmode="numeric" class="campus-input mt-1"
                           value="{{ old('phone') }}" placeholder="081234567890" required maxlength="13">
                </label>
                @if ($assignment->kind === 'student')
                    <label class="campus-label">
                        NIM
                        <input class="campus-input mt-1" value="{{ $code }}" readonly>
                    </label>
                @else
                    <label class="campus-label">
                        NIP
                        <input name="identity_number" inputmode="numeric" class="campus-input mt-1"
                               value="{{ old('identity_number', $code) }}" placeholder="1234567890" required maxlength="30">
                    </label>
                @endif
                <label class="campus-label">
                    Nomor Rekening
                    <input name="account_number" inputmode="numeric" class="campus-input mt-1"
                           value="{{ old('account_number') }}" placeholder="1234567890" required maxlength="30">
                </label>
                <label class="campus-label">
                    Nama Bank
                    <input name="bank" class="campus-input mt-1 uppercase" value="{{ old('bank') }}"
                           placeholder="MANDIRI / BCA" required maxlength="100">
                    <span class="mt-1 block text-xs font-normal normal-case text-slate-500">Gunakan rekening bank untuk pembayaran honor.</span>
                </label>
                <label class="campus-label sm:col-span-2">
                    Nama Pemegang Rekening
                    <input name="account_holder" class="campus-input mt-1 uppercase" value="{{ old('account_holder') }}"
                           placeholder="JOHN DOE" required maxlength="150">
                </label>
                <label class="campus-label sm:col-span-2">
                    Foto {{ $assignment->kind === 'student' ? 'KTM' : 'KTP' }}
                    <input type="file" name="photo" accept=".jpg,.jpeg,.png" class="campus-input mt-1" required>
                    <span class="mt-1 block text-xs font-normal normal-case text-slate-500">JPG, JPEG, atau PNG. Maksimal 5 MB.</span>
                </label>
            </div>

            <button type="button" class="btn btn-primary" x-on:click="$dispatch('open-modal', 'confirm-proctor-profile')">
                Periksa dan Simpan
            </button>
            <x-modal name="confirm-proctor-profile" maxWidth="md" focusable>
                <div class="space-y-4 p-6">
                    <h3 class="text-lg font-semibold">Simpan data diri pengawas?</h3>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" class="mt-0.5" name="confirmed" value="1" required>
                        <span>Saya sudah memeriksa data diri, foto identitas, dan rekening untuk pembayaran honor.</span>
                    </label>
                    <div class="flex justify-end gap-3">
                        <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'confirm-proctor-profile')">Kembali</button>
                        <button type="submit" class="btn btn-primary">Simpan Data Diri</button>
                    </div>
                </div>
            </x-modal>
        </form>
    </div>
</x-app-layout>
