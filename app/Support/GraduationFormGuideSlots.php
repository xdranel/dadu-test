<?php

namespace App\Support;

class GraduationFormGuideSlots
{
    public static function labels(): array
    {
        return [
            'student_data' => 'Data dasar mahasiswa',
            'title_confirmation' => 'Konfirmasi judul',
            'thesis_documents' => 'Kelengkapan dokumen TA',
            'honors' => 'Predikat kelulusan',
            'review' => 'Tinjau dan kirim',
            'language_waiver' => 'Surat pemakluman EPRT',
            'approval_sheet' => 'Lembar pengesahan',
            'final_thesis_book_full' => 'Buku TA lengkap disahkan',
            'revision_sheet_scan' => 'Lembar revisi',
            'ithenticate_book_result' => 'Hasil plagiasi buku TA',
            'ithenticate_journal_result' => 'Hasil plagiasi artikel',
            'library_clearance_letter' => 'Surat bebas perpustakaan',
            'financial_clearance_letter' => 'Surat bebas keuangan',
            'laboratory_clearance_letter' => 'Surat bebas laboratorium',
            'diploma_biodata_statement' => 'Pernyataan biodata ijazah',
            'diploma_biodata_form' => 'Formulir Biodata Ijazah',
            'pdm_submission_proof' => 'Bukti pengajuan PDM',
            'hki_validation_form' => 'Form validasi HKI',
            'hki_certificate' => 'Sertifikat HKI',
            'hki_partner_implementation' => 'Bukti implementasi mitra HKI',
            'competition_verification' => 'Verifikasi lomba',
            'competition_certificate' => 'Sertifikat lomba',
            'journal_scopus_index' => 'Indeks jurnal',
            'journal_loa' => 'LoA jurnal',
            'journal_validation_form' => 'Form validasi jurnal',
            'journal_completion_statement' => 'Pernyataan menyelesaikan jurnal',
            'journal_reviewer_revision' => 'Review / revisi jurnal',
            'journal_published_article' => 'Artikel jurnal yang sudah terbit',
            'conference_scopus_index' => 'Indeks konferensi',
            'conference_loa' => 'LoA konferensi',
            'conference_reviewer_revision' => 'Revisi reviewer konferensi',
            'conference_completion_statement' => 'Pernyataan menyelesaikan konferensi',
            'conference_presentation_evidence' => 'Bukti presentasi konferensi',
        ];
    }

    public static function groups(): array
    {
        $labels = self::labels();
        $documents = GraduationRequirements::allDocumentLabels();
        $documentGroups = [];
        foreach ($labels as $slot => $label) {
            if (isset($documents[$slot])) {
                $documentGroups[GraduationRequirements::documentStep($slot)][$slot] = $label;
            }
        }

        return [
            'Tahap 1 - Data Dasar' => array_intersect_key($labels, array_flip(['student_data', 'title_confirmation'])),
            'Tahap 2 - Kelengkapan Dokumen' => ['thesis_documents' => $labels['thesis_documents']] + $documentGroups[2],
            'Tahap 3 - Predikat Kelulusan' => ['honors' => $labels['honors']] + $documentGroups[3],
            'Tinjau dan Kirim' => ['review' => $labels['review']],
        ];
    }
}
