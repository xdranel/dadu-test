<x-app-layout>
    <x-slot name="header">{{ isset($month) ? 'Riwayat Peminjaman Ruangan' : 'Review Peminjaman Ruangan' }}</x-slot>

    <div class="space-y-6 p-4 sm:p-6">
        @if(session('success'))
            <div role="status" class="rounded bg-green-50 p-3 text-green-700">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div role="alert" class="rounded bg-red-50 p-3 text-red-700">
                @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        @php
            $bookingFilters = \Illuminate\Support\Arr::only($filters, ['room_code', 'date', 'status']);
            $filterRoute = isset($month) ? 'admin.room-bookings.history' : 'admin.room-bookings.review';
        @endphp
        <section class="space-y-4" aria-labelledby="booking-requests-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="booking-requests-heading" class="text-lg font-bold text-slate-800">
                    {{ isset($month) ? 'Riwayat Peminjaman' : 'Daftar Pengajuan' }}
                </h2>
                @if(isset($month))
                    <a class="btn btn-secondary" href="{{ route('admin.room-bookings.review', $bookingFilters) }}">Kembali ke Daftar Pengajuan</a>
                @else
                    <a class="btn btn-secondary" href="{{ route('admin.room-bookings.history', $bookingFilters) }}">Riwayat</a>
                @endif
            </div>

            <form method="GET" action="{{ route($filterRoute) }}" class="campus-card flex flex-wrap items-end gap-3 p-4">
                <label class="campus-label !mb-0 w-full sm:w-64" for="booking-room-code">Kode Ruangan
                    <input id="booking-room-code" name="room_code" value="{{ $filters['room_code'] ?? '' }}" maxlength="50"
                           class="campus-input mt-1" placeholder="Cari kode ruangan">
                </label>
                <label class="campus-label !mb-0" for="booking-usage-date">Tanggal Penggunaan
                    <input id="booking-usage-date" type="date" name="date" value="{{ $filters['date'] ?? '' }}"
                           class="campus-input mt-1">
                </label>
                <label class="campus-label !mb-0" for="booking-status">Status
                    <select id="booking-status" name="status" class="campus-select mt-1">
                        <option value="">Semua Status</option>
                        @foreach(['pending' => 'Menunggu Persetujuan', 'rejected' => 'Ditolak', 'approved' => 'Disetujui'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @if(isset($month))
                    <label class="campus-label !mb-0" for="booking-history-month">Bulan Arsip
                        <select id="booking-history-month" name="month" class="campus-select mt-1 min-w-48">
                            @foreach($months as $value => $label)
                                <option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary">Terapkan</button>
                    <a class="btn btn-secondary" href="{{ route($filterRoute, isset($month) ? ['month' => $month] : []) }}">Reset</a>
                </div>
            </form>

            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[840px] text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th scope="col" class="px-4 py-3">Tanggal Penggunaan</th>
                                <th scope="col" class="px-4 py-3">Peminjam</th>
                                <th scope="col" class="px-4 py-3">Prodi / Unit</th>
                                <th scope="col" class="px-4 py-3">Ruangan</th>
                                <th scope="col" class="px-4 py-3">Keperluan</th>
                                <th scope="col" class="px-4 py-3">Status</th>
                                <th scope="col" class="px-4 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($bookings as $booking)
                                @php
                                    $lecturer = $identity->lecturer($booking->user->email, $booking->user->employee_id);
                                    $program = trim((string) $lecturer?->study_program);
                                    $status = match ($booking->status) {
                                        'pending' => 'Menunggu Persetujuan',
                                        'approved' => 'Disetujui',
                                        'rejected' => 'Ditolak',
                                        default => 'Dibatalkan',
                                    };
                                @endphp
                                <tr class="hover:bg-slate-50 text-center">
                                    <td class="whitespace-nowrap px-4 py-3 text-left text-slate-600">
                                        {{ $booking->start_date->format('d/m/Y') }}
                                        @if(!$booking->start_date->isSameDay($booking->end_date)) – {{ $booking->end_date->format('d/m/Y') }} @endif
                                    </td>
                                    <td class="px-4 py-3 font-semibold text-slate-900 text-left">{{ $booking->user->name }}</td>

                                    <td class="px-4 py-3 text-slate-600">{{ $program !== '' && $program !== '-' ? $program : ($booking->user->unit?->name ?? '—') }}</td>
                                    <td class="px-4 py-3 font-medium text-slate-700">{{ $booking->room->room_code }}</td>
                                    <td class="px-4 py-3 text-slate-600">
                                        <p class="whitespace-normal break-words max-w-xs" title="{{ $booking->purpose }}">{{ $booking->purpose }}</p>
                                    </td>
                                    <td class="px-4 py-3"><x-status-badge :status="$booking->status" :label="$status" /></td>
                                    <td class="px-4 py-3">
                                        <a class="btn btn-secondary" href="{{ route('admin.room-bookings.show', ['booking' => $booking] + $bookingFilters + (isset($month) ? ['month' => $month] : [])) }}">
                                            <svg aria-hidden="true" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6-10-6-10-6Z"/><circle cx="12" cy="12" r="3"/></svg>
                                            Tinjau
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">
                                    {{ array_filter($bookingFilters) ? 'Tidak ada peminjaman yang cocok dengan filter.' : (isset($month) ? 'Belum ada riwayat peminjaman pada bulan ini.' : 'Belum ada pengajuan peminjaman.') }}
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{ $bookings->links() }}
        </section>
    </div>
</x-app-layout>
