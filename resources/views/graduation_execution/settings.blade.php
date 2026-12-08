<x-app-layout>
    <x-slot name="header">Kelola Pelaksanaan Yudisium</x-slot>

    <div class="mx-auto max-w-5xl space-y-5">
        <header>
            <h2 class="text-xl font-bold text-slate-800">Jadwal Pelaksanaan Yudisium</h2>
            <p class="mt-1 text-sm text-slate-500">
                {{ $currentAcademicPeriod?->label ? 'Semester aktif · '.$currentAcademicPeriod->label : 'Semester akademik aktif belum ditentukan.' }}
            </p>
        </header>
        @include('sidang_ta_execution.partials.notices')

        @forelse($periods as $period)
            @php
                $setting = $period->executionSetting;
                $ownErrors = (string) $period->id === old('editing_period');
            @endphp
            <details class="campus-card group p-5" @if($ownErrors || !$setting || ($setting->is_active && $setting->end_at?->isFuture())) open @endif>
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-bold text-slate-800 [&::-webkit-details-marker]:hidden">
                    <span>{{ $period->name }}</span>
                    <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
                </summary>
                <form method="POST" action="{{ route('admin.graduation-execution.settings.update', $period) }}" class="mt-5 space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="editing_period" value="{{ $period->id }}">
                    <input type="hidden" name="is_active" value="0">
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach(['start_at' => 'Tanggal dan jam mulai (WIB)', 'end_at' => 'Tanggal dan jam selesai (WIB)'] as $field => $label)
                            @php($dateValue = $ownErrors ? old($field) : $setting?->{$field}?->timezone('Asia/Jakarta')->format('Y-m-d\TH:i'))
                            <label class="campus-label">{{ $label }} <span class="text-rose-600">*</span>
                                <input required type="datetime-local" name="{{ $field }}" class="campus-input mt-1"
                                       value="{{ is_string($dateValue) ? $dateValue : '' }}">
                                @if($ownErrors)
                                    @error($field)<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror
                                @endif
                            </label>
                        @endforeach
                    </div>
                    <label class="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 has-checked:border-sky-500 has-checked:bg-sky-50">
                        <input type="checkbox" name="is_active" value="1" class="size-4 rounded border-slate-300 text-sky-700 focus:ring-sky-600"
                               @checked($ownErrors ? old('is_active') : ($setting?->is_active ?? true))>
                        Aktifkan pelaksanaan periode ini
                    </label>
                    <div><button class="btn btn-primary" type="submit">Simpan pelaksanaan</button></div>
                </form>
            </details>
        @empty
            <p class="campus-card p-5 text-sm text-slate-500">Belum ada periode Yudisium untuk semester aktif.</p>
        @endforelse

        @if($historicalPeriods->isNotEmpty())
            <section class="space-y-3" aria-labelledby="graduation-execution-history">
                <h3 id="graduation-execution-history" class="font-bold text-slate-800">Riwayat semester</h3>
                @foreach($historicalPeriods as $period)
                    <details class="campus-card group p-5">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-3 font-semibold text-slate-800 [&::-webkit-details-marker]:hidden">
                            <span>{{ $period->name }} <span class="text-xs text-slate-500">{{ $period->academicPeriod?->label ?? 'Belum tertaut' }}</span></span>
                            <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
                        </summary>
                        <div class="mt-4">
                            @include('sidang_ta_registrations.partials.period-countdown', [
                                'scheduleTitle' => 'Jadwal Pelaksanaan', 'scheduleKind' => 'graduation-execution',
                                'scheduleOpen' => $period->executionSetting?->start_at,
                                'scheduleClose' => $period->executionSetting?->end_at,
                                'scheduleArchived' => true,
                            ])
                        </div>
                    </details>
                @endforeach
            </section>
        @endif

        <a class="btn btn-secondary" href="{{ route('admin.graduation-execution.index') }}">Kembali</a>
    </div>
</x-app-layout>
