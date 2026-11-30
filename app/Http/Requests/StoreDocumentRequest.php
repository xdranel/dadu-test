<?php

namespace App\Http\Requests;

use App\Enums\AccessGroup;
use App\Models\Document;
use App\Models\DocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $categoryId = $this->input('document_category_id');
        $category = $categoryId ? DocumentCategory::find($categoryId) : null;

        if (! $user->can('create', [Document::class, $category])) {
            return false;
        }

        // Petugas hanya diizinkan mengunggah dokumen pada kategori publik dengan visibilitas publik
        if ($user->hasRole(['Petugas', 'petugas']) && ! $user->hasRole(['admin', 'Admin', 'Akademik', 'superadmin', 'Superadmin'])) {
            if ($category) {
                $ag = $category->access_group instanceof AccessGroup ? $category->access_group->value : $category->access_group;
                if ($ag !== null && $ag !== AccessGroup::PUBLIK->value) {
                    return false;
                }
                if ($ag === null && strtolower($category->visibility ?? '') !== 'publik') {
                    return false;
                }
            } else {
                $effectiveAg = $this->input('access_group', 'publik');
                if ($effectiveAg !== AccessGroup::PUBLIK->value) {
                    return false;
                }
            }

            $visibility = strtolower($this->input('visibility', 'publik'));
            if ($visibility !== 'publik') {
                return false;
            }
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $categoryId = $this->input('document_category_id');
        $category = $categoryId ? DocumentCategory::find($categoryId) : null;

        $effectiveAg = 'publik';
        if ($category) {
            $root = $category->getRoot();
            $effectiveAg = $root->access_group instanceof AccessGroup
                ? $root->access_group->value
                : ($root->access_group ?? 'publik');
        } elseif ($this->filled('access_group')) {
            $effectiveAg = $this->input('access_group');
        } elseif ($this->filled('visibility')) {
            $vis = $this->input('visibility');
            if (isset(config('documents.access_groups')[$vis])) {
                $effectiveAg = $vis;
            } else {
                $mapped = AccessGroup::fromLegacyVisibility($vis);
                $effectiveAg = $mapped ? $mapped->value : 'publik';
            }
        }

        $this->merge([
            'access_group' => $effectiveAg,
            'visibility'   => $effectiveAg === AccessGroup::PUBLIK->value ? 'publik' : 'private',
        ]);
    }

    public function rules(): array
    {
        $maxFiles = (int) config('documents.manual_upload_max_files', 20);
        $effectiveAg = $this->input('access_group');

        $rules = [
            'document_category_id' => ['nullable', 'exists:document_categories,id'],
            'access_group'         => [Rule::requiredIf(! $this->input('document_category_id')), Rule::in(array_keys(config('documents.access_groups')))],
            'visibility'           => ['nullable', 'string'],
            'files'                => ['required', 'array', 'min:1', "max:{$maxFiles}"],
            'files.*'              => ['file', 'max:20480', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar'],
            'title'                => ['nullable', 'string', 'max:255'],
            'judul.*'              => ['nullable', 'string', 'max:255'],
            'keywords'             => ['nullable', 'string', 'max:500'],
            'singkatan.*'          => ['nullable', 'string', 'max:50'],
            'deskripsi.*'          => ['nullable', 'string', 'max:2000'],
        ];

        if ($effectiveAg === AccessGroup::MAHASISWA->value) {
            $rules['nim'] = ['required', 'string'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $maxFiles = (int) config('documents.manual_upload_max_files', 20);

        return [
            'document_category_id.exists'   => 'Folder / Kategori tidak valid.',
            'access_group.required'         => 'Kategori visibilitas wajib dipilih bila dokumen diunggah ke direktori utama (tanpa folder).',
            'access_group.in'               => 'Kategori visibilitas tidak valid.',
            'nim.required'                  => 'Kolom NIM wajib diisi untuk dokumen berkategori Mahasiswa.',
            'files.required'                => 'Pilih minimal satu file dokumen.',
            'files.max'                     => "Jumlah file yang dipilih melebihi batas maksimal ({$maxFiles} file). Silakan beralih ke tab Excel untuk unggah dokumen secara massal.",
            'files.*.max'                   => 'Ukuran file maksimal 20MB.',
            'files.*.mimes'                 => 'Format file harus berupa PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, ZIP, atau RAR.',
        ];
    }
}
