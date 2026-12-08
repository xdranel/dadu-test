@php($noteField = 'graduation-execution-note-'.$registration->id)
<form action="{{ route('admin.graduation-execution.note', $registration) }}" method="POST" class="space-y-2">
    @csrf
    @method('PATCH')
    <input type="hidden" name="version" value="{{ $registration->execution_version }}">
    <label for="{{ $noteField }}" @class(['campus-label', 'sr-only' => $compactNote ?? false])>
        Catatan input manual untuk {{ $registration->student_name }}
    </label>
    <textarea name="notes" id="{{ $noteField }}" maxlength="2000" rows="{{ ($compactNote ?? false) ? 2 : 4 }}"
              class="campus-input w-full resize-y">{{ $registration->execution_notes }}</textarea>
    <button type="submit" class="btn btn-secondary"><x-action-icon name="edit" /> Simpan catatan</button>
</form>
