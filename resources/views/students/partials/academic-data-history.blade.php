<details id="{{ $historyId }}" class="group mt-4 rounded-xl border border-slate-200 bg-slate-50"
         @if(request()->has($entries->getPageName())) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-800 [&::-webkit-details-marker]:hidden">
        {{ $historyTitle }}
        <svg aria-hidden="true" class="h-4 w-4 shrink-0 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7"/>
        </svg>
    </summary>
    <div class="border-t border-slate-200 px-4 py-3">
        <ul class="divide-y divide-slate-200">
            @forelse($entries as $entry)
                <li class="space-y-1 py-2">
                    <p class="whitespace-pre-wrap break-words text-sm text-slate-800">{{ $showNote ? $entry->note : $entry->paymentConfirmationLabel() }}</p>
                    <p class="flex flex-wrap gap-x-2 text-xs text-slate-600">
                        @if($entry->created_at)
                            <time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->locale('id')->translatedFormat('d M Y H:i') }}</time>
                        @else
                            <span>Waktu tidak tercatat</span>
                        @endif
                        <span>· {{ $entry->actor?->name ?? 'Petugas tidak tercatat' }}</span>
                    </p>
                </li>
            @empty
                <li class="py-2 text-sm text-slate-600">{{ $emptyMessage }}</li>
            @endforelse
        </ul>
        {{ $entries->links() }}
    </div>
</details>
