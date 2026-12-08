<x-app-layout>
    <x-slot name="header">Peninjauan Peminjaman Ruangan</x-slot>

    <div class="space-y-5 p-4 sm:p-6">
        <a class="btn btn-secondary" href="{{ route($history ? 'admin.room-bookings.history' : 'admin.room-bookings.review', \Illuminate\Support\Arr::except($filters, $history ? [] : ['month'])) }}">
            Kembali ke {{ $history ? 'Riwayat' : 'Daftar Pengajuan' }}
        </a>

        @if(session('success'))
            <div role="status" class="rounded bg-green-50 p-3 text-green-700">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded bg-red-50 p-3 text-red-700">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        @include('room-bookings.partials.review-card')

        @if($canSeeHistory)
            <section class="campus-card space-y-3 p-4 sm:p-5" aria-labelledby="booking-history-heading">
                <h2 id="booking-history-heading" class="text-base font-semibold text-slate-900">Riwayat Tindakan</h2>
                @forelse($booking->histories as $entry)
                    @php
                        $action = match (true) {
                            $entry->from_status === 'rejected' && $entry->to_status === 'approved' => 'Diedit dan disetujui kembali',
                            $entry->from_status === $entry->to_status => 'Peminjaman diedit',
                            $entry->to_status === 'approved' => 'Pengajuan disetujui',
                            $entry->to_status === 'rejected' => 'Pengajuan ditolak',
                            $entry->to_status === 'cancelled' => 'Peminjaman dibatalkan',
                            default => 'Pengajuan dibuat',
                        };
                    @endphp
                    <div class="border-t border-slate-100 pt-3 text-sm">
                        <p class="font-semibold text-slate-900">{{ $action }}</p>
                        <p class="text-slate-600">{{ $entry->actor?->name ?? 'Nama tidak tersedia' }} · {{ $entry->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
                        @if($entry->note)
                            <p class="mt-1 whitespace-pre-wrap break-words text-slate-700">{{ $entry->note }}</p>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada tindakan yang tercatat.</p>
                @endforelse
            </section>
        @endif
    </div>
</x-app-layout>
