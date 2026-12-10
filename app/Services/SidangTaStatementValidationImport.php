<?php

namespace App\Services;

use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;
use ZipArchive;

class SidangTaStatementValidationImport
{
    private const MAX_ARCHIVE_ENTRIES = 512;

    private const MAX_UNCOMPRESSED_BYTES = 32 * 1024 * 1024;

    private const STATUSES = [
        'belum' => 'unvalidated',
        'belum validasi' => 'unvalidated',
        'sudah' => 'validated',
        'sudah validasi' => 'validated',
        'pending' => 'pending',
    ];

    public function import(SidangTaPeriod $period, string $path): array
    {
        $this->validateArchive($path);
        $result = ['processed' => 0, 'skipped' => [], 'errors' => []];
        $byNim = [];
        foreach ($this->readRows($path) as $row => [$nimCell, $statusCell]) {
            $nimValue = $nimCell?->getValue();
            $status = $statusCell?->getValue();
            $nim = is_int($nimValue) || is_string($nimValue) ? trim((string) $nimValue) : '';
            $statusText = is_string($status) ? strtolower(trim($status)) : $status;
            if (($nimValue === null || (is_string($nimValue) && $nim === '')) && ($statusText === null || $statusText === '')) {
                continue;
            }

            $entry = ['row' => $row, 'nim' => preg_match('/^[0-9]{1,20}$/D', $nim) ? $nim : ''];
            if ($nimCell instanceof FormulaCell || $statusCell instanceof FormulaCell) {
                $result['errors'][] = $entry + ['message' => 'Kolom NIM dan Status harus berisi nilai langsung tanpa formula.'];
            } elseif ($entry['nim'] === '') {
                $result['errors'][] = $entry + ['message' => 'NIM wajib berisi angka.'];
            } elseif ($statusText === null || $statusText === '') {
                $result['skipped'][] = $entry + ['message' => 'Status kosong. Status tersimpan tetap dipakai.'];
            } elseif (! is_string($statusText) || ! isset(self::STATUSES[$statusText])) {
                $result['errors'][] = $entry + ['message' => 'Status tidak dikenal. Gunakan Sudah, Belum, atau Pending.'];
            } else {
                $byNim[$nim][] = $entry + ['status' => self::STATUSES[$statusText]];
            }
        }

        $result = DB::transaction(function () use ($period, $byNim, $result) {
            $registrations = SidangTaRegistration::where('sidang_ta_period_id', $period->id)
                ->whereIn('student_number', array_map('strval', array_keys($byNim)))
                ->orderBy('id')->lockForUpdate()->get(['id', 'student_number'])
                ->groupBy('student_number');
            $updates = [];

            foreach ($byNim as $nim => $entries) {
                $matches = $registrations->get($nim, collect());
                if (count(array_unique(array_column($entries, 'status'))) > 1) {
                    $message = 'NIM duplikat memiliki status berbeda.';
                } elseif ($matches->count() !== 1) {
                    $message = $matches->isEmpty()
                        ? 'Pengajuan dengan NIM ini tidak ditemukan pada periode terpilih.'
                        : 'Ada lebih dari satu pengajuan dengan NIM ini pada periode terpilih.';
                } else {
                    $message = null;
                }
                foreach ($entries as $index => $entry) {
                    if ($message !== null) {
                        $result['errors'][] = $entry + ['message' => $message];
                    } elseif ($index > 0) {
                        $result['skipped'][] = $entry + ['message' => 'Baris duplikat dengan status yang sama.'];
                    } else {
                        $updates[$entry['status']][] = $matches->first()->id;
                        $result['processed']++;
                    }
                }
            }

            foreach ($updates as $status => $ids) {
                DB::table('sidang_ta_registrations')->whereIn('id', $ids)->where('statement_validation_status', '!=', $status)
                    ->update(['statement_validation_status' => $status]);
            }

            return $result;
        }, 3);

        foreach (['errors', 'skipped'] as $key) {
            usort($result[$key], fn ($a, $b) => $a['row'] <=> $b['row']);
        }

        return $result;
    }

    private function validateArchive(string $path): void
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw ValidationException::withMessages(['file' => 'Arsip Excel tidak dapat dibaca.']);
        }

        try {
            $bytes = 0;
            if ($archive->numFiles > self::MAX_ARCHIVE_ENTRIES) {
                throw ValidationException::withMessages(['file' => 'File Excel memiliki terlalu banyak bagian. Gunakan file rekap yang lebih sederhana.']);
            }
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if ($entry === false) {
                    throw ValidationException::withMessages(['file' => 'Arsip Excel tidak dapat dibaca.']);
                }
                $bytes += $entry['size'];
                if ($bytes > self::MAX_UNCOMPRESSED_BYTES) {
                    throw ValidationException::withMessages(['file' => 'Isi file Excel setelah dibuka melebihi batas 32 MB. Pisahkan data ke beberapa file.']);
                }
            }
        } finally {
            $archive->close();
        }
    }

    private function readRows(string $path): iterable
    {
        $options = new Options;
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                $columns = null;
                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($number === 1) {
                        $headers = array_map(fn ($value) => is_string($value) ? strtolower(trim($value)) : '', $row->toArray());
                        $nim = array_keys($headers, 'nim', true);
                        $status = array_keys($headers, 'status', true);
                        if (count($nim) !== 1 || count($status) !== 1) {
                            continue 2;
                        }
                        $columns = [$nim[0], $status[0]];

                        continue;
                    }
                    if ($number > 5001) {
                        throw ValidationException::withMessages(['file' => 'Maksimal 5.000 baris data per file Excel.']);
                    }

                    $cells = $row->getCells();
                    yield $number => [$cells[$columns[0]] ?? null, $cells[$columns[1]] ?? null];
                }
                if ($columns !== null) {
                    return;
                }
            }
            throw ValidationException::withMessages(['file' => 'Baris header Excel harus memiliki kolom NIM dan Status.']);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['file' => 'File Excel validasi surat pernyataan tidak dapat dibaca.']);
        } finally {
            $reader->close();
        }
    }
}
