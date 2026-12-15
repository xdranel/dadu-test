@props(['filters'])
@php
    $selectedSize = \App\Support\ReviewPagination::selection(request());
@endphp

<form method="GET" action="{{ url()->current() }}" class="flex flex-wrap items-center gap-2 border-b border-slate-100 px-4 py-3 text-sm">
    @foreach($filters as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <label class="flex items-center gap-2 text-slate-700">
        Baris per halaman
        <select name="per_page" class="campus-select !w-auto" onchange="this.form.requestSubmit()">
            @foreach(\App\Support\ReviewPagination::OPTIONS as $size)
                <option value="{{ $size }}" @selected($selectedSize === $size)>{{ $size === 'all' ? 'Semua' : $size }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button type="submit" class="btn btn-secondary">Terapkan</button></noscript>
</form>
