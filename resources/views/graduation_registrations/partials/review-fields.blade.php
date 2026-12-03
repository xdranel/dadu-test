<dl class="grid gap-x-6 gap-y-5 text-sm sm:grid-cols-2">
    @foreach($requirements::fields($step, $expanded) as $field => [$title, $type])
        @continue(!$requirements::visible($field, $payload))
        @php
            $value = $payload[$field] ?? null;
            $optionKey = is_bool($value) ? (int) $value : (string) $value;
            $label = $requirements::options($type, $expanded, $payload['honors_predicate'] ?? null, $current)[$optionKey] ?? $value ?? '—';
        @endphp
        <div class="min-w-0">
            <dt class="text-xs text-slate-500">{{ $title }}</dt>
            <dd class="mt-1 break-words font-semibold text-slate-800">{{ $label }}</dd>
        </div>
    @endforeach
</dl>
