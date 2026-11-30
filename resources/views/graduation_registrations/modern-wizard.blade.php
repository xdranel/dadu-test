<x-app-layout><x-slot name="header">Form Pendaftaran Yudisium</x-slot>
@php
    $requirements=\App\Support\GraduationRequirements::class;
    $values=$payload; foreach($requirements::payloadKeys() as $key) if(old($key)!==null) $values[$key]=old($key);
    foreach(['title_accurate','diploma_biodata_accurate','is_published'] as $key) if(array_key_exists($key,$values)) $values[$key]=$values[$key] === null ? '' : ($requirements::boolean($values[$key]) ? '1' : '0');
    $values['honors_predicate']=$values['honors_predicate'] ?? 'none';
    $generalSlot=[1=>'student_data',2=>'thesis_documents',3=>'honors'][$step];
@endphp
<div class="grid items-start gap-5 xl:grid-cols-3"><main class="space-y-4 xl:col-span-2">
@include('graduation_registrations.partials.modern-errors')
<nav class="campus-card flex flex-wrap gap-3 p-4" aria-label="Tahapan">@foreach([1=>'Data dasar',2=>'Kelengkapan dokumen',3=>'Predikat kelulusan'] as $n=>$label)<a class="text-sm {{ $n === $step ? 'font-bold text-red-700' : 'text-slate-600' }}" href="{{ route('graduation-drafts.edit',[$draft,'step'=>$n]) }}">{{ $n }}. {{ $label }}</a>@endforeach</nav>
<section class="campus-card space-y-5 p-5" x-data="graduationWizard(@js($values))">
    <h1 class="text-xl font-bold">Tahap {{ $step }} · {{ [1=>'Data dasar',2=>'Kelengkapan dokumen',3=>'Persyaratan Cumlaude / Summa-Cumlaude'][$step] }}</h1>
    @if($draft->source_registration_id)<p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Mode revisi: unggah ulang dokumen yang diminta perbaikan. Data dan berkas lain tetap tersimpan.</p>@endif
    @include('graduation_registrations.partials.form-guides',['slot'=>$generalSlot])
    @if($step === 1)<dl class="grid gap-3 rounded-lg bg-slate-50 p-4 text-sm md:grid-cols-2">@foreach(['Nama'=>$student->name,'NIM'=>$student->student_number,'Prodi'=>$student->study_program,'Semester'=>$student->active_semester,'Email kampus'=>$student->email] as $label=>$value)<div><dt class="text-slate-500">{{ $label }}</dt><dd>{{ $value ?? '-' }}</dd></div>@endforeach</dl>
    <div class="rounded-lg border p-4"><h2 class="font-semibold">Judul TA pada transkrip</h2><p class="mt-2">{{ $admission['snapshot']['thesis_title_id'] ?? '-' }}</p><p class="text-sm text-slate-500">{{ $admission['snapshot']['thesis_title_en'] ?? '-' }}</p>@include('graduation_registrations.partials.form-guides',['slot'=>'title_confirmation'])</div>@endif
    @if($step === 2) @include('sidang_ta_registrations.partials.language-history',['history'=>$admission['language']['history'] ?? []]) @endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('graduation-drafts.save-step',[$draft,$step]) }}" class="space-y-5">@csrf @method('PUT')<input name="version" type="hidden" value="{{ $draft->version }}">
        @foreach($requirements::fields($step) as $key=>[$label,$type])
        @php($mutable=in_array($key,$mutableFields,true))
        <div x-show="visible(@js($key))" @if(!$requirements::visible($key,$values)) style="display:none" @endif>
            <label for="yud-{{ $key }}" class="mb-1 block text-sm font-semibold">{{ $label }} <span class="text-red-600">*</span></label>
            @if($requirements::options($type))<select id="yud-{{ $key }}" name="{{ $key }}" class="form-select w-full" x-model="values.{{ $key }}" :disabled="!visible(@js($key)) || {{ $mutable ? 'false' : 'true' }}"><option value="">Pilih</option>@foreach($requirements::options($type) as $value=>$option)<option value="{{ $value }}" @selected((string)($values[$key] ?? '') === (string)$value)>{{ $option }}</option>@endforeach</select>
            @else<input id="yud-{{ $key }}" name="{{ $key }}" class="form-input w-full" type="{{ $type }}" value="{{ $values[$key] ?? '' }}" x-model="values.{{ $key }}" :disabled="!visible(@js($key)) || {{ $mutable ? 'false' : 'true' }}"
                @if($type === 'tel') inputmode="numeric" pattern="{{ \App\Support\SidangTaDocumentRequirements::WHATSAPP_PATTERN }}" placeholder="08… atau 628…" x-on:input="values.{{ $key }}=$event.target.value.replace(/[^0-9]/g,'')" @endif
                @if($type === 'number') min="{{ $key === 'conference_edition' ? 2 : 0 }}" max="{{ $key === 'conference_edition' ? 9999 : 100 }}" step="{{ $key === 'conference_edition' ? 1 : '0.01' }}" @endif
                @if($type === 'date') max="{{ today()->toDateString() }}" @endif>
            @endif
            @error($key)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
            @if($type === 'tel')<p class="mt-1 text-xs text-slate-500">Gunakan nomor Indonesia diawali 08 atau 628.</p>@endif
        </div>
        @endforeach
        @foreach($requirements::allDocumentLabels() as $type=>$label) @if($requirements::documentStep($type) === $step)
            @php($document=$draft->documents->firstWhere('document_type',$type))
            @php($editable=in_array($type,$editableTypes,true) || !$draft->source_registration_id || !$draft->sourceRegistration->documents->contains('document_type',$type))
            <div class="rounded-xl border border-slate-200 p-4" x-show="documentVisible(@js($type), @js(($admission['eprt']['mode'] ?? '') === 'waiver'))" @if(!array_key_exists($type,$requirements::documentTypes($values,$admission))) style="display:none" @endif>
                <label for="yud-doc-{{ $type }}" class="block text-sm font-semibold">{{ $label }} <span class="text-red-600">*</span></label>
                @if($document)<a class="mt-2 block break-words text-sm text-red-700 underline" target="_blank" rel="noopener" href="{{ route('graduation-draft-documents.preview',$document) }}">{{ $document->file_name }}</a>@endif
                @if($editable)<input id="yud-doc-{{ $type }}" type="file" name="documents[{{ $type }}]" accept="{{ $type === 'conference_presentation_evidence' ? '.pdf,.jpg,.jpeg,.png' : 'application/pdf' }}" class="mt-3 block w-full text-sm" :disabled="!documentVisible(@js($type), @js(($admission['eprt']['mode'] ?? '') === 'waiver'))"><p class="mt-1 text-xs text-slate-500">{{ $type === 'conference_presentation_evidence' ? 'PDF, JPG atau PNG' : 'PDF' }}, maksimal 10 MB.</p>@else<p class="mt-2 text-sm text-emerald-700">Berkas tersimpan; tidak diminta perbaikan.</p>@endif
                @if($document?->sourceDocument?->notes)<p class="mt-2 text-sm text-rose-700">{{ $document->sourceDocument->notes }}</p>@endif
                @error('documents.'.$type)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                @include('graduation_registrations.partials.form-guides',['slot'=>$type])
            </div>
        @endif @endforeach
        <div class="flex flex-wrap gap-3"><button class="btn btn-secondary" name="save" value="1" formnovalidate>Simpan draft</button>@if($step < 3)<button class="btn btn-primary" name="next" value="1">Simpan &amp; lanjut</button>@endif<a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali ke pendaftaran</a></div>
    </form>
    @if($step === 3)<form method="POST" action="{{ route('graduation-drafts.review.prepare',$draft) }}">@csrf<input type="hidden" name="version" value="{{ $draft->version }}"><p class="mb-2 text-xs text-slate-500">Simpan perubahan sebelum meninjau pengajuan.</p><button class="btn btn-primary">Tinjau pengajuan tersimpan</button></form>@endif
<form method="POST" action="{{ route('graduation-drafts.destroy',$draft) }}">@csrf @method('DELETE')<input name="version" type="hidden" value="{{ $draft->version }}"><button class="btn btn-secondary">{{ $draft->source_registration_id ? 'Hapus draft revisi' : 'Hapus draft' }}</button></form>
</section></main>@include('graduation_registrations.partials.modern-academic')</div></x-app-layout>
