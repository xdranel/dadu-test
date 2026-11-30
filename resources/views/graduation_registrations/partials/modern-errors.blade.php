@if($errors->any())
<div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800"><p class="font-semibold">Periksa kembali data berikut:</p><ul class="mt-2 list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@foreach(['success','info','error','warning'] as $flash) @if(session($flash))<p role="status" class="rounded-xl bg-slate-100 p-4">{{ session($flash) }}</p>@endif @endforeach
