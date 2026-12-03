@php
    $steps = [1 => 'Data Dasar', 2 => 'Kelengkapan Dokumen', 3 => 'Predikat Kelulusan'];
@endphp

<section class="campus-card overflow-hidden" aria-label="Progres pendaftaran">
    <nav aria-label="Tahap pendaftaran" data-progress-scroll class="overflow-x-auto p-4 sm:p-5">
        <ol class="flex min-w-max items-stretch gap-2">
            @foreach($steps as $number => $title)
                @php
                    $reachable = $number <= $maxStep;
                    $state = $number === $step ? 'current' : ($number < $step
                        ? 'complete' : ($reachable ? 'available' : 'locked'));
                    $tone = match ($state) {
                        'current' => 'border-[#DA2D3B] bg-[#DA2D3B] text-white',
                        'complete' => 'border-rose-200 bg-rose-50 text-rose-800',
                        'available' => 'border-slate-200 bg-white text-slate-700',
                        default => 'border-slate-200 bg-slate-100 text-slate-400',
                    };
                @endphp
                <li class="flex items-center gap-2">
                    @if($draft && $reachable)
                        <a data-step="{{ $number }}" data-state="{{ $state }}"
                           href="{{ route('graduation-drafts.edit', ['draft' => $draft, 'step' => $number]) }}"
                           x-on:click="if (dirty && !window.confirm('Perubahan belum disimpan. Pindah tahap?')) $event.preventDefault()"
                           @if($number === $step) aria-current="step" @endif
                           class="block w-40 rounded-xl border px-3 py-3 focus:outline-none focus:ring-2 focus:ring-rose-500 focus:ring-offset-2 {{ $tone }}">
                            <span class="text-sm font-bold">
                                Tahap {{ $number }}
                            </span>
                            <span class="mt-1 block whitespace-normal text-xs leading-relaxed">
                                {{ $title }}
                            </span>
                        </a>
                    @else
                        <span data-step="{{ $number }}" data-state="{{ $state }}"
                              @if($number === $step) aria-current="step" @else aria-disabled="true" @endif
                              class="block w-40 rounded-xl border px-3 py-3 {{ $tone }}">
                            <span class="text-sm font-bold">
                                Tahap {{ $number }}
                            </span>
                            <span class="mt-1 block whitespace-normal text-xs leading-relaxed">
                                {{ $title }}
                            </span>
                        </span>
                    @endif
                    @if($number < count($steps))
                        <span data-chevron="{{ $number }}" aria-hidden="true"
                              class="px-1 text-xl font-bold {{ $number <= $step ? 'text-[#DA2D3B]' : 'text-slate-300' }}">&raquo;</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
    <div data-save-status
         class="space-y-1 border-t border-slate-100 bg-slate-50 px-4 py-3 text-xs leading-relaxed sm:px-5">
        <p class="font-medium text-slate-700">
            {{ $draft ? 'Terakhir disimpan '.$draft->updated_at->format('d/m/Y H:i').'.' : 'Belum ada data yang disimpan.' }}
        </p>
        @if($draft)
            <p class="text-slate-500">Tekan Simpan agar data dan file dapat dilanjutkan setelah halaman ditutup.</p>
            <p role="status" aria-live="polite" class="font-medium text-amber-800"
               x-text="busy ? 'Sedang menyimpan…' : (dirty ? 'Ada perubahan yang belum disimpan.' : '')"></p>
        @endif
    </div>
</section>
