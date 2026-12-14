<?php

namespace App\Services;

use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class GraduationApplicationDeletion
{
    public function delete(User $actor, GraduationRegistration $registration): void
    {
        abort_unless($actor->can(['graduation_registration_review', 'graduation_registration_delete', 'edit-graduation-payment']), 403);
        DB::transaction(function () use ($registration) {
            Student::where('student_number', $registration->student_number)->lockForUpdate()->first();
            $drafts = GraduationRegistrationDraft::where(function ($query) use ($registration) {
                $query->where('source_registration_id', $registration->id)->orWhere('submitted_registration_id', $registration->id);
            })->orderBy('id')->lockForUpdate()->get();
            $locked = GraduationRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $locked->requirements_version === 2, 409);
            abort_if($locked->execution_version > 0, 409, 'Pengajuan sudah memiliki riwayat pelaksanaan Yudisium dan tidak dapat dihapus.');
            $paths = [];
            foreach ($drafts as $draft) {
                foreach ($draft->documents()->whereNull('source_document_id')->get() as $document) {
                    $paths[] = [$document->storage_disk, $document->file_path];
                }
            }
            foreach ($locked->documents()->lockForUpdate()->get() as $document) {
                $paths[] = [$document->storage_disk, $document->file_path];
            }
            foreach ($drafts as $draft) {
                $draft->delete();
            }
            $locked->delete();
            DB::afterCommit(function () use ($paths) {
                foreach ($paths as [$disk,$path]) {
                    GraduationDraftService::removeUnused($disk, $path);
                }
            });
        }, 3);
    }
}
