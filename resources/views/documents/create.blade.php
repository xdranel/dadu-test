@php
    $user = auth()->user();
    $isPetugas = $user && $user->hasRole(['Petugas', 'petugas']) && ! $user->hasRole(['admin', 'Admin', 'Akademik', 'superadmin', 'Superadmin']);
    $allowedAccessGroups = $isPetugas 
        ? ['publik' => config('documents.access_groups.publik')] 
        : config('documents.access_groups', []);
    $agDescriptions = collect(config('documents.access_groups', []))->mapWithKeys(fn($v, $k) => [$k => $v['description'] ?? ''])->toArray();
    $maxManualFiles = (int) config('documents.manual_upload_max_files', 20);
@endphp

<x-app-layout>
    <x-slot name="header">Upload Dokumen</x-slot>

    <div class="max-w-5xl mx-auto py-4"
         x-data="unifiedUpload({
            currentTab: @js(old('tab', $tab ?? 'manual')),
            maxSize: 20 * 1024 * 1024,
            maxFiles: {{ $maxManualFiles }},
            allowed: ['pdf','doc','docx','xls','xlsx','ppt','pptx','zip','rar'],
            folders: @js($folderOptions),
            accessGroups: @js($allowedAccessGroups),
            accessGroupDescriptions: @js($agDescriptions),
            category: @js((string) old('document_category_id', $selectedCategory ?? '')),
            rootAccessGroup: @js(old('access_group', '')),
            isPetugas: @js($isPetugas)
         })">

        {{-- Breadcrumb --}}
        <nav class="flex items-center gap-1.5 text-sm text-slate-500 mb-4" aria-label="Breadcrumb">
            <a href="{{ route('documents.index') }}" class="hover:text-[#DA2D3B] font-medium">Dokumen</a>
            <span class="text-slate-300">/</span>
            <a href="{{ route('documents.create') }}" class="hover:text-[#DA2D3B] font-medium">Upload Dokumen</a>
            <span class="text-slate-300">/</span>
            <span class="text-slate-800 font-semibold" x-text="breadcrumbText"></span>
        </nav>

        {{-- Header Title --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-2xl font-bold text-slate-900 tracking-tight">Upload Dokumen</h2>
                <p class="text-sm text-slate-500 mt-1">Unggah dokumen baru atau perbarui metadata secara terpusat.</p>
            </div>
        </div>

        @include('partials.flash')

        @if ($errors->any())
            <div class="mb-5 p-4 bg-rose-50 border border-rose-200 rounded-2xl">
                <p class="font-semibold text-rose-700 text-sm mb-1">Terdapat kesalahan:</p>
                <ul class="list-disc list-inside text-rose-600 text-sm space-y-0.5">
                    @foreach ($errors->all() as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Banner Pratinjau Belum Dikonfirmasi --}}
        @if (!empty($pendingBatchCount) && $pendingBatchCount > 0 && !empty($latestPendingBatch))
            <div class="mb-5 p-4 bg-amber-50 border border-amber-200 rounded-2xl flex flex-wrap items-center justify-between gap-3 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div>
                        <p class="text-sm font-semibold text-amber-900">
                            @if ($pendingBatchCount === 1)
                                Ada pratinjau import yang belum dikonfirmasi.
                            @else
                                {{ $pendingBatchCount }} pratinjau belum dikonfirmasi
                            @endif
                        </p>
                        <p class="text-xs text-amber-700">Lanjutkan untuk memeriksa hasil validasi atau batalkan untuk memulai baru.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <form action="{{ route('documents.import.cancel', $latestPendingBatch) }}" method="POST" class="inline" onsubmit="return confirm('Apakah Anda yakin ingin membatalkan pratinjau ini? Berkas sementara akan dibersihkan.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-secondary text-xs py-1.5 px-3 text-slate-600 hover:text-rose-600 hover:border-rose-300">
                            Batalkan
                        </button>
                    </form>
                    <a href="{{ route('documents.import.preview', $latestPendingBatch) }}" class="btn btn-primary text-xs py-1.5 px-3">
                        Lanjutkan
                    </a>
                </div>
            </div>
        @endif

        {{-- Tab Switcher --}}
        <div class="flex border-b border-slate-200 mb-6 gap-2 bg-slate-50/50 p-1.5 rounded-2xl border">
            <button type="button" @click="setTab('manual')"
                    :class="currentTab === 'manual' ? 'bg-white text-[#DA2D3B] font-bold shadow-sm' : 'text-slate-600 hover:text-slate-900 font-medium'"
                    class="flex-1 py-2.5 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition-all">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0-12l-4 4m4-4l4 4"/></svg>
                <span>Upload Langsung</span>
            </button>
            <button type="button" @click="setTab('excel')"
                    :class="currentTab === 'excel' ? 'bg-white text-[#DA2D3B] font-bold shadow-sm' : 'text-slate-600 hover:text-slate-900 font-medium'"
                    class="flex-1 py-2.5 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition-all">
                <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>Upload dengan Excel</span>
            </button>
            <button type="button" @click="setTab('update')"
                    :class="currentTab === 'update' ? 'bg-white text-[#DA2D3B] font-bold shadow-sm' : 'text-slate-600 hover:text-slate-900 font-medium'"
                    class="flex-1 py-2.5 px-4 rounded-xl text-sm flex items-center justify-center gap-2 transition-all">
                <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                <span>Perbarui Dokumen Lama (Excel)</span>
            </button>
        </div>

        {{-- TAB 1: FORM UPLOAD LANGSUNG (TANPA EXCEL)                --}}
        <div x-show="currentTab === 'manual'" x-cloak>
            <form action="{{ route('documents.store') }}" method="POST" enctype="multipart/form-data"
                  @submit="onSubmitManual($event)" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 mb-8">
                @csrf
                <input type="hidden" name="tab" value="manual">
                @if(!empty($selectedCategory))
                    <input type="hidden" name="from_folder" value="1">
                    <input type="hidden" name="redirect_to" value="{{ route('documents.folder', $selectedCategory) }}">
                @endif

                {{-- Alert Limit File --}}
                <div x-show="fileLimitAlert" x-cloak class="mb-5 p-4 rounded-xl bg-amber-50 border border-amber-200 flex items-start gap-3">
                    <svg class="w-5 h-5 text-amber-600 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <div class="text-xs text-amber-800">
                        <p class="font-bold">Maksimal {{ $maxManualFiles }} berkas untuk upload langsung</p>
                        <p class="mt-0.5">Jumlah file yang Anda pilih melebihi batas upload langsung. Untuk mengunggah dokumen dalam jumlah banyak, silakan gunakan <button type="button" @click="setTab('excel')" class="underline font-bold text-[#DA2D3B]">Tab Upload dengan Excel</button>.</p>
                    </div>
                </div>

                {{-- Grid Pemilih Folder & Kategori Akses --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-5">
                    {{-- Folder Picker --}}
                    <div>
                        <label class="campus-label" for="folder-picker-button">Folder Tujuan</label>
                        <div x-data="{ q: '', open: false }" class="relative" @keydown.escape="open = false" @click.outside="open = false">
                            <input type="hidden" name="document_category_id" :value="category">
                            <button id="folder-picker-button" type="button" @click="open = !open"
                                    class="campus-input w-full text-left flex items-center justify-between"
                                    aria-haspopup="listbox" :aria-expanded="open">
                                <span class="truncate" :class="categoryPath ? 'text-slate-800 font-medium' : 'text-slate-400'" x-text="categoryPath || '- Direktori Utama (Tanpa Folder) -'"></span>
                                <svg class="w-4 h-4 text-slate-400 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="open" x-cloak class="absolute z-30 mt-1 w-full bg-white rounded-xl border border-slate-200 shadow-lg">
                                <div class="p-2 border-b border-slate-100">
                                    <input type="text" x-model="q" x-ref="s" x-effect="open && $nextTick(() => $refs.s.focus())" placeholder="Cari folder..." class="campus-input w-full text-xs">
                                </div>
                                <ul class="max-h-64 overflow-y-auto py-1" role="listbox">
                                    <li>
                                        <button type="button" role="option" @click="category = ''; open = false; q = ''"
                                                class="w-full text-left px-3 py-2 text-xs hover:bg-slate-50 flex items-center justify-between"
                                                :class="category === '' ? 'text-[#DA2D3B] font-semibold bg-rose-50/40' : 'text-slate-700'">
                                            <span>- Direktori Utama (Tanpa Folder) -</span>
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600">Root</span>
                                        </button>
                                    </li>
                                    <template x-for="f in filteredFolders(q)" :key="f.id">
                                        <li>
                                            <button type="button" role="option" @click="category = String(f.id); open = false; q = ''"
                                                    class="w-full text-left px-3 py-2 text-xs hover:bg-slate-50 flex items-center justify-between gap-1.5"
                                                    :class="String(f.id) === String(category) ? 'text-[#DA2D3B] font-semibold bg-rose-50/40' : 'text-slate-700'"
                                                    :style="q ? '' : `padding-left:${0.75 + Math.min(f.depth, 8) * 0.9}rem`">
                                                <div class="truncate flex items-center gap-1.5 min-w-0">
                                                    <span x-show="!q && f.depth" class="text-slate-300">↳</span>
                                                    <span class="truncate" x-text="q ? f.path : f.name"></span>
                                                </div>
                                                <span class="text-[10px] px-1.5 py-0.5 rounded font-normal flex-shrink-0"
                                                      :class="getRoleBadgeClass(f.access_group)"
                                                      x-text="f.role_label"></span>
                                            </button>
                                        </li>
                                    </template>
                                    <li x-show="filteredFolders(q).length === 0" class="px-3 py-2 text-xs text-slate-400">Folder tidak ditemukan.</li>
                                </ul>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500 mt-1.5" x-text="category ? ('Visibilitas mengikuti folder tujuan: ' + selectedFolderRoleLabel) : 'Dokumen di direktori utama harus memilih kategori'"></p>
                        @error('document_category_id')<p class="text-xs text-rose-600 mt-1 font-medium">{{ $message }}</p>@enderror
                    </div>

                    {{-- Visibilitas / Kategori Akses --}}
                    <div>
                        <template x-if="category">
                            <div>
                                <label class="campus-label">Kategori Akses Folder</label>
                                <div class="campus-input w-full bg-slate-50 flex items-center justify-between">
                                    <span class="text-sm font-semibold text-slate-800" x-text="selectedFolderRoleLabel"></span>
                                    <span class="text-xs px-2.5 py-1 rounded-full font-bold" :class="getRoleBadgeClass(selectedFolderAg)" x-text="'Otomatis: ' + selectedFolderRoleLabel"></span>
                                </div>
                                <p class="text-xs text-slate-500 mt-1.5" x-text="accessGroupDescriptions[selectedFolderAg] || ''"></p>
                            </div>
                        </template>

                        <template x-if="!category">
                            <div>
                                <label class="campus-label" for="root_access_group">Kategori Akses Dokumen <span class="text-red-500">*</span></label>
                                <select name="access_group" id="root_access_group" x-model="rootAccessGroup" class="campus-select w-full" required>
                                    <option value="">Pilih kategori</option>
                                    @foreach($allowedAccessGroups as $agKey => $agMeta)
                                        <option value="{{ $agKey }}">{{ $agMeta['label'] }}</option>
                                    @endforeach
                                </select>
                                <p class="text-xs text-slate-500 mt-1.5" x-text="rootAccessGroup ? (accessGroupDescriptions[rootAccessGroup] || '') : 'Dokumen di direktori utama harus memilih kategori'"></p>
                                @error('access_group')<p class="text-xs text-rose-600 mt-1 font-medium">{{ $message }}</p>@enderror
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Kolom NIM (Wajib HANYA jika kategori adalah Mahasiswa) --}}
                <div x-show="isMahasiswa" x-transition class="mb-5 p-4 rounded-xl bg-rose-50/40 border border-rose-200">
                    <label class="campus-label text-slate-800" for="nim_input">
                        NIM Mahasiswa <span class="text-red-500">*</span>
                    </label>
                    <p class="text-xs text-slate-500 mb-2">Dokumen berkategori Mahasiswa wajib mencantumkan minimal satu NIM (8-15 digit). Banyak NIM dapat dipisahkan dengan tanda koma (,) atau titik koma (;).</p>
                    <input type="text" id="nim_input" name="nim" x-model="nimInput"
                           placeholder="Contoh: 103072400079 atau 103072400079, 103072400080"
                           class="campus-input w-full bg-white @error('nim') border-red-500 @enderror">
                    @error('nim')<p class="text-xs text-rose-600 mt-1 font-medium">{{ $message }}</p>@enderror

                    <label class="flex items-center gap-2 mt-3 cursor-pointer">
                        <input type="checkbox" name="allow_unknown_nim" value="1"
                               class="w-4 h-4 rounded text-[#DA2D3B] focus:ring-[#DA2D3B]/20 border-slate-300">
                        <span class="text-xs font-semibold text-slate-700">Lanjutkan meskipun NIM belum terdaftar di sistem</span>
                    </label>
                </div>

                {{-- Kata Kunci / Tag --}}
                <div class="mb-5">
                    <label class="campus-label" for="manual_keywords">Kata Kunci / Tag <span class="text-slate-400 font-normal">(opsional)</span></label>
                    <input type="text" id="manual_keywords" name="keywords" class="campus-input w-full" placeholder="Contoh: sk, yudisium, akreditasi (pisahkan koma)">
                </div>

                {{-- Jika 1 Berkas: Input Judul Teks Biasa --}}
                <div x-show="items.length === 1" class="mb-5">
                    <label class="campus-label" for="manual_single_title">Judul Dokumen</label>
                    <input type="text" id="manual_single_title" name="title" x-model="singleTitle" class="campus-input w-full" placeholder="Judul resmi dokumen">
                    <p class="text-xs text-slate-400 mt-1">Kosongkan jika ingin otomatis menggunakan nama berkas.</p>
                </div>

                {{-- Dropzone Area --}}
                <div class="mb-4">
                    <label class="campus-label">Berkas Dokumen <span class="text-red-500">*</span></label>
                    <div @dragover.prevent="!submitting && (dragging = true)"
                         @dragleave.prevent="dragging = false"
                         @drop.prevent="dragging = false; !submitting && addFiles($event.dataTransfer.files)"
                         @click="!submitting && $refs.input.click()"
                         @keydown.enter.prevent="$refs.input.click()" tabindex="0" role="button"
                         aria-label="Pilih berkas untuk diunggah"
                         :class="dragging ? 'border-[#DA2D3B] bg-[#DA2D3B]/5' : 'border-slate-300 hover:border-[#DA2D3B]/50 hover:bg-slate-50'"
                         class="border-2 border-dashed rounded-2xl p-7 text-center cursor-pointer transition-colors focus:outline-none focus:ring-2 focus:ring-[#DA2D3B]/30">
                        <div class="mx-auto w-12 h-12 rounded-2xl bg-[#DA2D3B]/10 text-[#DA2D3B] flex items-center justify-center mb-3">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0-12l-4 4m4-4l4 4"/></svg>
                        </div>
                        <p class="text-sm font-semibold text-slate-700">Drag &amp; drop file ke sini, atau <span class="text-[#DA2D3B] underline">klik untuk pilih</span></p>
                        <p class="text-xs text-slate-500 mt-1">PDF, DOC, XLSX, PPT, ZIP, RAR - maks 20 MB per berkas, maks {{ $maxManualFiles }} berkas</p>
                        <input type="file" name="files[]" multiple x-ref="input" class="hidden"
                               accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.rar"
                               @change="addFiles($event.target.files)">
                    </div>
                </div>
                <p x-show="errors.files" x-cloak class="text-xs text-rose-600 mb-3 font-medium">Pilih minimal satu file dokumen untuk diunggah.</p>

                {{-- File Ditolak --}}
                <div x-show="rejected.length" x-cloak class="mt-3 p-3 rounded-xl bg-rose-50 border border-rose-200">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-semibold text-rose-700" x-text="rejected.length + ' file ditolak'"></p>
                        <button type="button" @click="rejected = []" class="text-xs text-rose-500 hover:text-rose-700">Tutup</button>
                    </div>
                    <ul class="mt-1 space-y-0.5">
                        <template x-for="r in rejected" :key="r.name + r.reason">
                            <li class="text-xs text-rose-600"><span class="font-medium" x-text="r.name"></span> - <span x-text="r.reason"></span></li>
                        </template>
                    </ul>
                </div>

                {{-- Daftar Berkas Siap Diunggah --}}
                <div x-show="items.length" x-cloak class="mt-5">
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-sm font-semibold text-slate-700">
                            <span x-text="items.length"></span> file siap diunggah
                            <span class="text-slate-400 font-normal">- total <span x-text="formatSize(totalSize)"></span></span>
                        </h4>
                        <button type="button" @click="clearAll()" :disabled="submitting" class="text-xs text-slate-500 hover:text-rose-600">Kosongkan</button>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(it, idx) in items" :key="it.uid">
                            <div class="border border-slate-200 rounded-2xl p-3.5 bg-slate-50/50">
                                <div class="flex items-center gap-3">
                                    <div :class="meta(it.ext).box" class="w-11 h-11 rounded-xl flex items-center justify-center text-[10px] font-extrabold tracking-wide flex-shrink-0">
                                        <span x-text="meta(it.ext).label"></span>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-sm font-semibold text-slate-800 truncate" :title="it.file.name" x-text="it.file.name"></p>
                                        <p class="text-xs text-slate-400" x-text="formatSize(it.file.size)"></p>
                                    </div>
                                    <button type="button" @click="it.open = !it.open" class="text-xs font-medium text-slate-500 hover:text-[#DA2D3B]"
                                            x-text="it.open ? 'Tutup detail' : 'Edit detail'"></button>
                                    <button type="button" @click="remove(it.uid)" :disabled="submitting"
                                            class="p-1.5 rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50"
                                            aria-label="Hapus file dari daftar" title="Hapus">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                    </button>
                                </div>

                                <div x-show="it.open" x-cloak class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-3 pt-3 border-t border-slate-200/60">
                                    <div class="sm:col-span-2">
                                        <label class="block text-xs text-slate-500 mb-1">Judul Tampilan</label>
                                        <input type="text" :name="`judul[${idx}]`" x-model="it.judul" class="campus-input w-full" placeholder="Judul dokumen">
                                    </div>
                                    <div>
                                        <label class="block text-xs text-slate-500 mb-1">Singkatan</label>
                                        <input type="text" :name="`singkatan[${idx}]`" x-model="it.singkatan" @input="it.singkatan = it.singkatan.toUpperCase()" class="campus-input w-full uppercase" placeholder="Contoh: SK">
                                    </div>
                                    <div class="sm:col-span-3">
                                        <label class="block text-xs text-slate-500 mb-1">Deskripsi (opsional)</label>
                                        <input type="text" :name="`deskripsi[${idx}]`" x-model="it.deskripsi" class="campus-input w-full" placeholder="Deskripsi singkat...">
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="flex flex-col sm:flex-row items-center justify-end gap-3 mt-6 pt-5 border-t border-slate-100">
                    <a href="{{ !empty($selectedCategory) ? route('documents.folder', $selectedCategory) : route('documents.index') }}" class="btn btn-secondary">Batal</a>
                    <div class="flex flex-col items-end gap-1">
                        <button type="submit"
                                :disabled="submitting || items.length === 0 || (!category && !rootAccessGroup) || (isMahasiswa && !nimInput.trim())"
                                :class="(submitting || items.length === 0 || (!category && !rootAccessGroup) || (isMahasiswa && !nimInput.trim())) ? 'bg-slate-300 text-slate-600 border-slate-300 cursor-not-allowed' : 'btn-primary'"
                                :title="submitDisabledReason"
                                class="btn inline-flex items-center gap-2 font-semibold px-5 py-2.5 transition-colors">
                            <svg x-show="submitting" x-cloak class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25"/><path fill="currentColor" class="opacity-75" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                            <span x-text="submitButtonText"></span>
                        </button>
                        <p x-show="submitDisabledReason" x-text="submitDisabledReason" class="text-[11px] text-slate-500 font-medium"></p>
                    </div>
                </div>
            </form>
        </div>

        {{-- TAB 2: UPLOAD DENGAN EXCEL (BERKAS BARU)                 --}}
        <div x-show="currentTab === 'excel'" x-cloak>
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 mb-8">
                <form action="{{ route('documents.import.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="mode" value="upload">

                    <div class="space-y-5">
                        {{-- 1. Berkas Spreadsheet dengan tombol download template inline --}}
                        <div>
                            <div class="flex items-center justify-between mb-1.5 flex-wrap gap-2">
                                <label class="block text-sm font-semibold text-slate-700">
                                    Berkas Excel / CSV <span class="text-rose-500">*</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('documents.import.template', ['format' => 'xlsx']) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold py-1 px-2.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 hover:text-emerald-700 shadow-sm">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                        Unduh Excel
                                    </a>
                                </div>
                            </div>
                            <input type="file" name="excel_file" accept=".xlsx,.csv" required
                                   class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer border border-slate-200 rounded-xl p-1.5 focus:outline-none focus:border-[#DA2D3B]">
                        </div>

                        {{-- 2. Berkas Fisik --}}
                        <div>
                            <label class="block text-sm font-semibold text-slate-700 mb-1">
                                Berkas PDF/ZIP <span class="text-rose-500">*</span>
                            </label>
                            <p class="text-xs text-slate-500 mb-2">Pilih satu atau banyak berkas dokumen, atau unggah satu berkas .zip berisi seluruh dokumen (maksimal {{ config('documents.import_max_files', 100) }} berkas, 20MB per berkas). Berkas di dalam ZIP harus bernama sama dengan kolom Nama Lama; subfolder di dalam ZIP diabaikan.</p>
                            <input type="file" name="files[]" multiple required
                                   class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer border border-slate-200 rounded-xl p-1.5 focus:outline-none focus:border-[#DA2D3B]">
                        </div>

                        {{-- 3. Accordion Opsi Lanjutan --}}
                        <div x-data="{ openOptions: false }" class="border-t border-slate-100 pt-4">
                            <button type="button" @click="openOptions = !openOptions" class="flex items-center justify-between w-full text-xs font-semibold text-slate-600 hover:text-slate-900 py-1">
                                <span class="flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    Opsi Lanjutan
                                </span>
                                <svg class="w-4 h-4 text-slate-400 transition-transform" :class="openOptions ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="openOptions" x-cloak class="mt-3 p-3 bg-slate-50/70 rounded-xl border border-slate-200">
                                <label class="flex items-start gap-2.5 cursor-pointer">
                                    <input type="checkbox" name="allow_unknown_nim" value="1"
                                           class="mt-0.5 w-4 h-4 rounded text-[#DA2D3B] focus:ring-[#DA2D3B]/20 border-slate-300">
                                    <div>
                                        <span class="text-xs font-semibold text-slate-800">Izinkan NIM belum terdaftar di sistem</span>
                                        <p class="text-[11px] text-slate-500 mt-0.5">Baris dengan NIM valid namun belum ada di database akan diproses dengan status Peringatan.</p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        {{-- Submit button --}}
                        <div class="pt-2 flex items-center justify-end gap-3 border-t border-slate-100">
                            <a href="{{ route('documents.index') }}" class="btn btn-secondary text-sm">Batal</a>
                            <button type="submit" class="btn btn-primary inline-flex items-center gap-2 text-sm font-semibold px-6 py-2.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                Unggah &amp; Validasi (Preview)
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- TAB 3: PERBARUI DOKUMEN LAMA (EXCEL)                     --}}
        <div x-show="currentTab === 'update'" x-cloak>
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 mb-8">
                <form action="{{ route('documents.import.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="mode" value="update">

                    <div class="mb-5 p-3.5 bg-blue-50/70 border border-blue-200/60 rounded-xl text-xs text-blue-900 leading-relaxed">
                        Gunakan template untuk memperbarui metadata (judul, folder (visibilitas mengikuti folder tujuan), keyword, atau daftar NIM) dokumen yang sudah tersimpan di sistem. Kolom <em>Nama Lama</em> diisi dengan judul dokumen atau nama file lama di sistem. Berkas fisik tidak perlu diunggah ulang.
                    </div>

                    <div class="space-y-5">
                        {{-- 1. Berkas Spreadsheet dengan tombol download template inline --}}
                        <div>
                            <div class="flex items-center justify-between mb-1.5 flex-wrap gap-2">
                                <label class="block text-sm font-semibold text-slate-700">
                                    Berkas Excel<span class="text-rose-500">*</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('documents.import.template', ['format' => 'xlsx']) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold py-1 px-2.5 rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 hover:text-emerald-700 shadow-sm">
                                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                        Unduh Excel
                                    </a>
                                </div>
                            </div>
                            <input type="file" name="excel_file" accept=".xlsx,.csv" required
                                   class="block w-full text-sm text-slate-500 file:mr-4 file:py-2.5 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-100 file:text-slate-700 hover:file:bg-slate-200 cursor-pointer border border-slate-200 rounded-xl p-1.5 focus:outline-none focus:border-[#DA2D3B]">
                        </div>

                        {{-- 2. Accordion Opsi Lanjutan --}}
                        <div x-data="{ openOptions: false }" class="border-t border-slate-100 pt-4">
                            <button type="button" @click="openOptions = !openOptions" class="flex items-center justify-between w-full text-xs font-semibold text-slate-600 hover:text-slate-900 py-1">
                                <span class="flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    Opsi Lanjutan
                                </span>
                                <svg class="w-4 h-4 text-slate-400 transition-transform" :class="openOptions ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div x-show="openOptions" x-cloak class="mt-3 p-3 bg-slate-50/70 rounded-xl border border-slate-200">
                                <label class="flex items-start gap-2.5 cursor-pointer">
                                    <input type="checkbox" name="allow_unknown_nim" value="1"
                                           class="mt-0.5 w-4 h-4 rounded text-[#DA2D3B] focus:ring-[#DA2D3B]/20 border-slate-300">
                                    <div>
                                        <span class="text-xs font-semibold text-slate-800">Izinkan NIM belum terdaftar di sistem</span>
                                        <p class="text-[11px] text-slate-500 mt-0.5">Baris dengan NIM valid namun belum ada di database akan diproses dengan status Peringatan.</p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        {{-- Submit button --}}
                        <div class="pt-2 flex items-center justify-end gap-3 border-t border-slate-100">
                            <a href="{{ route('documents.index') }}" class="btn btn-secondary text-sm">Batal</a>
                            <button type="submit" class="btn btn-primary inline-flex items-center gap-2 text-sm font-semibold px-6 py-2.5">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                Unggah &amp; Validasi (Preview)
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    function unifiedUpload(cfg) {
        const ICONS = {
            pdf:  ['bg-red-50 text-red-600',     'PDF'],
            doc:  ['bg-blue-50 text-blue-600',    'DOC'],
            docx: ['bg-blue-50 text-blue-600',    'DOC'],
            xls:  ['bg-emerald-50 text-emerald-600', 'XLS'],
            xlsx: ['bg-emerald-50 text-emerald-600', 'XLS'],
            ppt:  ['bg-orange-50 text-orange-600',  'PPT'],
            pptx: ['bg-orange-50 text-orange-600',  'PPT'],
            zip:  ['bg-amber-50 text-amber-600',   'ZIP'],
            rar:  ['bg-amber-50 text-amber-600',   'RAR'],
        };

        const ROLE_BADGES = {
            mahasiswa:  'bg-emerald-100 text-emerald-800',
            dosen_staf: 'bg-indigo-100 text-indigo-800',
            akademik:   'bg-purple-100 text-purple-800',
            publik:     'bg-sky-100 text-sky-800',
        };

        return {
            currentTab: cfg.currentTab,
            items: [],
            rejected: [],
            dragging: false,
            submitting: false,
            errors: {},
            category: cfg.category,
            rootAccessGroup: cfg.rootAccessGroup,
            nimInput: '',
            singleTitle: '',
            fileLimitAlert: false,
            accessGroupDescriptions: cfg.accessGroupDescriptions || {},

            setTab(t) {
                this.currentTab = t;
                const url = new URL(window.location.href);
                url.searchParams.set('tab', t);
                window.history.replaceState({}, '', url.toString());
            },

            get breadcrumbText() {
                if (this.currentTab === 'excel') return 'Upload dengan Excel';
                if (this.currentTab === 'update') return 'Perbarui Dokumen Lama (Excel)';
                return 'Upload Langsung';
            },

            get totalSize() {
                return this.items.reduce((s, i) => s + i.file.size, 0);
            },

            get selectedFolder() {
                if (!this.category) return null;
                return cfg.folders.find(x => String(x.id) === String(this.category)) || null;
            },

            get categoryPath() {
                return this.selectedFolder ? this.selectedFolder.path : '';
            },

            get selectedFolderAg() {
                return this.selectedFolder ? this.selectedFolder.access_group : this.rootAccessGroup;
            },

            get selectedFolderRoleLabel() {
                return this.selectedFolder ? this.selectedFolder.role_label : (cfg.accessGroups[this.rootAccessGroup]?.label || 'Pilih kategori');
            },

            get isMahasiswa() {
                return this.selectedFolderAg === 'mahasiswa';
            },

            get submitDisabledReason() {
                if (this.submitting) return 'Sedang memproses...';
                if (this.items.length === 0) return 'Pilih berkas dokumen terlebih dahulu';
                if (!this.category && !this.rootAccessGroup) return 'Pilih kategori akses untuk direktori utama';
                if (this.isMahasiswa && !this.nimInput.trim()) return 'Masukkan NIM untuk dokumen kategori Mahasiswa';
                return '';
            },

            get submitButtonText() {
                if (this.submitting) return 'Memproses...';
                if (this.items.length > 1 || this.isMahasiswa) {
                    return `Lanjutkan ke Pratinjau (${this.items.length} dokumen)`;
                }
                return 'Upload Dokumen';
            },

            getRoleBadgeClass(ag) {
                return ROLE_BADGES[ag] || 'bg-slate-100 text-slate-700';
            },

            filteredFolders(q) {
                q = (q || '').trim().toLowerCase();
                return q ? cfg.folders.filter(f => f.path.toLowerCase().includes(q)).slice(0, 50) : cfg.folders;
            },

            meta(ext) {
                const m = ICONS[ext] || ['bg-slate-100 text-slate-500', (ext || '?').slice(0, 3).toUpperCase()];
                return { box: m[0], label: m[1] };
            },

            formatSize(b) {
                return b >= 1048576 ? (b / 1048576).toFixed(2) + ' MB' : b >= 1024 ? (b / 1024).toFixed(1) + ' KB' : b + ' B';
            },

            humanize(name) {
                return name.replace(/\.[^/.]+$/, '').replace(/[-_]+/g, ' ').replace(/\s+/g, ' ').trim().replace(/\b\w/g, c => c.toUpperCase());
            },

            addFiles(list) {
                this.fileLimitAlert = false;
                const newFiles = Array.from(list);
                if (this.items.length + newFiles.length > cfg.maxFiles) {
                    this.fileLimitAlert = true;
                    return;
                }

                newFiles.forEach(file => {
                    const ext = (file.name.split('.').pop() || '').toLowerCase();
                    if (!cfg.allowed.includes(ext)) return this.reject(file, 'Tipe file tidak diizinkan');
                    if (file.size > cfg.maxSize)   return this.reject(file, 'Melebihi 20 MB');
                    if (this.items.some(i => i.file.name === file.name && i.file.size === file.size)) return this.reject(file, 'Sudah ada di daftar');
                    
                    const humName = this.humanize(file.name);
                    this.items.push({
                        uid: crypto.randomUUID(),
                        file,
                        ext,
                        open: false,
                        judul: humName,
                        singkatan: '',
                        deskripsi: ''
                    });

                    if (this.items.length === 1 && !this.singleTitle) {
                        this.singleTitle = humName;
                    }
                });
                this.syncInput();
                this.errors.files = false;
            },

            reject(file, reason) {
                this.rejected.push({ name: file.name, reason });
            },

            remove(uid) {
                this.items = this.items.filter(i => i.uid !== uid);
                this.syncInput();
            },

            clearAll() {
                this.items = [];
                this.singleTitle = '';
                this.syncInput();
            },

            syncInput() {
                const dt = new DataTransfer();
                this.items.forEach(i => dt.items.add(i.file));
                this.$refs.input.files = dt.files;
            },

            onSubmitManual(e) {
                if (this.submitting) return e.preventDefault();
                this.errors = {
                    files: this.items.length === 0,
                };

                if (this.items.length === 0) {
                    return e.preventDefault();
                }

                if (!this.category && !this.rootAccessGroup) {
                    alert('Dokumen di direktori utama harus memilih kategori akses.');
                    return e.preventDefault();
                }

                if (this.isMahasiswa && !this.nimInput.trim()) {
                    alert('Kolom NIM wajib diisi untuk dokumen kategori Mahasiswa.');
                    return e.preventDefault();
                }

                this.submitting = true;
            },
        };
    }
    </script>
</x-app-layout>
