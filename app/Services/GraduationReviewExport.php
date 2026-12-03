<?php

namespace App\Services;

use App\Models\GraduationRegistration;
use App\Support\GraduationRequirements;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Rap2hpoutre\FastExcel\FastExcel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class GraduationReviewExport
{
    private const DOCUMENT_HEADINGS = [
        'diploma_biodata_statement' => 'Pernyataan dummy ijazah',
        'hki_validation_form' => 'Form validasi unit riset dan kerja sama',
        'journal_validation_form' => 'Form validasi publikasi dari unit riset dan kerja sama',
    ];

    public const SNAPSHOT_COLUMNS = [
        'Snapshot NIM' => 'student_number', 'Snapshot Nama' => 'student_name', 'Snapshot Prodi' => 'study_program',
        'Email Kampus' => 'student_email', 'Semester' => 'semester', 'IPK' => 'gpa', 'SKS Lulus' => 'passed_credits',
        'TAK' => 'tak_score', 'EPRT' => 'eprt_score', 'Dosen Wali' => 'academic_advisor_name',
        'Judul TA Indonesia' => 'thesis_title_id', 'Judul TA Inggris' => 'thesis_title_en',
        'Pembimbing 1' => 'advisor_1', 'Pembimbing 2' => 'advisor_2',
        'Penguji 1' => 'examiner_1', 'Penguji 2' => 'examiner_2',
        'Tanggal Sidang' => 'exam_date', 'Nilai TA' => 'thesis_grade', 'MK Belum Lulus' => 'failed_courses',
        'MK Mengulang' => 'retaken_courses', 'Status BPP' => 'bpp_status', 'Status SKPI' => 'skpi_status',
        'Status Foto BASILA' => 'ibasila_status', 'Status Sidang Tingkat 3' => 'level_3_status',
        'Status Bayar Wisuda' => 'payment_status',
    ];

    private function text(mixed $value): string
    {
        if ($value === null || $value === '') {
            return 'Belum tersedia';
        }
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if (is_scalar($value)) {
            return (string) $value;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: 'Belum tersedia';
    }

    public function row(GraduationRegistration $registration): array
    {
        $modern = (int) $registration->requirements_version === 2;
        $payload = $registration->submitted_payload ?? [];
        $admission = $registration->academic_snapshot ?? [];
        $snapshot = $admission['snapshot'] ?? [];
        $row = [
            'ID Pengajuan' => (string) $registration->id, 'Versi Persyaratan' => $modern ? '2' : '1 (historis)',
            'Periode Yudisium' => $this->text($registration->graduation_period),
            'NIM' => $this->text($registration->student_number), 'Nama Mahasiswa' => $this->text($registration->student_name),
            'Program Studi' => $this->text($registration->study_program),
            'Status Pengajuan' => GraduationReviewQuery::STATUSES[$registration->status] ?? $this->text($registration->status),
            'Dikirim' => $this->text($registration->submitted_at?->format('Y-m-d H:i:s')),
            'Ditinjau' => $this->text($registration->reviewed_at?->format('Y-m-d H:i:s')),
            'Catatan Petugas' => $this->text($registration->review_notes),
            'Versi Pengajuan' => (string) $registration->lock_version,
            'Bebas Sanksi' => $this->text($registration->is_free_of_sanction),
            'Predikat Diverifikasi' => $this->text($registration->cumlaude_verified_by_admin),
            'Predikat' => $this->text($registration->honors_predicate),
            'Kriteria' => GraduationRequirements::criteriaLabels()[$registration->predicate_criteria]
                ?? ($registration->predicate_criteria === 'publikasi' ? 'Publikasi ilmiah (historis)' : $this->text($registration->predicate_criteria)),
            'Plagiasi Artikel — Nilai Awal Mahasiswa' => $this->text($payload['article_plagiarism_percent'] ?? null),
            'Plagiasi Artikel — Nilai Peninjauan' => $this->text($registration->article_plagiarism_percent),
            'Lampiran Predikat Lama' => $registration->predicate_document_path ? 'Ada lampiran generik historis; bukan bukti persyaratan versi 2' : 'Tidak ada',
        ];
        foreach ([1, 2, 3] as $step) {
            foreach (GraduationRequirements::fields($step) as $field => [$label, $type]) {
                $value = $payload[$field] ?? (! $modern ? $registration->getAttribute($field) : null);
                $heading = match ($field) {
                    'student_phone' => 'Nomor WA aktif mahasiswa',
                    'parent_phone' => 'Nomor WA aktif orang tua/wali',
                    default => $label,
                };
                $row['Form — '.$heading] = $this->text($value);
            }
        }
        foreach (self::SNAPSHOT_COLUMNS as $label => $key) {
            $legacyKey = in_array($key, ['advisor_1', 'advisor_2', 'examiner_1', 'examiner_2', 'examiner_3'], true) ? $key.'_name' : $key;
            $row[$label] = $this->text($snapshot[$key] ?? (! $modern ? $registration->getAttribute($legacyKey) : null));
        }
        $row['EPRT — Jalur Pengajuan'] = $this->text($admission['eprt']['mode'] ?? null);
        foreach (['gpa', 'passed_credits', 'tak', 'eprt', 'level_3', 'basila', 'bpp', 'skpi', 'graduation_payment', 'thesis_grade', 'failed_courses'] as $key) {
            $check = $admission['checks'][$key] ?? null;
            $row['Pemeriksaan '.$key.' — Nilai'] = $this->text($check['value'] ?? null);
            $row['Pemeriksaan '.$key.' — Memenuhi'] = $this->text($check['passed'] ?? null);
        }
        $required = $modern ? GraduationRequirements::documentTypes($payload, $admission) : GraduationRegistration::DOCUMENT_TYPES;
        $labels = array_replace(GraduationRequirements::allDocumentLabels(), self::DOCUMENT_HEADINGS)
            + GraduationRegistration::DOCUMENT_TYPES + ['lab_loan_clearance_letter_archived' => 'Bebas pinjaman lab (arsip historis)'];
        $statuses = ['pending' => 'Menunggu verifikasi', 'verified' => 'Terverifikasi', 'rejected' => 'Perlu perbaikan'];
        foreach ($labels as $type => $label) {
            $document = $registration->documents->firstWhere('document_type', $type);
            $applicable = array_key_exists($type, $required) || (! $modern && $document !== null);
            $exists = $document && Storage::disk($document->storage_disk ?: 'public')->exists($document->file_path);
            $row[$label.' — Status'] = ! $applicable ? 'N/A' : (! $document ? 'Belum ada dokumen' : ($statuses[$document->status] ?? $this->text($document->status)));
            $row[$label.' — Ketersediaan'] = ! $applicable ? 'N/A' : (! $document ? 'Tidak ada metadata' : ($exists ? 'Tersedia' : 'Tidak ditemukan'));
            $row[$label.' — Catatan'] = ! $applicable ? 'N/A' : $this->text($document?->notes);
            $row[$label.' — Tautan PDF'] = $applicable && $document && $exists
                ? route('graduation-registration-documents.download', $document) : '';
        }

        return $row;
    }

    public function download(Collection $registrations): BinaryFileResponse
    {
        if ($registrations->isEmpty()) {
            throw ValidationException::withMessages(['export' => 'Tidak ada pengajuan yang cocok untuk diekspor.']);
        }
        $rows = $registrations->map(fn (GraduationRegistration $registration) => $this->row($registration));
        $temporary = tempnam(sys_get_temp_dir(), 'dadu-yudisium-xlsx-');
        if ($temporary === false) {
            throw new RuntimeException('File sementara ekspor tidak dapat dibuat.');
        }
        $path = $temporary.'.xlsx';
        if (! @rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('File ekspor tidak dapat disiapkan.');
        }
        try {
            (new FastExcel($rows))->stringValues()->escapeFormulas()->export($path);
            clearstatcache(true, $path);

            return response()->download($path, 'Yudisium_'.now()->format('Y-m-d_H-i-s').'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ])->setPrivate()->deleteFileAfterSend(true);
        } catch (Throwable $exception) {
            if (is_file($path)) {
                @unlink($path);
            } throw $exception;
        }
    }
}
