<section data-period-schedule="{{ $schedulePeriod->id }}" class="campus-card space-y-3 p-4">
    <h2 class="font-bold">{{ $schedulePeriod->name }}</h2>
    <div class="grid gap-3 md:grid-cols-2">
    @include('sidang_ta_registrations.partials.period-countdown',['scheduleEnabled'=>$schedulePeriod->is_active,'scheduleKind'=>'registration','scheduleTitle'=>'Pendaftaran Yudisium','scheduleOpen'=>$schedulePeriod->open_at,'scheduleClose'=>$schedulePeriod->close_at])
    @include('sidang_ta_registrations.partials.period-countdown',['scheduleEnabled'=>$schedulePeriod->is_revision_active,'scheduleKind'=>'revision','scheduleTitle'=>'Tanggal Verifikasi Berkas','scheduleOpen'=>$schedulePeriod->revision_open_at,'scheduleClose'=>$schedulePeriod->revision_close_at])
    </div>
</section>
