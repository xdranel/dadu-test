<x-app-layout>
    <x-slot name="header">Periode Pendaftaran Yudisium</x-slot>
    @if(session('success'))<div role="status" class="mb-4 rounded-xl bg-emerald-50 p-4 text-emerald-800">{{ session('success') }}</div>@endif
    @if(session('error'))<div role="alert" class="mb-4 rounded-xl bg-rose-50 p-4 text-rose-800">{{ session('error') }}</div>@endif
    @if($errors->any())<div role="alert" class="mb-4 rounded-xl bg-rose-50 p-4 text-rose-800"><ul class="list-disc list-inside">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="campus-card p-5 mb-5">
        <p>Beberapa periode dapat aktif bersamaan. Atur jadwal pendaftaran dan verifikasi/revisi secara terpisah.</p>
        <p class="mt-2 text-sm text-slate-600">Kartu mahasiswa mengikuti pilihan Tampilkan jadwal dan otomatis hilang setelah kedua jadwal selesai.</p>
    </div>
    @foreach(collect([null])->concat($periods) as $period)
    <section class="campus-card p-5 mb-5">
        <h2 class="font-semibold mb-4">{{ $period ? $period->name : 'Tambah periode' }}</h2>
        @if($period && !$period->revisionIsConfigured())<p class="mb-3 text-sm text-amber-800">Periode lama: jadwal revisi belum diatur. Lengkapi kedua jadwal saat menyimpan perubahan.</p>@endif
        <form method="POST" action="{{ $period ? route('admin.graduation-periods.update', $period) : route('admin.graduation-periods.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @csrf
            @if($period) @method('PUT') @endif
            <label class="campus-label md:col-span-2">Nama periode<input class="campus-input w-full" name="name" maxlength="255" value="{{ $period?->name ?? old('name') }}" required></label>
            @foreach(['open_at' => 'Pendaftaran dibuka', 'close_at' => 'Pendaftaran ditutup', 'revision_open_at' => 'Verifikasi/revisi dibuka', 'revision_close_at' => 'Verifikasi/revisi ditutup'] as $field => $label)
            <label class="campus-label">{{ $label }}<input class="campus-input w-full" type="datetime-local" name="{{ $field }}" value="{{ $period ? $period->{$field}?->format('Y-m-d\TH:i') : old($field) }}" required></label>
            @endforeach
            <label class="campus-label md:col-span-2">Keterangan<textarea class="campus-input w-full" name="description">{{ $period?->description ?? old('description') }}</textarea></label>
            <div class="md:col-span-2 flex flex-wrap gap-5">
                @foreach(['is_active' => 'Pendaftaran aktif', 'is_revision_active' => 'Revisi aktif', 'show_to_students' => 'Tampilkan jadwal'] as $field => $label)
                <label class="flex items-center gap-2"><input type="hidden" name="{{ $field }}" value="0"><input type="checkbox" name="{{ $field }}" value="1" @checked($period ? $period->{$field} : old($field, false))>{{ $label }}</label>
                @endforeach
            </div>
            <div><button class="btn btn-primary">{{ $period ? 'Simpan perubahan' : 'Tambah periode' }}</button></div>
        </form>
        @if($period)
        <form class="mt-4" method="POST" action="{{ route('admin.graduation-periods.destroy', $period) }}" onsubmit="return confirm('Hapus periode ini? Periode yang sudah digunakan tidak dapat dihapus.');">
            @csrf @method('DELETE') <button class="btn btn-danger">Hapus periode</button>
        </form>
        @endif
    </section>
    @endforeach
</x-app-layout>
