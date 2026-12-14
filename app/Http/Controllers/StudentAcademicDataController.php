<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateStudentAcademicDataRequest;
use App\Models\Student;
use App\Models\StudentAcademicDataEdit;
use App\Services\StudentAcademicDataEditor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StudentAcademicDataController extends Controller
{
    public function edit(Request $request, Student $student, StudentAcademicDataEditor $editor)
    {
        Gate::authorize('update', $student);
        $data = $editor->prepare($student);
        $data['canViewCorrectionHistory'] = $request->user()->hasAnyRole(['admin', 'Akademik']);
        if ($data['canViewCorrectionHistory']) {
            $historyPages = $request->only(['payment_history_page', 'correction_notes_page']);
            $edits = StudentAcademicDataEdit::where('student_number', $student->student_number)
                ->with('actor:id,name')->latest('id');
            $data['paymentConfirmations'] = (clone $edits)->paymentConfirmations()
                ->simplePaginate(5, ['id', 'user_id', 'before_data', 'after_data', 'created_at'], 'payment_history_page')
                ->appends($historyPages)->fragment('riwayat-konfirmasi-wisuda');
            $data['correctionNotes'] = $edits->whereNotNull('note')->where('note', '!=', '')
                ->simplePaginate(5, ['id', 'user_id', 'note', 'created_at'], 'correction_notes_page')
                ->appends($historyPages)->fragment('riwayat-catatan-koreksi');
        }

        return response()->view('students.academic-data-edit', $data, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function update(UpdateStudentAcademicDataRequest $request, Student $student, StudentAcademicDataEditor $editor)
    {
        Gate::authorize('update', $student);
        $editor->save($student, $request->validated(), $request->user());
        return redirect()->route('students.show', ['student' => $student, 'tab' => 'yudisium'])
            ->with('success', 'Data Yudisium & Tugas Akhir berhasil diperbarui.');
    }
}
