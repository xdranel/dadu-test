<section class="campus-card w-full space-y-4 p-5" data-execution-info>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-bold text-slate-800">Info Sidang</h2>
        <div class="flex flex-wrap items-center gap-3">
            @include('sidang_ta_execution.partials.result')
        </div>
    </div>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="rounded-xl border border-slate-200 p-4"><h3 class="mb-4 font-bold">Peserta TA</h3><dl class="space-y-3 text-sm">
            @foreach(['period'=>'Periode Sidang TA','student_number'=>'NIM','student_name'=>'Nama Mahasiswa','study_program'=>'Program Studi','registration_status'=>'Status Pengajuan','expertise_group'=>'Kelompok Keahlian','title'=>'Judul TA','advisor_1_code'=>'Kode Dosen Pembimbing 1','advisor_2_code'=>'Kode Dosen Pembimbing 2'] as $key=>$label)
                <div class="grid gap-1 sm:grid-cols-2"><dt class="text-slate-500">{{ $label }}</dt><dd class="break-words font-medium text-slate-800">{{ $key === 'registration_status' ? (\App\Services\SidangTaReviewQuery::STATUSES[$info[$key]] ?? '—') : ($info[$key] ?: '—') }}</dd></div>
            @endforeach
        </dl></section>
        <section class="rounded-xl border border-slate-200 p-4">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-bold">Plotting Jadwal</h3>
                @if($canEditPlotting ?? false)
                    <button type="button" class="btn btn-secondary" x-data x-on:click="$dispatch('open-modal', 'edit-ta-plotting')">
                        <x-action-icon name="edit" /> Edit Data
                    </button>
                @endif
            </div>
            @include('sidang_ta_execution.partials.plotting')
            @if($canEditPlotting ?? false)
                @include('sidang_ta_execution.partials.edit-plotting')
            @endif
        </section>
    </div>
</section>
