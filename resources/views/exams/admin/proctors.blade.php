<x-app-layout>
    <x-slot name="header">Jadwal Pengawas</x-slot>
    <div class="space-y-5">
        @if (session('success'))
            <p role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif
        @if ($errors->any())
            <ul role="alert" class="list-inside list-disc rounded-xl bg-rose-50 p-4 text-sm text-rose-800">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        <form method="GET" class="campus-card flex flex-wrap items-end gap-3 p-5">
            <label class="campus-label min-w-48 flex-1">Semester Akademik
                <select name="academic_period_id" class="campus-input mt-1">
                    <option value="">Semester aktif</option>
                    @foreach ($semesters as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $semester?->id)>{{ $option->label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="campus-label min-w-48 flex-1">Jenis Ujian
                <select name="type" class="campus-input mt-1">
                    <option value="">Semua jenis ujian</option>
                    @foreach (\App\Models\ExamPeriod::LABELS as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn btn-primary">Terapkan</button>
        </form>
        @if (!$type && auth()->user()->can('exams_print_identities'))
            <p class="text-sm text-slate-600">Pilih UTS atau UAS untuk mencetak bukti identitas pengawas.</p>
        @endif
        @include('exams.proctor.table', ['adminMode' => true])
    </div>
</x-app-layout>
