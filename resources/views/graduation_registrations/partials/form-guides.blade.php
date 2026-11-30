@php($guidesBySlot = $formGuides ?? $guides ?? [])

@if(count($guidesBySlot[$slot] ?? []))
    @include('sidang_ta_guides.partials.guides', [
        'guides' => $guidesBySlot,
        'mediaRoute' => 'graduation-form-guides.preview',
        'downloadRoute' => 'graduation-form-guides.download',
        'preview' => true,
    ])
@endif
