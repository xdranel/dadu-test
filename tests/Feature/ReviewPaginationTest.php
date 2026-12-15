<?php

use App\Models\AcademicPeriod;
use App\Models\GraduationPeriod;
use App\Models\GraduationRegistration;
use App\Models\Lecturer;
use App\Models\SidangTaPeriod;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\DomCrawler\Crawler;
use Tests\Support\TaRoomScenario;

test('review lists keep filters while changing the number of rows per page', function (string $route, bool $graduation) {
    $scenario = TaRoomScenario::make();
    $reviewer = $scenario['reviewer'];
    $reviewer->assignRole(Role::findOrCreate('admin'));
    $reviewer->givePermissionTo(Permission::findOrCreate('graduation_registration_review'));
    $this->actingAs($reviewer);

    if ($graduation) {
        $period = GraduationPeriod::create(['name' => 'Periode Uji', 'academic_period_id' => $scenario['academic']->id,
            'open_at' => now()->subDay(), 'close_at' => now()->addDay(), 'is_active' => true]);
    } else {
        $period = $scenario['period'];
    }
    foreach (range(1, 23) as $index) {
        $name = $index === 23 ? 'Di luar filter' : 'Uji Pagination '.$index;
        $studentNumber = (string) (1203200000 + $index);
        if ($graduation) {
            GraduationRegistration::create(['graduation_period_id' => $period->id, 'graduation_period' => $period->name,
                'student_name' => $name, 'student_number' => $studentNumber, 'study_program' => 'Informatika', 'status' => 'approved']);
        } else {
            $scenario['registration']->replicate()->fill(['student_name' => $name, 'student_number' => $studentNumber])->save();
        }
    }

    $filters = ['search' => 'Uji Pagination', 'period' => $period->getRouteKey()];
    $read = fn (array $params = []) => $this->get(route($route, $filters + $params))->assertOk();
    $read()->assertViewHas('registrations', fn ($rows) => $rows->count() === 15 && $rows->total() === 22);
    $read(['per_page' => ['all']])->assertViewHas('registrations', fn ($rows) => $rows->count() === 15);
    $read(['per_page' => '1000000'])->assertViewHas('registrations', fn ($rows) => $rows->count() === 15 && $rows->perPage() === 15);
    $read(['per_page' => '10', 'page' => 2])->assertViewHas('registrations', fn ($rows) => $rows->count() === 10 && $rows->currentPage() === 2);
    $response = $read(['per_page' => '20']);
    $response->assertViewHas('registrations', function ($rows) use ($filters) {
        parse_str(parse_url($rows->nextPageUrl(), PHP_URL_QUERY), $query);

        return $rows->count() === 20 && $rows->total() === 22
            && array_intersect_key($query, $filters + ['per_page' => null]) == $filters + ['per_page' => '20'];
    });
    $read(['per_page' => '20', 'page' => 2])->assertViewHas('registrations', fn ($rows) => $rows->count() === 2);
    $all = $read(['per_page' => 'all', 'page' => 5])->assertDontSee('Di luar filter')
        ->assertViewHas('registrations', fn ($rows) => $rows->count() === 22 && $rows->currentPage() === 1 && ! $rows->hasPages());
    $selector = (new Crawler($all->getContent()))->filter('select[name="per_page"]');
    expect($selector->filter('option[selected]')->attr('value'))->toBe('all')
        ->and($selector->closest('form')->filter('input[name="search"]')->attr('value'))->toBe($filters['search']);
})->with([
    ['admin.sidang-ta-registrations.index', false],
    ['admin.sidang-ta-execution.index', false],
    ['admin.graduation-registrations.index', true],
    ['admin.graduation-execution.index', true],
]);

test('show all keeps lecturer access scoped to their program and active semester across reviews', function () {
    $scenario = TaRoomScenario::make();
    $lecturer = User::factory()->create(['status' => 'active']);
    $lecturer->assignRole(Role::findOrCreate('Pelaksana'));
    foreach (['sidang_ta_registration_view_program', 'sidang_ta_registration_view_execution',
        'graduation_registration_view_program', 'graduation_registration_view_execution', 'graduation_registration_review',
        'sidang_ta_registration_review'] as $name) {
        $lecturer->givePermissionTo(Permission::findOrCreate($name));
    }
    Lecturer::create(['name' => 'Dosen Paginasi', 'lecturer_code' => 'PAG', 'email_domain' => $lecturer->email,
        'study_program' => 'Informatika']);
    $past = AcademicPeriod::create(['year' => '2025/2026', 'semester' => 2, 'label' => 'Semester Lama',
        'start_date' => '2026-02-01', 'end_date' => '2026-07-31', 'is_active' => false]);
    $taPast = SidangTaPeriod::create(['name' => 'Sidang TA Lama', 'academic_period_id' => $past->id,
        'open_at' => '2026-06-01', 'close_at' => '2026-06-02']);
    $graduationPeriod = fn (AcademicPeriod $semester) => GraduationPeriod::create([
        'name' => 'Yudisium '.$semester->label, 'academic_period_id' => $semester->id,
        'open_at' => now()->subDay(), 'close_at' => now()->addDay(),
    ]);
    $yudisium = $graduationPeriod($scenario['academic']);
    $yudisiumPast = $graduationPeriod($past);

    $scenario['registration']->update(['student_name' => 'Peserta Aktif Satu Prodi']);
    $scenario['registration']->roomSchedule()->create(['student_number' => $scenario['registration']->student_number,
        'participant_data' => ['title' => '<em data-contoh-judul>Judul Ditampilkan Sebagai Teks</em>']]);
    foreach ([
        ['1203200101', 'Peserta Aktif Satu Prodi', 'Informatika', $scenario['period'], $yudisium],
        ['1203200102', 'Peserta Prodi Rahasia', 'Sistem Informasi', $scenario['period'], $yudisium],
        ['1203200103', 'Peserta Semester Rahasia', 'Informatika', $taPast, $yudisiumPast],
    ] as [$nim, $name, $program, $taPeriod, $graduation]) {
        if ($nim !== '1203200101') {
            $scenario['registration']->replicate()->fill(['student_number' => $nim, 'student_name' => $name,
                'study_program' => $program, 'sidang_ta_period_id' => $taPeriod->id])->save();
        }
        GraduationRegistration::create(['graduation_period_id' => $graduation->id, 'graduation_period' => $graduation->name,
            'student_name' => $name, 'student_number' => $nim, 'study_program' => $program, 'status' => 'approved']);
    }

    $this->actingAs($lecturer);
    $query = ['per_page' => 'all', 'academic_period' => 'all', 'period_scope' => 'all', 'study_program' => 'Sistem Informasi'];
    foreach (['sidang-ta-registrations', 'sidang-ta-execution', 'graduation-registrations', 'graduation-execution'] as $review) {
        $response = $this->get(route('admin.'.$review.'.index', $query))->assertOk()
            ->assertSee('Peserta Aktif Satu Prodi')->assertDontSee('Peserta Prodi Rahasia')
            ->assertDontSee('Peserta Semester Rahasia')
            ->assertViewHas('registrations', fn ($rows) => $rows->total() === 1);
        if ($review === 'sidang-ta-execution') {
            $response->assertSee('<em data-contoh-judul>Judul Ditampilkan Sebagai Teks</em>')
                ->assertDontSee('<em data-contoh-judul>', false);
        }
    }

    foreach (['sidang-ta-registrations.statement-validation.update', 'sidang-ta-execution.bulk-outcome',
        'graduation-registrations.list-status', 'graduation-execution.outcomes'] as $action) {
        $this->postJson(route('admin.'.$action, ['per_page' => 'all']))->assertForbidden();
    }
});

test('the server caps bulk writes independently from show all on every review', function () {
    $scenario = TaRoomScenario::make();
    $reviewer = $scenario['reviewer'];
    $reviewer->assignRole(Role::findOrCreate('admin'));
    $reviewer->givePermissionTo(Permission::findOrCreate('graduation_registration_review'));
    $this->actingAs($reviewer);

    $ids = range(1, 101);
    $publicIds = array_map(fn () => (string) Str::uuid(), $ids);
    $versions = array_fill_keys($ids, 0);
    $actions = [
        ['sidang-ta-registrations.statement-validation.update', ['registrations' => $publicIds, 'validation_status' => 'pending'], 'registrations'],
        ['sidang-ta-execution.bulk-outcome', ['participants' => array_fill_keys($publicIds, 0), 'status' => 'passed'], 'participants'],
        ['graduation-registrations.list-status', ['registrations' => $ids, 'versions' => $versions, 'status' => 'submitted'], 'registrations'],
        ['graduation-execution.outcomes', ['ids' => $ids, 'versions' => $versions, 'result' => 'passed'], 'ids'],
    ];
    foreach ($actions as [$action, $data, $field]) {
        $this->postJson(route('admin.'.$action, ['per_page' => 'all']), $data)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }
    expect($scenario['registration']->fresh()->status)->toBe('approved');
});
