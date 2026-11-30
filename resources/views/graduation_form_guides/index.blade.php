<x-app-layout>
    <x-slot name="header">Panduan Form Yudisium</x-slot>

    <div class="mx-auto max-w-6xl space-y-5">
        @if(session('success'))
            <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>
        @endif

        <p class="text-sm text-slate-600">Kelola petunjuk, contoh berkas, dan tautan pada tahapan dan dokumen form Yudisium.</p>

        @foreach(collect([new \App\Models\GraduationFormGuide(['is_active' => true, 'sort_order' => 0])])->concat($guides->getCollection()) as $guide)
            @php
                $editable = auth()->user()->can($guide->exists ? 'graduation_form_guide_update' : 'graduation_form_guide_create');
                $isSubmitted = $errors->any() && (string) old('guide_id', '') === (string) $guide->id;
                $value = fn ($field, $default = null) => $isSubmitted ? old($field, $default) : $default;
                $guideKey = 'guide-'.($guide->id ?? 'new');
            @endphp

            @if($guide->exists || $editable)
                <section class="campus-card p-5">
                    @if($guide->exists)
                        <header class="grid gap-3 sm:grid-cols-[1fr_auto]">
                            <div class="min-w-0">
                                <p class="text-xs font-medium text-slate-500">{{ $slots[$guide->slot] ?? $guide->slot }}</p>
                                <h2 class="break-words font-bold text-slate-800">{{ $guide->title }}</h2>
                            </div>
                            <div class="flex items-center gap-3 self-start text-sm text-slate-600">
                                <span>Urutan {{ $guide->sort_order }}</span>
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $guide->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">{{ $guide->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            </div>
                        </header>

                        @if($guide->description)
                            <p class="mt-3 whitespace-pre-line break-words text-sm text-slate-600">{{ $guide->description }}</p>
                        @endif
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            @if($guide->file_path)
                                <a class="btn btn-secondary !h-auto min-h-9 max-w-full whitespace-normal break-all py-2" href="{{ route('graduation-form-guides.preview', $guide) }}" target="_blank" rel="noopener">Pratinjau {{ $guide->file_name }}</a>
                            @endif
                            @if($guide->url && filter_var($guide->url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($guide->url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true))
                                <a class="btn btn-secondary !h-auto min-h-9 max-w-full whitespace-normal break-all py-2" href="{{ $guide->url }}" target="_blank" rel="noopener noreferrer">{{ $guide->link_label ?: 'Buka tautan' }}</a>
                            @endif
                            @can('graduation_form_guide_delete')
                                <form method="POST" action="{{ route('admin.graduation-form-guides.destroy', $guide) }}" onsubmit="return confirm('Hapus panduan ini?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-danger-outline" type="submit">Hapus panduan</button>
                                </form>
                            @endcan
                        </div>
                    @endif

                    @if($editable)
                        <details class="group {{ $guide->exists ? 'mt-4 border-t border-slate-100 pt-3' : '' }}" @if($isSubmitted) open @endif>
                            <summary class="flex w-fit cursor-pointer list-none items-center gap-2 font-semibold text-slate-800 [&::-webkit-details-marker]:hidden">
                                <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/></svg>
                                {{ $guide->exists ? 'Ubah panduan' : 'Tambah panduan' }}
                            </summary>

                            <form method="POST" enctype="multipart/form-data" action="{{ $guide->exists ? route('admin.graduation-form-guides.update', $guide) : route('admin.graduation-form-guides.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                                @csrf
                                <input type="hidden" name="guide_id" value="{{ $guide->id }}">
                                @if($guide->exists)
                                    @method('PUT')
                                @endif
                                @if($isSubmitted)
                                    <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 sm:col-span-2">
                                        <ul class="list-inside list-disc">
                                            @foreach($errors->all() as $error)
                                                <li>{{ $error }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif

                                <div>
                                    <label for="{{ $guideKey }}-slot" class="campus-label">Dokumen / posisi panduan</label>
                                    <select id="{{ $guideKey }}-slot" name="slot" class="campus-select" required>
                                        @foreach($slots as $code => $label)
                                            <option value="{{ $code }}" @selected($value('slot', $guide->slot) === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="{{ $guideKey }}-title" class="campus-label">Judul</label>
                                    <input id="{{ $guideKey }}-title" name="title" value="{{ $value('title', $guide->title) }}" maxlength="255" class="campus-input" required>
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="{{ $guideKey }}-description" class="campus-label">Petunjuk</label>
                                    <textarea id="{{ $guideKey }}-description" name="description" rows="5" maxlength="20000" class="campus-input !h-auto">{{ $value('description', $guide->description) }}</textarea>
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="{{ $guideKey }}-file" class="campus-label">Gambar / PDF bantuan (opsional)</label>
                                    <input type="file" id="{{ $guideKey }}-file" name="file" accept=".jpg,.jpeg,.png,.pdf" class="block w-full text-sm" aria-describedby="{{ $guideKey }}-file-hint">
                                    <p id="{{ $guideKey }}-file-hint" class="mt-1 text-sm text-slate-500">
                                        JPG, PNG, atau PDF, maksimal 10 MB.
                                        @if($guide->file_path)
                                            Pilih berkas baru untuk mengganti contoh saat ini.
                                        @endif
                                    </p>
                                </div>
                                <div>
                                    <label for="{{ $guideKey }}-link-label" class="campus-label">Label tautan</label>
                                    <input id="{{ $guideKey }}-link-label" name="link_label" value="{{ $value('link_label', $guide->link_label) }}" maxlength="255" class="campus-input">
                                </div>
                                <div>
                                    <label for="{{ $guideKey }}-url" class="campus-label">URL tautan (HTTP / HTTPS)</label>
                                    <input type="url" id="{{ $guideKey }}-url" name="url" value="{{ $value('url', $guide->url) }}" maxlength="2048" class="campus-input">
                                </div>
                                <div>
                                    <label for="{{ $guideKey }}-sort-order" class="campus-label">Urutan</label>
                                    <input type="number" id="{{ $guideKey }}-sort-order" name="sort_order" min="0" max="4294967295" value="{{ $value('sort_order', $guide->sort_order) }}" class="campus-input" required>
                                </div>
                                <label class="flex items-center gap-2 self-end text-sm text-slate-700 sm:pb-2">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" @checked($value('is_active', $guide->is_active))>
                                    Aktif
                                </label>
                                <div class="sm:col-span-2">
                                    <button type="submit" class="btn btn-primary">Simpan panduan</button>
                                </div>
                            </form>
                        </details>
                    @endif
                </section>
            @endif
        @endforeach

        @if($guides->isEmpty())
            <p class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500">Belum ada panduan.</p>
        @endif
        {{ $guides->links() }}
    </div>
</x-app-layout>
