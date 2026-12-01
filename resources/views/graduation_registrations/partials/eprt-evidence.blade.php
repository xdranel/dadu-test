@include('sidang_ta_registrations.partials.language-history', ['history' => $history ?? []])

@if(!empty($taWaiver['public_id']))
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4">
        <div>
            <p class="text-sm font-bold text-slate-800">Surat pemakluman EPRT dari Sidang TA</p>
            <p class="mt-1 text-xs text-slate-600">
                {{ match($taWaiver['status'] ?? null) {
                    'verified' => 'Terverifikasi',
                    'pending' => 'Menunggu verifikasi',
                    'rejected' => 'Perlu perbaikan',
                    default => 'Status belum tersedia',
                } }}
            </p>
        </div>
        <a class="btn btn-secondary !text-xs" href="{{ route('graduation-ta-waivers.preview', $taWaiver['public_id']) }}" target="_blank" rel="noopener">
            <x-action-icon /> Lihat Surat
        </a>
    </div>
@endif
