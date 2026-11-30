<x-app-layout><x-slot name="header">Data dasar · Pendaftaran Yudisium</x-slot>
<div class="grid items-start gap-5 xl:grid-cols-3"><main class="space-y-4 xl:col-span-2">
@include('graduation_registrations.partials.modern-errors')
<section class="campus-card p-5"><h1 class="mb-4 text-xl font-bold">Data dasar</h1><p class="mb-5 text-sm text-slate-500">Pilih periode untuk menyiapkan draft. Persyaratan diperiksa kembali saat pengajuan dikirim.</p>
<form method="POST" action="{{ route('graduation-drafts.store') }}" class="space-y-4">@csrf
<label class="block text-sm font-semibold">Periode Yudisium <span class="text-red-600">*</span><select class="form-select mt-1 w-full" name="graduation_period_id" required><option value="">Pilih periode</option>@foreach($periods as $period)<option value="{{ $period->id }}" @selected((string)old('graduation_period_id') === (string)$period->id)>{{ $period->name }}</option>@endforeach</select></label>
<button class="btn btn-primary" @disabled($periods->isEmpty())>Buat draft &amp; isi data dasar</button><a class="btn btn-secondary" href="{{ route('graduation-registrations.index') }}">Kembali</a>
</form></section></main>@include('graduation_registrations.partials.modern-academic')</div></x-app-layout>
