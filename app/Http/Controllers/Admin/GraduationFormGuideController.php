<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveGraduationFormGuideRequest;
use App\Models\GraduationFormGuide;
use App\Services\GraduationFormGuideService;
use App\Support\GraduationFormGuideSlots;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class GraduationFormGuideController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->can('graduation_form_guide_read'), 403);

        return view('graduation_form_guides.index', [
            'guides' => GraduationFormGuide::orderBy('slot')->orderBy('sort_order')->orderBy('id')->paginate(25),
            'slots' => GraduationFormGuideSlots::labels(),
            'slotStages' => collect(GraduationFormGuideSlots::groups())
                ->flatMap(fn ($positions, $stage) => array_fill_keys(array_keys($positions), $stage))->all(),
        ]);
    }

    public function create()
    {
        return $this->form(new GraduationFormGuide(['is_active' => true, 'sort_order' => 0]));
    }

    public function edit(GraduationFormGuide $guide)
    {
        return $this->form($guide);
    }

    private function form(GraduationFormGuide $guide)
    {
        return view('graduation_form_guides.form', ['guide' => $guide, 'slotGroups' => GraduationFormGuideSlots::groups()]);
    }

    public function store(SaveGraduationFormGuideRequest $request, GraduationFormGuideService $service)
    {
        $service->save(new GraduationFormGuide, $request->safe()->except('file'), $request->file('file'));

        return redirect()->route('admin.graduation-form-guides.index')->with('success', 'Panduan berhasil ditambahkan.');
    }

    public function update(SaveGraduationFormGuideRequest $request, GraduationFormGuide $guide, GraduationFormGuideService $service)
    {
        $service->save($guide, $request->safe()->except('file'), $request->file('file'));

        return redirect()->route('admin.graduation-form-guides.index')->with('success', 'Panduan berhasil diperbarui.');
    }

    public function destroy(Request $request, GraduationFormGuide $guide, GraduationFormGuideService $service)
    {
        abort_unless($request->user()?->can('graduation_form_guide_delete'), 403);
        $service->delete($guide);

        return redirect()->route('admin.graduation-form-guides.index')->with('success', 'Panduan berhasil dihapus.');
    }

    public function preview(Request $request, GraduationFormGuide $guide)
    {
        $this->authorizeMedia($request, $guide);

        return Storage::disk('local')->response($guide->file_path, $guide->file_name, $this->mediaHeaders($guide));
    }

    public function download(Request $request, GraduationFormGuide $guide)
    {
        $this->authorizeMedia($request, $guide);

        return Storage::disk('local')->download($guide->file_path, $guide->file_name, $this->mediaHeaders($guide));
    }

    private function authorizeMedia(Request $request, GraduationFormGuide $guide): void
    {
        $admin = $request->user()?->can('graduation_form_guide_read') ?? false;
        abort_unless($admin || ($request->user()?->canAny([
            'graduation_registration_read', 'graduation_registration_review',
        ]) ?? false), 403);
        abort_unless($admin || $guide->is_active, 404);
        abort_unless($guide->file_path && Storage::disk('local')->exists($guide->file_path), 404);
    }

    private function mediaHeaders(GraduationFormGuide $guide): array
    {
        return [
            'Content-Type' => $guide->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];
    }
}
