<x-app-layout>
    <x-slot name="header">Form Pendaftaran Yudisium</x-slot>

    @php
        $requirements = \App\Support\GraduationRequirements::class;
        $values = $payload;
        foreach ($requirements::payloadKeys() as $key) {
            if (old($key) !== null) {
                $values[$key] = old($key);
            }
        }
        foreach (['title_accurate', 'diploma_biodata_accurate', 'is_published'] as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = $values[$key] === null ? '' : ($requirements::boolean($values[$key]) ? '1' : '0');
            }
        }
        $values['honors_predicate'] ??= 'none';
        $generalSlot = [1 => 'student_data', 2 => 'thesis_documents', 3 => 'honors'][$step];
        $steps = [1 => 'Data Dasar', 2 => 'Kelengkapan Dokumen', 3 => 'Predikat Kelulusan'];
        $waiver = ($admission['eprt']['mode'] ?? '') === 'waiver';
    @endphp

    <div class="grid items-start gap-5 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            @include('graduation_registrations.partials.modern-errors')

            <nav class="campus-card overflow-hidden" aria-label="Tahapan pendaftaran">
                <ol class="grid divide-y divide-slate-100 sm:grid-cols-3 sm:divide-x sm:divide-y-0">
                    @foreach($steps as $number => $label)
                        <li>
                            <a @if($number === $step) aria-current="step" @endif
                               class="flex h-full items-center gap-3 px-4 py-3 text-sm font-semibold {{ $number === $step ? 'bg-rose-50 text-rose-800' : 'text-slate-700 hover:bg-slate-50' }}"
                               href="{{ route('graduation-drafts.edit', [$draft, 'step' => $number]) }}">
                                <span aria-hidden="true" class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-xs {{ $number === $step ? 'bg-rose-700 text-white' : 'bg-slate-100 text-slate-700' }}">{{ $number }}</span>
                                {{ $label }}
                            </a>
                        </li>
                    @endforeach
                </ol>
            </nav>

            <section class="campus-card space-y-5 p-5 sm:p-6" x-data="graduationWizard(@js($values))">
                <header class="border-b border-slate-100 pb-4">
                    <h1 class="text-lg font-bold text-slate-800">{{ $steps[$step] }}</h1>
                    <p class="mt-1 text-sm text-slate-600">{{ $draft->period?->name }}</p>
                </header>
                @if($draft->source_registration_id)
                    <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Unggah ulang dokumen yang diminta perbaikan.</p>
                @endif
                @include('graduation_registrations.partials.form-guides', ['slot' => $generalSlot])

                @if($step === 1)
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <h2 class="text-sm font-semibold text-slate-800">Judul TA pada transkrip</h2>
                        <p class="mt-2 break-words text-sm text-slate-700">{{ $admission['snapshot']['thesis_title_id'] ?? '—' }}</p>
                        <p class="mt-1 break-words text-sm text-slate-600">{{ $admission['snapshot']['thesis_title_en'] ?? '—' }}</p>
                        @include('graduation_registrations.partials.form-guides', ['slot' => 'title_confirmation'])
                    </div>
                @endif
                @if($step === 2)
                    @include('sidang_ta_registrations.partials.language-history', ['history' => $admission['language']['history'] ?? []])
                @endif

                <form method="POST" enctype="multipart/form-data" action="{{ route('graduation-drafts.save-step', [$draft, $step]) }}" class="space-y-5">
                    @csrf
                    @method('PUT')
                    <input name="version" type="hidden" value="{{ $draft->version }}">

                    @foreach($requirements::fields($step) as $key => [$label, $type])
                        @php
                            $mutable = in_array($key, $mutableFields, true);
                        @endphp
                        <div x-show="visible(@js($key))" @if(!$requirements::visible($key, $values)) style="display: none" @endif>
                            <label for="yud-{{ $key }}" class="campus-label">{{ $label }} <span class="text-red-600">*</span></label>
                            @if($requirements::options($type))
                                <select id="yud-{{ $key }}" name="{{ $key }}"
                                        class="campus-select w-full @error($key) !border-rose-500 @enderror"
                                        x-model="values.{{ $key }}" :disabled="!visible(@js($key)) || {{ $mutable ? 'false' : 'true' }}"
                                        @disabled(!$mutable)
                                        @error($key) aria-invalid="true" aria-describedby="error-{{ $key }}" @enderror>
                                    <option value="">Pilih</option>
                                    @foreach($requirements::options($type) as $value => $option)
                                        <option value="{{ $value }}" @selected((string) ($values[$key] ?? '') === (string) $value)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input id="yud-{{ $key }}" name="{{ $key }}" type="{{ $type }}" value="{{ $values[$key] ?? '' }}"
                                       class="campus-input w-full @error($key) !border-rose-500 @enderror"
                                       x-model="values.{{ $key }}" :disabled="!visible(@js($key)) || {{ $mutable ? 'false' : 'true' }}"
                                       @disabled(!$mutable)
                                       @error($key) aria-invalid="true" aria-describedby="error-{{ $key }}" @enderror
                                       @if($type === 'tel') inputmode="numeric" pattern="{{ \App\Support\SidangTaDocumentRequirements::WHATSAPP_PATTERN }}" placeholder="08… atau 628…" x-on:input="values.{{ $key }} = $event.target.value.replace(/[^0-9]/g, '')" @endif
                                       @if($type === 'number') min="{{ $key === 'conference_edition' ? 2 : 0 }}" max="{{ $key === 'conference_edition' ? 9999 : 100 }}" step="{{ $key === 'conference_edition' ? 1 : '0.01' }}" @endif
                                       @if($type === 'date') max="{{ today()->toDateString() }}" @endif>
                            @endif
                            @include('sidang_ta_registrations.partials.wizard-error', ['field' => $key])
                            @if($type === 'tel')
                                <p class="mt-1 text-xs text-slate-600">Gunakan nomor Indonesia diawali 08 atau 628.</p>
                            @endif
                        </div>
                    @endforeach

                    @foreach($requirements::allDocumentLabels() as $type => $label)
                        @continue($requirements::documentStep($type) !== $step)
                        @php
                            $document = $draft->documents->firstWhere('document_type', $type);
                            $editable = in_array($type, $editableTypes, true) || !$draft->source_registration_id
                                || !$draft->sourceRegistration->documents->contains('document_type', $type);
                            $acceptsImage = $type === 'conference_presentation_evidence';
                        @endphp
                        <div class="rounded-xl border p-4 {{ $errors->has('documents.'.$type) ? 'border-rose-400 bg-rose-50/50' : 'border-slate-200' }}"
                             x-show="documentVisible(@js($type), @js($waiver))"
                             @if(!array_key_exists($type, $requirements::documentTypes($values, $admission))) style="display: none" @endif>
                            @if($editable)
                                <label for="yud-doc-{{ $type }}" class="campus-label">{{ $label }} <span class="text-red-600">*</span></label>
                            @else
                                <h2 class="text-sm font-semibold text-slate-800">{{ $label }}</h2>
                            @endif
                            @if($document)
                                <div class="my-2 flex flex-wrap items-center justify-between gap-2">
                                    <p class="min-w-0 break-all text-sm text-slate-600">{{ $document->file_name }}</p>
                                    @can('graduation_registration_read')
                                        <a class="btn btn-secondary !text-xs" data-document-preview
                                           href="{{ route('graduation-draft-documents.preview', $document) }}"
                                           data-preview-url="{{ route('graduation-draft-documents.preview', $document) }}"
                                           data-download-url="{{ route('graduation-draft-documents.download', $document) }}"
                                           data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
                                           target="_blank" rel="noopener" aria-haspopup="dialog" aria-label="Lihat {{ $label }}"
                                           x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)">Lihat berkas</a>
                                    @endcan
                                </div>
                            @endif
                            @if($editable)
                                <input id="yud-doc-{{ $type }}" type="file" name="documents[{{ $type }}]"
                                       accept="{{ $acceptsImage ? '.pdf,.jpg,.jpeg,.png' : 'application/pdf' }}"
                                       class="campus-input !h-auto w-full"
                                       :disabled="!documentVisible(@js($type), @js($waiver))"
                                       aria-describedby="format-{{ $type }}@error('documents.'.$type) error-documents-{{ $type }}@enderror"
                                       @error('documents.'.$type) aria-invalid="true" @enderror>
                                <p id="format-{{ $type }}" class="mt-1 text-xs text-slate-600">{{ $acceptsImage ? 'PDF, JPG atau PNG' : 'PDF' }}, maksimal 10 MB.</p>
                            @else
                                <p class="mt-2 text-sm text-emerald-800">Berkas tersimpan.</p>
                            @endif
                            @if($document?->sourceDocument?->notes)
                                <p class="mt-2 whitespace-pre-line text-sm text-rose-700">{{ $document->sourceDocument->notes }}</p>
                            @endif
                            @include('sidang_ta_registrations.partials.wizard-error', ['field' => 'documents.'.$type])
                            @include('graduation_registrations.partials.form-guides', ['slot' => $type])
                        </div>
                    @endforeach

                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                        <a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali ke pendaftaran</a>
                        <div class="flex flex-wrap gap-3">
                            <button class="btn btn-secondary" name="save" value="1" type="submit" formnovalidate>Simpan draft</button>
                            @if($step < 3)
                                <button class="btn btn-primary" name="next" value="1" type="submit">Simpan &amp; lanjut</button>
                            @endif
                        </div>
                    </div>
                </form>
            </section>

            @if($step === 3)
                <form method="POST" action="{{ route('graduation-drafts.review.prepare', $draft) }}" class="campus-card space-y-3 p-5">
                    @csrf
                    <input type="hidden" name="version" value="{{ $draft->version }}">
                    <p class="text-sm text-slate-600">Simpan perubahan sebelum meninjau pengajuan.</p>
                    <button class="btn btn-primary" type="submit">Tinjau pengajuan tersimpan</button>
                </form>
            @endif

            <form method="POST" action="{{ route('graduation-drafts.destroy', $draft) }}">
                @csrf
                @method('DELETE')
                <input name="version" type="hidden" value="{{ $draft->version }}">
                <button class="btn btn-secondary !text-rose-700" type="submit">{{ $draft->source_registration_id ? 'Hapus draft revisi' : 'Hapus draft' }}</button>
            </form>
        </div>

        @include('graduation_registrations.partials.modern-academic')
    </div>

    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
