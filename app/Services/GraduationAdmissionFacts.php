<?php

namespace App\Services;

use App\Models\SidangTaRegistration;
use App\Models\SidangTaRegistrationDocument;
use App\Models\Student;
use App\Models\StudentAcademicProfile;
use App\Support\SidangTaMeetRequirements;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/** Fresh Yudisium facts; eligibility never comes from a registration snapshot. */
class GraduationAdmissionFacts
{
    public function __construct(private SidangTaAdmissionFacts $admission, private SidangTaAcademicSnapshot $snapshots) {}

    public function forStudent(Student $student): array
    {
        $student = Student::whereKey($student->id)->firstOrFail();
        $ta = $this->admission->forStudent($student);
        $profile = StudentAcademicProfile::where('student_number', $student->student_number)->first();
        $groups = $profile?->groups ?? [];
        $language = $ta['eprt_facts'];
        $eprt = $ta['eprt'];
        $issues = $student->courseIssues;
        // These facts are written to related tables by both supported importers.
        // Official grouped facts above never fall back to these legacy values.
        $basila = $student->basilaApproval;
        $bppStatus = $profile !== null ? ($groups['bpp']['status'] ?? null) : $student->bppPayment?->status;
        $taRegistrations = SidangTaRegistration::where('student_number', $student->student_number)
            ->orderByDesc('submitted_at')->orderByDesc('id');
        $latestTa = (clone $taRegistrations)->with(['documents' => fn ($query) => $query->whereIn('document_type', SidangTaMeetRequirements::PAYMENT)])->first();
        $payment = $latestTa?->documents->first();
        $paymentDeferred = $payment?->reviewStatus() === SidangTaRegistrationDocument::PAYMENT_DEFERRED;
        $level3Passed = $student->sidangTingkat?->tingkat_3;
        $historicSidang = $latestTa === null && $level3Passed === true;
        $academicPayment = $paymentDeferred || $historicSidang ? $student->graduationPayment : null;
        $historicPaymentConfirmed = $historicSidang && $academicPayment?->status === 'LUNAS'
            && $academicPayment->explicitly_confirmed_at !== null;
        $manuallyPaid = $paymentDeferred && $latestTa->status === 'approved'
            && $academicPayment?->status === 'LUNAS' && $academicPayment->manually_confirmed_at !== null
            && $academicPayment->manually_confirmed_at->gte($payment->payment_deferred_at);
        $verifiedPayment = $payment?->status === 'verified' && $latestTa->graduation_payment_date !== null;
        $paymentPaid = $payment ? $verifiedPayment || $manuallyPaid : ($historicSidang ? $historicPaymentConfirmed : null);
        $paymentStatus = match ($payment?->reviewStatus()) {
            'verified' => $verifiedPayment ? 'LUNAS · Terverifikasi di Sidang TA' : 'Pembayaran wisuda belum terkonfirmasi',
            SidangTaRegistrationDocument::PAYMENT_DEFERRED => $manuallyPaid
                ? 'LUNAS · Dikonfirmasi di Data Akademik'
                : 'Pending · Menunggu konfirmasi pembayaran',
            'pending' => 'Menunggu verifikasi Sidang TA',
            'rejected' => 'Bukti pembayaran perlu perbaikan',
            default => $historicPaymentConfirmed ? 'LUNAS · Dikonfirmasi di Data Akademik' : null,
        };
        $taWaiver = $this->taWaiver($taRegistrations);
        $facts = array_intersect_key($ta['facts'], array_flip(['gpa', 'passed_credits', 'tak_score', 'skpi_approved']));
        $facts += [
            'eprt_score' => $language['score'], 'eprt_attempts' => $language['confirmed_attempts'],
            'level_3_passed' => $level3Passed,
            'basila_approved' => $basila === null ? null : ($basila->status !== null ? $this->approved($basila->status) : $basila->photo_approval),
            'bpp_paid' => $this->paid($bppStatus), 'bpp_status' => $this->text($bppStatus),
            'graduation_payment_paid' => $paymentPaid, 'graduation_payment_status' => $paymentStatus,
            'thesis_grade' => $this->text($student->finalProjectGrade?->grade),
            'failed_courses' => is_array($issues?->failed_courses) ? $issues->failed_courses : null,
            'retaken_courses' => is_array($issues?->retaking_courses) ? $issues->retaking_courses : null,
        ];
        $checks = [];
        foreach (['gpa' => ['IPK minimal 2,00', 2], 'passed_credits' => ['SKS lulus minimal 144', 144], 'tak' => ['TAK minimal 60', 60]] as $key => [$label, $minimum]) {
            $value = $facts[$key === 'tak' ? 'tak_score' : $key] ?? null;
            $checks[$key] = $this->check($label, $value === null ? null : (string) $value, $value !== null && $value >= $minimum);
        }
        $checks['eprt'] = $this->check('EPRT', $language['score'] === null ? null : (string) $language['score'], in_array($eprt['mode'], ['automatic', 'waiver'], true), $eprt['message']);
        foreach (['level_3' => ['Sidang tingkat 3', 'level_3_passed'], 'basila' => ['Foto BASILA disetujui', 'basila_approved'], 'bpp' => ['BPP lunas', 'bpp_paid'], 'skpi' => ['SKPI disetujui', 'skpi_approved'], 'graduation_payment' => ['Pembayaran wisuda lunas', 'graduation_payment_paid']] as $key => [$label, $fact]) {
            $value = $facts[$fact];
            $display = match ($key) {
                'bpp' => $facts['bpp_status'], 'graduation_payment' => $facts['graduation_payment_status'],
                default => match ($value) {
                    true => 'Memenuhi', false => 'Belum memenuhi', default => null
                },
            };
            $message = $key === 'graduation_payment' && $value !== true
                ? match (true) {
                    $paymentDeferred => 'Pembayaran wisuda masih pending. Setelah membayar, hubungi petugas SSC untuk konfirmasi sebelum mengirim pendaftaran Yudisium.',
                    $historicSidang => 'Hubungi petugas SSC untuk konfirmasi pembayaran wisuda di Data Akademik.',
                    default => null,
                }
                : null;
            $checks[$key] = $this->check($label, $display, $value === true, $message);
        }
        $checks['thesis_grade'] = $this->check('Nilai TA tersedia', $facts['thesis_grade'], $facts['thesis_grade'] !== null);
        $failed = $facts['failed_courses'];
        $checks['failed_courses'] = $this->check('Tidak ada mata kuliah belum lulus', $failed === null ? null : count($failed).' mata kuliah', $failed !== null && $failed === []);
        $blockers = [];
        foreach ($checks as $key => $check) {
            if (! $check['passed']) {
                $blockers[$key] = $check['message'];
            }
        }
        $snapshot = $this->snapshots->forStudent($student, $ta);
        $snapshot = array_replace($snapshot, [
            'academic_advisor_name' => $student->academic_advisor, 'academic_advisor' => $student->academic_advisor,
            'thesis_title_id' => $student->finalProject?->thesis_title_id, 'thesis_title_en' => $student->finalProject?->thesis_title_en,
            'thesis_grade' => $facts['thesis_grade'], 'thesis_grade_index' => $facts['thesis_grade'],
            'level_3_status' => $checks['level_3']['value'], 'ibasila_status' => $checks['basila']['value'],
            'bpp_status' => $checks['bpp']['value'], 'payment_status' => $checks['graduation_payment']['value'],
            'failed_courses' => $facts['failed_courses'], 'retaken_courses' => $facts['retaken_courses'],
            'checks' => $checks,
        ]);
        unset($snapshot['admission'], $snapshot['examiner_3']);

        $ta2KrsStatus = $ta['krs_status'];
        $ta2Krs = $this->check('KRS MK TA 2', match ($ta2KrsStatus) {
            'eligible' => 'Sudah mengambil',
            'unconfirmed' => 'MK TA 2 tidak ditemukan di KRS aktif',
            default => 'Belum terkonfirmasi',
        }, $ta2KrsStatus === 'eligible');

        return compact('facts', 'checks', 'blockers', 'language', 'eprt', 'snapshot') + [
            'expanded_requirements' => true, 'ta2_krs' => $ta2Krs, 'ta_waiver' => $taWaiver,
            'ta_biodata' => $this->taBiodata($student->student_number),
        ];
    }

    public function taBiodata(string $studentNumber): array
    {
        $biodataDocuments = fn ($query) => $query->whereIn('document_type', SidangTaMeetRequirements::DIPLOMA);
        $registrations = SidangTaRegistration::where('student_number', $studentNumber)->where('status', 'approved')
            ->whereHas('documents', $biodataDocuments)->with(['documents' => $biodataDocuments])
            ->orderByDesc('submitted_at')->orderByDesc('id')->get();
        $documents = $registrations->flatMap->documents
            ->filter(fn ($document) => Storage::disk('local')->exists($document->file_path))
            ->groupBy('document_type');

        return $documents->map(function ($matches) {
            $document = $matches->firstWhere('status', 'verified') ?? $matches->first();

            return ['public_id' => $document->public_id, 'status' => $document->status];
        })->all();
    }

    private function taWaiver(Builder $registrations): ?array
    {
        $registrations = $registrations->whereHas('documents', fn ($query) => $query->where('document_type', SidangTaMeetRequirements::WAIVER))
            ->with(['documents' => fn ($query) => $query->where('document_type', SidangTaMeetRequirements::WAIVER)])->get();
        $documents = $registrations->flatMap->documents
            ->filter(fn ($document) => Storage::disk('local')->exists($document->file_path));
        $document = $documents->firstWhere('status', 'verified') ?? $documents->first();

        return $document ? ['public_id' => $document->public_id, 'status' => $document->status, 'reusable' => $document->status === 'verified'] : null;
    }

    private function check(string $label, ?string $value, bool $passed, ?string $message = null): array
    {
        return ['label' => $label, 'value' => $value ?? 'Belum tersedia', 'passed' => $passed,
            'message' => $message ?? ($label.($passed ? ': memenuhi syarat.' : ($value === null ? ': data belum tersedia atau belum terkonfirmasi.' : ': belum memenuhi syarat.')))];
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' || $value === '-' ? null : $value;
    }

    private function paid(mixed $value): ?bool
    {
        $value = $this->text($value);
        if ($value === null) {
            return null;
        }

        return in_array(mb_strtolower($value), ['paid', 'lunas', 'sudah lunas'], true);
    }

    private function approved(mixed $value): ?bool
    {
        $value = $this->text($value);
        if ($value === null) {
            return null;
        }

        return in_array(mb_strtolower($value), ['approved', 'disetujui'], true);
    }
}
