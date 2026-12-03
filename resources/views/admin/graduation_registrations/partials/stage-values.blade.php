<dl class="grid gap-4 text-sm sm:grid-cols-2">
    @foreach($requirements::fields($stage) as $field => [$label, $type])
        @continue(in_array($field, $plagiarismFields, true) || !$requirements::visible($field, $payload))
        @php
            $storedValue = $payload[$field] ?? null;
            $value = is_scalar($storedValue) ? $storedValue : null;
            $options = $requirements::options($type, $expanded, $payload['honors_predicate'] ?? null, $current);
        @endphp
        <div class="min-w-0">
            <dt class="text-xs text-slate-500">{{ $label }}</dt>
            <dd class="mt-1 break-words font-medium text-slate-800">
                @if(in_array($type, ['url', 'scholar_url'], true) && is_string($value) && preg_match('~^https?://~i', $value))
                    <a class="text-rose-700 underline" href="{{ $value }}" target="_blank" rel="noopener">{{ $value }}</a>
                @else
                    {{ $options[is_bool($value) ? (int) $value : (string) ($value ?? '')] ?? ($value ?: 'Belum tersedia') }}
                @endif
            </dd>
        </div>
    @endforeach
</dl>
