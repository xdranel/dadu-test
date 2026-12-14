<?php

namespace App\Services;

use App\Models\KerjaPraktikApplication;
use Rap2hpoutre\FastExcel\FastExcel;

class KerjaPraktikReviewExport
{
    public function download($applications)
    {
        $filename = 'review-kerja-praktik-'.now()->format('Y-m-d').'.xlsx';

        return (new FastExcel($applications))->download($filename, function (KerjaPraktikApplication $application) {
            $reviews = $application->documentReviews->keyBy('document_key');
            $documents = is_array($application->documents) ? $application->documents : [];
            $status = static fn (string $key): string => isset($documents[$key])
                ? (['pending' => 'Menunggu peninjauan', 'verified' => 'Disetujui', 'revision_requested' => 'Perlu revisi', 'rejected' => 'Ditolak'][$reviews->get($key)?->status ?? 'pending'] ?? 'Menunggu peninjauan')
                : 'Tidak ada';

            return [
                'Mahasiswa' => $application->student_name,
                'Anggota' => collect($application->members ?? [])->pluck('name')->join(', '),
                'Kode Dosen Wali' => $application->advisor_code,
                'Program Studi' => $application->study_program,
                'NIM' => $application->student_number,
                'Nama Perusahaan' => $application->company_name,
                'Alamat Perusahaan' => $application->company_address,
                'Rencana Mulai' => $application->planned_start?->format('d/m/Y'),
                'Rencana Selesai' => $application->planned_end?->format('d/m/Y'),
                'Judul Proposal' => $application->proposal_title,
                'Status Proposal' => $status('proposal'),
                'Status Surat Penolakan' => $status('rejection_letter'),
                'Status Surat Pembatalan' => $status('cancellation_letter'),
                'Status Pengajuan' => KerjaPraktikReviewQuery::STATUSES[$application->status] ?? $application->status,
                'Diajukan' => $application->created_at?->format('d/m/Y H:i'),
            ];
        });
    }
}
