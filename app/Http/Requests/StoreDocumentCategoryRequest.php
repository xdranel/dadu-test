<?php

namespace App\Http\Requests;

use App\Enums\AccessGroup;
use App\Models\DocumentCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }

        $parentId = $this->input('parent_id');
        $parent = $parentId ? DocumentCategory::find($parentId) : null;

        if (! $user->can('create', [DocumentCategory::class, $parent])) {
            return false;
        }

        // Petugas hanya diizinkan membuat folder publik (root publik atau subfolder di parent publik)
        if ($user->hasRole(['Petugas', 'petugas']) && ! $user->hasRole(['admin', 'Admin', 'Akademik', 'superadmin', 'Superadmin'])) {
            if ($parent) {
                $ag = $parent->access_group instanceof AccessGroup ? $parent->access_group->value : $parent->access_group;
                if ($ag !== null && $ag !== AccessGroup::PUBLIK->value) {
                    return false;
                }
                if ($ag === null && strtolower($parent->visibility ?? '') !== 'publik') {
                    return false;
                }
            } else {
                $inputAg = strtolower($this->input('access_group', $this->input('visibility', 'publik')));
                if ($inputAg !== AccessGroup::PUBLIK->value) {
                    return false;
                }
            }
        }

        return true;
    }

    public function rules(): array
    {
        $isSubfolder = (bool) $this->input('parent_id');

        return [
            'name'            => [
                'required', 'string', 'max:255',
                Rule::unique('document_categories')
                    ->where(function ($query) {
                        return $this->parent_id
                            ? $query->where('parent_id', $this->parent_id)
                            : $query->whereNull('parent_id');
                    }),
            ],
            'description'     => ['nullable', 'string', 'max:1000'],
            'access_group'    => $isSubfolder
                ? ['prohibited'] // Subfolder dilarang mengirim access_group independen (harus mewarisi induk)
                : ['required', Rule::in(array_keys(config('documents.access_groups')))],
            'visibility'      => ['nullable', 'string'],
            'parent_id'       => ['nullable', 'integer', 'exists:document_categories,id'],
            'is_pinned'       => ['boolean'],
            'show_when_empty' => ['boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $parentId = $this->input('parent_id');
        $parent = $parentId ? DocumentCategory::find($parentId) : null;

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

        if ($parent) {
            // Untuk subfolder, abaikan / jangan set access_group agar lolos validasi prohibited
            // Kategori subfolder akan otomatis diwariskan dari parent di model creating boot
            $this->merge([
                'name'            => trim((string) $this->name),
                'is_pinned'       => $this->boolean('is_pinned') || $this->has('sematkan'),
                'show_when_empty' => false, // Non-publik / subfolder default false
            ]);
            // Jika ada access_group dikirim untuk subfolder, jangan merge agar divalidasi 'prohibited'
        } else {
            $effectiveAg = $accessGroup ?: 'publik';
            $this->merge([
                'name'            => trim((string) $this->name),
                'access_group'    => $effectiveAg,
                'visibility'      => $effectiveAg === AccessGroup::PUBLIK->value ? 'publik' : 'private',
                'is_pinned'       => $this->boolean('is_pinned') || $this->has('sematkan'),
                'show_when_empty' => $effectiveAg === AccessGroup::PUBLIK->value ? $this->boolean('show_when_empty') : false,
            ]);
        }
    }

    /**
     * Validate pinned limit and optional anti-abuse max depth ceiling.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Validasi batas langit-langit keamanan kedalaman folder (opsional via config)
            $maxDepth = config('documents.max_depth');
            if ($maxDepth !== null && $this->parent_id) {
                $parent = DocumentCategory::find($this->parent_id);

                if (!$parent) {
                    $validator->errors()->add('parent_id', 'Folder induk tidak ditemukan.');
                    return;
                }

                if (($parent->depth + 1) > $maxDepth) {
                    $validator->errors()->add('parent_id', 'Batas kedalaman folder telah tercapai.');
                }
            }

            // Validasi batas maksimal 5 folder disematkan
            if ($this->boolean('is_pinned')) {
                $pinnedCount = DocumentCategory::where('is_pinned', true)->count();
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
            'parent_id.exists'        => 'Folder induk tidak valid.',
            'access_group.prohibited' => 'Subfolder tidak boleh menentukan kategori akses sendiri (mengikuti folder induk).',
            'access_group.required'   => 'Kategori akses folder wajib dipilih.',
            'access_group.in'         => 'Kategori akses folder tidak valid.',
        ];
    }
}
