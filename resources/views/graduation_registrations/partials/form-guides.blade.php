@include('sidang_ta_guides.partials.guides', [
    'guides' => $formGuides ?? $guides ?? [],
    'mediaRoute' => 'graduation-form-guides.preview',
    'downloadRoute' => 'graduation-form-guides.download',
    'preview' => true,
])
