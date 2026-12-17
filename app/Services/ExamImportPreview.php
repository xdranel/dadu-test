<?php

namespace App\Services;

use App\Models\ExamPeriod;
use App\Models\StudentCourse;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

class ExamImportPreview
{
    private const HEADERS = [
        'PROGRAM STUDI' => 'program',
        'KODE MK' => 'course_code',
        'NAMA MK' => 'course_name',
        'KELAS' => 'class',
        'JUMLAH MAHASISWA' => 'expected',
        'KODE DOSEN 1' => 'lecturer_1',
        'KODE DOSEN 2' => 'lecturer_2',
        'JENIS ASSESSMENT' => 'assessment',
        'METODE PELAKSANAAN' => 'method',
        'WAKTU PELAKSANAAN' => 'timing',
        'PEMBAGIAN PESERTA UJIAN' => 'split',
        'SOAL UJIAN' => 'question_type',
        'LEMBAR JAWABAN' => 'answer_type',
        'KEBUTUHAN KERTAS BURAM' => 'scratch_paper',
        'PENGAWAS' => 'proctor_type',
        'JADWAL UJIAN SERENTAK SE-TUNC' => 'proposed_date',
        'JADWAL UJIAN FIX' => 'date',
        'WAKTU MULAI' => 'start',
        'WAKTU SELESAI' => 'end',
        'RUANG UJIAN 1 (NIM GANJIL)' => 'room_1',
        'RUANG UJIAN 2 (NIM GENAP)' => 'room_2',
        'PENGAWAS RUANG 1' => 'proctor_1',
        'PENGAWAS RUANG 2' => 'proctor_2',
        'URL SOAL UJIAN' => 'question_url',
        'URL LEMBAR JAWABAN CUSTOM' => 'answer_url',
        'ATURAN UJIAN' => 'rules',
    ];

    public function preview(ExamPeriod $period, string $path): array
    {
        $this->checkArchive($path);
        $rows = $this->readRows($path);
        $codes = array_values(array_unique(array_column($rows, 'course_code')));
        $participants = StudentCourse::where('academic_period_id', $period->academic_period_id)
            ->whereIn('course_code', $codes)
            ->get(['course_code', 'course_class', 'student_number'])
            ->groupBy(fn (StudentCourse $course) => $this->classKey($course->course_code, $course->course_class ?? ''));
        $duplicates = array_count_values(array_column($rows, 'key'));

        foreach ($rows as &$row) {
            $roster = $participants->get($row['key'], collect())->pluck('student_number')->uniqueStrict()->all();
            $this->reviewRow($period, $row, $roster, $duplicates[$row['key']] > 1);
        }

        return $rows;
    }

    private function checkArchive(string $path): void
    {
        $archive = new ZipArchive;
        if (! is_file($path) || $archive->open($path) !== true) {
            $this->invalid('File RAW Master harus berupa XLSX yang dapat dibaca.');
        }

        try {
            $total = 0;
            if ($archive->numFiles > 512) {
                $this->invalid('File Excel memiliki terlalu banyak bagian.');
            }
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if ($entry === false) {
                    $this->invalid('Isi file Excel tidak dapat dibaca.');
                }
                $total += $entry['size'];
                if ($total > 96 * 1024 * 1024) {
                    $this->invalid('Isi file Excel setelah dibuka melebihi batas 96 MB.');
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function readRows(string $path): array
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                if ($this->normalize($sheet->getName()) !== 'DATA MASTER') {
                    continue;
                }

                $columns = [];
                $rows = [];
                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number === 1) {
                        $columns = $this->columns($row->toArray());
                        continue;
                    }
                    if ($number > 2001) {
                        $this->invalid('DATA MASTER dapat memuat maksimal 2.000 baris jadwal per file.');
                    }
                    $data = $this->readRow($row->getCells(), $columns, $number);
                    if ($data !== null) {
                        $rows[] = $data;
                    }
                }

                if ($rows === []) {
                    $this->invalid('Lembar DATA MASTER belum berisi jadwal ujian.');
                }

                return $rows;
            }

            $this->invalid('Lembar DATA MASTER tidak ditemukan. Gunakan format RAW Master.');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            $this->invalid('File RAW Master tidak valid atau tidak dapat dibaca.');
        } finally {
            $reader->close();
        }
    }

    private function columns(array $headers): array
    {
        $columns = [];
        foreach ($headers as $position => $header) {
            $title = explode(' (WAJIB DIISI)', $this->normalize(is_string($header) ? $header : ''), 2)[0];
            $field = self::HEADERS[$title] ?? null;
            if ($field === null) {
                continue;
            }
            if (isset($columns[$field])) {
                $this->invalid('Header '.$title.' muncul lebih dari sekali di DATA MASTER.');
            }
            $columns[$field] = $position;
        }

        if (array_diff(['course_code', 'class', 'method', 'date', 'start', 'end'], array_keys($columns))) {
            $this->invalid('Header DATA MASTER harus memuat Kode MK, Kelas, Metode Pelaksanaan, Jadwal Ujian Fix, Waktu Mulai, dan Waktu Selesai.');
        }

        return $columns;
    }

    private function readRow(array $cells, array $columns, int $number): ?array
    {
        $values = $errors = [];
        foreach ($columns as $field => $position) {
            $cell = $cells[$position] ?? null;
            $value = $cell?->getValue();
            if ($cell instanceof FormulaCell) {
                $value = in_array($field, ['room_2', 'proctor_2'], true) ? $cell->getComputedValue() : null;
                if ($value === null) {
                    $errors[] = 'Ada formula tanpa hasil yang tersimpan atau pada kolom yang harus diisi langsung.';
                }
            } elseif ($cell instanceof ErrorCell) {
                $value = null;
                $errors[] = 'Ada sel Excel dengan hasil error.';
            }
            if ($value !== null && ! is_scalar($value)
                && ! ($value instanceof DateTimeInterface && in_array($field, ['date', 'proposed_date', 'start', 'end'], true))) {
                $errors[] = 'Ada sel dengan tipe nilai yang tidak sesuai.';
                $value = null;
            }
            $values[$field] = is_string($value) ? trim($value) : $value;
        }

        if ($errors === [] && array_filter($values, fn ($v) => $v !== null && $v !== '') === []) {
            return null;
        }

        $code = $this->normalize(is_scalar($values['course_code']) ? (string) $values['course_code'] : '');
        $class = $this->normalize(is_scalar($values['class']) ? (string) $values['class'] : '');
        $date = $this->formatDate($values['date']);
        $start = $this->formatTime($values['start']);
        $end = $this->formatTime($values['end']);

        return [
            'row' => $number, 'key' => $this->classKey($code, $class), 'course_code' => $code, 'class' => $class,
            'date' => $date, 'start' => $start, 'end' => $end, 'errors' => array_values(array_unique($errors)),
            'values' => $values, 'notes' => [],
        ];
    }

    private function reviewRow(ExamPeriod $period, array &$row, array $participants, bool $duplicate): void
    {
        $v = $row['values'];
        $row['participants'] = count($participants);
        $row['split'] = str_starts_with($this->normalize((string) ($v['split'] ?? '')), 'DIBAGI 2');
        $row['odd'] = $row['even'] = 0;
        $noExam = $this->normalize((string) ($v['assessment'] ?? '')) === 'TIDAK ADA ASSESSMEN BERSAMA';
        if ($row['course_code'] === '' || $row['class'] === '') {
            $row['errors'][] = 'Kode MK dan kelas wajib diisi.';
        } elseif (mb_strlen($row['course_code']) > 255 || mb_strlen($row['class']) > 255) {
            $row['errors'][] = 'Kode MK atau kelas melebihi batas 255 karakter.';
        } elseif ($duplicate) {
            $row['errors'][] = 'Kombinasi kode MK dan kelas muncul lebih dari sekali.';
        }
        if (mb_strlen((string) ($v['course_name'] ?? '')) > 255) {
            $row['errors'][] = 'Nama mata kuliah melebihi batas 255 karakter.';
        }
        if (! $noExam && $participants === []) {
            $row['notes'][] = 'Peserta belum ditemukan di KRS semester yang dipilih.';
        }
        if (is_numeric($v['expected'] ?? null) && (int) $v['expected'] !== $row['participants']) {
            $row['notes'][] = 'Jumlah mahasiswa di Excel berbeda dari KRS.';
        }
        if ($row['split']) {
            foreach ($participants as $nim) {
                if (! is_string($nim) || preg_match('/^[0-9]+$/D', $nim) !== 1) {
                    $row['errors'][] = 'Ada NIM KRS yang tidak dapat dibagi menurut digit terakhir.';
                    break;
                }
                $row[(int) substr($nim, -1) % 2 ? 'odd' : 'even']++;
            }
        }
        if (! $noExam) {
            $this->reviewSlot($period, $row);
        }

        $row['status'] = match (true) {
            $row['errors'] !== [] => 'Gagal validasi',
            $noExam => 'Tanpa asesmen',
            $row['notes'] !== [] => 'Perlu ditinjau',
            default => 'Siap dilanjutkan',
        };
    }

    private function reviewSlot(ExamPeriod $period, array &$row): void
    {
        $values = $row['values'];
        if ($row['date'] === null || $row['start'] === null || $row['end'] === null) {
            $row['notes'][] = 'Tanggal atau jam final belum lengkap atau perlu diperiksa.';
            return;
        }
        if ($row['start'] >= $row['end']) {
            $row['errors'][] = 'Jam selesai harus setelah jam mulai.';
            return;
        }
        if ($row['date'].' '.$row['start'] < $period->exam_starts_at->format('Y-m-d H:i')
            || $row['date'].' '.$row['end'] > $period->exam_ends_at->format('Y-m-d H:i')) {
            $row['errors'][] = 'Tanggal atau jam final berada di luar rentang pelaksanaan ujian.';
        }
        $method = $this->normalize((string) $values['method']);
        if ($method === 'DIKERJAKAN ONSITE DI KAMPUS (DI DALAM KELAS)') {
            $first = $this->normalize((string) ($values['room_1'] ?? ''));
            $second = $this->normalize((string) ($values['room_2'] ?? ''));
            if (in_array($first, ['', '-'], true) || ($row['split'] && in_array($second, ['', '-'], true))) {
                $row['notes'][] = 'Slot sudah lengkap. Ruang ujian perlu dicari.';
            } elseif ($row['split'] && $first === $second) {
                $row['errors'][] = 'Ruang NIM ganjil dan genap harus berbeda.';
            }
        } elseif ($method !== 'TAKE HOME ATAU DIKERJAKAN FROM ANYWHERE') {
            $row['notes'][] = 'Periksa metode pelaksanaan ujian.';
        }
    }

    private function classKey(string $code, string $class): string
    {
        return $this->normalize($code)."\0".$this->normalize($class);
    }

    private function normalize(string $value): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    private function formatDate(mixed $value): ?string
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

        return null;
    }

    private function formatTime(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('s') === '00' ? $value->format('H:i') : null;
        }
        if (is_float($value) || is_int($value)) {
            $minutes = (int) round($value * 1440);
            if ($value >= 0 && $minutes < 1440 && abs($value * 1440 - $minutes) < 0.000001) {
                return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            }
        }
        if (is_string($value) && preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)(?::00)?$/D', $value, $parts)) {
            return sprintf('%02d:%02d', $parts[1], $parts[2]);
        }

        return null;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }
}
