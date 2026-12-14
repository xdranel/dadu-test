<?php

use App\Models\Student;
use App\Models\StudentAcademicProfile;
use App\Models\StudentBasilaApproval;
use App\Models\StudentBppPayment;
use App\Models\StudentCourseIssue;
use App\Models\StudentEprt;
use App\Models\StudentFinalProjectGrade;
use App\Models\StudentGraduationPayment;
use App\Models\StudentSidangTingkat;
use App\Models\StudentSkpi;
use App\Models\StudentTak;
use App\Services\GraduationAdmissionFacts;
use Illuminate\Support\Facades\Storage;
use Tests\Support\YudisiumSidangTaEvidence;

beforeEach(function () {
    $this->student = Student::create(['student_number' => '1202200950', 'name' => 'Yudisium Facts',
        'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif', 'total_credits' => null]);
    $this->facts = fn () => app(GraduationAdmissionFacts::class)->forStudent($this->student);
    $this->eligible = function () {
        $nim = $this->student->student_number;
        $this->student->update(['gpa' => 2, 'total_credits' => 144]);
        StudentTak::create(['student_number' => $nim, 'total_points' => 60]);
        StudentEprt::create(['student_number' => $nim, 'total_score' => 450]);
        StudentSidangTingkat::create(['student_number' => $nim, 'tingkat_3' => true]);
        StudentBasilaApproval::create(['student_number' => $nim, 'status' => 'approved', 'photo_approval' => true]);
        StudentBppPayment::create(['student_number' => $nim, 'status' => 'LUNAS']);
        StudentSkpi::create(['student_number' => $nim, 'raw_data' => ['status' => 'approved']]);
        $this->payment = YudisiumSidangTaEvidence::document(YudisiumSidangTaEvidence::registration($this->student));
        StudentFinalProjectGrade::create(['student_number' => $nim, 'grade' => 'B']);
        StudentCourseIssue::create(['student_number' => $nim, 'failed_courses' => [], 'retaking_courses' => ['Display only']]);
    };
});

test('yudisium exposes biodata evidence from approved TA only', function () {
    Storage::fake('local');
    $ta = YudisiumSidangTaEvidence::registration($this->student);
    $statement = YudisiumSidangTaEvidence::document($ta, 'diploma_statement');
    $form = YudisiumSidangTaEvidence::document($ta, 'diploma_biodata_form', 'pending');
    Storage::disk('local')->put($statement->file_path, '%PDF-1.4');
    Storage::disk('local')->put($form->file_path, '%PDF-1.4');

    expect(($this->facts)()['ta_biodata'])->toBe([]);
    $ta->update(['status' => 'approved']);
    expect(($this->facts)()['ta_biodata'])->toMatchArray([
        'diploma_statement' => ['public_id' => $statement->public_id, 'status' => 'verified'],
        'diploma_biodata_form' => ['public_id' => $form->public_id, 'status' => 'pending'],
    ]);
});

test('yudisium missing facts block all eleven required checks', function () {
    $result = ($this->facts)();
    expect(array_keys($result['checks']))->toBe(['gpa', 'passed_credits', 'tak', 'eprt', 'level_3', 'basila', 'bpp', 'skpi', 'graduation_payment', 'thesis_grade', 'failed_courses']);
    expect($result['blockers'])->toHaveCount(11);
    foreach ($result['checks'] as $check) {
        expect($check['passed'])->toBeFalse()->and($check['value'])->toBeString();
    }
});

test('yudisium meeting thresholds pass without ta2 krs or retaken course blockers', function () {
    ($this->eligible)();
    $result = ($this->facts)();
    expect($result['blockers'])->toBe([])->and($result['eprt']['mode'])->toBe('automatic');
    expect($result['snapshot']['retaken_courses'])->toBe(['Display only']);
    $this->student->update(['gpa' => 1.99, 'total_credits' => 143]);
    StudentTak::where('student_number', $this->student->student_number)->update(['total_points' => 59]);
    expect(array_keys(($this->facts)()['blockers']))->toBe(['gpa', 'passed_credits', 'tak']);
});

test('yudisium official missing facts never inherit legacy passing values', function () {
    ($this->eligible)();
    StudentAcademicProfile::create(['student_number' => $this->student->student_number, 'groups' => []]);
    $result = ($this->facts)();
    foreach (['gpa', 'passed_credits', 'tak', 'eprt', 'bpp', 'skpi'] as $key) {
        expect($result['blockers'])->toHaveKey($key);
    }
    expect($result['language']['score'])->toBeNull();
});

test('yudisium eprt waiver requires three distinct completed tests and not component scores', function () {
    ($this->eligible)();
    StudentEprt::where('student_number', $this->student->student_number)->delete();
    foreach ([1, 2, 3] as $attempt) {
        StudentEprt::create(['student_number' => $this->student->student_number,
            'total_score' => 400, 'attempt_number' => $attempt, 'test_date' => today()->subDays($attempt)]);
    }
    expect(($this->facts)()['eprt']['mode'])->toBe('waiver')->and(($this->facts)()['checks']['eprt']['passed'])->toBeTrue();
    StudentEprt::where('student_number', $this->student->student_number)->update(['category' => 'reading']);
    expect(($this->facts)()['checks']['eprt']['passed'])->toBeFalse();
});

test('yudisium BPP non-lunas and unverified TA payment never pass', function () {
    ($this->eligible)();
    foreach (['KREDIT', 'custom', '', null] as $status) {
        StudentBppPayment::where('student_number', $this->student->student_number)->update(['status' => $status]);
        expect(($this->facts)()['checks']['bpp']['passed'])->toBeFalse();
    }
    StudentGraduationPayment::create(['student_number' => $this->student->student_number, 'payment_type' => 'wisuda', 'status' => 'LUNAS']);
    expect(($this->facts)()['checks']['graduation_payment']['passed'])->toBeTrue();
    foreach (['pending', 'rejected'] as $status) {
        $this->payment->update(['status' => $status]);
        expect(($this->facts)()['checks']['graduation_payment']['passed'])->toBeFalse();
    }
    $this->payment->delete();
    expect(($this->facts)()['checks']['graduation_payment']['passed'])->toBeFalse();
});

test('yudisium failed courses and changed facts are read fresh', function () {
    ($this->eligible)();
    $this->student->load('courseIssues', 'sidangTingkat');
    StudentCourseIssue::where('student_number', $this->student->student_number)->firstOrFail()->update(['failed_courses' => ['Not passed']]);
    StudentSidangTingkat::where('student_number', $this->student->student_number)->update(['tingkat_3' => false]);
    expect(array_keys(($this->facts)()['blockers']))->toBe(['level_3', 'failed_courses']);
});

test('yudisium official numeric groups and language take precedence over legacy values', function () {
    ($this->eligible)();
    StudentAcademicProfile::create(['student_number' => $this->student->student_number, 'groups' => [
        'academic' => ['gpa' => 1.5, 'passed_credits' => 143], 'tak' => ['score' => 59],
        'skpi' => ['status' => 'Disetujui'], 'bpp' => ['status' => 'KREDIT'],
    ]]);
    $result = ($this->facts)();
    expect($result['facts']['gpa'])->toBe(1.5)->and($result['facts']['passed_credits'])->toBe(143.0);
    foreach (['gpa', 'passed_credits', 'tak', 'eprt', 'bpp'] as $key) {
        expect($result['checks'][$key]['passed'])->toBeFalse();
    }
    expect($result['checks']['skpi']['passed'])->toBeTrue();
});

test('explicit payment confirmation applies only without a DADU application and after sidang tingkat 3 passed', function () {
    $nim = $this->student->student_number;
    StudentGraduationPayment::create([
        'student_number' => $nim, 'payment_type' => 'wisuda', 'status' => 'LUNAS',
        'manually_confirmed_at' => now(), 'explicitly_confirmed_at' => now(),
    ]);
    $level = StudentSidangTingkat::create(['student_number' => $nim, 'tingkat_3' => false]);
    expect(($this->facts)()['checks']['graduation_payment']['passed'])->toBeFalse();
    $level->update(['tingkat_3' => true]);
    $facts = ($this->facts)();
    expect($facts['checks']['graduation_payment']['passed'])->toBeTrue()
        ->and($facts['blockers'])->toHaveKeys(['failed_courses', 'thesis_grade']);

    $registration = YudisiumSidangTaEvidence::registration($this->student);
    expect(($this->facts)()['checks']['graduation_payment']['passed'])->toBeFalse();
    YudisiumSidangTaEvidence::document($registration, 'graduation_payment_proof', 'rejected');
    expect(($this->facts)()['checks']['graduation_payment']['passed'])->toBeFalse();
});
