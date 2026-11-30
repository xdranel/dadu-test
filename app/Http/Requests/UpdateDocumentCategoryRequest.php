<?php

namespace App\Http\Requests;

use App\Enums\AccessGroup;
use App\Models\DocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $category = $this->route('document_category') ?? $this->route('documentCategory');
        $id = is_object($category) ? $category->id : $category;
        $existing = is_object($category) ? $category : DocumentCategory::find($id);

        if (! $user->can('update', $existing)) {
            return false;
        }

        // Petugas hanya boleh mengupdate folder berkategori publik dan tidak boleh mengubah ke non-publik
        if ($user->hasRole(['Petugas', 'petugas']) && ! $user->hasRole(['admin', 'Admin', 'Akademik', 'superadmin', 'Superadmin'])) {
            if ($existing) {
                $ag = $existing->access_group instanceof AccessGroup ? $existing->access_group->value : $existing->access_group;
                if ($ag !== null && $ag !== AccessGroup::PUBLIK->value) {
                    return false;
                }
            }

            if ($this->has('access_group') && strtolower($this->input('access_group')) !== AccessGroup::PUBLIK->value) {
                return false;
            }
        }

        return true;
    }

    public function rules(): array
    {
        $category = $this->route('document_category') ?? $this->route('documentCategory');
        $id = is_object($category) ? $category->id : $category;
        $existing = is_object($category) ? $category : DocumentCategory::find($id);
        $parentId = $this->has('parent_id') ? $this->parent_id : ($existing ? $existing->parent_id : null);

        $rules = [
            'name'            => [
                'required', 'string', 'max:255',
                Rule::unique('document_categories')
                    ->where(function ($query) use ($parentId) {
                        return $parentId
                            ? $query->where('parent_id', $parentId)
                            : $query->whereNull('parent_id');
                    })
                    ->ignore($id),
            ],
            'slug'            => ['nullable', 'string', Rule::unique('document_categories', 'slug')->ignore($id)],
            'description'     => ['nullable', 'string', 'max:1000'],
            'is_pinned'       => ['boolean'],
            'show_when_empty' => ['boolean'],
        ];

        // Jika subfolder, dilarang mengubah access_group
        if ($parentId) {
            $rules['access_group'] = ['prohibited'];
        } else {
            $rules['access_group'] = ['sometimes', 'required', Rule::in(array_keys(config('documents.access_groups')))];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $category = $this->route('document_category') ?? $this->route('documentCategory');
        $id = is_object($category) ? $category->id : $category;
        $existing = is_object($category) ? $category : DocumentCategory::find($id);
        $parentId = $this->has('parent_id') ? $this->parent_id : ($existing ? $existing->parent_id : null);

        $mergeData = [
            'name'            => trim((string) $this->name),
            'is_pinned'       => $this->boolean('is_pinned') || $this->has('sematkan'),
        ];

        if ($parentId) {
            $mergeData['show_when_empty'] = false;
        } else {
            $accessGroup = $this->input('access_group');
            if (!$accessGroup && $this->input('visibility')) {
                $vis = $this->input('visibility');
                if (isset(config('documents.access_groups')[$vis])) {
                    $accessGroup = $vis;
                } else {
                    $mapped = AccessGroup::fromLegacyVisibility($vis);
                    $accessGroup = $mapped ? $mapped->value : 'publik';
                }
            }

            if ($accessGroup) {
                $mergeData['access_group'] = $accessGroup;
                $mergeData['visibility'] = $accessGroup === AccessGroup::PUBLIK->value ? 'publik' : 'private';
                $mergeData['show_when_empty'] = $accessGroup === AccessGroup::PUBLIK->value ? $this->boolean('show_when_empty') : false;
            } else {
                $mergeData['show_when_empty'] = $this->boolean('show_when_empty');
            }
        }

        $this->merge($mergeData);
    }

    /**
     * Validate pinned limit after standard rules pass.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->boolean('is_pinned')) {
                $category = $this->route('document_category') ?? $this->route('documentCategory');
                $id = is_object($category) ? $category->id : $category;

                $pinnedCount = DocumentCategory::where('is_pinned', true)
                    ->where('id', '!=', $id)
                    ->count();

                if ($pinnedCount >= 5) {
                    $validator->errors()->add('is_pinned',
                        'Maksimal 5 folder yang bisa disematkan. Lepas sematan folder lain terlebih dahulu.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.unique'             => 'Nama folder ini sudah digunakan di lokasi yang sama. Gunakan nama lain.',
            'name.required'           => 'Nama folder wajib diisi.',
            'access_group.prohibited' => 'Subfolder tidak boleh menentukan kategori akses sendiri (mengikuti folder induk).',
            'access_group.required'   => 'Kategori akses folder wajib dipilih.',
            'access_group.in'         => 'Kategori akses folder tidak valid.',
        ];
    }
}
