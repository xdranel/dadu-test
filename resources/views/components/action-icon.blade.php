@props(['name' => 'eye'])

<svg aria-hidden="true" {{ $attributes->class(['h-4 w-4 shrink-0']) }} viewBox="0 0 24 24" fill="none"
     stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
    @switch($name)
        @case('edit')
            <path d="M13.5 6.5l4 4M4 20l4.5-1 12-12a2.8 2.8 0 0 0-4-4l-12 12L4 20z"/>
            @break
        @case('history')
            <path d="M3 12a9 9 0 1 1 2.6 6.4M3 8v4h4m5-5v5l3 2"/>
            @break
        @case('check')
            <path d="m5 12 4 4L19 6"/>
            @break
        @case('x')
            <path d="m6 6 12 12M18 6 6 18"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('arrow-right')
            <path d="M5 12h14m-6-6 6 6-6 6"/>
            @break
        @case('back')
            <path d="M19 12H5m6-6-6 6 6 6"/>
            @break
        @case('search')
            <circle cx="10.5" cy="10.5" r="6.5"/>
            <path d="m16 16 4 4"/>
            @break
        @case('upload')
            <path d="M12 16V4m-5 5 5-5 5 5M5 16v4h14v-4"/>
            @break
        @case('download')
            <path d="M12 4v12m-5-5 5 5 5-5M5 17v3h14v-3"/>
            @break
        @case('reset')
            <path d="M4 10a8 8 0 1 1 2 8M4 5v5h5"/>
            @break
        @case('send')
            <path d="m22 2-7 20-4-9-9-4 20-7ZM22 2 11 13"/>
            @break
        @default
            <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7z"/>
            <circle cx="12" cy="12" r="3"/>
    @endswitch
</svg>
