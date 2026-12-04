@if(!empty($taBiodata))
    <div class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4" data-ta-biodata>
        <h3 class="text-sm font-bold text-slate-800">Biodata ijazah dari Sidang TA</h3>
        @foreach(\App\Support\SidangTaMeetRequirements::DIPLOMA as $type)
            @if(isset($taBiodata[$type]))
                @php
                    $evidence = $taBiodata[$type];
                    $previewUrl = $registration
                        ? route('graduation-ta-biodata.registration-preview', [$registration, $evidence['public_id']])
                        : route('graduation-ta-biodata.preview', $evidence['public_id']);
                @endphp
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ \App\Support\SidangTaMeetRequirements::LABELS[$type] }}</p>
                        <p class="mt-1 text-xs text-slate-600">{{ match($evidence['status']) {
                            'verified' => 'Terverifikasi',
                            'pending' => 'Menunggu verifikasi',
                            'rejected' => 'Perlu perbaikan',
                            default => 'Status belum tersedia',
                        } }}</p>
                    </div>
                    <a data-document-preview class="btn btn-secondary" href="{{ $previewUrl }}"
                       data-preview-url="{{ $previewUrl }}"
                       data-file-name="{{ \App\Support\SidangTaMeetRequirements::LABELS[$type] }}"
                       data-file-type="pdf" x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)"
                       aria-haspopup="dialog" target="_blank" rel="noopener">
                        <x-action-icon /> Lihat berkas
                    </a>
                </div>
            @endif
        @endforeach
    </div>
@endif
