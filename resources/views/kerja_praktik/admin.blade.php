<x-app-layout>
    <x-slot name="header">Review Pengajuan Kerja Praktik</x-slot>
    <div data-kp-review-hub class="space-y-5">
        @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>@endif
        @if(session('error'))<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ session('error') }}</div>@endif
        @if($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{{ $errors->first() }}</div>@endif

        <form method="GET" action="{{ route('admin.kerja-praktik.index') }}" class="filter-card grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <label class="campus-label">Nama atau NIM<input class="campus-input mt-1" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari nama atau NIM"></label>
            <label class="campus-label">Status<select class="campus-select mt-1" name="status"><option value="">Semua status</option>@foreach($statusLabels as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
            <label class="campus-label">Program Studi<select class="campus-select mt-1" name="study_program"><option value="">Semua prodi</option>@foreach($studyPrograms as $program)<option value="{{ $program }}" @selected(($filters['study_program'] ?? '') === $program)>{{ $program }}</option>@endforeach</select></label>
            <div class="col-span-full flex flex-wrap items-center gap-2"><button class="btn btn-primary">Terapkan</button><a href="{{ route('admin.kerja-praktik.index') }}" class="btn btn-secondary">Reset</a>@if($counts['total'] > 0)<a href="{{ route('admin.kerja-praktik.export', $filters) }}" class="btn btn-success">Export Excel</a>@else<button type="button" disabled class="btn btn-success cursor-not-allowed opacity-50">Export Excel</button>@endif</div>
        </form>

        <x-review-counts :labels="['total' => 'Total', 'waiting' => 'Menunggu peninjauan', 'approved' => 'Disetujui', 'revised' => 'Direvisi', 'rejected' => 'Ditolak']" :counts="$counts" count-attribute="data-kp-stat" />

        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm"><div class="overflow-x-auto"><table class="w-full min-w-[1800px] text-left text-sm">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-4 py-3">Mahasiswa</th><th class="px-4 py-3">Anggota</th><th class="px-4 py-3">Kode Dosen Wali</th><th class="px-4 py-3">Prodi</th><th class="px-4 py-3">NIM</th><th class="px-4 py-3">Nama Perusahaan</th><th class="px-4 py-3">Alamat Perusahaan</th><th class="px-4 py-3">Rencana Tanggal</th><th class="px-4 py-3">Judul Proposal</th><th class="px-4 py-3">Proposal KP</th><th class="px-4 py-3">Dokumen Penolakan/Pembatalan</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Aksi</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($applications as $application)
                    <tr class="align-top hover:bg-slate-50"><td class="px-4 py-4"><p class="font-semibold text-slate-800">{{ $application->student_name }}</p><p class="mt-1 text-xs text-slate-500">{{ $application->created_at->format('d/m/Y H:i') }}</p></td>
                        <td class="px-4 py-4 text-xs text-slate-600">{{ collect($application->members ?? [])->pluck('name')->join(', ') ?: 'Individu' }}</td><td class="px-4 py-4 text-xs text-slate-600">{{ $application->advisor_code ?: 'Belum tersedia' }}</td><td class="px-4 py-4 text-xs text-slate-600">{{ $application->study_program ?: 'Belum tersedia' }}</td><td class="px-4 py-4 text-xs text-slate-600">{{ $application->student_number }}</td>
                        <td class="px-4 py-4 font-medium text-slate-800">{{ $application->company_name }}</td><td class="max-w-64 whitespace-normal px-4 py-4 text-xs text-slate-600">{{ $application->company_address }}</td><td class="whitespace-nowrap px-4 py-4 text-xs text-slate-600">{{ $application->planned_start?->format('d/m/Y') ?? '—' }} s/d {{ $application->planned_end?->format('d/m/Y') ?? '—' }}</td><td class="max-w-64 whitespace-normal px-4 py-4 text-xs text-slate-700">{{ $application->proposal_title }}</td>
                        <td class="px-4 py-4">@include('kerja_praktik.admin.partials.document-icon', ['application' => $application, 'documentKey' => 'proposal', 'documentLabel' => 'Proposal KP'])</td>
                        <td class="px-4 py-4">@include('kerja_praktik.admin.partials.document-icon', ['application' => $application, 'documentKeys' => ['rejection_letter', 'cancellation_letter'], 'documentLabel' => 'Penolakan/Pembatalan'])</td>
                        <td class="px-4 py-4"><span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ $statusLabels[$application->status] ?? $application->status }}</span></td>
                        <td class="px-4 py-4"><div class="mb-3 flex flex-wrap gap-2">@include('kerja_praktik.admin.partials.document-preview-trigger', ['application' => $application, 'documentKeys' => ['proposal'], 'documentLabels' => ['proposal' => 'Proposal KP']])@include('kerja_praktik.admin.partials.document-preview-trigger', ['application' => $application, 'documentKeys' => ['rejection_letter', 'cancellation_letter'], 'documentLabels' => ['rejection_letter' => 'Surat Penolakan KP', 'cancellation_letter' => 'Surat Pembatalan KP'], 'combinedLabel' => 'Surat Penolakan/Pembatalan'])</div>@if(in_array($application->status, ['diajukan','diproses_akademik'], true))<form method="POST" enctype="multipart/form-data" action="{{ route('admin.kerja-praktik.review', $application) }}" class="min-w-56 space-y-2" x-data="{action:'{{ $application->status === 'diajukan' ? 'process' : 'issue' }}'}">@csrf
                            <select name="action" x-model="action" class="campus-select w-full">@if($application->status === 'diajukan')<option value="process">Tandai diproses Akademik</option>@else<option value="issue">Catat Surat Pengantar diterbitkan</option>@endif<option value="reject">Tolak pengajuan</option></select>
                            <label x-show="action === 'issue'" class="block text-xs font-semibold">Surat Pengantar KP (PDF)<input type="file" name="cover_letter" accept="application/pdf,.pdf" :required="action === 'issue'" :disabled="action !== 'issue'" class="mt-1 block w-full rounded border p-1">@error('cover_letter')<span class="text-rose-700">{{ $message }}</span>@enderror</label>
                            <textarea name="note" rows="2" placeholder="Catatan reviewer" class="campus-input w-full">{{ $application->admin_note }}</textarea><button class="btn btn-primary w-full">Simpan Status</button></form>@else<span class="text-xs text-slate-400">Tidak ada aksi status</span>@endif</td></tr>
                @empty
                    <tr><td colspan="13" class="px-4 py-12 text-center text-sm text-slate-500">{{ $filters !== [] ? 'Tidak ada pengajuan yang cocok dengan filter.' : 'Belum ada pengajuan Kerja Praktik.' }}</td></tr>
                @endforelse
            </tbody>
        </table></div><div class="border-t border-slate-100 px-4 py-3">{{ $applications->links() }}</div></section>
        @include('kerja_praktik.admin.partials.document-preview-modal')
    </div>
</x-app-layout>
