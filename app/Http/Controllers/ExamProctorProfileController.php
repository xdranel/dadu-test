<?php

namespace App\Http\Controllers;

use App\Models\ExamProctorAssignment;
use App\Models\ExamProctorProfile;
use App\Models\RoomBookingRequest;
use App\Models\User;
use App\Services\ExamProctorAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ExamProctorProfileController extends Controller
{
    public function __construct(private ExamProctorAccess $access) {}

    public function show(Request $request, RoomBookingRequest $booking): View|RedirectResponse
    {
        [$assignment, $code] = $this->context($request, $booking);
        $period = $booking->examClassSchedule->period;
        if ($this->profile($request, $period->id)) {
            return redirect()->route('exams.proctor.index');
        }

        return view('exams.proctor.profile', compact('assignment', 'booking', 'period', 'code'));
    }

    public function store(Request $request, RoomBookingRequest $booking): RedirectResponse
    {
        [$assignment] = $this->context($request, $booking);
        $period = $booking->examClassSchedule->period;
        abort_if($this->profile($request, $period->id), 409, 'Data diri untuk periode ujian ini sudah disimpan.');

        $data = $request->validate([
            'phone' => ['required', 'string', 'regex:/^08[0-9]{8,11}$/D'],
            'identity_number' => $assignment->kind === 'staff' ? ['required', 'string', 'regex:/^[0-9]{4,30}$/D'] : ['exclude'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,30}$/D'],
            'bank' => ['required', 'string', 'max:100'],
            'account_holder' => ['required', 'string', 'max:150'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'confirmed' => ['accepted'],
        ], [
            'phone.*' => 'Masukkan nomor WhatsApp 10–13 digit yang diawali 08.',
            'identity_number.*' => 'Masukkan NIP sebanyak 4–30 digit.',
            'account_number.*' => 'Masukkan nomor rekening sebanyak 6–30 digit.',
            'bank.*' => 'Isi nama bank dengan maksimal 100 karakter.',
            'account_holder.*' => 'Isi nama pemegang rekening dengan maksimal 150 karakter.',
            'photo.*' => 'Unggah foto identitas JPG, JPEG, atau PNG dengan ukuran maksimal 5 MB.',
            'confirmed.accepted' => 'Konfirmasikan bahwa data sudah diperiksa.',
        ]);
        $bank = mb_strtoupper(trim($data['bank']));
        $bankKey = preg_replace('/[^A-Z0-9]/', '', $bank);
        if (preg_match('/^(GOPAY|OVO|DANA|SHOPEEPAY|LINKAJA|SAKUKU|ISAKU)$/D', $bankKey)) {
            throw ValidationException::withMessages(['bank' => 'Gunakan rekening bank untuk pembayaran honor.']);
        }

        $path = $data['photo']->store('exam-proctor-ids', 'local');
        if (! $path) {
            throw ValidationException::withMessages(['photo' => 'Foto identitas gagal disimpan. Coba unggah kembali.']);
        }

        try {
            DB::transaction(function () use ($request, $booking, $data, $bank, $path, $period): void {
                $locked = RoomBookingRequest::activeExamRooms()->lockForUpdate()->findOrFail($booking->id);
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                [$assignment, $code] = $this->context($request, $locked);
                abort_if($this->profile($request, $period->id), 409, 'Data diri untuk periode ujian ini sudah disimpan.');

                ExamProctorProfile::create([
                    'exam_period_id' => $period->id,
                    'user_id' => $request->user()->id,
                    'kind' => $assignment->kind,
                    'identity_number' => $assignment->kind === 'student' ? $code : $data['identity_number'],
                    'phone' => $data['phone'],
                    'bank' => $bank,
                    'account_number' => $data['account_number'],
                    'account_holder' => mb_strtoupper(trim($data['account_holder'])),
                    'photo_path' => $path,
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        return redirect()->route('exams.proctor.index')->with('success', 'Data diri pengawas disimpan.');
    }

    public function photo(Request $request, RoomBookingRequest $booking): StreamedResponse
    {
        $this->context($request, $booking);
        $profile = $this->profile($request, $booking->examClassSchedule->exam_period_id);
        abort_unless($profile && Storage::disk('local')->exists($profile->photo_path), 404);

        return Storage::disk('local')->download($profile->photo_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function context(Request $request, RoomBookingRequest $booking): array
    {
        $assignment = $this->access->ownAssignments($request->user())->where('room_booking_request_id', $booking->id)->first();
        $identity = $this->access->candidate($request->user());
        abort_unless($assignment && in_array($assignment->kind, ['student', 'staff'], true)
            && ($identity['kind'] ?? null) === $assignment->kind, 403);

        return [$assignment, $identity['code']];
    }

    private function profile(Request $request, int $periodId): ?ExamProctorProfile
    {
        return ExamProctorProfile::where('exam_period_id', $periodId)->where('user_id', $request->user()->id)->first();
    }
}
