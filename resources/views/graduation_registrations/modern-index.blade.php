<x-app-layout>
    <x-slot name="header">Pendaftaran Yudisium</x-slot>

    @php
        $canCreate = auth()->user()->can('graduation_registration_create');
        $canUpdate = auth()->user()->can('graduation_registration_update');
        $canManageDraft = $activeDraft && ($activeDraft->source_registration_id ? $canUpdate : $canCreate);
    @endphp

    <div class="space-y-5">
        @include('graduation_registrations.partials.modern-errors')

        @foreach($periods as $schedulePeriod)
            @include('graduation_registrations.partials.modern-schedule')
        @endforeach

        <section class="campus-card flex flex-col gap-4 p-5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
            @if($activeRegistration)
                <div class="min-w-0 space-y-2">
                    <h2 class="font-bold text-slate-800">Pengajuan Aktif</h2>
                    <p class="text-sm text-slate-600">{{ $activeRegistration->graduation_period }}</p>
                    <div class="flex flex-wrap gap-2">
                        <x-status-badge :status="$activeRegistration->status" :label="$activeRegistration->status_label" />
                        @if($activeDraft)
                            <x-status-badge status="draft" label="Draft Tersimpan" />
                        @endif
                    </div>
                </div>
                @if($activeRegistration->status === 'needs_review' && $canUpdate)
                    <a class="btn btn-primary" href="{{ route('graduation-registrations.edit', $activeRegistration) }}">Detail Revisi</a>
                @else
                    <a class="btn btn-primary" href="{{ route('graduation-registrations.show', $activeRegistration) }}">Lihat Pengajuan</a>
                @endif
            @elseif($activeDraft)
                <div class="min-w-0 space-y-1">
                    <h2 class="font-bold text-slate-800">Draft Tersimpan</h2>
                    <p class="text-sm text-slate-600">Pembaruan terakhir {{ $activeDraft->updated_at?->translatedFormat('d M Y H:i') }}</p>
                </div>
                @if($canManageDraft)
                    <div class="flex flex-wrap items-center gap-3">
                        <a class="btn btn-primary" href="{{ route('graduation-drafts.edit', $activeDraft) }}">Lanjutkan Draft</a>
                        <form method="POST" action="{{ route('graduation-drafts.destroy', $activeDraft) }}">
                            @csrf
                            @method('DELETE')
                            <input name="version" type="hidden" value="{{ $activeDraft->version }}">
                            <button class="btn btn-secondary" type="submit">Hapus draft</button>
                        </form>
                    </div>
                @endif
            @elseif($openPeriods->isNotEmpty())
                <div>
                    <h2 class="font-bold text-slate-800">Pendaftaran Dibuka</h2>
                    <p class="mt-1 text-sm text-slate-600">Pilih periode dan lengkapi form pengajuan Yudisium.</p>
                </div>
                @if($canCreate)
                    <a class="btn btn-primary" href="{{ route('graduation-registrations.create') }}">Mulai Pendaftaran</a>
                @endif
            @else
                <p class="text-sm text-slate-600">Belum ada periode pendaftaran yang terbuka.</p>
            @endif
        </section>

        <section class="campus-card overflow-hidden">
            <header class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold capitalize text-slate-800">Riwayat pengajuan</h2>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                        <tr>
                            <th scope="col" class="px-5 py-3">Periode</th>
                            <th scope="col" class="px-5 py-3">Dikirim</th>
                            <th scope="col" class="px-5 py-3">Status</th>
                            <th scope="col" class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($registrations as $registration)
                            @php
                                $canRevise = $canUpdate && $registration->status === 'needs_review';
                            @endphp
                            <tr>
                                <td class="px-5 py-4 font-medium text-slate-800">{{ $registration->graduation_period }}</td>
                                <td class="px-5 py-4 text-slate-600">{{ $registration->submitted_at?->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                <td class="px-5 py-4">
                                    <x-status-badge :status="$registration->status" :label="$registration->status_label" />
                                </td>
                                <td class="px-5 py-4 text-right">
                                    <a class="btn btn-secondary whitespace-nowrap !text-xs"
                                       href="{{ route($canRevise ? 'graduation-registrations.edit' : 'graduation-registrations.show', $registration) }}">
                                        {{ $canRevise ? 'Detail Revisi' : 'Lihat' }}
                                    </a>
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
