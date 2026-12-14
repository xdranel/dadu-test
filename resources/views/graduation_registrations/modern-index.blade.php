<x-app-layout>
    <x-slot name="header">Pendaftaran Yudisium</x-slot>

    @php
        $canCreate = auth()->user()->can('graduation_registration_create');
        $canUpdate = auth()->user()->can('graduation_registration_update');
        $canManageDraft = $activeDraft && ($activeDraft->source_registration_id ? $canUpdate : $canCreate);
    @endphp

    <div class="space-y-5">
        @include('graduation_registrations.partials.modern-errors')

        @if(!$approvedRegistration && ($activeRegistration || !$activeDraft))
            <div data-registration-header class="flex flex-wrap items-center justify-between gap-4">
                @if($activeRegistration)
                    @if($activeRegistration->status === 'needs_review' && $canUpdate && $activeRegistration->period?->isInStudentSemester() && $activeRegistration->period->revisionIsOpen())
                        <a data-registration-revise class="btn btn-primary"
                           href="{{ route('graduation-registrations.edit', $activeRegistration) }}"><x-action-icon name="eye" /> Detail Revisi</a>
                    @elseif($activeRegistration->status === 'needs_review')
                        <section class="campus-card p-4"><x-status-badge status="needs_review" label="Perlu revisi" /></section>
                    @else
                        <a data-registration-active class="btn btn-secondary"
                           href="{{ route('graduation-registrations.show', $activeRegistration) }}"><x-action-icon name="eye" /> Lihat pengajuan aktif</a>
                    @endif
                @elseif($openPeriods->isNotEmpty())
                    @if($canCreate)
                        <a data-registration-start href="{{ route('graduation-registrations.create') }}" class="btn btn-primary shadow-sm">
                            <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                            </svg>
                            Mulai Pendaftaran
                        </a>
                    @else
                        <p data-registration-readonly class="text-xs text-slate-500">Akses Anda hanya untuk melihat pengajuan dan draft tersimpan.</p>
                    @endif
                @else
                    <button data-registration-closed type="button" disabled class="btn btn-secondary cursor-not-allowed opacity-60">
                        <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                  d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        Pendaftaran Ditutup
                    </button>
                @endif
            </div>
        @endif

        @if($periods->isNotEmpty())
            <div data-student-period-schedules class="grid gap-4 xl:grid-cols-2">
                @foreach($periods as $schedulePeriod)
                    @include('graduation_registrations.partials.modern-schedule', ['compactSchedule' => true])
                @endforeach
            </div>
        @endif

        @if($activeDraft)
            @php
                $draftSource = $activeDraft->sourceRegistration;
                $draftPeriod = $activeDraft->period;
                $isRevisionDraft = $activeDraft->source_registration_id !== null;
                $staleDraft = $isRevisionDraft && (!$draftSource || $draftSource->status !== 'needs_review' || $draftSource->execution_result === 'failed' || $draftSource->lock_version !== $activeDraft->source_version);
                $periodBlocked = !$isRevisionDraft && !$openPeriods->contains('id', $activeDraft->graduation_period_id);
            @endphp
            <section data-testid="drafts-panel" class="campus-card w-full space-y-4 p-5">
                <div>
                    <h2 class="text-base font-bold text-slate-800">Draft tersimpan</h2>
                    <p class="mt-1 text-xs leading-relaxed text-slate-500">
                        {{ $approvedRegistration ? 'Draft ini tersimpan dan dapat dihapus.' : 'Lanjutkan progres yang sudah disimpan sebelum mengirim pendaftaran.' }}
                    </p>
                </div>
                <article data-testid="draft-card" class="min-w-0 space-y-3 rounded-xl border border-slate-200 p-4">
                    <div class="space-y-1">
                        <p class="break-words text-sm font-semibold text-slate-800">{{ $draftPeriod?->name ?? 'Periode tidak tersedia' }}</p>
                        <p class="text-xs text-slate-500">{{ $isRevisionDraft ? 'Draft revisi' : 'Draft pendaftaran baru' }}</p>
                        <p class="text-xs text-slate-500">Terakhir disimpan {{ $activeDraft->updated_at?->format('d/m/Y H:i') }}</p>
                    </div>
                    @if($staleDraft)
                        <p class="rounded-lg bg-amber-50 p-3 text-xs leading-relaxed text-amber-800">Pengajuan asal berubah. Hapus draft lama sebelum memulai revisi kembali.</p>
                    @endif
                    @if($canManageDraft && (!$isRevisionDraft || $draftPeriod?->revisionIsOpen()))
                        <div data-draft-actions class="flex flex-wrap items-center gap-2">
                            @if(!$approvedRegistration && !$staleDraft && !$periodBlocked && $draftPeriod?->isInStudentSemester() && (!$isRevisionDraft || $draftPeriod->revisionIsOpen()))
                                <a class="btn btn-secondary whitespace-nowrap !px-3 !py-2 !text-xs"
                                   href="{{ $isRevisionDraft ? route('graduation-registrations.edit', $draftSource) : route('graduation-drafts.edit', $activeDraft) }}">Lanjutkan draft</a>
                            @endif
                            <button data-open-discard type="button" aria-haspopup="dialog" aria-controls="discard-draft-{{ $activeDraft->id }}"
                                    class="btn btn-secondary whitespace-nowrap !border-rose-200 !px-3 !py-2 !text-xs !text-rose-700 hover:!bg-rose-50"
                                    onclick="this.closest('article').querySelector('dialog').showModal()">Hapus draft</button>
                        </div>
                        <dialog id="discard-draft-{{ $activeDraft->id }}" aria-labelledby="discard-title-{{ $activeDraft->id }}"
                                aria-describedby="discard-description-{{ $activeDraft->id }}"
                                class="m-auto w-11/12 max-w-md rounded-2xl border border-slate-200 bg-white p-5 text-slate-800 shadow-xl backdrop:bg-slate-900/50">
                            <h3 id="discard-title-{{ $activeDraft->id }}" class="text-lg font-bold">Hapus draft ini?</h3>
                            <p class="mt-2 break-words text-sm font-medium text-slate-700">{{ $draftPeriod?->name ?? 'Periode tidak tersedia' }}</p>
                            <p id="discard-description-{{ $activeDraft->id }}" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm leading-relaxed text-amber-900">
                                Draft yang dihapus tidak dapat dipulihkan. Progres dan berkas khusus draft ini akan dihapus.
                            </p>
                            <form method="POST" class="mt-5 flex items-center justify-end gap-2" action="{{ route('graduation-drafts.destroy', $activeDraft) }}">
                                @csrf
                                @method('DELETE')
                                <input name="version" type="hidden" value="{{ $activeDraft->version }}">
                                <button type="button" autofocus class="btn btn-secondary" onclick="this.closest('dialog').close()">Batal</button>
                                <button type="submit" class="btn btn-primary">Ya, hapus draft</button>
                            </form>
                        </dialog>
                    @endif
                </article>
            </section>
        @endif

        <section class="campus-card overflow-hidden">
            <header class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold capitalize text-slate-800">Riwayat pengajuan</h2>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th scope="col" class="px-5 py-3">Periode</th>
                            <th scope="col" class="px-5 py-3">Tanggal Pengajuan</th>
                            <th scope="col" class="px-5 py-3">Status</th>
                            <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($registrations as $registration)
                            @php
                                $canRevise = !$approvedRegistration && $canUpdate && $registration->status === 'needs_review'
                                    && $registration->period?->isInStudentSemester() && $registration->period->revisionIsOpen();
                            @endphp
                            <tr>
                                <td class="px-5 py-4 font-medium text-slate-800">{{ $registration->period?->name ?? $registration->graduation_period }}</td>
                                <td class="px-5 py-4 text-slate-600">{{ $registration->submitted_at?->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                <td class="px-5 py-4">
                                    <x-status-badge :status="$registration->status" :label="$registration->status_label" />
                                </td>
                                <td class="px-5 py-4 text-right">
                                    @if($registration->status !== 'needs_review' || ($registration->period?->isInStudentSemester() && $registration->period->revisionIsOpen()))
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <a class="btn btn-secondary text-xs" href="{{ route($canRevise ? 'graduation-registrations.edit' : 'graduation-registrations.show', $registration) }}">
                                                <x-action-icon /> {{ $canRevise ? 'Detail Revisi' : 'Detail' }}
                                            </a>
                                            <a data-registration-history class="btn btn-secondary text-xs" href="{{ route('graduation-registrations.history', $registration) }}">
                                                <x-action-icon name="history" /> Riwayat
                                            </a>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="px-5 py-10 text-center text-slate-500" colspan="4">Belum ada pengajuan Yudisium.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($registrations->hasPages())
                <div class="border-t border-slate-100 px-5 py-3">{{ $registrations->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
