<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class GraduationRequirements
{
    public const MAX_PLAGIARISM = 25;

    public const GMAIL_MESSAGE = 'Masukkan alamat Gmail yang valid, misalnya nama@gmail.com.';

    public const SCHOLAR_EXAMPLE = 'https://scholar.google.com/citations?user=AbCd1234';

    private const NEW_HONORS_FIELDS = ['scholar_url', 'hki_partner_type', 'competition_achievement'];

    public static function criteriaLabels(mixed $predicate = null): array
    {
        $criteria = ['hki' => 'Hak cipta / HKI', 'lomba' => 'Lomba', 'journal' => 'Publikasi jurnal', 'conference' => 'Konferensi internasional'];

        return $predicate === 'summa_cumlaude' ? array_intersect_key($criteria, array_flip(['journal', 'conference'])) : $criteria;
    }

    public static function allDocumentLabels(): array
    {
        return [
            'language_waiver' => 'Surat pemakluman EPRT', 'approval_sheet' => 'Lembar pengesahan',
            'final_thesis_book_full' => 'Buku TA yang sudah disahkan', 'revision_sheet_scan' => 'Lembar revisi',
            'ithenticate_book_result' => 'Hasil plagiasi buku TA', 'ithenticate_journal_result' => 'Hasil plagiasi artikel ilmiah',
            'library_clearance_letter' => 'Surat bebas perpustakaan', 'financial_clearance_letter' => 'Surat bebas keuangan',
            'laboratory_clearance_letter' => 'Surat bebas laboratorium',
            'diploma_biodata_statement' => 'Surat Pernyataan Biodata Dummy Ijazah', 'diploma_biodata_form' => 'Formulir Biodata Ijazah',
            'pdm_submission_proof' => 'Bukti mengajukan PDM',
            'hki_validation_form' => 'Bukti Validasi dari Unit Riset & Kerjasama', 'hki_certificate' => 'Sertifikat HKI',
            'hki_partner_implementation' => 'Surat implementasi di mitra',
            'competition_verification' => 'BA verifikasi lomba dari unit KKA', 'competition_certificate' => 'Sertifikat lomba',
            'journal_scopus_index' => 'Bukti indeksasi Scopus jurnal', 'journal_loa' => 'LoA jurnal',
            'journal_validation_form' => 'Bukti Validasi dari Unit Riset & Kerjasama',
            'journal_completion_statement' => 'Pernyataan menyelesaikan publikasi jurnal',
            'journal_reviewer_revision' => 'Review / revisi jurnal', 'journal_published_article' => 'Artikel jurnal yang sudah terbit',
            'conference_scopus_index' => 'Bukti indeksasi Scopus konferensi', 'conference_loa' => 'LoA konferensi',
            'conference_reviewer_revision' => 'Revisi dari reviewer konferensi',
            'conference_completion_statement' => 'Pernyataan menyelesaikan publikasi konferensi',
            'conference_presentation_evidence' => 'Sertifikat / bukti presentasi konferensi',
        ];
    }

    public static function documentStep(string $type): int
    {
        return str_starts_with($type, 'hki_') || str_starts_with($type, 'competition_') || str_starts_with($type, 'journal_') || str_starts_with($type, 'conference_') ? 3 : 2;
    }

    public static function documentTypes(array $payload, array $admission): array
    {
        $expanded = $admission['expanded_requirements'] ?? false;
        $types = ['approval_sheet', 'final_thesis_book_full', 'revision_sheet_scan', 'ithenticate_book_result', 'ithenticate_journal_result',
            'library_clearance_letter', 'financial_clearance_letter', 'laboratory_clearance_letter'];
        $biodataAccurate = self::boolean($payload['diploma_biodata_accurate'] ?? null) === true;
        if (! $expanded || $biodataAccurate) {
            $types[] = 'diploma_biodata_statement';
        }
        if (($admission['current_requirements'] ?? false) && $biodataAccurate) {
            $types[] = 'diploma_biodata_form';
        }
        if (($admission['eprt']['mode'] ?? null) === 'waiver' && ! ($admission['ta_waiver']['reusable'] ?? false)) {
            $types[] = 'language_waiver';
        }
        if (array_key_exists('diploma_biodata_accurate', $payload) && self::boolean($payload['diploma_biodata_accurate']) === false) {
            $types[] = 'pdm_submission_proof';
        }
        if (($payload['honors_predicate'] ?? 'none') !== 'none') {
            $criterion = $payload['predicate_criteria'] ?? null;
            $extra = match ($criterion) {
                'hki' => ['hki_validation_form', 'hki_certificate', 'hki_partner_implementation'],
                'lomba' => ['competition_verification', 'competition_certificate'],
                'journal' => array_merge(['journal_scopus_index', 'journal_loa', 'journal_validation_form'], self::boolean($payload['is_published'] ?? null) === false ? ['journal_completion_statement'] : []),
                'conference' => array_merge(['conference_scopus_index', 'conference_loa', 'conference_reviewer_revision'], self::boolean($payload['is_published'] ?? null) === false ? ['conference_completion_statement'] : ['conference_presentation_evidence']),
                default => [],
            };
            if ($expanded && $criterion === 'journal') {
                $extra[] = 'journal_reviewer_revision';
                if (self::boolean($payload['is_published'] ?? null) === true) {
                    $extra[] = 'journal_published_article';
                }
            }
            $types = array_merge($types, $extra);
        }

        return array_intersect_key(self::allDocumentLabels(), array_flip($types));
    }

    public static function boolean(mixed $value): ?bool
    {
        return match (true) {
            in_array($value, [true, 1, '1'], true) => true, in_array($value, [false, 0, '0'], true) => false, default => null
        };
    }

    public static function fields(int $step, bool $expanded = true): array
    {
        $fields = match ($step) {
            1 => ['student_phone' => ['Nomor WA Aktif Mahasiswa', 'tel'], 'parent_phone' => ['Nomor WA Aktif Orang Tua/Wali', 'tel'],
                'personal_email' => ['Email pribadi', 'email'], 'title_accurate' => ['Apakah judul TA sudah sesuai untuk transkrip?', 'boolean'],
                'title_update_status' => ['Status pengajuan perubahan judul', 'title_status'], 'title_update_date' => ['Tanggal pengajuan perubahan judul', 'date']],
            2 => ['revision_start_date' => ['Tanggal mulai revisi TA', 'date'], 'revision_completion_date' => ['Tanggal selesai revisi TA', 'date'],
                'book_plagiarism_percent' => ['Persentase plagiasi buku TA', 'number'], 'article_plagiarism_percent' => ['Persentase plagiasi artikel ilmiah', 'number'],
                'diploma_biodata_accurate' => ['Apakah biodata dummy ijazah sudah sesuai?', 'boolean'], 'pdm_submission_date' => ['Tanggal pengajuan PDM', 'date']],
            3 => ['honors_predicate' => ['Apakah mengajukan predikat?', 'honors'], 'predicate_criteria' => ['Kriteria prestasi', 'criteria'],
                'scholar_url' => ['Link Akun Google Scholar', 'scholar_url'],
                'hki_type' => ['Jenis hak cipta', 'text'], 'hki_partner_type' => ['Jenis mitra', 'partner_type'], 'partner_name' => ['Nama mitra', 'text'],
                'competition_achievement' => ['Capaian prestasi', 'achievement'], 'competition_level' => ['Tingkat lomba', 'competition_level'],
                'competition_organizer' => ['Nama penyelenggara lomba', 'text'], 'competition_date' => ['Tanggal lomba', 'date'],
                'journal_name' => ['Nama jurnal', 'text'], 'journal_url' => ['Tautan website jurnal', 'url'], 'journal_index' => ['Indeks jurnal', 'journal_index'],
                'conference_name' => ['Nama konferensi', 'text'], 'conference_edition' => ['Penyelenggaraan konferensi keberapa?', 'number'],
                'conference_url' => ['Tautan website konferensi', 'url'], 'is_published' => ['Apakah publikasi sudah terbit?', 'boolean']],
            default => [],
        };

        return $expanded ? $fields : array_diff_key($fields, array_flip(self::NEW_HONORS_FIELDS));
    }

    public static function options(string $type, bool $expanded = true, mixed $predicate = null, bool $current = true): array
    {
        return match ($type) {
            'boolean' => ['1' => 'Ya', '0' => 'Tidak'],
            'title_status' => ['not_processed_laa' => 'Sudah mengajukan, belum diproses LAA', 'processed_laa' => 'Sudah diproses LAA, tetapi data DADU belum sesuai'],
            'honors' => ['none' => 'Tidak mengajukan', 'cumlaude' => 'Cumlaude', 'summa_cumlaude' => 'Summa-Cumlaude'],
            'criteria' => self::criteriaLabels(),
            'journal_index' => ['s1' => 'S1'] + ((! $current && ! $expanded) || ($current && $predicate !== 'summa_cumlaude') ? ['s2' => 'S2'] : []) + ['q1' => 'Q1', 'q2' => 'Q2', 'q3' => 'Q3', 'q4' => 'Q4'],
            'partner_type' => ['DUDI' => 'DUDI', 'UMKM' => 'UMKM', 'LSM' => 'LSM',
                'Instansi Pemerintah' => 'Instansi Pemerintah', 'Asosiasi' => 'Asosiasi', 'Lainnya' => 'Lainnya'],
            'achievement' => ['1' => 'Juara 1', '2' => 'Juara 2', '3' => 'Juara 3'],
            'competition_level' => $expanded ? ['Nasional' => 'Nasional', 'Internasional' => 'Internasional'] : [],
            default => [],
        };
    }

    public static function visible(string $field, array $payload): bool
    {
        if (in_array($field, ['title_update_status', 'title_update_date'], true)) {
            return self::boolean($payload['title_accurate'] ?? null) === false
                && ($field !== 'title_update_date' || ($payload['title_update_status'] ?? null) === 'not_processed_laa');
        }
        if (in_array($field, ['pdm_submission_date', 'pdm_submission_proof'], true)) {
            return self::boolean($payload['diploma_biodata_accurate'] ?? null) === false;
        }
        $criterion = $payload['predicate_criteria'] ?? null;
        $honors = ($payload['honors_predicate'] ?? 'none') !== 'none';
        if (in_array($field, ['predicate_criteria', 'scholar_url'], true)) {
            return $honors;
        }
        $group = match (true) {
            str_starts_with($field, 'hki_') || $field === 'partner_name' => 'hki',
            str_starts_with($field, 'competition_') => 'lomba',
            str_starts_with($field, 'journal_') => 'journal',
            str_starts_with($field, 'conference_') => 'conference',
            default => null,
        };
        if ($field === 'is_published') {
            return $honors && in_array($criterion, ['journal', 'conference'], true);
        }
        if ($group !== null) {
            if (! $honors || $criterion !== $group) {
                return false;
            }
            if (str_ends_with($field, 'completion_statement')) {
                return self::boolean($payload['is_published'] ?? null) === false;
            }
            if ($field === 'conference_presentation_evidence') {
                return self::boolean($payload['is_published'] ?? null) === true;
            }
        }

        return true;
    }

    public static function scalarRules(int $step, array $payload, bool $complete = false, bool $expanded = true, bool $current = true): array
    {
        $rules = [];
        foreach (self::fields($step, $expanded) as $field => [$label,$type]) {
            if (! self::visible($field, $payload)) {
                continue;
            }
            $constraints = match ($type) {
                'tel' => ['string', 'regex:/\\A'.SidangTaDocumentRequirements::WHATSAPP_PATTERN.'\\z/'],
                'email' => $current ? ['email', 'max:255', 'regex:/@gmail\.com\z/i'] : ['email', 'max:255'],
                'boolean' => ['boolean'],
                'date' => ['date_format:Y-m-d', 'before_or_equal:today'],
                'number' => ['numeric', 'min:0', 'max:'.self::MAX_PLAGIARISM, 'decimal:0,2'],
                'url' => ['string', 'max:2048', 'url:http,https'],
                'scholar_url' => ['string', 'max:2048', 'url:http,https', $current ? self::scholarProfileRule(...) : 'regex:~^https?://scholar\.google\.com(?=/|$)~i'],
                'text' => ['string', 'max:255'],
                default => ['string', 'in:'.implode(',', array_keys(self::options($type, $expanded, $payload['honors_predicate'] ?? null, $current)))],
            };
            if ($field === 'predicate_criteria' && $expanded) {
                $constraints = ['string', 'in:'.implode(',', array_keys(self::criteriaLabels($payload['honors_predicate'] ?? null)))];
            }
            if (! $expanded && $field === 'competition_level') {
                $constraints = ['string', 'max:255'];
            }
            if ($field === 'conference_edition') {
                $constraints = ['integer', 'min:2', 'max:9999'];
            }
            if ($field === 'revision_completion_date' && ! empty($payload['revision_start_date'])) {
                $constraints[] = 'after_or_equal:revision_start_date';
            }
            $rules[$field] = array_merge(['bail', $complete ? 'required' : 'nullable'], $constraints);
        }

        return $rules;
    }

    private static function scholarProfileRule(string $attribute, string $value, \Closure $fail): void
    {
        $url = parse_url($value);
        parse_str($url['query'] ?? '', $query);
        $user = $query['user'] ?? null;
        if (strtolower($url['host'] ?? '') !== 'scholar.google.com' || ($url['path'] ?? null) !== '/citations'
            || isset($url['user']) || isset($url['port']) || isset($query['citation_for_view'])
            || ($query['view_op'] ?? 'list_works') !== 'list_works'
            || ! is_string($user) || preg_match('/\A[A-Za-z0-9_-]+\z/', $user) !== 1) {
            $fail('Masukkan tautan profil Google Scholar yang valid, misalnya '.self::SCHOLAR_EXAMPLE.'.');
        }
    }

    public static function payloadKeys(): array
    {
        return array_merge(array_keys(self::fields(1)), array_keys(self::fields(2)), array_keys(self::fields(3)));
    }

    public static function normalize(array $payload): array
    {
        foreach (['title_accurate', 'diploma_biodata_accurate', 'is_published'] as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = self::boolean($payload[$field]);
            }
        }
        foreach (self::payloadKeys() as $field) {
            if (! self::visible($field, $payload)) {
                unset($payload[$field]);
            }
        }

        return $payload;
    }

    public static function completionErrors(array $payload, array $admission, Collection $documents): array
    {
        $errors = [];
        foreach ([1, 2, 3] as $step) {
            $rules = self::scalarRules($step, $payload, true, $admission['expanded_requirements'] ?? false, $admission['current_requirements'] ?? true);
            $validator = Validator::make($payload, $rules, self::messages(), self::attributes());
            foreach ($validator->errors()->messages() as $field => $messages) {
                $errors[$field] = $messages[0];
            }
        }
        foreach (self::documentTypes($payload, $admission) as $type => $label) {
            $doc = $documents->firstWhere('document_type', $type);
            if (! $doc || ! Storage::disk($doc->storage_disk ?: 'local')->exists($doc->file_path)) {
                $errors['documents.'.$type] = $label.' wajib diunggah.';
            }
        }

        return $errors;
    }

    public static function messages(): array
    {
        return [
            'student_phone.required' => 'Nomor WA Aktif Mahasiswa wajib diisi.',
            'parent_phone.required' => 'Nomor WA Aktif Orang Tua/Wali wajib diisi.',
            'student_phone.string' => SidangTaDocumentRequirements::WHATSAPP_MESSAGE,
            'parent_phone.string' => SidangTaDocumentRequirements::WHATSAPP_MESSAGE,
            'student_phone.regex' => SidangTaDocumentRequirements::WHATSAPP_MESSAGE,
            'parent_phone.regex' => SidangTaDocumentRequirements::WHATSAPP_MESSAGE,
            'personal_email.email' => self::GMAIL_MESSAGE,
            'personal_email.regex' => self::GMAIL_MESSAGE,
            'scholar_url.url' => 'Masukkan tautan profil Google Scholar yang valid, misalnya '.self::SCHOLAR_EXAMPLE.'.',
            'scholar_url.regex' => 'Masukkan tautan profil Google Scholar yang valid, misalnya '.self::SCHOLAR_EXAMPLE.'.',
        ];
    }

    public static function attributes(): array
    {
        $out = [];
        foreach ([1, 2, 3] as $step) {
            foreach (self::fields($step) as $key => $field) {
                $out[$key] = $field[0];
            }
        }

        return $out;
    }
}
