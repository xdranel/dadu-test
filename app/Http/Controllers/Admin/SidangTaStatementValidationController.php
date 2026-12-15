<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Services\SidangTaStatementValidationImport;
use App\Services\SidangTaRegistrationReview;
use App\Support\ReviewPagination;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SidangTaStatementValidationController extends Controller
{
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $writer->getCurrentSheet()->setName('Rekap');
            $writer->addRow(Row::fromValues(['NIM', 'Status']));
            $writer->addRow(Row::fromValues(['0000000000', 'Pending']));
            $writer->close();
        }, 'Template_Validasi_Surat_Pernyataan.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function update(Request $request, SidangTaRegistrationReview $review): RedirectResponse
    {
        $data = $request->validate([
            'validation_status' => ['nullable', 'required_without:status', Rule::in(array_keys(SidangTaRegistration::STATEMENT_VALIDATION_LABELS))],
            'status' => ['nullable', Rule::in(['needs_review', 'rejected', 'submitted'])],
            'versions' => ['required_with:status', 'array', 'max:'.ReviewPagination::BULK_LIMIT],
            'versions.*' => ['required', 'integer', 'min:0'],
            'review_notes' => ['required_if:status,needs_review,rejected', 'nullable', 'string', 'max:2000'],
            'registrations' => ['required', 'array', 'min:1', 'max:'.ReviewPagination::BULK_LIMIT],
            'registrations.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ], [
            'validation_status.*' => 'Pilih status pengajuan atau validasi surat pernyataan.',
            'review_notes.required_if' => 'Isi alasan revisi atau penolakan.',
            'registrations.required' => 'Pilih minimal satu pengajuan.',
            'registrations.max' => 'Pilih maksimal :max pengajuan dalam satu perubahan.',
            'registrations.*' => 'Pilihan pengajuan tidak valid atau duplikat.',
        ]);

        DB::transaction(function () use ($request, $data, $review) {
            $registrations = SidangTaRegistration::whereIn('public_id', $data['registrations'])->orderBy('id')->get();
            if ($registrations->count() !== count($data['registrations'])) {
                throw ValidationException::withMessages(['registrations' => 'Ada pengajuan yang sudah tidak tersedia. Muat ulang halaman lalu coba lagi.']);
            }

            if (isset($data['status'])) {
                foreach ($registrations as $registration) {
                    $version = $data['versions'][$registration->getRouteKey()] ?? null;
                    abort_if($version === null, 409, 'Versi pengajuan belum tersedia. Muat ulang halaman.');
                    $review->changeListStatus($request->user(), $registration, (int) $version, $data['status'], $data['review_notes'] ?? null);
                }
            }
            if (isset($data['validation_status'])) {
                $ids = SidangTaRegistration::whereIn('public_id', $data['registrations'])->orderBy('id')->lockForUpdate()->pluck('id');
                abort_unless($ids->count() === count($data['registrations']), 409, 'Daftar pengajuan berubah. Muat ulang halaman.');
                DB::table('sidang_ta_registrations')->whereIn('id', $ids)
                    ->update(['statement_validation_status' => $data['validation_status']]);
            }
        }, 3);

        return back()->with('success', 'Perubahan disimpan untuk '.count($data['registrations']).' pengajuan.');
    }

    public function import(Request $request, SidangTaStatementValidationImport $importer): RedirectResponse
    {
        $data = $request->validate([
            'period' => ['required', 'uuid', 'exists:sidang_ta_periods,public_id'],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ], [
            'period.*' => 'Pilih periode Sidang TA yang tersedia.',
            'file.required' => 'Pilih file Excel validasi surat pernyataan.',
            'file.file' => 'Unggah file Excel yang valid.',
            'file.mimes' => 'Gunakan file Excel berformat XLSX.',
            'file.max' => 'Ukuran file Excel maksimal 10 MB.',
            'file.uploaded' => 'File Excel gagal diunggah.',
        ]);

        $period = SidangTaPeriod::where('public_id', $data['period'])->firstOrFail();
        $result = $importer->import($period, $request->file('file')->getRealPath());

        return redirect()->route('admin.sidang-ta-registrations.index', [
            'period' => $period->getRouteKey(),
            'academic_period' => $period->academic_period_id ?? 'unlinked',
        ])->with('statement_validation_import', $result);
    }
}
