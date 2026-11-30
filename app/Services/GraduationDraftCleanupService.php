<?php

namespace App\Services;

use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDraft;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/** Removes expired active workflow drafts without changing any final application. */
class GraduationDraftCleanupService
{
    public function cleanup(): int
    {
        $deleted = 0;
        GraduationRegistrationDraft::where('status', 'active')
            ->where(function ($query) {
                $query->where(function ($initial) {
                    $initial->whereNull('source_registration_id')
                        ->whereHas('period', fn ($period) => $period->where('close_at', '<', now()));
                })->orWhere(function ($revision) {
                    $revision->whereNotNull('source_registration_id')
                        ->whereHas('period', fn ($period) => $period->revisionExpired());
                });
            })->select(['id', 'student_number'])->chunkById(100, function ($candidates) use (&$deleted) {
                foreach ($candidates as $candidate) {
                    $removed = DB::transaction(function () use ($candidate) {
                        // Match GraduationDraftService: student -> draft -> source -> period.
                        Student::where('student_number', $candidate->student_number)->lockForUpdate()->first();
                        $draft = GraduationRegistrationDraft::whereKey($candidate->id)->lockForUpdate()->first();
                        if (! $draft || $draft->status !== 'active' || $draft->student_number !== $candidate->student_number) {
                            return false;
                        }
                        if ($draft->source_registration_id !== null) {
                            GraduationRegistration::whereKey($draft->source_registration_id)->lockForUpdate()->first();
                        }
                        $period = GraduationPeriod::whereKey($draft->graduation_period_id)->lockForUpdate()->first();
                        if (! $period) {
                            return false;
                        }
                        $expired = $draft->source_registration_id === null
                            ? ($period->close_at !== null && $period->close_at->lt(now()))
                            : $period->revisionHasExpired();
                        if (! $expired) {
                            return false;
                        }

                        // A borrowed source document is never owned by this draft.
                        $paths = $draft->documents()->whereNull('source_document_id')->get()
                            ->map(fn ($document) => [$document->storage_disk, $document->file_path])->unique()->values()->all();
                        $draft->delete();
                        DB::afterCommit(function () use ($paths) {
                            // Recheck every reference after commit, including final documents.
                            foreach ($paths as [$disk, $path]) {
                                GraduationDraftService::removeUnused($disk, $path);
                            }
                        });

                        return true;
                    }, 3);
                    if ($removed) {
                        $deleted++;
                    }
                }
            }, 'id');

        return $deleted;
    }
}
