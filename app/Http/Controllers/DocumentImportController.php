<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessDocumentImportBatch;
use App\Models\DocumentCategory;
use App\Models\DocumentImportBatch;
use App\Models\DocumentImportRow;
use App\Services\DocumentImportParser;
use App\Services\DocumentImportTemplateService;
use App\Services\DocumentImportValidator;
use App\Services\DocumentImportZipExtractor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DocumentImportController extends Controller
{
    /**
     * Tampilkan formulir impor massal dokumen.
     */
    public function create()
    {
        $user = auth()->user();
        if (!$user->can('document_create') && !$user->can('document_update')) {
            abort(403, 'Anda tidak memiliki hak akses untuk melakukan impor dokumen.');
        }

        $tab = request('tab') ?: (request('mode') === 'update' ? 'update' : 'excel');
        return redirect()->route('documents.create', array_merge(['tab' => $tab], request()->query()));
    }

    /**
     * Unduh berkas template impor (XLSX atau CSV).
     */
    public function template(Request $request, DocumentImportTemplateService $service)
    {
        $user = auth()->user();
        if (!$user->can('document_create') && !$user->can('document_update')) {
            abort(403);
        }

        $format = strtolower($request->query('format', 'xlsx'));
        $tempPath = tempnam(sys_get_temp_dir(), 'tpl_');

        if ($format === 'csv') {
            $csvFile = $tempPath . '.csv';
            $service->generateCsv($csvFile, $user);
            return response()->streamDownload(function () use ($csvFile) {
                readfile($csvFile);
                @unlink($csvFile);
            }, 'Template_Import_Dokumen.csv', [
                'Content-Type' => 'text/csv; charset=UTF-8',
            ]);
        }

        $xlsxFile = $tempPath . '.xlsx';
        $service->generateXlsx($xlsxFile, $user);
        return response()->streamDownload(function () use ($xlsxFile) {
            readfile($xlsxFile);
            @unlink($xlsxFile);
        }, 'Template_Import_Dokumen.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Unggah berkas Excel/CSV dan berkas pendukung, parse, dan simpan di staging.
     */
    public function store(
        Request $request,
        DocumentImportParser $parser,
        DocumentImportZipExtractor $zipExtractor
    ) {
        $user = auth()->user();
        $mode = $request->input('mode', 'upload');

        if ($mode === 'upload' && !$user->can('document_create')) {
            abort(403, 'Anda tidak memiliki izin mengunggah dokumen baru.');
        }
        if ($mode === 'update' && !$user->can('document_update')) {
            abort(403, 'Anda tidak memiliki izin memperbarui dokumen.');
        }

        // Normalisasi nama input berkas spreadsheet jika menggunakan 'file_excel'
        if (!$request->hasFile('excel_file') && $request->hasFile('file_excel')) {
            $request->files->set('excel_file', $request->file('file_excel'));
        }

        $request->validate([
            'mode'              => 'required|in:upload,update',
            'excel_file'        => 'required|file|max:20480', // 20 MB
            'zip_file'          => 'nullable|file|mimes:zip|max:524288', // 500 MB
            'files'             => 'nullable|array',
            'files.*'           => 'file|max:20480', // 20 MB per file
            'allow_unknown_nim' => 'nullable|boolean',
        ], [
            'excel_file.required' => 'Berkas Excel / CSV wajib diunggah.',
            'excel_file.file'     => 'Berkas Excel / CSV tidak valid.',
            'excel_file.max'      => 'Ukuran berkas Excel / CSV maksimal 20 MB.',
        ]);

        $allowUnknownNim = $request->boolean('allow_unknown_nim');

        $excelUploaded = $request->file('excel_file') ?: $request->file('file_excel');
        $excelExt = strtolower($excelUploaded->getClientOriginalExtension());
        if (!in_array($excelExt, ['xlsx', 'csv', 'xls', 'txt'])) {
            return back()->withInput()->withErrors(['excel_file' => 'Format berkas template harus berupa .xlsx atau .csv.']);
        }

        // Pindahkan ke file sementara terlebih dahulu untuk parsing dan validasi awal
        $tempExcelPath = tempnam(sys_get_temp_dir(), 'doc_import_') . '.' . $excelExt;
        $excelUploaded->move(dirname($tempExcelPath), basename($tempExcelPath));

        try {
            $parsedRows = $parser->parse($tempExcelPath);
        } catch (\InvalidArgumentException $e) {
            @unlink($tempExcelPath);
            return back()->withInput()->withErrors(['excel_file' => $e->getMessage()]);
        } catch (\OverflowException $e) {
            @unlink($tempExcelPath);
            return back()->withInput()->withErrors(['excel_file' => $e->getMessage()]);
        } catch (\Throwable $e) {
            @unlink($tempExcelPath);
            return back()->withInput()->withErrors(['excel_file' => 'Gagal membaca berkas Excel/CSV: ' . $e->getMessage()]);
        }

        if (empty($parsedRows)) {
            @unlink($tempExcelPath);
            return back()->withInput()->withErrors(['excel_file' => 'Berkas template kosong atau tidak memiliki baris data untuk diimpor.']);
        }

        // Hanya buat batch setelah berkas dipastikan valid dan memiliki baris data
        $hasIgnoredDocType = $parser->hasIgnoredDocumentType();
        $batch = DocumentImportBatch::create([
            'user_id' => $user->id,
            'mode'    => $mode,
            'status'  => 'staging',
            'summary' => [
                'allow_unknown_nim'         => $allowUnknownNim,
                'has_ignored_document_type' => $hasIgnoredDocType,
                'notes'                     => $hasIgnoredDocType ? ['kolom Jenis Dokumen diabaikan'] : [],
            ],
        ]);

        $stagingDir = "imports/{$batch->id}";
        Storage::disk('private')->makeDirectory($stagingDir);

        try {
            // Pindahkan file template ke direktori staging permanen batch
            $excelLocalPath = Storage::disk('private')->path("{$stagingDir}/template.{$excelExt}");
            rename($tempExcelPath, $excelLocalPath);
            $batch->update(['file_path' => "{$stagingDir}/template.{$excelExt}"]);

            // Tangani berkas fisik untuk mode Upload
            $uploadedFilesMap = [];
            if ($mode === 'upload') {
                $filesDir = "{$stagingDir}/files";
                Storage::disk('private')->makeDirectory($filesDir);
                $realFilesDir = Storage::disk('private')->path($filesDir);

                // Ekstrak ZIP dari input dedicated jika ada
                if ($request->hasFile('zip_file')) {
                    $zipUploaded = $request->file('zip_file');
                    $zipExtracted = $zipExtractor->extract($zipUploaded->getRealPath(), $realFilesDir);
                    foreach ($zipExtracted as $name => $path) {
                        $uploadedFilesMap[strtolower($name)] = $path;
                    }
                }

                // Simpan berkas dari array 'files' (mendukung berkas individual maupun berkas .zip di dalamnya)
                if ($request->hasFile('files')) {
                    foreach ($request->file('files') as $f) {
                        if (!$f) {
                            continue;
                        }
                        $orig = $f->getClientOriginalName();
                        $ext = strtolower($f->getClientOriginalExtension());
                        if ($ext === 'zip') {
                            $zipExtracted = $zipExtractor->extract($f->getRealPath(), $realFilesDir);
                            foreach ($zipExtracted as $name => $path) {
                                $uploadedFilesMap[strtolower($name)] = $path;
                            }
                        } else {
                            $destPath = $realFilesDir . DIRECTORY_SEPARATOR . $orig;
                            $f->move($realFilesDir, $orig);
                            $uploadedFilesMap[strtolower($orig)] = $destPath;
                        }
                    }
                }
            }

            // Validasi baris-baris
            $validator = new DocumentImportValidator(
                $mode,
                $user,
                $allowUnknownNim,
                false,
                $uploadedFilesMap,
                false
            );

            $validatedRows = $validator->validateBatch($parsedRows);

            // Simpan baris-baris ke database
            $okCount = 0;
            $warningCount = 0;
            $errorCount = 0;

            foreach ($validatedRows as $i => $vr) {
                $rowNumber = $parsedRows[$i]['_row_number'] ?? ($i + 2);
                $status = $vr['status'];

                if ($status === 'ok') $okCount++;
                elseif ($status === 'warning') $warningCount++;
                elseif ($status === 'error') $errorCount++;

                DocumentImportRow::create([
                    'batch_id'      => $batch->id,
                    'row_number'    => $rowNumber,
                    'original_name' => $vr['original_name'],
                    'data'          => $vr,
                    'status'        => $status,
                    'messages'      => $vr['messages'],
                    'document_id'   => $vr['document_id'] ?? null,
                ]);
            }

            $batch->update([
                'summary' => [
                    'total'                     => count($validatedRows),
                    'ok'                        => $okCount,
                    'warning'                   => $warningCount,
                    'error'                     => $errorCount,
                    'skipped'                   => 0,
                    'mode'                      => $mode,
                    'allow_unknown_nim'         => $allowUnknownNim,
                    'has_ignored_document_type' => $hasIgnoredDocType,
                    'notes'                     => $hasIgnoredDocType ? ['kolom Jenis Dokumen diabaikan'] : [],
                ],
            ]);

            activity('document_import_batch')
                ->performedOn($batch)
                ->withProperties([
                    'batch_id' => $batch->id,
                    'mode'     => $mode,
                    'total'    => count($validatedRows),
                    'errors'   => $errorCount,
                ])
                ->log("Membuat batch import dokumen ({$mode}) dengan " . count($validatedRows) . " baris");

            return redirect()->route('documents.import.preview', $batch);

        } catch (\Throwable $e) {
            Storage::disk('private')->deleteDirectory($stagingDir);
            $batch->delete();
            return back()->withInput()->withErrors(['excel_file' => 'Terjadi kesalahan saat memproses batch: ' . $e->getMessage()]);
        }
    }

    /**
     * Halaman pratinjau batch impor.
     */
    public function preview(DocumentImportBatch $batch)
    {
        $this->authorizeBatchAccess($batch);

        $rows = $batch->rows()->paginate(50);
        $summary = $batch->summary ?? [
            'total'   => $batch->rows()->count(),
            'ok'      => $batch->rows()->where('status', 'ok')->count(),
            'warning' => $batch->rows()->where('status', 'warning')->count(),
            'error'   => $batch->rows()->where('status', 'error')->count(),
            'skipped' => $batch->rows()->where('status', 'skipped')->count(),
        ];

        $hasUnignoredErrors = false;
        foreach ($batch->rows()->where('status', 'error')->get() as $errRow) {
            $messages = $errRow->messages ?? [];
            foreach ($messages as $m) {
                $text = is_array($m) ? ($m['text'] ?? $m['message'] ?? '') : (string) $m;
                if (!str_contains($text, 'Dokumen non-publik akan diubah menjadi publik')
                    && !str_contains($text, 'Dokumen publik akan diubah menjadi non-publik')) {
                    $hasUnignoredErrors = true;
                    break 2;
                }
            }
        }

        // Hitung ringkasan perubahan kategori di Mode Update
        $categoryTransitions = [];
        $nonPublicToPublicCount = 0;
        $publicToNonPublicCount = 0;
        $nonPublicToPublicSummary = [];
        $publicToNonPublicSummary = [];

        if ($batch->mode === 'update') {
            $allActiveRows = $batch->rows()->whereIn('status', ['ok', 'warning', 'error'])->get();
            foreach ($allActiveRows as $r) {
                $diff = $r->data['diff'] ?? [];
                if (!empty($diff['access_group'])) {
                    $oldCat = $diff['access_group']['old'] ?? 'Unknown';
                    $newCat = $diff['access_group']['new'] ?? 'Unknown';
                    if ($oldCat !== $newCat) {
                        $key = "{$oldCat} -> {$newCat}";
                        $isEscalation = (strtolower($newCat) === 'publik' && strtolower($oldCat) !== 'publik');
                        $isDeescalation = (strtolower($oldCat) === 'publik' && strtolower($newCat) !== 'publik');

                        if ($isEscalation) {
                            $nonPublicToPublicCount++;
                            $nonPublicToPublicSummary[$key] = ($nonPublicToPublicSummary[$key] ?? 0) + 1;
                        } elseif ($isDeescalation) {
                            $publicToNonPublicCount++;
                            $publicToNonPublicSummary[$key] = ($publicToNonPublicSummary[$key] ?? 0) + 1;
                        }

                        if (!isset($categoryTransitions[$key])) {
                            $categoryTransitions[$key] = [
                                'from'            => $oldCat,
                                'to'              => $newCat,
                                'label'           => "{$oldCat} -> {$newCat}",
                                'count'           => 0,
                                'is_escalation'   => $isEscalation,
                                'is_deescalation' => $isDeescalation,
                            ];
                        }
                        $categoryTransitions[$key]['count']++;
                    }
                }
            }
        }

        $nonPublicToPublicText = collect($nonPublicToPublicSummary)->map(fn($cnt, $k) => "{$cnt} dokumen: {$k}")->implode(', ');
        $publicToNonPublicText = collect($publicToNonPublicSummary)->map(fn($cnt, $k) => "{$cnt} dokumen: {$k}")->implode(', ');

        $failedRows = collect();
        if ($batch->isCompleted() || $batch->isFailed()) {
            $failedRows = $batch->rows()->where('status', 'error')->get();
        }

        $totalRowsCount = $batch->rows()->count();
        $processedRowsCount = $batch->rows()->where(function ($q) {
            $q->whereNotNull('applied_at')
              ->orWhere('status', 'skipped')
              ->orWhere(function ($sub) {
                  $sub->where('status', 'error')->whereNotNull('messages');
              });
        })->count();

        return view('documents.import.preview', compact(
            'batch',
            'rows',
            'summary',
            'hasUnignoredErrors',
            'categoryTransitions',
            'nonPublicToPublicCount',
            'publicToNonPublicCount',
            'nonPublicToPublicText',
            'publicToNonPublicText',
            'failedRows',
            'totalRowsCount',
            'processedRowsCount'
        ));
    }

    /**
     * Edit baris di tempat (inline edit) dan validasi ulang baris tersebut.
     */
    public function updateRow(Request $request, DocumentImportBatch $batch, DocumentImportRow $row)
    {
        $this->authorizeBatchAccess($batch);

        if ($row->batch_id !== $batch->id) {
            abort(404);
        }

        $inputData = $request->validate([
            'new_name' => 'nullable|string',
            'nim'      => 'nullable|string',
            'keywords'      => 'nullable|string',
            'folder'        => 'nullable|string',
            'role'          => 'nullable|string',
        ]);

        $currentData = $row->data ?? [];
        $parsed = $currentData['parsed_data'] ?? [];

        foreach ($inputData as $k => $v) {
            if ($v !== null) {
                $parsed[$k] = $v;
            }
        }

        $batchSummary = $batch->summary ?? [];
        $allowUnknownNim = (bool) ($batchSummary['allow_unknown_nim'] ?? true);
        $allowPublicToNonPublic = (bool) ($batchSummary['allow_public_to_non_public'] ?? true);
        $allowNonPublicToPublic = (bool) ($batchSummary['allow_non_public_to_public'] ?? false);

        $validator = new DocumentImportValidator(
            $batch->mode,
            auth()->user(),
            $allowUnknownNim,
            $allowPublicToNonPublic,
            [],
            $allowNonPublicToPublic
        );

        $validated = $validator->validateRow($parsed);

        $row->update([
            'data'     => $validated,
            'status'   => $validated['status'],
            'messages' => $validated['messages'],
        ]);

        $this->recalculateBatchSummary($batch);

        return response()->json([
            'ok'      => true,
            'status'  => $row->status,
            'messages'=> $row->messages,
            'summary' => $batch->summary,
        ]);
    }

    /**
     * Toggle abaikan / lewati baris (skip).
     */
    public function toggleSkip(DocumentImportBatch $batch, DocumentImportRow $row)
    {
        $this->authorizeBatchAccess($batch);

        if ($row->batch_id !== $batch->id) {
            abort(404);
        }

        if ($row->status === 'skipped') {
            $messages = $row->messages ?? [];
            $hasError = collect($messages)->contains('type', 'error');
            $row->update(['status' => $hasError ? 'error' : 'ok']);
        } else {
            $row->update(['status' => 'skipped']);
        }

        $this->recalculateBatchSummary($batch);

        return back()->with('success', "Status baris #{$row->row_number} berhasil diubah.");
    }

    /**
     * Konfirmasi impor dan jalankan queue job.
     */
    public function confirm(Request $request, DocumentImportBatch $batch)
    {
        $this->authorizeBatchAccess($batch);

        $user = auth()->user();
        if ($batch->mode === 'upload' && !$user->can('document_create')) {
            abort(403);
        }
        if ($batch->mode === 'update' && !$user->can('document_update')) {
            abort(403);
        }

        // Validasi ulang: pastikan tidak ada baris error yang belum diabaikan
        $hasErrors = $batch->rows()->where('status', 'error')->exists();
        if ($hasErrors) {
            return back()->withErrors(['confirm' => 'Tidak dapat melanjutkan impor. Masih terdapat baris yang memiliki status error. Mohon perbaiki atau abaikan baris tersebut.']);
        }

        // Server-side re-validation bila di Mode Update terdapat dokumen non-publik <-> publik
        if ($batch->mode === 'update') {
            $allowNonPublicToPublic = $request->boolean('allow_non_public_to_public') || !empty($batch->summary['allow_non_public_to_public']);
            $allowPublicToNonPublic = $request->boolean('allow_public_to_non_public') || !empty($batch->summary['allow_public_to_non_public']);

            // 1. Petugas sama sekali tidak boleh memindahkan dokumen ke atau dari non-publik
            if ($user->hasRole(['Petugas', 'petugas'])) {
                $hasPetugasViolation = false;
                $activeRows = $batch->rows()->whereIn('status', ['ok', 'warning'])->get();
                foreach ($activeRows as $actRow) {
                    $rowData = $actRow->data ?? [];
                    $docId = $actRow->document_id ?? ($rowData['document_id'] ?? null);
                    $targetAg = $rowData['parsed_data']['access_group'] ?? null;
                    if ($docId) {
                        $doc = \App\Models\Document::find($docId);
                        $isOldNonPublic = $doc && !$doc->isPublic();
                        $isTargetNonPublic = $targetAg !== null && $targetAg !== \App\Enums\AccessGroup::PUBLIK->value;
                        if ($isOldNonPublic || $isTargetNonPublic) {
                            $hasPetugasViolation = true;
                            $messages = $actRow->messages ?? [];
                            $messages[] = [
                                'type'    => 'error',
                                'message' => 'Petugas tidak diizinkan memindahkan dokumen ke atau dari kategori non-publik.',
                                'text'    => 'Petugas tidak diizinkan memindahkan dokumen ke atau dari kategori non-publik.',
                            ];
                            $actRow->update([
                                'status'   => 'error',
                                'messages' => $messages,
                            ]);
                        }
                    }
                }

                if ($hasPetugasViolation) {
                    $this->recalculateBatchSummary($batch);
                    return back()->withErrors(['confirm' => 'Petugas tidak diizinkan memindahkan dokumen ke atau dari kategori non-publik.']);
                }
            }

            // 2. Cek apakah ada perpindahan yang membutuhkan persetujuan
            $hasUnauthorizedPublicShift = false;
            $hasUnauthorizedNonPublicShift = false;
            $activeRows = $batch->rows()->whereIn('status', ['ok', 'warning'])->get();

            foreach ($activeRows as $actRow) {
                $rowData = $actRow->data ?? [];
                $docId = $actRow->document_id ?? ($rowData['document_id'] ?? null);
                $targetAg = $rowData['parsed_data']['access_group'] ?? null;
                if ($docId) {
                    $doc = \App\Models\Document::find($docId);
                    if ($doc) {
                        $isOldPublic = $doc->isPublic();
                        $isTargetPublic = $targetAg === \App\Enums\AccessGroup::PUBLIK->value;

                        // Non-publik -> Publik
                        if (!$isOldPublic && $isTargetPublic && !$allowNonPublicToPublic) {
                            $hasUnauthorizedPublicShift = true;
                        }

                        // Publik -> Non-publik
                        if ($isOldPublic && !$isTargetPublic && !$allowPublicToNonPublic) {
                            $hasUnauthorizedNonPublicShift = true;
                        }
                    }
                }
            }

            if ($hasUnauthorizedPublicShift) {
                return back()->withErrors(['confirm' => 'Persetujuan diperlukan: Terdapat dokumen non-publik yang akan diubah menjadi publik. Mohon centang persetujuan di pratinjau.']);
            }

            if ($hasUnauthorizedNonPublicShift) {
                return back()->withErrors(['confirm' => 'Persetujuan diperlukan: Terdapat dokumen publik yang akan diturunkan menjadi non-publik. Mohon centang persetujuan di pratinjau.']);
            }

            $currentSummary = $batch->summary ?? [];
            $batch->update([
                'summary' => array_merge($currentSummary, [
                    'allow_non_public_to_public' => $allowNonPublicToPublic,
                    'allow_public_to_non_public' => $allowPublicToNonPublic,
                ]),
            ]);

            // Jika persetujuan diberikan, pulihkan status baris yang sebelumnya error karena izin tersebut
            if ($allowNonPublicToPublic || $allowPublicToNonPublic) {
                foreach ($batch->rows()->where('status', 'error')->get() as $errRow) {
                    $messages = $errRow->messages ?? [];
                    $filteredMessages = array_filter($messages, function ($m) use ($allowNonPublicToPublic, $allowPublicToNonPublic) {
                        $text = is_array($m) ? ($m['text'] ?? $m['message'] ?? '') : (string) $m;
                        if ($allowNonPublicToPublic && str_contains($text, 'Dokumen non-publik akan diubah menjadi publik')) {
                            return false;
                        }
                        if ($allowPublicToNonPublic && str_contains($text, 'Dokumen publik akan diubah menjadi non-publik')) {
                            return false;
                        }
                        return true;
                    });

                    $hasRemainingErrors = false;
                    foreach ($filteredMessages as $m) {
                        if (is_array($m) && ($m['type'] ?? '') === 'error') {
                            $hasRemainingErrors = true;
                            break;
                        }
                    }

                    if (!$hasRemainingErrors) {
                        $errRow->update([
                            'status'   => 'ok',
                            'messages' => array_values($filteredMessages),
                        ]);
                    }
                }
                $this->recalculateBatchSummary($batch);
            }
        }

        $batch->update(['status' => 'processing']);

        activity('document_import_batch')
            ->performedOn($batch)
            ->withProperties(['batch_id' => $batch->id, 'mode' => $batch->mode])
            ->log("Mengonfirmasi eksekusi batch import dokumen ({$batch->mode})");

        // Dispatch job ke queue
        ProcessDocumentImportBatch::dispatch($batch->id, $user->id);

        return redirect()->route('documents.import.preview', $batch)
            ->with('success', 'Batch impor sedang diproses.');
    }

    /**
     * Batalkan batch impor dan bersihkan berkas sementara.
     */
    public function cancel(DocumentImportBatch $batch)
    {
        $this->authorizeBatchAccess($batch);

        $batch->update(['status' => 'cancelled']);

        $dir = "imports/{$batch->id}";
        if (Storage::disk('private')->exists($dir)) {
            Storage::disk('private')->deleteDirectory($dir);
        }

        activity('document_import_batch')
            ->performedOn($batch)
            ->withProperties(['batch_id' => $batch->id])
            ->log("Membatalkan batch import dokumen ID {$batch->id}");

        return redirect()->route('documents.create', ['tab' => $batch->mode === 'update' ? 'update' : 'excel'])
            ->with('success', 'Batch impor telah dibatalkan dan berkas sementara telah dibersihkan.');
    }

    /**
     * Status polling endpoint (JSON).
     */
    public function status(DocumentImportBatch $batch)
    {
        $this->authorizeBatchAccess($batch);

        $total = $batch->rows()->count();
        $processed = $batch->rows()->where(function ($q) {
            $q->whereNotNull('applied_at')
              ->orWhere('status', 'skipped')
              ->orWhere(function ($sub) {
                  $sub->where('status', 'error')->whereNotNull('messages');
              });
        })->count();

        return response()->json([
            'status'    => $batch->status,
            'summary'   => $batch->summary,
            'total'     => $total,
            'processed' => $processed,
        ]);
    }

    protected function authorizeBatchAccess(DocumentImportBatch $batch): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401);
        }

        // Hanya pemilik batch yang dapat mengakses pratinjau dan tindakan batch (selain itu 404 identik)
        if ($batch->user_id !== $user->id) {
            abort(404);
        }
    }

    protected function recalculateBatchSummary(DocumentImportBatch $batch): void
    {
        $total = $batch->rows()->count();
        $ok = $batch->rows()->where('status', 'ok')->count();
        $warning = $batch->rows()->where('status', 'warning')->count();
        $error = $batch->rows()->where('status', 'error')->count();
        $skipped = $batch->rows()->where('status', 'skipped')->count();

        $existingSummary = $batch->summary ?? [];

        $batch->update([
            'summary' => array_merge($existingSummary, [
                'total'   => $total,
                'ok'      => $ok,
                'warning' => $warning,
                'error'   => $error,
                'skipped' => $skipped,
                'mode'    => $batch->mode,
            ]),
        ]);
    }
}
