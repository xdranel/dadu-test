@php
    $predicateFields = $requirements::fields(3, $expanded);
    $predicateFields += array_intersect_key($requirements::fields(3), ['scholar_url' => true]);
    $oldPredicateForm = old('_review_form') === 'predicate';
    $predicateValues = [];
    foreach ($predicateFields as $key => [$label, $type]) {
        $value = $oldPredicateForm ? old($key, $payload[$key] ?? null) : ($payload[$key] ?? null);
        $predicateValues[$key] = is_bool($value) ? (string) (int) $value : (is_scalar($value) ? (string) $value : '');
    }
    $predicateValues['honors_predicate'] = $predicateValues['honors_predicate'] ?: 'none';
@endphp
<details class="rounded-xl border border-slate-200 bg-slate-50 p-4" @if($oldPredicateForm) open @endif>
    <summary class="cursor-pointer text-sm font-semibold text-slate-800">Ubah data predikat kelulusan</summary>
    <form method="POST" action="{{ route('admin.graduation-registrations.predicate', $registration) }}"
          x-data="graduationWizard(@js($predicateValues), @js($expanded), @js($current))" class="mt-4 space-y-4">
        @csrf
        <input type="hidden" name="_review_form" value="predicate">
        <input type="hidden" name="version" value="{{ $registration->lock_version }}">
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach($predicateFields as $field => [$label, $type])
                @php
                    $visible = $requirements::visible($field, $predicateValues);
                    $options = $requirements::options($type, $expanded, null, $current);
                    $inputType = match ($type) {
                        'date', 'number', 'url' => $type,
                        'scholar_url' => 'url',
                        default => 'text',
                    };
                @endphp
                <label class="campus-label min-w-0" x-show="visible(@js($field))" @if(!$visible) style="display: none" @endif>
                    {{ $label }}
                    @if($options)
                        <select class="campus-select mt-1" name="{{ $field }}" x-model="values.{{ $field }}"
                                :disabled="!visible(@js($field))" @disabled(!$visible)
                                @if($field === 'honors_predicate') x-on:change="$nextTick(() => resetCriterion())" @endif>
                            @unless($field === 'honors_predicate')<option value="">Pilih</option>@endunless
                            @foreach($options as $value => $option)
                                <option value="{{ $value }}" @selected($predicateValues[$field] === (string) $value)
                                        @if($field === 'predicate_criteria')
                                            :hidden="!criterionAllowed(@js($value))" :disabled="!criterionAllowed(@js($value))"
                                        @elseif($field === 'journal_index')
                                            :hidden="!journalIndexAllowed(@js($value))" :disabled="!journalIndexAllowed(@js($value))"
                                        @endif>{{ $option }}</option>
                            @endforeach
                        </select>
                    @else
                        <input class="campus-input mt-1" type="{{ $inputType }}" name="{{ $field }}"
                               value="{{ $predicateValues[$field] }}" x-model="values.{{ $field }}"
                               :disabled="!visible(@js($field))" @disabled(!$visible)
                               @if($field === 'conference_edition') min="2" max="9999" step="1" @endif
                               @if($inputType === 'date') max="{{ today()->toDateString() }}" @endif>
                    @endif
                </label>
            @endforeach
        </div>
        <button class="btn btn-secondary">Simpan koreksi predikat</button>
    </form>
</details>
