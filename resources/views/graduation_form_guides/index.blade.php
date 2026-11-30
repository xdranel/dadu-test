@include('form_guides.index', [
    'pageTitle' => 'Panduan Form Yudisium',
    'adminRoute' => 'admin.graduation-form-guides',
    'mediaRoute' => 'graduation-form-guides.preview',
    'formName' => 'Yudisium',
    'canCreate' => auth()->user()->can('graduation_form_guide_create'),
    'canUpdate' => auth()->user()->can('graduation_form_guide_update'),
    'canDelete' => auth()->user()->can('graduation_form_guide_delete'),
])
