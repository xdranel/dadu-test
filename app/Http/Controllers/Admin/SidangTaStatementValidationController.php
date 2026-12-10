<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SidangTaPeriod;
use App\Models\SidangTaRegistration;
use App\Services\SidangTaStatementValidationImport;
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

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'validation_status' => ['required', Rule::in(array_keys(SidangTaRegistration::STATEMENT_VALIDATION_LABELS))],
            'registrations' => ['required', 'array', 'min:1', 'max:15'],
            'registrations.*' => ['required', 'uuid', 'distinct:ignore_case'],
        ], [
            'validation_status.*' => 'Pilih status validasi surat pernyataan yang tersedia.',
            'registrations.required' => 'Pilih minimal satu pengajuan.',
            'registrations.max' => 'Pilih maksimal 15 pengajuan dalam satu perubahan.',
            'registrations.*' => 'Pilihan pengajuan tidak valid atau duplikat.',
        ]);

        DB::transaction(function () use ($data) {
            $ids = SidangTaRegistration::whereIn('public_id', $data['registrations'])
                ->orderBy('id')->lockForUpdate()->pluck('id');
            if ($ids->count() !== count($data['registrations'])) {
                throw ValidationException::withMessages(['registrations' => 'Ada pengajuan yang sudah tidak tersedia. Muat ulang halaman lalu coba lagi.']);
            }

            // Penjadwalan memakai updated_at pengajuan untuk mendeteksi perubahan.
            DB::table('sidang_ta_registrations')->whereIn('id', $ids->all())
                ->update(['statement_validation_status' => $data['validation_status']]);
        }, 3);

        return back()->with('success', 'Validasi surat pernyataan disimpan untuk '.count($data['registrations']).' pengajuan.');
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
