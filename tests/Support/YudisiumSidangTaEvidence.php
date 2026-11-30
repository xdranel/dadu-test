<?php

namespace Tests\Support;

use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Models\Student;

final class YudisiumSidangTaEvidence
{
    public static function registration(Student $student): SidangTaRegistration
    {
        $period = SidangTaPeriod::create(['name' => 'Sidang TA untuk uji Yudisium',
            'open_at' => now()->subDays(10), 'close_at' => now()->subDays(5)]);

        return SidangTaRegistration::create(['sidang_ta_period_id' => $period->id,
            'student_number' => $student->student_number, 'student_name' => $student->name,
            'student_phone' => '081234567890', 'parent_phone' => '081234567891',
            'graduation_payment_date' => today()->subDays(8), 'diploma_biodata_accurate' => true,
            'status' => 'submitted', 'submitted_at' => now()->subDays(8)]);
    }

    public static function document(SidangTaRegistration $registration, string $type = 'graduation_payment_proof', string $status = 'verified')
    {
        return $registration->documents()->create(['document_type' => $type, 'file_name' => $type.'.pdf',
            'file_path' => 'sidang-ta/test/'.$registration->id.'/'.$type.'.pdf', 'file_type' => 'pdf', 'status' => $status]);
    }
}
