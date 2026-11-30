<x-app-layout>
<x-slot name="header">Pendaftaran Yudisium</x-slot>
<div class="space-y-5">
@include('graduation_registrations.partials.modern-errors')
@foreach($periods as $schedulePeriod) @include('graduation_registrations.partials.modern-schedule') @endforeach
<section class="campus-card space-y-4 p-5"><h1 class="text-xl font-bold">Pendaftaran Yudisium</h1>
@if($activeRegistration?->status === 'needs_review')
<p class="text-amber-800">Pengajuan memerlukan perbaikan. Periksa catatan petugas dan unggah dokumen yang diminta revisi.</p><a class="btn btn-primary" href="{{ route('graduation-registrations.edit',$activeRegistration) }}">Detail revisi</a>
@elseif($activeRegistration)<p>Pengajuan sedang ditinjau petugas.</p><a class="btn btn-primary" href="{{ route('graduation-registrations.show',$activeRegistration) }}">Lihat pengajuan aktif</a>
@elseif($activeDraft)<div class="flex flex-wrap gap-3"><a class="btn btn-primary" href="{{ route('graduation-drafts.edit',$activeDraft) }}">Lanjutkan draft</a><form method="POST" action="{{ route('graduation-drafts.destroy',$activeDraft) }}">@csrf @method('DELETE')<input name="version" type="hidden" value="{{ $activeDraft->version }}"><button class="btn btn-secondary">Hapus draft</button></form></div>
@elseif($openPeriods->isNotEmpty())<a class="btn btn-primary" href="{{ route('graduation-registrations.create') }}">Mulai pendaftaran</a>
@else<p>Belum ada periode pendaftaran yang terbuka.</p>@endif
</section>
<section class="campus-card overflow-hidden"><h2 class="p-5 text-lg font-bold">Riwayat pengajuan</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50"><tr><th class="p-4">Periode</th><th class="p-4">Dikirim</th><th class="p-4">Status</th><th class="p-4">Aksi</th></tr></thead><tbody>@forelse($registrations as $registration)<tr class="border-t"><td class="p-4">{{ $registration->graduation_period }}</td><td class="p-4">{{ $registration->submitted_at?->format('d/m/Y H:i') }}</td><td class="p-4">{{ $registration->status_label }}</td><td class="p-4"><a class="text-red-700 underline" href="{{ route($registration->status === 'needs_review' ? 'graduation-registrations.edit' : 'graduation-registrations.show',$registration) }}">{{ $registration->status === 'needs_review' ? 'Detail revisi' : 'Lihat' }}</a></td></tr>@empty<tr><td class="p-4" colspan="4">Belum ada pengajuan.</td></tr>@endforelse</tbody></table></div><div class="p-4">{{ $registrations->links() }}</div></section>
</div></x-app-layout>
