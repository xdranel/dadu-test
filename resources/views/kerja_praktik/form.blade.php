<x-app-layout>
    <x-slot name="header">Form Kerja Praktik</x-slot>
    <div class="mx-auto max-w-5xl space-y-5">
        @if(session('success'))<div role="status" class="rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800">{{ session('success') }}</div>@endif
        @if(session('error'))<div role="alert" class="rounded-xl bg-rose-50 p-4 text-sm text-rose-800">{{ session('error') }}</div>@endif
        @if($errors->any())<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800"><strong>Periksa kembali formulir:</strong><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-xs font-bold uppercase tracking-wide text-rose-700">{{ $stage === 'application' ? 'Tahap 1' : 'Tahap 2' }}</p><h2 class="text-lg font-bold text-slate-900">{{ $stage === 'application' ? 'Pengajuan Surat Pengantar KP' : 'Pelaporan KP' }}</h2></div>
            <a href="{{ route('kerja-praktik.index') }}" class="btn btn-secondary">Kembali ke Riwayat KP</a>
        </div>

        @if($stage === 'application')
            <section class="campus-card space-y-6 p-5 sm:p-6">
                @if(!$student)
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Data mahasiswa belum ditemukan pada hasil sinkronisasi. Hubungi Akademik untuk memperbarui data.</p>
                @elseif($student->status !== 'Aktif')
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Pengajuan hanya tersedia bagi mahasiswa berstatus Aktif. Status data saat ini: {{ $student->status ?: 'belum tersedia' }}.</p>
                @elseif(!$eligible)
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Pengajuan membutuhkan IPK di atas 2,00. IPK tersinkronisasi: {{ $gpa === null ? 'belum tersedia' : number_format((float)$gpa, 2) }}.</p>
                @elseif($blockingMembership)
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">NIM Anda sudah tercantum sebagai anggota pada pengajuan {{ $activeMembership->application->student_name }}. Anda tidak dapat mengirim pengajuan lain selama pengajuan kelompok ini aktif.</p>
                @elseif($revisionApplications->isNotEmpty())
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4" aria-label="Data mahasiswa"><h3 class="text-sm font-bold text-slate-800">Data Mahasiswa</h3><dl class="mt-3 grid gap-3 sm:grid-cols-3"><div><dt class="text-xs text-slate-500">Nama</dt><dd class="mt-1 font-semibold text-slate-900">{{ $student->name }}</dd></div><div><dt class="text-xs text-slate-500">NIM</dt><dd class="mt-1 font-semibold text-slate-900">{{ $student->student_number }}</dd></div><div><dt class="text-xs text-slate-500">Program Studi</dt><dd class="mt-1 font-semibold text-slate-900">{{ $student->study_program ?: 'Belum tersedia' }}</dd></div></dl></div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4"><h3 class="font-bold text-amber-900">Dokumen perlu direvisi</h3><p class="mt-1 text-sm text-amber-800">Unggah ulang dokumen yang diminta. Pengajuan yang sama akan kembali menunggu review.</p></div>
                    @foreach($revisionApplications as $revisionApplication)
                        @foreach($revisionApplication->documentReviews->where('status', 'revision_requested') as $revisionReview)
                            @php($revisionLabel = ['proposal' => 'Proposal KP', 'rejection_letter' => 'Surat Penolakan KP', 'cancellation_letter' => 'Surat Pembatalan KP'][$revisionReview->document_key] ?? 'Dokumen KP')
                            <form method="POST" enctype="multipart/form-data" action="{{ route('kerja-praktik.document-resubmit', ['application' => $revisionApplication, 'key' => $revisionReview->document_key]) }}" class="space-y-3 rounded-xl border border-amber-200 p-4" x-data="sidangTaUpload(@js(['maxSizeMb' => 20, 'accept' => 'application/pdf,.pdf', 'allowedExtensions' => ['pdf'], 'allowedMimeTypes' => ['application/pdf'], 'formatLabel' => 'PDF']))">@csrf
                                <div><h4 class="font-semibold text-slate-900">{{ $revisionLabel }}</h4><p class="mt-1 text-sm text-amber-800">Catatan revisi: {{ $revisionReview->notes }}</p></div>
                                <div class="relative rounded-xl border-2 border-dashed p-4 text-center" :class="dragDepth ? 'border-amber-500 bg-amber-50' : 'border-slate-300 bg-slate-50 hover:border-amber-400'" @dragenter.prevent.stop="enter()" @dragover.prevent.stop @dragleave.prevent.stop="leaveDrop()" @drop.prevent.stop="drop($event)"><input x-ref="file" type="file" required name="document" accept="application/pdf,.pdf" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" aria-label="Unggah revisi {{ $revisionLabel }} PDF" @change="picked()"><p class="pointer-events-none text-sm font-medium text-slate-700">Klik atau seret {{ $revisionLabel }} PDF ke sini</p><p class="pointer-events-none mt-1 text-xs text-slate-500">PDF, maksimal 20 MB</p></div>
                                <div x-show="fileName" x-cloak class="rounded-lg bg-amber-50 p-3"><p class="break-words text-sm font-medium" x-text="fileName"></p><p class="text-xs text-slate-500" x-text="fileSize"></p><button type="button" class="mt-2 text-xs font-semibold text-rose-700 underline" @click="clear()">Batalkan pilihan</button></div><p x-show="localError" role="alert" class="text-sm text-rose-700" x-text="localError"></p><button class="btn btn-primary" :disabled="!fileName">Kirim Revisi</button>
                            </form>
                        @endforeach
                    @endforeach
                @elseif($pendingAgain)
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Pengajuan terakhir masih diproses Akademik. Tunggu keputusan sebelum membuat pengajuan baru.</p>
                @elseif($hasOpenIssuedApplication && !$letterIssuedAt)
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Tanggal penerbitan Surat Pengantar belum tercatat. Hubungi Akademik sebelum mengajukan ulang.</p>
                @elseif(!$canSubmitApplication)
                    <p role="alert" class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800">Pengajuan belum dapat dikirim. Selesaikan pelaporan KP yang masih terbuka terlebih dahulu.</p>
                @else
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4" aria-label="Data mahasiswa"><h3 class="text-sm font-bold text-slate-800">Data Mahasiswa</h3><dl class="mt-3 grid gap-3 sm:grid-cols-3"><div><dt class="text-xs text-slate-500">Nama</dt><dd class="mt-1 font-semibold text-slate-900">{{ $student->name }}</dd></div><div><dt class="text-xs text-slate-500">NIM</dt><dd class="mt-1 font-semibold text-slate-900">{{ $student->student_number }}</dd></div><div><dt class="text-xs text-slate-500">Program Studi</dt><dd class="mt-1 font-semibold text-slate-900">{{ $student->study_program ?: 'Belum tersedia' }}</dd></div></dl></div>
                    @if($historyCheck === 'found')
                        <div class="rounded-xl border border-slate-200 bg-white p-4">
                            <h3 class="font-bold text-slate-900">Riwayat Kerja Praktik</h3>
                            <p class="mt-1 text-sm text-slate-600">Periksa status dan catatan sebelum mengajukan kembali.</p>
                            <ul class="mt-3 space-y-2 text-sm text-slate-700">
                                @foreach($applications as $historyApplication)
                                    <li class="rounded-lg bg-slate-50 p-3">
                                        {{ $historyApplication->created_at->format('d/m/Y') }} · {{ $historyApplication->company_name }} · {{ str($historyApplication->status)->replace('_', ' ')->title() }}
                                        @if($historyApplication->user_id !== auth()->id()) <span>(anggota kelompok)</span> @endif
                                        @if($historyApplication->admin_note)
                                            <p class="mt-1 text-xs text-slate-600">Catatan: {{ $historyApplication->admin_note }}</p>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <div role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800"><strong>Belum ada riwayat pengajuan KP.</strong> Pemeriksaan riwayat selesai otomatis.</div>
                    @endif
                    @if($needsHistoryDocument)
                        <section class="rounded-xl border border-rose-200 bg-rose-50/60 p-4" aria-labelledby="history-document-title">
                            <h3 id="history-document-title" class="font-bold text-slate-900">Surat Penolakan/Pembatalan</h3>
                            @if($hasUnreportedIssuedApplication)
                                <p class="mt-1 text-sm text-slate-700">Pilih jenis surat yang diunggah. Sebelum 3 minggu sejak Surat Pengantar diterbitkan, Anda dapat mengirim Surat Penolakan atau Surat Pembatalan. Setelah 3 minggu, gunakan Surat Pembatalan. Lampirkan PDF sebagai bukti sebelum mengirim pengajuan ulang.</p>
                            @else
                                <p class="mt-1 text-sm text-slate-700">Pengajuan sebelumnya ditolak. Pilih Surat Penolakan atau Surat Pembatalan yang sesuai sebagai bukti, lalu unggah PDF bersama pengajuan ulang.</p>
                            @endif
                            @if($letterIssuedAt)
                                <p class="mt-2 text-xs text-slate-600">Surat Pengantar diterbitkan {{ $letterIssuedAt->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.
                                    @if($countdownEndsAt?->isFuture()) Batas masa tiga minggu: {{ $countdownEndsAt->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB. @endif
                                </p>
                            @endif
                            @foreach($historyLetterGuides as $guide)
                                @include('kerja_praktik.partials.guide-link', ['guide' => $guide, 'fallback' => 'Panduan Surat Penolakan/Pembatalan KP'])
                            @endforeach
                            @php($typeLabels = ['rejection_letter' => 'Surat Penolakan KP', 'cancellation_letter' => 'Surat Pembatalan KP'])
                            @if(count($allowedHistoryDocumentTypes) > 1)
                                <label class="mt-3 block text-sm font-semibold">Jenis surat
                                    <select form="application-form" name="history_document_type" required class="campus-select mt-1 w-full" @change="document.getElementById('application-form').dispatchEvent(new Event('change',{bubbles:true}))">
                                        <option value="">Pilih jenis surat</option>
                                        @foreach($allowedHistoryDocumentTypes as $type)
                                            <option value="{{ $type }}" @selected(old('history_document_type') === $type)>{{ $typeLabels[$type] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @else
                                <input form="application-form" type="hidden" name="history_document_type" value="{{ $allowedHistoryDocumentTypes[0] }}">
                            @endif
                            @php($historyUploadError = $errors->has('history_document'))
                            <div class="mt-3 rounded-xl border border-slate-200 bg-white p-4" x-data="sidangTaUpload(@js(['serverError' => $historyUploadError, 'maxSizeMb' => 20, 'accept' => 'application/pdf,.pdf', 'allowedExtensions' => ['pdf'], 'allowedMimeTypes' => ['application/pdf'], 'formatLabel' => 'PDF']))"><label class="block text-sm font-semibold text-slate-800">Upload Surat Penolakan/Pembatalan (PDF) <span class="text-rose-700">*</span></label><div class="relative mt-2 rounded-xl border-2 border-dashed p-4 text-center" :class="hasError() ? 'border-rose-500 bg-rose-50' : (dragDepth ? 'border-rose-500 bg-rose-50' : 'border-slate-300 bg-slate-50 hover:border-rose-400')" @dragenter.prevent.stop="enter()" @dragover.prevent.stop @dragleave.prevent.stop="leaveDrop()" @drop.prevent.stop="drop($event)"><input x-ref="file" type="file" required form="application-form" name="history_document" accept="application/pdf,.pdf" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" aria-label="Surat Penolakan/Pembatalan KP PDF" @change="picked()"><p class="pointer-events-none text-sm font-medium text-slate-700">Klik atau seret berkas ke sini</p><p class="pointer-events-none mt-1 text-xs text-slate-500">PDF, maksimal 20 MB</p></div><div x-show="fileName" x-cloak class="mt-2 rounded-lg bg-amber-50 p-3"><p class="break-words text-sm font-medium" x-text="fileName"></p><p class="text-xs text-slate-500" x-text="fileSize"></p><button type="button" class="mt-2 text-xs font-semibold text-rose-700 underline" @click="clear()">Batalkan pilihan</button></div><p x-show="hasError()" role="alert" class="mt-1 text-xs text-rose-700"><span x-show="localError" x-text="localError"></span><span x-show="!localError">{{ $errors->first('history_document') }}</span></p></div>
                        </section>
                    @endif
                    <form id="application-form" x-data="{
                        rows:@js(old('member_nims', [''])).map(nim=>({query:nim,nim:'',name:'',selected:false,items:[],loading:false,empty:false})),
                        timers:{},
                        valid:false,
                        pending:0,
                        sync(){const groupOk=this.rows.every(row=>!row.query.trim()||row.selected);const formOk=this.$refs.application.checkValidity();const externalInvalid=document.querySelectorAll('[form=application-form]:invalid').length;this.valid=formOk&&groupOk;this.pending=this.$refs.application.querySelectorAll(':invalid').length+externalInvalid+(!groupOk?1:0)},
                        queueLookup(i){clearTimeout(this.timers[i]);this.timers[i]=setTimeout(()=>this.lookup(i),250)},
                        async lookup(i){const row=this.rows[i], term=row.query.trim();row.selected=false;row.nim='';row.name='';row.empty=false;if(term.length<2){row.items=[];row.loading=false;this.sync();return}row.loading=true;try{const response=await fetch(@js(route('kerja-praktik.member-lookup','__NIM__')).replace('__NIM__',encodeURIComponent(term)),{headers:{'Accept':'application/json'}});const body=await response.json();if(row.query.trim()===term){row.items=body.suggestions||[];row.empty=row.items.length===0}}catch(error){row.items=[];row.empty=true}finally{row.loading=false;this.sync()}},
                        choose(i,item){if(!item.available||!item.eligible)return;const row=this.rows[i];row.nim=item.student_number;row.name=item.name;row.query=`${item.student_number} / ${item.name}`;row.selected=true;row.items=[];this.sync()},
                        clear(i){this.rows[i]={query:'',nim:'',name:'',selected:false,items:[],loading:false,empty:false};this.sync()},
                        remove(i){this.rows.splice(i,1);this.sync()},
                        add(){if(this.rows.length<2){this.rows.push({query:'',nim:'',name:'',selected:false,items:[],loading:false,empty:false});this.sync()}}
                    }" x-init="$nextTick(()=>sync())" class="space-y-6" method="POST" action="{{ route('kerja-praktik.store') }}" enctype="multipart/form-data" x-ref="application" @input="sync()" @change="sync()" @sidang-ta-file-changed.window="sync()">
                        @csrf
                        <section class="space-y-4 border-t border-slate-200 pt-5">
                            <div><h3 class="text-base font-bold text-slate-900">1. Kontak Mahasiswa</h3><p class="mt-1 text-sm text-slate-500">Periksa dan lengkapi nomor kontak Anda.</p></div>
                            <label class="block text-sm font-medium text-slate-700">Kontak / No. HP <span class="text-rose-700">*</span><input name="phone" required value="{{ old('phone', $student->contact_phone) }}" maxlength="30" autocomplete="tel" class="mt-1 w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500">@error('phone')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                        </section>

                        <section class="space-y-4 border-t border-slate-200 pt-5">
                            <div><h3 class="text-base font-bold text-slate-900">2. Anggota Tambahan <span class="text-sm font-normal text-slate-500">(opsional)</span></h3><p class="mt-1 text-sm text-slate-500">Maksimal dua anggota tambahan. Cari menggunakan NIM atau nama; setiap anggota harus berstatus Aktif dan memiliki IPK di atas 2,00.</p></div>
                            <template x-for="(row,index) in rows" :key="index">
                                <div class="relative rounded-xl border border-slate-200 p-3">
                                    <div class="flex gap-2"><label class="sr-only" :for="`member-search-${index}`">Cari anggota berdasarkan NIM atau nama</label><input :id="`member-search-${index}`" type="text" x-model="row.query" @input="row.selected=false; row.nim=''; row.name=''; row.items=[]; queueLookup(index); sync()" @keydown.escape="row.items=[]" autocomplete="off" placeholder="Contoh: 1203230076 atau Wicipto Setiadi" class="w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500"><input type="hidden" :name="`member_nims[${index}]`" :value="row.selected?row.nim:''"><button type="button" x-show="rows.length>1 || row.query || row.selected" @click="remove(index)" class="rounded-lg px-3 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button></div>
                                    <p x-show="row.loading" class="mt-2 text-xs text-slate-500" role="status">Mencari mahasiswaâ€¦</p><p x-show="row.empty && !row.loading" class="mt-2 text-xs text-slate-500">Tidak ada mahasiswa yang cocok.</p>
                                    <ul x-show="row.items.length" class="absolute left-3 right-3 z-20 mt-1 max-h-60 overflow-auto rounded-xl border border-slate-200 bg-white shadow-lg" role="listbox" aria-label="Rekomendasi mahasiswa">
                                        <template x-for="item in row.items" :key="item.student_number"><li><button type="button" role="option" :aria-disabled="!item.available || !item.eligible" @click="choose(index,item)" :disabled="!item.available || !item.eligible" class="w-full border-b border-slate-100 px-3 py-2 text-left text-sm last:border-0 hover:bg-rose-50 disabled:cursor-not-allowed disabled:bg-slate-50 disabled:text-slate-400"><span class="block font-semibold" x-text="`${item.student_number} / ${item.name}`"></span><span class="block text-xs" x-text="`${item.study_program || 'Prodi tidak tersedia'} - IPK ${item.gpa ?? 'belum tersedia'}`"></span><span x-show="!item.eligible" class="block text-xs text-rose-700" x-text="item.active_student ? 'IPK harus di atas 2,00' : 'Status mahasiswa tidak Aktif'"></span><span x-show="!item.available && item.active_student" class="block text-xs text-rose-700" x-text="`Sudah tercantum pada pengajuan aktif${item.group_leader ? ' ketua ' + item.group_leader : ''}`"></span></button></li></template>
                                    </ul>
                                    <p x-show="row.selected" class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-800" role="status" x-text="`${row.nim} / ${row.name} Â· dipilih`"></p>
                                </div>
                            </template>
                            <button type="button" x-show="rows.length<2" @click="add()" class="rounded-lg border border-dashed border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">+ Tambah anggota</button>
                            @error('member_nims')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror @foreach($errors->get('member_nims.*') as $messages)@foreach($messages as $message)<p class="text-sm text-rose-700">{{ $message }}</p>@endforeach @endforeach
                        </section>

                        <section class="space-y-4 border-t border-slate-200 pt-5">
                            <div><h3 class="text-base font-bold text-slate-900">3. Informasi Perusahaan dan Proposal</h3><p class="mt-1 text-sm text-slate-500">Isi tempat pelaksanaan dan judul proposal Kerja Praktik.</p></div>
                            <label class="block text-sm font-medium text-slate-700">Nama Perusahaan <span class="text-rose-700">*</span><input required name="company_name" value="{{ old('company_name') }}" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500">@error('company_name')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                            <label class="block text-sm font-medium text-slate-700">Judul Proposal KP <span class="text-rose-700">*</span><input required name="proposal_title" value="{{ old('proposal_title') }}" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500">@error('proposal_title')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                            <label class="block text-sm font-medium text-slate-700">Alamat / Lokasi Perusahaan <span class="text-rose-700">*</span><textarea required name="company_address" rows="3" maxlength="3000" class="mt-1 w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500">{{ old('company_address') }}</textarea>@error('company_address')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label>
                        </section>

                        <section class="space-y-4 border-t border-slate-200 pt-5">
                            <div><h3 class="text-base font-bold text-slate-900">4. Rencana Pelaksanaan</h3><p class="mt-1 text-sm text-slate-500">Pilih tanggal mulai dan selesai KP.</p></div>
                            <div class="grid gap-4 sm:grid-cols-2"><label class="text-sm font-medium text-slate-700">Rencana Mulai <span class="text-rose-700">*</span><input type="date" required name="planned_start" value="{{ old('planned_start') }}" class="mt-1 w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500" @change="$refs.plannedEnd.min=$event.target.value; sync()">@error('planned_start')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-medium text-slate-700">Rencana Selesai <span class="text-rose-700">*</span><input x-ref="plannedEnd" type="date" required name="planned_end" value="{{ old('planned_end') }}" min="{{ old('planned_start') }}" class="mt-1 w-full rounded-lg border-slate-300 focus:border-rose-500 focus:ring-rose-500">@error('planned_end')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label></div>
                        </section>

                        <section class="space-y-4 border-t border-slate-200 pt-5">
                            <div><h3 class="text-base font-bold text-slate-900">5. Dokumen Pengajuan</h3><p class="mt-1 text-sm text-slate-500">Proposal lengkap wajib dalam format PDF. Seret berkas ke kotak atau klik untuk memilih.</p></div>
                            @foreach($guides->get('proposal_example', collect()) as $guide)<div class="text-xs">@include('kerja_praktik.partials.guide-link', ['guide' => $guide, 'fallback' => 'Contoh Proposal KP'])</div>@endforeach
                            @php($proposalUploadError = $errors->has('proposal'))
                            <div class="rounded-xl border border-slate-200 p-4" x-data="sidangTaUpload(@js(['serverError' => $proposalUploadError, 'maxSizeMb' => 20, 'accept' => 'application/pdf,.pdf', 'allowedExtensions' => ['pdf'], 'allowedMimeTypes' => ['application/pdf'], 'formatLabel' => 'PDF']))"><label class="block text-sm font-semibold text-slate-800">Proposal KP lengkap (PDF) <span class="text-rose-700">*</span></label><div class="relative mt-2 rounded-xl border-2 border-dashed p-4 text-center" :class="hasError() ? 'border-rose-500 bg-rose-50' : (dragDepth ? 'border-rose-500 bg-rose-50' : 'border-slate-300 bg-slate-50 hover:border-rose-400')" @dragenter.prevent.stop="enter()" @dragover.prevent.stop @dragleave.prevent.stop="leaveDrop()" @drop.prevent.stop="drop($event)"><input x-ref="file" type="file" required name="proposal" accept="application/pdf,.pdf" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" aria-label="Proposal KP lengkap PDF" @change="picked()"><p class="pointer-events-none text-sm font-medium text-slate-700">Klik atau seret Proposal KP ke sini</p><p class="pointer-events-none mt-1 text-xs text-slate-500">PDF, maksimal 20 MB</p></div><div x-show="fileName" x-cloak class="mt-2 rounded-lg bg-amber-50 p-3"><p class="break-words text-sm font-medium" x-text="fileName"></p><p class="text-xs text-slate-500" x-text="fileSize"></p><button type="button" class="mt-2 text-xs font-semibold text-rose-700 underline" @click="clear()">Batalkan pilihan</button></div><p x-show="hasError()" role="alert" class="mt-1 text-xs text-rose-700"><span x-show="localError" x-text="localError"></span><span x-show="!localError">{{ $errors->first('proposal') }}</span></p></div>
                        </section>                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-5"><p class="text-xs text-slate-500"><span x-show="valid">Semua kolom wajib sudah lengkap.</span><span x-show="!valid" x-text="pending ? `Periksa ${pending} isian wajib atau pilih anggota dari rekomendasi.` : 'Lengkapi seluruh kolom bertanda * sebelum mengirim.'"></span></p><button type="submit" :disabled="!valid" class="rounded-lg bg-rose-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-rose-800 disabled:cursor-not-allowed disabled:opacity-50">Kirim Pengajuan Surat KP</button></div>
                    </form>
                @endif
            </section>
        @else
            <section class="campus-card space-y-5 p-5 sm:p-6">
                <div><h3 class="text-base font-bold text-slate-900">Form Pelaporan KP</h3><p class="mt-1 text-sm text-slate-500">Isi semua data pelaksanaan dan lampirkan dokumen wajib.</p></div>
                @forelse($reportableApplications as $application)
                    <form method="POST" action="{{ route('kerja-praktik.report', $application) }}" enctype="multipart/form-data" class="space-y-5 border-t border-slate-200 pt-5" x-data="{start:'',end:'',valid:false,sync(){this.valid=this.$refs.report.checkValidity()},get days(){if(!this.start||!this.end)return null;const a=new Date(this.start+'T00:00:00'),b=new Date(this.end+'T00:00:00');return b<a?null:Math.round((b-a)/86400000)+1}}" x-init="$nextTick(()=>sync())" x-ref="report" @input="sync()" @change="sync()" @sidang-ta-file-changed.window="sync()">
                        @csrf
                        <div><h4 class="font-semibold text-slate-900">{{ $application->company_name }}</h4><p class="text-sm text-slate-500">Ketua: {{ $application->student_name }} Â· {{ $application->company_address }}</p></div>
                        <div class="grid gap-4 sm:grid-cols-3"><label class="text-sm">Tanggal mulai <span class="text-rose-700">*</span><input required type="date" name="actual_start" x-model="start" @change="$refs.actualEnd.min=$event.target.value; sync()" class="mt-1 w-full rounded-lg border-slate-300">@error('actual_start')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm">Tanggal selesai <span class="text-rose-700">*</span><input required x-ref="actualEnd" type="date" name="actual_end" x-model="end" class="mt-1 w-full rounded-lg border-slate-300">@error('actual_end')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm">Tanggal presentasi <span class="text-rose-700">*</span><input required type="date" name="presentation_date" class="mt-1 w-full rounded-lg border-slate-300">@error('presentation_date')<span class="mt-1 block text-xs text-rose-700">{{ $message }}</span>@enderror</label></div>
                        <p class="text-sm text-slate-600">Total durasi: <strong x-text="days===null?'Pilih rentang tanggal':`${days} hari`"></strong></p>
                        <section class="space-y-4"><div><h5 class="font-semibold text-slate-900">Dokumen Pelaporan</h5><p class="text-sm text-slate-500">Seret berkas ke kotak atau klik untuk memilih. Semua dokumen bertanda * wajib diunggah.</p></div><div class="grid gap-4 sm:grid-cols-2">
                            @foreach(['acceptance_letter'=>'Surat Penerimaan KP','completion_letter'=>'Surat Keterangan Selesai KP','presentation_minutes'=>'Berita Acara Presentasi','final_report'=>'Laporan Akhir KP lengkap','academic_logbook'=>'Logbook Pembimbing Akademik','field_logbook'=>'Logbook Pembimbing Lapangan'] as $key=>$label)
                                @php($uploadError = $errors->has('documents.'.$key))
                                <div class="rounded-xl border border-slate-200 p-4" x-data="sidangTaUpload(@js(['serverError' => $uploadError, 'maxSizeMb' => 20, 'accept' => 'application/pdf,.pdf', 'allowedExtensions' => ['pdf'], 'allowedMimeTypes' => ['application/pdf'], 'formatLabel' => 'PDF']))"><label class="block text-sm font-semibold text-slate-800">{{ $label }} <span class="text-rose-700">*</span></label><div class="relative mt-2 rounded-xl border-2 border-dashed p-4 transition-colors focus-within:ring-2 focus-within:ring-rose-500" :class="hasError() ? 'border-rose-500 bg-rose-50' : (dragDepth ? 'border-rose-500 bg-rose-50' : 'border-slate-300 bg-slate-50 hover:border-rose-400')" @dragenter.prevent.stop="enter()" @dragover.prevent.stop @dragleave.prevent.stop="leaveDrop()" @drop.prevent.stop="drop($event)"><input x-ref="file" type="file" required name="documents[{{ $key }}]" :accept="accept" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" aria-label="{{ $label }} PDF" @change="picked()"><div class="pointer-events-none py-2 text-center"><p class="text-sm font-medium text-slate-700">Klik atau seret file ke sini</p><p class="mt-1 text-xs text-slate-500">PDF Â· Maksimal 20 MB</p></div></div><div x-show="fileName" x-cloak class="mt-2 rounded-lg bg-amber-50 p-3"><p class="break-words text-sm font-medium text-slate-800" x-text="fileName"></p><p class="text-xs text-slate-500" x-text="fileSize"></p><button type="button" class="mt-2 text-xs font-semibold text-rose-700 underline" @click="clear()">Batalkan pilihan</button></div><p role="status" aria-live="polite" class="mt-1 text-xs text-rose-700" x-show="hasError()"><span x-show="localError" x-text="localError"></span><span x-show="!localError">{{ $errors->first('documents.'.$key) }}</span></p></div>
                            @endforeach
                            @php($uploadError = $errors->has('documents.openlib_capture'))
                            <div class="rounded-xl border border-slate-200 p-4" x-data="sidangTaUpload(@js(['serverError' => $uploadError, 'maxSizeMb' => 10, 'accept' => 'image/jpeg,image/png,.jpg,.jpeg,.png', 'allowedExtensions' => ['jpg', 'jpeg', 'png'], 'allowedMimeTypes' => ['image/jpeg', 'image/png'], 'formatLabel' => 'JPG atau PNG']))"><label class="block text-sm font-semibold text-slate-800">Capture bukti unggah Openlib <span class="text-rose-700">*</span></label><div class="relative mt-2 rounded-xl border-2 border-dashed p-4 transition-colors focus-within:ring-2 focus-within:ring-rose-500" :class="hasError() ? 'border-rose-500 bg-rose-50' : (dragDepth ? 'border-rose-500 bg-rose-50' : 'border-slate-300 bg-slate-50 hover:border-rose-400')" @dragenter.prevent.stop="enter()" @dragover.prevent.stop @dragleave.prevent.stop="leaveDrop()" @drop.prevent.stop="drop($event)"><input x-ref="file" type="file" required name="documents[openlib_capture]" :accept="accept" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" aria-label="Capture bukti unggah Openlib JPG atau PNG" @change="picked()"><div class="pointer-events-none py-2 text-center"><p class="text-sm font-medium text-slate-700">Klik atau seret gambar ke sini</p><p class="mt-1 text-xs text-slate-500">JPG atau PNG Â· Maksimal 10 MB</p></div></div><div x-show="fileName" x-cloak class="mt-2 rounded-lg bg-amber-50 p-3"><p class="break-words text-sm font-medium text-slate-800" x-text="fileName"></p><p class="text-xs text-slate-500" x-text="fileSize"></p><button type="button" class="mt-2 text-xs font-semibold text-rose-700 underline" @click="clear()">Batalkan pilihan</button></div><p role="status" aria-live="polite" class="mt-1 text-xs text-rose-700" x-show="hasError()"><span x-show="localError" x-text="localError"></span><span x-show="!localError">{{ $errors->first('documents.openlib_capture') }}</span></p></div>
                        </div></section>
                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-4"><p class="text-xs text-slate-500"><span x-show="valid">Semua isian dan dokumen wajib sudah lengkap.</span><span x-show="!valid">Lengkapi tanggal dan pilih semua dokumen wajib untuk mengaktifkan tombol.</span></p><button type="submit" :disabled="!valid" class="rounded-lg bg-rose-700 px-5 py-2.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Kirim Pelaporan KP</button></div>
                    </form>
                @empty
                    <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">Belum ada pelaporan yang perlu dikirim. Lihat status laporan pada Riwayat KP.</p>
                @endforelse
            </section>
        @endif
    </div>
</x-app-layout>
