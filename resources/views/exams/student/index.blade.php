<x-app-layout>
    <x-slot name="header">{{ $title }}</x-slot>

    <section class="campus-card overflow-hidden">
        <header class="border-b border-slate-200 px-5 py-4">
            <h2 class="font-semibold">Jadwal Ujian Saya</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $period->academicPeriod->label }}</p>
        </header>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                    <tr>
                        <th scope="col" class="px-4 py-3">Tanggal</th>
                        <th scope="col" class="px-4 py-3">Jam</th>
                        <th scope="col" class="px-4 py-3">Mata Kuliah</th>
                        <th scope="col" class="px-4 py-3">Ruangan</th>
                        <th scope="col" class="px-4 py-3">Dosen</th>
                        <th scope="col" class="px-4 py-3">Jenis Ujian</th>
                        <th scope="col" class="px-4 py-3">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($sessions as $session)
                        @php($details = $session->details)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3">{{ $session->starts_at->locale('id')->translatedFormat('l j F Y') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $session->starts_at->format('H:i') }}–{{ $session->ends_at->format('H:i') }} WIB</td>
                            <td class="min-w-40 px-4 py-3">
                                <div class="font-semibold">{{ $details['course_name'] ?: $details['course_code'] }}</div>
                                <div class="text-xs text-slate-500">{{ $details['course_code'] }} · {{ $details['class'] }}</div>
                            </td>
                            <td class="px-4 py-3">{{ $details['room'] ?: '—' }}</td>
                            <td class="px-4 py-3">{{ implode(', ', $details['lecturers']) ?: '—' }}</td>
                            <td class="px-4 py-3">{{ $details['assessment'] }}</td>
                            <td class="max-w-64 whitespace-pre-wrap break-words px-4 py-3">{{ $details['rules'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-10 text-center text-slate-500">
                                Belum ada jadwal ujian yang diterbitkan untuk Anda.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($sessions->hasPages())
            <div class="p-4">{{ $sessions->links() }}</div>
        @endif
    </section>
</x-app-layout>
