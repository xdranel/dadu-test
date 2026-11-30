<x-app-layout>
    <x-slot name="header">Form Pendaftaran Yudisium</x-slot>

    <div class="mx-auto max-w-7xl space-y-5">
        @include('graduation_registrations.partials.modern-progress', ['draft' => null, 'step' => 1, 'maxStep' => 1])

        <div class="grid items-start gap-6 xl:grid-cols-12">
            <div class="min-w-0 space-y-5 xl:col-span-8">
                @include('graduation_registrations.partials.modern-errors')

                <section class="campus-card p-5 sm:p-6">
                    <h1 class="text-lg font-bold text-slate-800">Data dasar</h1>

                    <form method="POST" action="{{ route('graduation-drafts.store') }}" class="mt-5 space-y-5">
                        @csrf
                        <div>
                            <label class="campus-label" for="graduation-period">Periode Yudisium <span class="text-red-600">*</span></label>
                            <select id="graduation-period" class="campus-select mt-1 w-full @error('graduation_period_id') !border-rose-500 @enderror"
                                    name="graduation_period_id" required
                                    @error('graduation_period_id') aria-invalid="true" aria-describedby="error-graduation_period_id" @enderror>
                                <option value="">Pilih periode</option>
                                @foreach($periods as $period)
                                    <option value="{{ $period->id }}" @selected((string) old('graduation_period_id') === (string) $period->id)>
                                        {{ $period->name }}
                                    </option>
                                @endforeach
                            </select>
                            @include('sidang_ta_registrations.partials.wizard-error', ['field' => 'graduation_period_id'])
                            @if($periods->isEmpty())
                                <p class="mt-2 text-sm text-slate-600">Belum ada periode pendaftaran yang terbuka.</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                            <a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali</a>
                            <button class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50" type="submit" @disabled($periods->isEmpty())>
                                Buat draft &amp; isi data dasar
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <div class="min-w-0 xl:col-span-4">
                @include('graduation_registrations.partials.modern-academic')
            </div>
        </div>
    </div>
</x-app-layout>
