<?php

namespace App\Services;

use App\Models\ExamPeriod;
use App\Support\ExamPlottingOptions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExamAssessmentInput
{
    public function fields(array $current = []): array
    {
        $fields = ExamPlottingOptions::FIELDS;
        foreach ($fields as $key => [$label, $choices]) {
            $value = $current[$key] ?? null;
            if (is_string($value) && $value !== '' && ! in_array($value, $choices, true)) {
                $fields[$key][1][] = $value;
            }
        }

        return $fields;
    }

    public function validate(Request $request, ExamPeriod $period, array $current = []): array
    {
        $noAssessment = ExamPlottingOptions::isNoAssessment($request->input('assessment'));
        $rules = $attributes = [];
        foreach ($this->fields($current) as $field => [$label, $choices]) {
            $rules[$field] = [$noAssessment && $field !== 'assessment' ? 'exclude' : 'required', 'string', Rule::in($choices)];
            $attributes[$field] = $label;
        }

        $isSimultaneous = ! $noAssessment && ExamPlottingOptions::isSimultaneous($request->input('timing'));
        $rules['proposed_date'] = [$isSimultaneous ? 'required' : 'exclude', 'date_format:Y-m-d',
            'after_or_equal:'.$period->exam_starts_at->toDateString(), 'before_or_equal:'.$period->exam_ends_at->toDateString()];
        foreach (['question_url', 'answer_url'] as $field) {
            $rules[$field] = [$noAssessment ? 'exclude' : 'nullable', 'string', 'url:https', 'max:2048'];
        }
        $rules['rules'] = [$noAssessment ? 'exclude' : 'nullable', 'string', 'max:2000'];

        $input = $request->validate($rules, [
            'required' => ':attribute wajib diisi.',
            'in' => 'Pilih :attribute dari pilihan yang tersedia.',
            'proposed_date.date_format' => 'Tanggal ujian serentak tidak valid.',
            'proposed_date.after_or_equal' => 'Tanggal ujian serentak berada di luar rentang pelaksanaan.',
            'proposed_date.before_or_equal' => 'Tanggal ujian serentak berada di luar rentang pelaksanaan.',
            'url' => ':attribute harus berupa tautan HTTPS yang valid.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute maksimal :max karakter.',
        ], $attributes + [
            'proposed_date' => 'Tanggal ujian serentak',
            'question_url' => 'URL soal ujian',
            'answer_url' => 'URL lembar jawaban',
            'rules' => 'Aturan ujian',
        ]);

        foreach (['question_url', 'answer_url'] as $field) {
            if (isset($input[$field]) && (! in_array(strtolower((string) parse_url($input[$field], PHP_URL_HOST)), ['drive.google.com', 'docs.google.com'], true)
                || parse_url($input[$field], PHP_URL_USER) !== null)) {
                throw ValidationException::withMessages([$field => 'Gunakan tautan Google Drive atau Google Docs dengan akses lihat saja.']);
            }
        }

        return $input;
    }
}
