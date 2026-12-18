<x-app-layout>
    <x-slot name="header">Data Pegawai</x-slot>
    <div class="space-y-5">
        <form method="GET" class="campus-card flex flex-wrap items-end gap-3 p-5">
            <label class="campus-label flex-1">Nama atau NIP
                <input class="campus-input mt-1" type="search" name="q" maxlength="100" value="{{ $search }}">
            </label>
            <button type="submit" class="btn btn-primary">Cari</button>
        </form>
        <section class="campus-card overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs uppercase text-slate-600">
                    <tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">NIP</th><th class="px-4 py-3">Unit</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($employees as $employee)
                        <tr>
                            <td class="px-4 py-3">{{ $employee->name }}</td>
                            <td class="px-4 py-3">{{ $employee->sso_staff_number }}</td>
                            <td class="px-4 py-3">{{ $employee->unit?->name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">{{ $search ? 'Tidak ada pegawai yang cocok dengan pencarian.' : 'Belum ada pegawai aktif yang tercatat melalui SSO.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            @if ($employees->hasPages())
                <div class="p-4">{{ $employees->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
