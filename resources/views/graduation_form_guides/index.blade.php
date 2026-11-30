<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl text-gray-800">Panduan Form Yudisium</h2></x-slot>
    <div class="py-8 max-w-5xl mx-auto px-4 space-y-5">
        @if(session('success'))<div role="status" class="rounded-lg bg-green-50 p-4 text-green-800">{{ session('success') }}</div>@endif
        <p class="text-sm text-slate-600">Kelola petunjuk, contoh berkas, dan tautan pada tahapan dan dokumen form Yudisium.</p>
        @foreach(collect([new \App\Models\GraduationFormGuide(['is_active' => true, 'sort_order' => 0])])->concat($guides->getCollection()) as $guide)
            @php
                $editable = auth()->user()->can($guide->exists ? 'graduation_form_guide_update' : 'graduation_form_guide_create');
                $isSubmitted = $errors->any() && (string) old('guide_id', '') === (string) ($guide->id ?? '');
                $values = fn ($field, $default = null) => $isSubmitted ? old($field, $default) : $default;
            @endphp
            @if($guide->exists || $editable)
                <section class="space-y-3">
                    <h3 class="font-semibold text-slate-800">{{ $guide->exists ? $guide->title : 'Tambah panduan' }}</h3>
                    @if($editable)
        <form method="POST" enctype="multipart/form-data" action="{{ $guide->exists ? route('admin.graduation-form-guides.update', $guide) : route('admin.graduation-form-guides.store') }}" class="bg-white rounded-xl border border-slate-200 p-6 space-y-5">
            @csrf <input type="hidden" name="guide_id" value="{{ $guide->id }}"> @if($guide->exists) @method('PUT') @endif
            @if($isSubmitted && $errors->any())<div role="alert" class="bg-red-50 p-4 rounded-lg text-red-800"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <div><label for="guide-{{ $guide->id ?? 'new' }}-slot" class="block text-sm font-semibold mb-1">Dokumen / posisi panduan</label>
                <select id="guide-{{ $guide->id ?? 'new' }}-slot" name="slot" required class="w-full rounded-lg border-slate-300">
                    @foreach($slots as $code => $label)<option value="{{ $code }}" @selected($values('slot', $guide->slot) === $code)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div><label for="guide-{{ $guide->id ?? 'new' }}-title" class="block text-sm font-semibold mb-1">Judul</label><input id="guide-{{ $guide->id ?? 'new' }}-title" name="title" value="{{ $values('title', $guide->title) }}" maxlength="255" required class="w-full rounded-lg border-slate-300"></div>
            <div><label for="guide-{{ $guide->id ?? 'new' }}-description" class="block text-sm font-semibold mb-1">Petunjuk</label><textarea id="guide-{{ $guide->id ?? 'new' }}-description" name="description" rows="5" maxlength="20000" class="w-full rounded-lg border-slate-300">{{ $values('description', $guide->description) }}</textarea></div>
            <div><label for="guide-{{ $guide->id ?? 'new' }}-file" class="block text-sm font-semibold mb-1">Gambar / PDF bantuan (opsional)</label><input type="file" id="guide-{{ $guide->id ?? 'new' }}-file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-sm">
                <p class="text-sm text-slate-500 mt-1">JPG, PNG, atau PDF, maksimal 10 MB. Pilih berkas baru untuk mengganti contoh saat ini.</p>
                @if($guide->file_path)<a class="text-sm text-red-700 underline" href="{{ route('graduation-form-guides.preview', $guide) }}" target="_blank" rel="noopener">{{ $guide->file_name }}</a>@endif
            </div>
            <div><label for="guide-{{ $guide->id ?? 'new' }}-link_label" class="block text-sm font-semibold mb-1">Label tautan</label><input id="guide-{{ $guide->id ?? 'new' }}-link_label" name="link_label" value="{{ $values('link_label', $guide->link_label) }}" maxlength="255" class="w-full rounded-lg border-slate-300"></div>
            <div><label for="guide-{{ $guide->id ?? 'new' }}-url" class="block text-sm font-semibold mb-1">URL tautan (HTTP / HTTPS)</label><input type="url" id="guide-{{ $guide->id ?? 'new' }}-url" name="url" value="{{ $values('url', $guide->url) }}" maxlength="2048" class="w-full rounded-lg border-slate-300"></div>
            <div><label for="guide-{{ $guide->id ?? 'new' }}-sort_order" class="block text-sm font-semibold mb-1">Urutan</label><input type="number" id="guide-{{ $guide->id ?? 'new' }}-sort_order" name="sort_order" min="0" max="4294967295" required value="{{ $values('sort_order', $guide->sort_order) }}" class="w-full rounded-lg border-slate-300"></div>
            <div><input type="hidden" name="is_active" value="0"><label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($values('is_active', $guide->is_active)) class="rounded border-slate-300"> Aktif</label></div>
            <div class="flex items-center gap-4"><button type="submit" class="bg-red-600 text-white px-4 py-2 rounded-lg">Simpan panduan</button></div>
        </form>
                    @else
                        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-2">
                            <p>{{ $slots[$guide->slot] ?? $guide->slot }} / {{ $guide->sort_order }} / {{ $guide->is_active ? 'Aktif' : 'Nonaktif' }}</p>
                            <p class="whitespace-pre-line">{{ $guide->description }}</p>
                            @if($guide->url && filter_var($guide->url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($guide->url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                                <a href="{{ $guide->url }}" target="_blank" rel="noopener noreferrer" class="text-red-700 underline">{{ $guide->link_label ?: 'Buka panduan' }}</a>
                            @endif
                            @if($guide->file_path)<a href="{{ route('graduation-form-guides.preview', $guide) }}" class="text-red-700 underline">Lihat {{ $guide->file_name }}</a>@endif
                        </div>
                    @endif
                    @if($guide->exists)
                        @can('graduation_form_guide_delete')
                            <form method="POST" action="{{ route('admin.graduation-form-guides.destroy', $guide) }}" onsubmit="return confirm('Hapus panduan ini?')">
                                @csrf @method('DELETE')<button type="submit" class="text-red-700 underline">Hapus panduan</button>
                            </form>
                        @endcan
                    @endif
                </section>
            @endif
        @endforeach
        @if($guides->isEmpty())<p class="text-sm text-slate-500">Belum ada panduan.</p>@endif
        {{ $guides->links() }}
    </div>
</x-app-layout>
