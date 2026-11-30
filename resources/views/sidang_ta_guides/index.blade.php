@include('form_guides.index', [
    'pageTitle' => 'Panduan Form Sidang TA',
    'adminRoute' => 'admin.sidang-ta-guides',
    'mediaRoute' => 'sidang-ta-guides.media',
    'formName' => 'Sidang TA',
    'canCreate' => true,
    'canUpdate' => true,
    'canDelete' => true,
])
