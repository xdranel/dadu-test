<?php

use App\Models\AcademicPeriod;
use App\Models\SidangTaPeriod;
use Carbon\Carbon;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\TaRoomScenario;

test('TA reviewers see current work by default and can view and export history without activating it', function () {
    $this->travelTo(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
    $s = TaRoomScenario::make();
    $s['period']->update(['academic_period_id' => $s['academic']->id]);
    $s['registration']->update(['student_name' => 'Current Primary']);
    $history = AcademicPeriod::create(['year' => '2025/2026', 'semester' => 2, 'label' => 'Semester Arsip',
        'start_date' => '2026-02-02', 'end_date' => '2026-07-31', 'is_active' => false]);

    $registration = function (string $name, ?int $semester, string $status, bool $open = false) use ($s) {
        $period = SidangTaPeriod::create(['name' => 'Periode Layanan '.SidangTaPeriod::count(), 'academic_period_id' => $semester,
            'open_at' => now()->subWeeks(2), 'close_at' => $open ? now()->addDay() : now()->subWeek(),
            'is_active' => $open, 'is_revision_active' => false]);
        $record = $s['registration']->replicate(['public_id']);
        $record->fill(['sidang_ta_period_id' => $period->id, 'student_name' => $name,
            'student_number' => (string) (1110050 + $period->id), 'status' => $status])->save();

        return $record;
    };
    $registration('Current Secondary', $s['academic']->id, 'submitted', true);
    $closed = $registration('Current Closed', $s['academic']->id, 'approved');
    $closed->roomSchedule()->create(['student_number' => $closed->student_number, 'state' => 'completed', 'result_status' => 'passed']);
    $legacy = $registration('Historical Secondary', null, 'needs_review');
    $old = $registration('Historical Primary', $history->id, 'approved');
    $old->roomSchedule()->create(['student_number' => $old->student_number, 'state' => 'completed', 'result_status' => 'passed']);

    $this->actingAs($s['reviewer']);
    $review = fn (array $filters = []) => $this->get(route('admin.sidang-ta-registrations.index', $filters));
    $execution = fn (array $filters = []) => $this->get(route('admin.sidang-ta-execution.index', $filters));
    $review()->assertOk()->assertSee(['Semester Akademik', 'Cakupan Periode', 'Current Primary', 'Current Secondary'])
        ->assertDontSee('Current Closed')->assertDontSee('Historical Primary')
        ->assertViewHas('counts', fn ($counts) => $counts['total'] === 2);
    $execution()->assertOk()->assertSee('Current Primary')->assertDontSee('Current Closed')->assertDontSee('Historical Primary')
        ->assertViewHas('counts', fn ($counts) => $counts['total'] === 1);
    $review(['academic_period' => $history->id])->assertOk()->assertSee('Historical Primary')->assertDontSee('Current Primary');
    $execution(['academic_period' => $history->id])->assertOk()->assertSee('Historical Primary')->assertDontSee('Current Primary');
    $review(['period_scope' => 'follow_up'])->assertOk()->assertSee('Historical Secondary')->assertDontSee('Historical Primary');
    $review(['academic_period' => 'unlinked'])->assertOk()->assertSee('Historical Secondary')->assertDontSee('Current Primary');
    $review(['period' => $legacy->period->public_id])->assertOk()->assertSee('Historical Secondary');
    $review(['academic_period' => $s['academic']->id, 'period_scope' => 'all'])->assertOk()->assertSee('Current Closed');
    foreach ([$review, $execution] as $list) {
        $list(['academic_period' => $s['academic']->id, 'period_scope' => 'current', 'period' => 'all'])
            ->assertOk()->assertSee('Current Closed')->assertDontSee('Historical Primary');
    }

    foreach (['admin.sidang-ta-registrations.export', 'admin.sidang-ta-execution.export'] as $route) {
        $response = $this->get(route($route, ['academic_period' => $history->id]))->assertOk();
        $reader = new Reader;
        $path = $response->baseResponse->getFile()->getPathname();
        try {
            $reader->open($path);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) $rows[] = $row->toArray();
            }
            expect(collect($rows)->flatten()->all())->toContain('Historical Primary')->not->toContain('Current Primary');
        } finally {
            $reader->close();
            unlink($path);
        }
    }
    expect($s['academic']->fresh()->is_active)->toBeTrue()->and($history->fresh()->is_active)->toBeFalse();
});
