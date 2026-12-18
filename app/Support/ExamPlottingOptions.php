<?php

namespace App\Support;

final class ExamPlottingOptions
{
    public const NO_ASSESSMENT = 'TIDAK ADA ASSESSMEN BERSAMA';

    public const SIMULTANEOUS = 'JADWAL SERENTAK se-TUNC';

    public const FIELDS = [
        'assessment' => ['Jenis Asesmen', [
            self::NO_ASSESSMENT,
            'MENGERJAKAN SOAL UJIAN',
            'UJIAN LISAN / PRESENTASI / PROJECT BASED',
        ]],
        'method' => ['Metode Pelaksanaan', [
            'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)',
            'TAKE HOME ATAU DIKERJAKAN FROM ANYWHERE',
        ]],
        'timing' => ['Waktu Pelaksanaan', [
            'SESUAI JADWAL PERKULIAHAN',
            'JADWAL SERENTAK se-TUS per MK Prodi',
            self::SIMULTANEOUS,
            'SESUAI KETENTUAN DOSEN PENGAMPU',
        ]],
        'split' => ['Pembagian Peserta Ujian', [
            'DIBAGI 2 (JIKA PESERTA KELAS > 30)',
            'SEMUA PESERTA DIGABUNG DALAM 1 RUANGAN',
        ]],
        'question_type' => ['Soal Ujian', [
            'PERLU PENGGANDAAN FISIK (HARDCOPY)',
            'SOAL TERSEDIA DI LMS',
        ]],
        'answer_type' => ['Lembar Jawaban', [
            'MENGGUNAKAN LEMBAR JAWABAN STANDAR AKADEMIK',
            'LEMBAR JAWABAN CUSTOM (PERLU PENGGANDAAN)',
            'MENJAWAB DI LMS',
            'TIDAK PERLU LEMBAR JAWABAN',
        ]],
        'scratch_paper' => ['Kebutuhan Kertas Buram', ['PERLU', 'TIDAK PERLU']],
        'proctor_type' => ['Pengawas', [
            'DOSEN PENGAMPU',
            'ASPRAK / ASLAB / ASDOS (PRODI SETOR NAMA)',
            'TLH / STUDENT STAFF UNIT (DICARIKAN AKADEMIK)',
            'TIDAK PERLU PENGAWAS',
        ]],
    ];

    public static function isNoAssessment(mixed $value): bool
    {
        return is_string($value) && strcasecmp($value, self::NO_ASSESSMENT) === 0;
    }

    public static function isSimultaneous(mixed $value): bool
    {
        return is_string($value) && strcasecmp($value, self::SIMULTANEOUS) === 0;
    }
}
