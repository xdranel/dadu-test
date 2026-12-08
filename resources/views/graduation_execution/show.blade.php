<x-app-layout>
    <x-slot name="header">Detail Pelaksanaan Yudisium</x-slot>

    <div class="mx-auto max-w-6xl space-y-5">
        @include('sidang_ta_execution.partials.notices')

        <header class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0">
                <h2 class="break-words text-xl font-bold text-slate-900">{{ $registration->student_name }}</h2>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $registration->student_number }} · {{ $registration->study_program ?: 'Program studi belum tersedia' }}
                </p>
            </div>
            <a href="{{ route('admin.graduation-execution.index') }}" class="btn btn-secondary">Kembali ke Review Pelaksanaan Yudisium</a>
        </header>

        @if($canManage)
            @include('sidang_ta_registrations.partials.detail-academic', ['graduationAcademic' => true])
        @endif

        <section class="campus-card space-y-4 p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <h3 class="font-bold text-slate-800">Pelaksanaan Yudisium</h3>
                @if($canManage)
                    <a class="btn btn-secondary" href="{{ route('admin.graduation-registrations.show', $registration) }}">
                        <x-action-icon name="eye" /> Tinjau pendaftaran
                    </a>
                @endif
            </div>
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-500">Periode pelaksanaan</dt>
                    <dd class="mt-1 break-words font-medium text-slate-800">{{ $effectivePeriod?->name ?? 'Belum ditetapkan' }}</dd>
                </div>
                @if($canManage)
                    <div>
                        <dt class="text-xs text-slate-500">Periode pendaftaran</dt>
                        <dd class="mt-1 break-words font-medium text-slate-800">{{ $registration->period?->name ?? $registration->graduation_period ?? 'Belum tersedia' }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-xs text-slate-500">Hasil Yudisium</dt>
                    <dd class="mt-1">@include('graduation_execution.partials.result')</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-500">Predikat lulus</dt>
                    <dd class="mt-1 break-words font-medium text-slate-800">@include('graduation_execution.partials.predicate')</dd>
                </div>
            </dl>
        </section>

        @if($canManage)
        <section class="campus-card space-y-4 p-5">
            <h3 class="font-bold text-slate-800">Catatan Input Manual</h3>
            @if($canEdit)
                @include('graduation_execution.partials.note-form')
            @else
                <p class="whitespace-pre-wrap break-words text-sm text-slate-600">{{ $registration->execution_notes ?: 'Belum ada catatan.' }}</p>
            @endif
        </section>

        <section class="campus-card space-y-4 p-5">
            <h3 class="font-bold text-slate-800">Keputusan Pelaksanaan</h3>
            @if($registration->execution_pending_reason === 'documents')
                <p class="text-sm text-slate-600">Gunakan Tinjau pendaftaran untuk meminta revisi berkas. Setelah mahasiswa mengirim perbaikan, setujui kembali pendaftarannya sebelum menetapkan Lulus.</p>
            @endif
            @if(!$canEdit)
                <p class="text-sm text-slate-600">Perubahan tersedia saat jadwal pelaksanaan periode ini berjalan.</p>
                <a class="btn btn-secondary" href="{{ route('admin.graduation-execution.settings') }}"><x-action-icon name="edit" /> Kelola Pelaksanaan</a>
            @elseif($registration->execution_result === 'pending')
                <form method="POST" action="{{ route('admin.graduation-execution.outcomes') }}"
                      class="grid items-end gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]"
                      x-data="{ result: @js(old('result', '')) }">
                    @csrf
                    <input type="hidden" name="ids[]" value="{{ $registration->id }}">
                    <input type="hidden" name="versions[{{ $registration->id }}]" value="{{ $registration->execution_version }}">
                    @include('graduation_execution.partials.outcome-fields', ['selectedPendingReason' => $registration->execution_pending_reason])
                    <button type="submit" class="btn btn-primary"><x-action-icon name="check" /> Terapkan hasil</button>
                </form>
            @endif
            @if($canEdit && ($registration->execution_result !== 'pending' || $registration->execution_pending_reason))
                <button type="button" x-data x-on:click="$dispatch('open-modal', 'undo-graduation-outcome')" class="btn btn-secondary">
                    <x-action-icon name="reset" /> Batalkan hasil
                </button>
                <x-modal name="undo-graduation-outcome" maxWidth="md" focusable>
                    <form method="POST" action="{{ route('admin.graduation-execution.undo', $registration) }}" class="space-y-4 p-6">
                        @csrf
                        <input type="hidden" name="version" value="{{ $registration->execution_version }}">
                        <h4 class="text-lg font-bold text-slate-800">Batalkan hasil Yudisium?</h4>
                        <p class="text-sm text-slate-600">Hasil peserta kembali ke Pending tanpa alasan yang ditetapkan.</p>
                        <div class="flex flex-wrap justify-end gap-2">
                            <button type="button" x-on:click="$dispatch('close-modal', 'undo-graduation-outcome')" class="btn btn-secondary">Kembali</button>
                            <button type="submit" class="btn btn-primary">Ya, batalkan hasil</button>
                        </div>
                    </form>
                </x-modal>
            @endif
        </section>

        <section class="campus-card space-y-4 p-5">
            <h3 class="font-bold text-slate-800">Riwayat status</h3>
            @php
                $events = $registration->logs->map(fn ($log) => [
                    'action' => match ($log->action) {
                        'execution_outcome_set' => $log->to_status,
                        'execution_outcome_undone', 'execution_carried' => 'reopened',
                        default => 'result_updated',
                    },
                    'label' => match($log->action) {
                        'execution_outcome_set' => 'Hasil Yudisium ditetapkan',
                        'execution_outcome_undone' => 'Hasil Yudisium dibatalkan',
                        'execution_note_updated' => 'Catatan pelaksanaan diperbarui',
                        'execution_carried' => 'Pelaksanaan dilanjutkan ke semester berikutnya',
                        default => 'Pelaksanaan Yudisium diperbarui',
                    },
                    'time' => $log->performed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i \W\I\B'),
                    'actor' => $log->performer?->name,
                    'notes' => $log->notes,
                ])->all();
            @endphp
            <x-sidang-ta.status-timeline :events="$events" empty-message="Belum ada riwayat status." />
        </section>
        @endif
    </div>
</x-app-layout>
