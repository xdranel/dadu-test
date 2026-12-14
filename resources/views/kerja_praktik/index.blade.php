<x-app-layout>
    <x-slot name="header">Riwayat Kerja Praktik</x-slot>
    <div class="mx-auto max-w-7xl space-y-5">
        @if(session('success'))<div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>@endif
        @if(session('error'))<div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">{{ session('error') }}</div>@endif

        <section class="grid gap-4 sm:grid-cols-2" aria-label="Tindakan Kerja Praktik">
            <a href="{{ route('kerja-praktik.form', ['stage' => 'application']) }}" class="campus-card group flex items-center justify-between gap-4 border border-slate-200 p-5 transition hover:border-rose-300 hover:shadow-sm">
                <span><span class="block text-xs font-bold uppercase tracking-wide text-rose-700">Tahap 1</span><span class="mt-1 block text-base font-bold text-slate-900">Pengajuan Surat</span><span class="mt-1 block text-sm text-slate-600">Buka Form Kerja Praktik</span>@if($stage1Summary)<span class="mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-bold {{ $stage1Summary['class'] }}">{{ $stage1Summary['label'] }}</span>@endif</span>
                <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-rose-700 transition group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7 7 7-7 7"/></svg>
            </a>
            @if($stage2Available)
                <a href="{{ route('kerja-praktik.form', ['stage' => 'report']) }}" class="campus-card group flex items-center justify-between gap-4 border border-slate-200 p-5 transition hover:border-rose-300 hover:shadow-sm">
                    <span><span class="block text-xs font-bold uppercase tracking-wide text-rose-700">Tahap 2</span><span class="mt-1 block text-base font-bold text-slate-900">Pelaporan KP</span><span class="mt-1 block text-sm text-slate-600">Buka Form Pelaporan KP</span></span>
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-rose-700 transition group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-7-7 7 7-7 7"/></svg>
                </a>
            @else
                <div aria-disabled="true" class="campus-card flex cursor-not-allowed items-center justify-between gap-4 border border-slate-200 bg-slate-100 p-5 text-slate-400" title="Terkunci sampai Surat Pengantar KP diterbitkan">
                    <span><span class="block text-xs font-bold uppercase tracking-wide">Tahap 2 · Terkunci</span><span class="mt-1 block text-base font-bold">Pelaporan KP</span><span class="mt-1 block text-sm">Tersedia setelah Surat Pengantar KP diterbitkan</span></span>
                    <svg aria-hidden="true" class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 0 0-8 0v4m-1 0h10a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2Z"/></svg>
                </div>
            @endif
        </section>

        <section class="campus-card space-y-4 p-5">
            <div><h2 class="text-lg font-bold text-slate-900">Riwayat KP</h2><p class="mt-1 text-sm text-slate-500">Pengajuan yang Anda buat dan pengajuan kelompok yang mencantumkan Anda sebagai anggota.</p></div>
            @forelse($applications as $application)
                @php($documentSummary = $application->documentReviewSummary())
                <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div><h3 class="font-semibold text-slate-800">{{ $application->company_name }}</h3><p class="text-sm text-slate-500">{{ $application->proposal_title }} · {{ $application->created_at->format('d/m/Y') }}</p><p class="text-xs text-slate-500">Ketua: {{ $application->student_name }} · {{ $application->student_number }}@if($application->user_id !== auth()->id()) · Anda terdaftar sebagai anggota @endif</p></div>
                        <span class="flex flex-wrap gap-2"><span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700">{{ str($application->status)->replace('_',' ')->title() }}</span><span class="rounded-full px-3 py-1 text-xs font-bold {{ $documentSummary['class'] }}">{{ $documentSummary['label'] }}</span></span>
                    </div>
                    @if($application->members)<p class="mt-2 text-sm text-slate-600">Anggota: {{ collect($application->members)->pluck('name')->join(', ') ?: 'Individu' }}</p>@endif
                    <ol class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">@foreach($application->histories as $history)<li>{{ str($history->to_status)->replace('_',' ')->title() }} · {{ $history->created_at->format('d/m/Y H:i') }}</li>@endforeach</ol>
                    @if($application->admin_note)<p class="mt-2 text-sm text-slate-600">Catatan Akademik: {{ $application->admin_note }}</p>@endif
                    @if($application->documentReviews->isNotEmpty())<div class="mt-3 grid gap-2 sm:grid-cols-2">@foreach($application->documentReviews as $documentReview)@php($docLabel = ['proposal' => 'Proposal KP', 'rejection_letter' => 'Surat Penolakan KP', 'cancellation_letter' => 'Surat Pembatalan KP'][$documentReview->document_key] ?? 'Dokumen KP')@php($docState = ['verified' => ['Disetujui', 'bg-emerald-50 text-emerald-800'], 'revision_requested' => ['Perlu revisi', 'bg-amber-50 text-amber-800'], 'rejected' => ['Ditolak', 'bg-rose-50 text-rose-800']][$documentReview->status] ?? ['Menunggu pemeriksaan', 'bg-slate-50 text-slate-700'])<div class="rounded-lg border border-slate-100 p-3"><div class="flex items-center justify-between gap-2"><span class="text-xs font-semibold text-slate-700">{{ $docLabel }}</span><span class="rounded-full px-2 py-1 text-[11px] font-bold {{ $docState[1] }}">{{ $docState[0] }}</span></div>@if($documentReview->notes)<p class="mt-2 whitespace-pre-line text-xs text-slate-600">Catatan: {{ $documentReview->notes }}</p>@endif</div>@endforeach</div>@endif
                    @foreach($application->documentReviews as $documentReview)@foreach($documentReview->events->whereNotNull('notes') as $reviewEvent)<p class="mt-2 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">{{ $reviewEvent->created_at->format('d/m/Y H:i') }} - catatan {{ str($reviewEvent->event_type)->replace('_', ' ') }}: {{ $reviewEvent->notes }}</p>@endforeach @endforeach
                    @if(!empty($application->documents['cover_letter']))<a class="mt-3 inline-flex rounded-lg bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-800 hover:bg-rose-100" href="{{ route('kerja-praktik.download', ['type' => 'application', 'id' => $application->id, 'key' => 'cover_letter']) }}">Unduh Surat Pengantar KP (PDF)</a>@endif
                    @if($application->reports->isNotEmpty())<p class="mt-2 text-sm text-emerald-700">Pelaporan tersimpan · {{ $application->reports->first()->total_days }} hari</p>@endif
                </article>
            @empty
                <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">Belum ada riwayat pengajuan Kerja Praktik.</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
