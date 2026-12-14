<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\KerjaPraktikFormGuideRequest;
use App\Models\KerjaPraktikFormGuide;
use App\Services\KerjaPraktikFormGuideService;
use App\Support\KerjaPraktikFormGuideSlots;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class KerjaPraktikFormGuideController extends Controller
{
    public function index()
    {
        return view('kerja_praktik_guides.index', [
            'guides' => KerjaPraktikFormGuide::orderBy('slot')->orderBy('sort_order')->orderBy('id')->paginate(25),
            'slots' => KerjaPraktikFormGuideSlots::labels(),
        ]);
    }

    public function create()
    {
        return view('kerja_praktik_guides.form', ['guide' => new KerjaPraktikFormGuide(['is_active' => true, 'sort_order' => 0]), 'slots' => KerjaPraktikFormGuideSlots::labels()]);
    }

    public function store(KerjaPraktikFormGuideRequest $request, KerjaPraktikFormGuideService $service)
    {
        $service->save(new KerjaPraktikFormGuide, $request->safe()->except('file'), $request->file('file'));
        return redirect()->route('admin.kerja-praktik-guides.index')->with('success', 'Panduan Form Kerja Praktik berhasil ditambahkan.');
    }

    public function edit(KerjaPraktikFormGuide $guide)
    {
        return view('kerja_praktik_guides.form', ['guide' => $guide, 'slots' => KerjaPraktikFormGuideSlots::labels()]);
    }

    public function update(KerjaPraktikFormGuideRequest $request, KerjaPraktikFormGuide $guide, KerjaPraktikFormGuideService $service)
    {
        $service->save($guide, $request->safe()->except('file'), $request->file('file'));
        return redirect()->route('admin.kerja-praktik-guides.index')->with('success', 'Panduan Form Kerja Praktik berhasil diperbarui.');
    }

    public function destroy(KerjaPraktikFormGuide $guide, KerjaPraktikFormGuideService $service)
    {
        $service->delete($guide);
        return redirect()->route('admin.kerja-praktik-guides.index')->with('success', 'Panduan Form Kerja Praktik berhasil dihapus.');
    }

    public function media(Request $request, KerjaPraktikFormGuide $guide)
    {
        abort_unless($guide->is_active || $request->user()->can('kerja_praktik_form_guide_read'), 404);
        abort_unless($guide->file_path && Storage::disk('local')->exists($guide->file_path), 404);
        return Storage::disk('local')->response($guide->file_path, $guide->file_name, [
            'Content-Type' => $guide->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
