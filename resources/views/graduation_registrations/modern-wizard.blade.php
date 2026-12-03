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
        $expanded = (bool) ($admission['expanded_requirements'] ?? false);
        $current = (bool) ($admission['current_requirements'] ?? true);
        $newDocuments = ['journal_reviewer_revision', 'journal_published_article'];
        $visibleDocuments = $requirements::documentTypes($values, $admission);
        $waiver = array_key_exists('language_waiver', $visibleDocuments);
        $thesisTitle = trim((string) ($admission['snapshot']['thesis_title_id'] ?? ''));
    @endphp

    <div class="mx-auto max-w-7xl space-y-5" x-data="{ dirty: false, busy: false }" x-on:pageshow.window="busy = false">
        @include('graduation_registrations.partials.modern-progress')

        <div class="grid items-start gap-6 xl:grid-cols-12">
            <div class="min-w-0 space-y-5 xl:col-span-8">
                @include('graduation_registrations.partials.modern-errors')

                <section class="campus-card space-y-5 p-5 sm:p-6" x-data="graduationWizard(@js($values), @js($expanded), @js($current))"
                         @if($step === 3) x-effect="resetCriterion()" @endif>
                    <header class="space-y-1.5 border-b border-slate-100 pb-4">
                        <h1 class="text-lg font-bold text-slate-900">Tahap {{ $step }} - {{ $steps[$step] }}</h1>
                        <p class="text-xs text-slate-500">Tanda * menunjukkan isian atau unggahan wajib. Draft boleh disimpan sebelum lengkap.</p>
                    </header>
                    @if($step === $maxStep && !$reviewReady)
                        <p data-step-progress role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm font-semibold text-amber-900">
                            Lengkapi tahap ini sebelum melanjutkan.
                        </p>
                    @endif
                    @if($draft->source_registration_id)
                        <p class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Unggah ulang dokumen yang diminta perbaikan.</p>
                    @endif
                    @include('graduation_registrations.partials.form-guides', ['slot' => $generalSlot])

                    @if($step === 1)
                        <div class="max-w-lg">
                            <p class="mb-1.5 text-sm font-semibold text-slate-700">Periode Yudisium</p>
                            <p class="rounded-lg bg-slate-50 p-3 text-sm font-medium text-slate-800">{{ $draft->period?->name ?? 'Belum tersedia' }}</p>
                        </div>
                    @endif
                    @if($step === 2)
                        @include('graduation_registrations.partials.eprt-evidence', ['history' => $admission['language']['history'] ?? [], 'taWaiver' => $taWaiver ?? null])
                        @include('graduation_registrations.partials.ta-biodata', ['taBiodata' => $admission['ta_biodata'] ?? [], 'registration' => null])
                    @endif

                    <form x-on:input="dirty = true" x-on:change="dirty = true" x-on:sidang-ta-file-changed="dirty = true"
                          x-on:submit="if (busy || !validateContacts($el)) $event.preventDefault(); else busy = true"
                          method="POST" novalidate enctype="multipart/form-data" action="{{ route('graduation-drafts.save-step', [$draft, $step]) }}" class="space-y-5">
                        @csrf
                        @method('PUT')
                        <input name="version" type="hidden" value="{{ $draft->version }}">

                        <div class="grid grid-cols-1 gap-x-5 gap-y-4 sm:grid-cols-2">
                            @foreach($requirements::fields($step, $expanded) as $key => [$label, $type])
                                @php
                                    $mutable = in_array($key, $mutableFields, true);
                                    $fieldVisible = $requirements::visible($key, $values);
                                    $options = $requirements::options($type, $expanded);
                                    $inputType = match ($type) {
                                        'scholar_url' => 'url',
                                        'competition_level' => 'text',
                                        default => $type,
                                    };
                                    $wide = in_array($key, ['title_accurate', 'title_update_status', 'diploma_biodata_accurate', 'scholar_url'], true);
                                @endphp
                                @if($key === 'title_accurate')
                                    <div class="sm:col-span-2 space-y-2 border-y border-slate-100 py-4">
                                        <h2 class="text-base font-bold text-slate-900">Judul TA pada transkrip</h2>
                                        <p class="break-words text-sm leading-relaxed text-slate-700">{{ in_array($thesisTitle, ['', '-', '—'], true) ? 'Belum tersedia' : $thesisTitle }}</p>
                                    </div>
                                @endif
                                <div class="min-w-0 {{ $wide ? 'sm:col-span-2' : '' }}" x-show="visible(@js($key))" @if(!$fieldVisible) style="display: none" @endif>
                                    <label for="yud-{{ $key }}" class="mb-1.5 block text-sm font-semibold text-slate-700">
                                        {{ $label }} @if($mutable)<span class="text-rose-600" aria-hidden="true">*</span>@endif
                                    </label>
                                    @if($options)
                                        <select id="yud-{{ $key }}" name="{{ $key }}"
                                                class="campus-select w-full @error($key) !border-rose-500 @enderror"
                                                x-model="values.{{ $key }}" :disabled="!visible(@js($key)) || {{ $mutable ? 'false' : 'true' }}"
                                                @disabled(!$mutable || !$fieldVisible)
                                                @error($key) aria-invalid="true" aria-describedby="error-{{ $key }}" @enderror>
                                            <option value="">Pilih</option>
                                            @foreach($options as $value => $option)
                                                <option value="{{ $value }}"
                                                        @if($key === 'predicate_criteria' && $expanded)
                                                            :hidden="!criterionAllowed(@js($value))" :disabled="!criterionAllowed(@js($value))"
                                                            @disabled(!array_key_exists($value, $requirements::criteriaLabels($values['honors_predicate'])))
                                                            @if(!array_key_exists($value, $requirements::criteriaLabels($values['honors_predicate']))) hidden @endif
                                                        @elseif($key === 'journal_index' && (string) $value === 's2')
                                                            :hidden="!journalIndexAllowed('s2')" :disabled="!journalIndexAllowed('s2')"
                                                            @if(!array_key_exists('s2', $requirements::options($type, $expanded, $values['honors_predicate'], $current))) hidden disabled @endif
                                                        @endif
                                                        @selected((string) ($values[$key] ?? '') === (string) $value)>{{ $option }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input id="yud-{{ $key }}" name="{{ $key }}" type="{{ $inputType }}" value="{{ $values[$key] ?? '' }}"
                                               class="campus-input w-full @error($key) !border-rose-500 @enderror"
                                               x-model="values.{{ $key }}" :disabled="!visible(@js($key)) || {{ $mutable ? 'false' : 'true' }}"
                                               @disabled(!$mutable || !$fieldVisible)
                                               aria-invalid="{{ $errors->has($key) ? 'true' : 'false' }}" aria-describedby="error-{{ $key }}{{ $type === 'scholar_url' ? ' scholar-url-example' : '' }}"
                                               @if($type === 'tel') inputmode="numeric" pattern="{{ \App\Support\SidangTaDocumentRequirements::WHATSAPP_PATTERN }}" minlength="8" maxlength="15" placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx" x-on:input="validateWhatsapp($event.target)" @endif
                                               @if($type === 'email') placeholder="nama@gmail.com" data-invalid-message="{{ $requirements::GMAIL_MESSAGE }}" @if(!$current) data-legacy-email="{{ $payload[$key] ?? '' }}" @endif @endif
                                               @if($type === 'number') min="{{ $key === 'conference_edition' ? 2 : 0 }}" max="{{ $key === 'conference_edition' ? 9999 : $requirements::MAX_PLAGIARISM }}" step="{{ $key === 'conference_edition' ? 1 : '0.01' }}" @endif
                                               @if($type === 'date') max="{{ today()->toDateString() }}" @endif>
                                    @endif
                                    @include('sidang_ta_registrations.partials.wizard-error', ['field' => $key])
                                    @if($type === 'scholar_url')
                                        <p id="scholar-url-example" class="mt-1 break-all text-xs text-slate-600">Contoh tautan profil {{ $requirements::SCHOLAR_EXAMPLE }}</p>
                                    @elseif($type === 'number' && $key !== 'conference_edition')
                                        <p class="mt-1 text-xs text-slate-600">Maksimal {{ $requirements::MAX_PLAGIARISM }}%.</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>

                        @if($step !== 1)
                            <div class="grid gap-4 sm:grid-cols-2">
                                @foreach($requirements::allDocumentLabels() as $type => $label)
                                    @continue($requirements::documentStep($type) !== $step)
                                    @continue($type === 'language_waiver' && !$waiver)
                                    @continue($type === 'diploma_biodata_form' && !$current)
                                    @continue(!$expanded && in_array($type, $newDocuments, true))
                                    @php
                                        $document = $draft->documents->firstWhere('document_type', $type);
                                        $editable = in_array($type, $editableTypes, true) || !$draft->source_registration_id
                                            || !$draft->sourceRegistration->documents->contains('document_type', $type);
                                        $acceptsImage = $type === 'conference_presentation_evidence';
                                        $errorKey = 'documents.'.$type;
                                        $documentVisible = array_key_exists($type, $visibleDocuments);
                                        $uploadConfig = ['serverError' => $errors->has($errorKey), 'maxSizeMb' => 10, 'acceptsImage' => $acceptsImage];
                                    @endphp
                                    <div data-upload-type="{{ $type }}" data-upload-locked="{{ $editable ? 'false' : 'true' }}"
                                         class="min-w-0 rounded-xl border border-slate-200 p-4 {{ $editable ? 'bg-white' : 'bg-slate-100' }}"
                                         x-show="documentVisible(@js($type), @js($waiver))"
                                         @if(!$documentVisible) style="display: none" @endif
                                         @if($editable) x-data="sidangTaUpload(@js($uploadConfig))" @endif>
                                        @if($editable)
                                            <label for="yud-doc-{{ $type }}" class="block text-sm font-semibold leading-relaxed text-slate-800">
                                                {{ $label }} <span class="text-rose-600" aria-hidden="true">*</span>
                                            </label>
                                        @else
                                            <h2 class="text-sm font-semibold text-slate-800">{{ $label }}</h2>
                                        @endif
                                        @include('graduation_registrations.partials.form-guides', ['slot' => $type])
                                        @if($document)
                                            <div class="mt-3 space-y-2 rounded-lg border border-emerald-200 bg-emerald-50 p-3">
                                                <p class="text-xs font-semibold text-emerald-800">Berkas tersimpan</p>
                                                <p class="break-all text-sm text-slate-800">{{ $document->file_name }}</p>
                                                <p class="text-xs text-slate-500">{{ number_format(($document->file_size ?? 0) / 1024) }} KB</p>
                                                @can('graduation_registration_read')
                                                    <a class="btn btn-secondary !text-xs" data-document-preview
                                                       href="{{ route('graduation-draft-documents.preview', $document) }}"
                                                       data-preview-url="{{ route('graduation-draft-documents.preview', $document) }}"
                                                       data-download-url="{{ route('graduation-draft-documents.download', $document) }}"
                                                       data-file-name="{{ $document->file_name }}" data-file-type="{{ $document->file_type }}"
                                                       target="_blank" rel="noopener" aria-haspopup="dialog" aria-label="Lihat {{ $label }}"
                                                       x-on:click.prevent="$dispatch('sidang-ta-preview', $el.dataset)"><x-action-icon /> Lihat berkas</a>
                                                @endcan
                                            </div>
                                        @endif
                                        @if($editable)
                                                <div class="relative mt-3 rounded-xl border-2 border-dashed p-4 transition-colors focus-within:ring-2 focus-within:ring-rose-500 focus-within:ring-offset-2"
                                                     :class="hasError() || dragDepth > 0 ? 'border-rose-500 bg-rose-50' : 'border-slate-300 bg-slate-50 hover:border-rose-400'"
                                                     @dragenter.prevent.stop="enter()" @dragover.prevent.stop @dragleave.prevent.stop="leaveDrop()" @drop.prevent.stop="drop($event)">
                                                    <input id="yud-doc-{{ $type }}" x-ref="file" type="file" name="documents[{{ $type }}]" accept="{{ $acceptsImage ? '.pdf,.jpg,.jpeg,.png' : '.pdf' }}"
                                                           class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                                                           :disabled="!documentVisible(@js($type), @js($waiver))" @disabled(!$documentVisible)
                                                           aria-describedby="format-{{ $type }} error-documents-{{ $type }}"
                                                           aria-invalid="{{ $errors->has($errorKey) ? 'true' : 'false' }}" :aria-invalid="hasError() ? 'true' : 'false'"
                                                           @change="picked()">
                                                    <div class="pointer-events-none py-3 text-center">
                                                        <svg aria-hidden="true" class="mx-auto h-7 w-7 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M12 16V4m0 0L7 9m5-5 5 5M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/>
                                                        </svg>
                                                        <p class="mt-2 text-sm font-medium text-slate-700">Klik untuk memilih atau seret file ke sini</p>
                                                        <p id="format-{{ $type }}" class="mt-1 text-xs text-slate-500">{{ $acceptsImage ? 'PDF, JPG, atau PNG' : 'PDF' }} · Maksimal 10 MB · Satu berkas</p>
                                                    </div>
                                                </div>
                                                <div x-show="fileName" x-cloak class="mt-3 space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                                    <p class="text-xs font-semibold text-amber-800">Pilihan baru · Belum disimpan</p>
                                                    <p class="break-words text-sm text-slate-800" x-text="fileName"></p>
                                                    <p class="text-xs text-slate-500" x-text="fileSize"></p>
                                                    <button type="button" class="btn btn-secondary text-xs" @click="clear()">Batalkan pilihan baru</button>
                                                </div>
                                                <p id="error-documents-{{ $type }}" role="status" aria-live="polite" class="mt-1.5 text-xs text-rose-700" x-show="hasError()">
                                                    <span x-show="localError" x-text="localError"></span>
                                                    <span x-show="!localError && !selectionChanged">{{ $errors->first($errorKey) }}</span>
                                                </p>
                                        @else
                                            <p class="mt-3 rounded-lg bg-slate-200/60 p-3 text-xs text-slate-600" data-upload-preserved>
                                                Berkas tetap digunakan. Unggah ulang tersedia untuk dokumen yang diminta diperbaiki.
                                            </p>
                                        @endif
                                        @if($document?->sourceDocument?->notes)
                                            <div class="mt-3 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
                                                <p class="font-semibold">Catatan perbaikan</p>
                                                <p class="mt-1 whitespace-pre-line">{{ $document->sourceDocument->notes }}</p>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                            <a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali ke pendaftaran</a>
                            <div class="flex flex-wrap items-center gap-2">
                                <button data-save-draft class="btn btn-secondary disabled:cursor-not-allowed disabled:opacity-50" type="submit"
                                        :disabled="busy" x-text="busy ? 'Sedang menyimpan…' : 'Simpan draft'">Simpan draft</button>
                                @if($step < $maxStep)
                                    <a data-next-step class="btn btn-primary" href="{{ route('graduation-drafts.edit', [$draft, 'step' => $step + 1]) }}"
                                       :class="{ 'pointer-events-none opacity-50': dirty || busy }" :aria-disabled="dirty || busy ? 'true' : 'false'"
                                       :tabindex="dirty || busy ? -1 : 0" x-on:click="if (dirty || busy) $event.preventDefault()">Lanjutkan</a>
                                @elseif($step < 3)
                                    <button data-next-step class="btn btn-primary cursor-not-allowed opacity-50" type="button" disabled>Lanjutkan</button>
                                @endif
                            </div>
                        </div>
                    </form>
                </section>

                @if($step === 3)
                    <form data-review-draft method="POST" action="{{ route('graduation-drafts.review.prepare', $draft) }}" class="campus-card space-y-3 p-5"
                          x-on:submit="if (dirty || busy || @js(!$reviewReady)) $event.preventDefault(); else busy = true">
                        @csrf
                        <input type="hidden" name="version" value="{{ $draft->version }}">
                        <p class="text-sm leading-relaxed text-slate-600">Draft harus tersimpan dan seluruh tahap lengkap sebelum ditinjau. Pendaftaran baru dikirim setelah konfirmasi pada halaman tinjau.</p>
                        <p id="review-readiness" class="text-xs text-slate-500">Lengkapi seluruh dokumen dan isian, lalu tekan Simpan draft untuk mengaktifkan tinjauan.</p>
                        <button data-review-submit class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50 disabled:shadow-none" type="submit"
                                aria-describedby="review-readiness" :aria-disabled="dirty || busy || @js(!$reviewReady) ? 'true' : 'false'"
                                @disabled(!$reviewReady) :disabled="dirty || busy || @js(!$reviewReady)"><x-action-icon /> Tinjau Sebelum Kirim</button>
                    </form>
                @endif
            </div>

            <div class="min-w-0 xl:col-span-4">
                @include('graduation_registrations.partials.modern-academic')
            </div>
        </div>
    </div>

    @include('sidang_ta_registrations.partials.document-preview-modal')
</x-app-layout>
