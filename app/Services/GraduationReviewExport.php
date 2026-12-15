<?php

namespace App\Services;

use App\Models\GraduationRegistration;
use App\Models\GraduationRegistrationDocument;
use App\Models\Lecturer;
use App\Models\SidangTaRegistrationDocument;
use App\Support\GraduationRequirements;
use App\Support\SidangTaMeetRequirements;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Style\Style;
use Rap2hpoutre\FastExcel\FastExcel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class GraduationReviewExport
{
    private const PRE_PUBLICATION_LINKS = [
        'hki_validation_form' => 'Bukti Validasi Unit Riset & Kerjasama (Link)',
        'hki_certificate' => 'Sertifikat HKI (Link)',
        'hki_partner_implementation' => 'Surat implementasi di mitra (Link)',
        'competition_verification' => 'BA verifikasi lomba dari unit KKA (Link)',
        'competition_certificate' => 'Sertifikat lomba (Link)',
    ];

    private const PUBLICATION_LINKS = [
        'journal_scopus_index' => 'Bukti indeksasi Scopus jurnal (Link)',
        'journal_loa' => 'LoA jurnal (Link)',
        'journal_validation_form' => 'Form validasi publikasi dari unit riset dan kerja sama (Link)',
        'journal_completion_statement' => 'Pernyataan menyelesaikan publikasi jurnal (Link)',
        'journal_reviewer_revision' => 'Review / revisi jurnal (Link)',
        'journal_published_article' => 'Artikel jurnal yang sudah terbit (Link)',
        'conference_scopus_index' => 'Bukti indeksasi Scopus konferensi (Link)',
        'conference_loa' => 'LoA konferensi (Link)',
        'conference_reviewer_revision' => 'Revisi dari reviewer konferensi (Link)',
        'conference_completion_statement' => 'Pernyataan menyelesaikan publikasi konferensi (Link)',
        'conference_presentation_evidence' => 'Sertifikat / bukti presentasi konferensi (Link)',
    ];

    private array $lecturerCodes = [];

    public function row(GraduationRegistration $registration, int $number = 1): array
    {
        $payload = $registration->submitted_payload ?? [];
        $admission = $registration->academic_snapshot ?? [];
        $snapshot = $admission['snapshot'] ?? [];
        $facts = $admission['facts'] ?? [];
        $honors = $registration->honors_predicate ?? $payload['honors_predicate'] ?? 'none';
        $criterion = $honors === 'none' ? null : ($registration->predicate_criteria ?? $payload['predicate_criteria'] ?? null);
        $criterion = $criterion === 'publikasi' ? 'journal' : $criterion;
        $publication = match ($criterion) {
            'journal' => $payload['journal_name'] ?? '',
            'conference' => $payload['conference_name'] ?? '',
            default => '',
        };
        $journalIndex = $criterion === 'journal' ? ($payload['journal_index'] ?? $registration->predicate_journal_index) : null;
        $achievement = $criterion === 'lomba' ? ($payload['competition_achievement'] ?? null) : null;
        $documents = $registration->documents->keyBy('document_type');
        $required = (int) $registration->requirements_version === 2
            ? GraduationRequirements::documentTypes($payload, $admission) : null;
        $links = function (array $columns) use ($documents, $required): array {
            $values = [];
            foreach ($columns as $type => $label) {
                $values[$label] = $required === null || array_key_exists($type, $required)
                    ? ($this->documentUrl($documents->get($type)) ?? '') : '';
            }

            return $values;
        };

        return [
            'No' => $number,
            'Periode Yudisium' => $this->text($registration->graduation_period ?: $registration->period?->name),
            'NIM' => $this->text($registration->student_number),
            'Nama Mahasiswa' => $this->text($registration->student_name),
            'Program Studi' => $this->text($registration->study_program ?? $snapshot['study_program'] ?? null),
            'Dosen Wali' => $this->lecturerCode($snapshot['academic_advisor_code'] ?? $registration->academic_advisor_code
                ?? $snapshot['academic_advisor_name'] ?? $snapshot['academic_advisor'] ?? $registration->academic_advisor_name),
            'Judul TA' => $this->text($snapshot['thesis_title_id'] ?? $snapshot['ta_title'] ?? $registration->thesis_title_id),
            'Pembimbing 1' => $this->lecturerCode($snapshot['advisor_1_code'] ?? $registration->advisor_1_code ?? $snapshot['advisor_1'] ?? $registration->advisor_1_name),
            'Pembimbing 2' => $this->lecturerCode($snapshot['advisor_2_code'] ?? $registration->advisor_2_code ?? $snapshot['advisor_2'] ?? $registration->advisor_2_name),
            'Penguji 1' => $this->lecturerCode($snapshot['examiner_1_code'] ?? $registration->examiner_1_code ?? $snapshot['examiner_1'] ?? $registration->examiner_1_name),
            'Penguji 2' => $this->lecturerCode($snapshot['examiner_2_code'] ?? $registration->examiner_2_code ?? $snapshot['examiner_2'] ?? $registration->examiner_2_name),
            'Tanggal Sidang' => $this->date($snapshot['exam_date'] ?? $registration->exam_date),
            'Tanggal Selesai Revisi' => $this->date($payload['revision_completion_date'] ?? $registration->revision_completion_date),
            'Plagiasi Buku TA (%)' => $this->number($registration->book_plagiarism_percent ?? $payload['book_plagiarism_percent'] ?? null),
            'Plagiasi Artikel (%)' => $this->number($registration->article_plagiarism_percent ?? $payload['article_plagiarism_percent'] ?? null),
            'Apakah biodata dummy ijazah sudah sesuai?' => $this->text(GraduationRequirements::boolean($payload['diploma_biodata_accurate'] ?? null)),
            'Semester' => $this->text($snapshot['semester'] ?? $registration->active_semester_db),
            'IPK' => $this->text($snapshot['gpa'] ?? $registration->gpa),
            'SKS Lulus' => $this->text($snapshot['passed_credits'] ?? $registration->passed_credits),
            'TAK' => $this->text($snapshot['tak_score'] ?? $registration->tak_score),
            'EPRT' => $this->number($snapshot['eprt_score'] ?? $registration->eprt_score),
            'Surat Pemakluman EPRT (Link)' => $this->documentUrl($documents->get('language_waiver'))
                ?? $this->taWaiverUrl($registration, $admission['ta_waiver']['public_id'] ?? null) ?? '-',
            'Nilai TA' => $this->text($snapshot['thesis_grade'] ?? $registration->thesis_grade_index),
            'MK Belum Lulus' => $this->text($snapshot['failed_courses'] ?? $registration->failed_courses),
            'MK Mengulang' => $this->text($snapshot['retaken_courses'] ?? $registration->retaken_courses),
            'Status BPP' => $this->text($snapshot['bpp_status'] ?? $facts['bpp_status'] ?? null),
            'Status SKPI' => $this->flag($facts['skpi_approved'] ?? $snapshot['skpi_status'] ?? null),
            'Status Foto BASILA' => $this->flag($facts['basila_approved'] ?? $snapshot['ibasila_status'] ?? $registration->ibasila_photo_approval_status),
            'Status Sidang Tingkat 3' => $this->flag($facts['level_3_passed'] ?? $snapshot['level_3_status'] ?? $registration->level_3_exam_status),
            'Status Bayar Wisuda' => $this->text(Str::before($this->text($snapshot['payment_status'] ?? $registration->payment_status), ' · ')),
            'Mengajukan Predikat Tambahan?' => match ($honors) {
                'cumlaude' => 'Cumlaude',
                'summa_cumlaude' => 'Summa-Cumlaude',
                default => 'Tidak Mengajukan',
            },
            'Kriteria Prestasi' => GraduationRequirements::criteriaLabels()[$criterion] ?? '',
            'Nama jurnal / konferensi' => $publication,
            'Indeks Jurnal' => $journalIndex ? Str::upper($journalIndex) : '',
            'Capaian Prestasi Lomba' => $achievement === null ? '' : (GraduationRequirements::options('achievement')[$achievement] ?? $this->text($achievement)),
            'Nama Penyelenggara Lomba' => $criterion === 'lomba' ? ($payload['competition_organizer'] ?? '') : '',
            ...$links(self::PRE_PUBLICATION_LINKS),
            'Nama konferensi/jurnal' => $publication,
            ...$links(self::PUBLICATION_LINKS),
        ];
    }

    private function text(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }
        if (is_scalar($value)) {
            return in_array(mb_strtolower(trim((string) $value)), ['', 'belum tersedia'], true) ? '-' : (string) $value;
        }

        return $value === null ? '-' : (json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '-');
    }

    private function number(mixed $value): string
    {
        return is_numeric($value) ? (string) (float) $value : $this->text($value);
    }

    private function date(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (is_string($value)) {
            foreach (['Y-m-d', 'd/m/Y'] as $format) {
                $date = DateTimeImmutable::createFromFormat('!'.$format, $value);
                if ($date && $date->format($format) === $value) {
                    return $date->format('Y-m-d');
                }
            }
        }

        return '-';
    }

    private function flag(mixed $value): string
    {
        return match (mb_strtolower(trim($this->text($value)))) {
            '1', 'y', 'ya', 'memenuhi', 'disetujui', 'approved', 'lulus', 'passed' => 'Y',
            '0', 'n', 'tidak', 'belum memenuhi', 'ditolak', 'rejected', 'pending', 'belum lulus', 'not_passed' => 'N',
            default => $this->text($value),
        };
    }

    private function lecturerCode(mixed $reference): string
    {
        $value = $this->text($reference);
        if ($value === '-') {
            return $value;
        }
        if (! array_key_exists($value, $this->lecturerCodes)) {
            $matches = Lecturer::where('lecturer_code', $value)->limit(2)->get();
            if ($matches->isEmpty()) {
                $matches = Lecturer::where('name', $value)->limit(2)->get();
            }
            $this->lecturerCodes[$value] = $matches->count() === 1 ? ($matches->first()->lecturer_code ?: $value) : $value;
        }

        return $this->lecturerCodes[$value];
    }

    private function documentUrl(?GraduationRegistrationDocument $document): ?string
    {
        return $document && $document->file_path && $document->fileDisk()->exists($document->file_path)
            ? route('graduation-registration-documents.download', $document) : null;
    }

    private function taWaiverUrl(GraduationRegistration $registration, mixed $publicId): ?string
    {
        if (! is_string($publicId) || ! Str::isUuid($publicId)) {
            return null;
        }
        $document = SidangTaRegistrationDocument::where('public_id', $publicId)
            ->where('document_type', SidangTaMeetRequirements::WAIVER)
            ->whereHas('registration', fn ($query) => $query->where('student_number', $registration->student_number))
            ->first();

        return $document && $document->file_path && Storage::disk('local')->exists($document->file_path)
            ? route('graduation-ta-waivers.preview', $document->public_id) : null;
    }

    public function download(Collection $registrations): BinaryFileResponse
    {
        if ($registrations->isEmpty()) {
            throw ValidationException::withMessages(['export' => 'Tidak ada pengajuan yang cocok untuk diekspor.']);
        }
        $linkStyle = (new Style)->setFontColor('0563C1')->setFontUnderline();
        $rows = $registrations->values()->map(function (GraduationRegistration $registration, int $index) use ($linkStyle) {
            $row = $this->row($registration, $index + 1);
            $linkColumns = ['Surat Pemakluman EPRT (Link)', ...array_values(self::PRE_PUBLICATION_LINKS), ...array_values(self::PUBLICATION_LINKS)];
            foreach ($linkColumns as $column) {
                if ($row[$column] !== '' && $row[$column] !== '-') {
                    // URLs come from protected application routes. Participant data remains text.
                    $url = str_replace('"', '""', $row[$column]);
                    $row[$column] = new FormulaCell('=HYPERLINK("'.$url.'","Lihat PDF")', $linkStyle);
                }
            }

            return $row;
        });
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
            (new FastExcel($rows))->stringValues()->escapeFormulas()->setColumnFormat(['No' => 'number'])->export($path);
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
