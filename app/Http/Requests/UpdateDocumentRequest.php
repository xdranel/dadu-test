<?php

namespace App\Http\Requests;

use App\Enums\AccessGroup;
use App\Models\DocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('document_category_id')) {
            $cat = DocumentCategory::find($this->input('document_category_id'));
            if ($cat) {
                $root = $cat->getRoot();
                $ag = $root->access_group instanceof AccessGroup
                    ? $root->access_group->value
                    : ($root->access_group ?? 'publik');
                $this->merge([
                    'access_group' => $ag,
                    'visibility'   => $ag === AccessGroup::PUBLIK->value ? 'publik' : 'private',
                ]);
            }
        } elseif ($this->filled('visibility')) {
            $vis = $this->input('visibility');
            if (isset(config('documents.access_groups')[$vis])) {
                $ag = $vis;
            } else {
                $mapped = AccessGroup::fromLegacyVisibility($vis);
                $ag = $mapped ? $mapped->value : 'publik';
            }
            $this->merge([
                'access_group' => $ag,
                'visibility'   => $ag === AccessGroup::PUBLIK->value ? 'publik' : 'private',
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'document_category_id' => ['sometimes', 'required', 'exists:document_categories,id'],
            'title'                => ['sometimes', 'required', 'string', 'max:255'],
            'abbreviation'         => ['nullable', 'string', 'max:50'],
            'description'          => ['nullable', 'string', 'max:2000'],
            'visibility'           => ['nullable', 'string'],
            'access_group'         => ['nullable', Rule::in(array_keys(config('documents.access_groups')))],
            'nims'                 => ['nullable'],
            'file'                 => ['nullable', 'file', 'max:20480',
                                       'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar'],
        ];
    }

    public function messages(): array
    {
        return [
            'document_category_id.required' => 'Folder / Kategori wajib dipilih.',
            'document_category_id.exists'   => 'Folder / Kategori tidak valid.',
            'title.required'                => 'Judul dokumen wajib diisi.',
            'file.max'                      => 'Ukuran file maksimal 20MB.',
            'file.mimes'                    => 'Format file harus berupa PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, ZIP, atau RAR.',
        ];
    }
}
