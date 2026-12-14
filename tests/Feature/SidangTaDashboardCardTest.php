<?php

use App\Models\GraduationPeriod;
use App\Models\SidangTaPeriod;
use App\Models\Student;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\DomCrawler\Crawler;

beforeEach(function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-04 12:00:00', config('app.timezone')));
    $role = Role::firstOrCreate(['name' => 'mahasiswa', 'guard_name' => 'web']);
    $permission = Permission::firstOrCreate(['name' => 'sidang_ta_registration_read', 'guard_name' => 'web']);
    $role->syncPermissions([]);
    $this->user = User::factory()->create(['username' => '1202299057', 'email' => 'ta-dashboard@test.local',
        'status' => 'active', 'auth_source' => 'manual', 'must_change_password' => false]);
    $this->user->assignRole($role);
    $this->user->givePermissionTo([$permission, Permission::findOrCreate('sidang_ta_registration_create', 'web')]);
    Student::create(['student_number' => $this->user->username, 'name' => 'TA Dashboard',
        'email' => $this->user->email, 'academic_year' => 2022, 'study_program' => 'Informatika', 'status' => 'Aktif']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->user);
    $this->taPeriod = function (string $name, array $overrides = []) {
        return SidangTaPeriod::create(array_replace(['name' => $name, 'is_active' => true,
            'open_at' => now()->subDay(), 'close_at' => now()->addDays(2)], $overrides));
    };
    $this->dashboardCard = function () {
        return (new Crawler($this->get(route('dashboard'))->assertOk()->getContent()))->filter('[data-ta-dashboard-card]');
    };
});

afterEach(function () { $this->travelBack(); });

test('meet_home_card_lists_both_open_periods_with_their_dates_and_index_link', function () {
    $a = ($this->taPeriod)('Sidang TA A');
    $b = ($this->taPeriod)('Sidang TA B', ['open_at' => now()->subHours(2), 'close_at' => now()->addDays(5)]);
    $card = ($this->dashboardCard)();
    expect($card->count())->toBe(1);
    expect($card->filter('[data-ta-dashboard-period]')->count())->toBe(2);
    foreach ([$a, $b] as $period) {
        $entry = $card->filter('[data-ta-dashboard-period="'.$period->id.'"]');
        expect($entry->text(null, true))->toContain('Periode Terbuka')->toContain($period->name)->toContain($period->open_at->translatedFormat('d M Y'))
            ->not->toContain($period->open_at->format('H:i'));
        expect($entry->filter('[data-ta-open-at]')->attr('datetime'))->toBe($period->open_at->toIso8601String());
        expect($entry->filter('[data-ta-close-at]')->attr('datetime'))->toBe($period->close_at->toIso8601String());
    }
    expect($card->filter('a[data-ta-dashboard-link]')->attr('href'))->toBe(route('sidang-ta-registrations.index'));
    expect($card->filter('a[data-ta-dashboard-link]')->text())->toBe('Daftar Sekarang');
});

test('meet_home_card_excludes_inactive_future_and_closed_periods_from_open_list', function () {
    $open = ($this->taPeriod)('Terbuka');
    ($this->taPeriod)('Tidak aktif', ['is_active' => false]);
    ($this->taPeriod)('Mendatang', ['open_at' => now()->addDay(), 'close_at' => now()->addDays(3)]);
    ($this->taPeriod)('Ditutup', ['open_at' => now()->subDays(4), 'close_at' => now()->subDay()]);
    $card = ($this->dashboardCard)();
    expect($card->filter('[data-ta-dashboard-period]')->count())->toBe(1);
    expect($card->filter('[data-ta-dashboard-period]')->attr('data-ta-dashboard-period'))->toBe((string) $open->id);
    expect($card->filter('[data-ta-dashboard-upcoming]')->count())->toBe(0);
});

test('meet_home_card_displays_nearest_upcoming_period_when_none_is_open', function () {
    ($this->taPeriod)('Lebih jauh', ['open_at' => now()->addDays(4), 'close_at' => now()->addDays(5)]);
    $near = ($this->taPeriod)('Paling dekat', ['open_at' => now()->addDay(), 'close_at' => now()->addDays(2)]);
    ($this->taPeriod)('Nonaktif besok', ['is_active' => false, 'open_at' => now()->addHour(), 'close_at' => now()->addDay()]);
    $card = ($this->dashboardCard)();
    expect($card->filter('[data-ta-dashboard-period]')->count())->toBe(0);
    expect($card->filter('[data-ta-dashboard-upcoming]')->attr('data-ta-dashboard-upcoming'))->toBe((string) $near->id);
    expect($card->filter('[data-ta-dashboard-upcoming]')->text(null, true))->toContain($near->name);
    expect($card->filter('button[disabled]')->text())->toBe('Akan Datang');
});

test('meet_home_card_shows_closed_registration_when_no_period_is_available', function () {
    ($this->taPeriod)('Sudah tutup', ['open_at' => now()->subDays(4), 'close_at' => now()->subDay()]);
    $card = ($this->dashboardCard)();
    expect($card->filter('[data-ta-dashboard-empty]')->count())->toBe(1);
    expect($card->text(null, true))->toContain('Periode Ditutup');
    expect($card->filter('button[disabled]')->text())->toBe('Pendaftaran Ditutup');
});

test('meet_home_card_respects_student_role_and_read_permission', function () {
    $this->user->revokePermissionTo('sidang_ta_registration_read');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->user->fresh());
    expect(($this->dashboardCard)()->count())->toBe(0);
    $this->user->givePermissionTo('sidang_ta_registration_read');
    $this->user->removeRole('mahasiswa');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->user->fresh());
    expect(($this->dashboardCard)()->count())->toBe(0);
});

test('meet_home_card_uses_sidang_periods_instead_of_the_graduation_period', function () {
    ($this->taPeriod)('Nama Periode Sidang');
    GraduationPeriod::create(['name' => 'Nama Periode Yudisium', 'is_active' => true,
        'open_at' => now()->subDays(3), 'close_at' => now()->addDays(7)]);
    $card = ($this->dashboardCard)();
    expect($card->text(null, true))->toContain('Nama Periode Sidang')->not->toContain('Nama Periode Yudisium');
});


test('yudisium and sidang cards share period labels and registration actions', function () {
    $this->user->givePermissionTo(Permission::findOrCreate('graduation_registration_create', 'web'));
    GraduationPeriod::create(['name' => 'Yudisium Terbuka', 'is_active' => true, 'open_at' => now()->subDay(), 'close_at' => now()->addDay()]);
    ($this->taPeriod)('Sidang Terbuka');
    $page = new Crawler($this->get(route('dashboard'))->assertOk()->getContent());
    foreach (['[data-graduation-dashboard-card]', '[data-ta-dashboard-card]'] as $selector) {
        $card = $page->filter($selector);
        expect($card->text())->toContain('Periode Terbuka')->toContain('Daftar Sekarang')->not->toContain('TERBUKA');
        expect($card->filter('time')->eq(0)->text())->not->toMatch('/\d{2}:\d{2}/');
    }
});

test('students with an application see the real schedule and can reach history when registration reopens', function (string $status) {
    foreach (['graduation_registration_read', 'graduation_registration_create'] as $permission) {
        $this->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $dates = ['is_active' => true, 'open_at' => now()->subDays(2), 'close_at' => now()->subDay()];
    $ta = ($this->taPeriod)('TA Mahasiswa', $dates);
    $graduation = GraduationPeriod::create(['name' => 'Yudisium Mahasiswa'] + $dates);
    \App\Models\SidangTaRegistration::create([
        'sidang_ta_period_id' => $ta->id, 'student_number' => $this->user->username,
        'student_name' => 'TA Dashboard', 'status' => $status, 'submitted_at' => now()->subDays(2),
        'student_phone' => '081234567890', 'parent_phone' => '081234567891',
        'graduation_payment_date' => today(), 'diploma_biodata_accurate' => true,
    ]);
    \App\Models\GraduationRegistration::create([
        'graduation_period_id' => $graduation->id, 'graduation_period' => $graduation->name,
        'student_number' => $this->user->username, 'student_name' => 'TA Dashboard',
        'status' => $status, 'submitted_at' => now()->subDays(2),
    ]);

    $cards = ['[data-ta-dashboard-card]' => [$ta, 'sidang-ta-registrations.index'],
        '[data-graduation-dashboard-card]' => [$graduation, 'graduation-registrations.index']];
    $closed = new Crawler($this->get(route('dashboard'))->assertOk()->getContent());
    foreach ($cards as $selector => [$period]) {
        $card = $closed->filter($selector);
        expect($card->filter('time')->count())->toBe(2);
        expect($card->text())->toContain('Periode Ditutup', $period->name);
        expect($card->filter('button[disabled]')->text())->toBe('Pendaftaran Ditutup');
        $period->update(['close_at' => now()->addDays(2)]);
    }
    $opened = new Crawler($this->get(route('dashboard'))->assertOk()->getContent());
    foreach ($cards as $selector => [$period, $route]) {
        $card = $opened->filter($selector);
        expect($card->text())->toContain('Periode Terbuka', $period->name)->not->toContain('Daftar Sekarang');
        expect($card->filter('time')->count())->toBe(2);
        expect($card->selectLink('Lihat pengajuan')->attr('href'))->toBe(route($route));
    }
})->with(['approved', 'rejected']);

test('the student dashboard does not use another student application or expose its detail and history', function () {
    $this->user->givePermissionTo(Permission::findOrCreate('graduation_registration_read', 'web'));
    $closed = ['is_active' => true, 'open_at' => now()->subDays(3), 'close_at' => now()->subDay()];
    $taPeriod = ($this->taPeriod)('Periode asing TA', $closed);
    $graduationPeriod = GraduationPeriod::create(['name' => 'Periode asing Yudisium'] + $closed);
    $ta = \App\Models\SidangTaRegistration::create([
        'sidang_ta_period_id' => $taPeriod->id, 'student_number' => '1202299099', 'student_name' => 'Pemilik Lain',
        'student_phone' => '081234567890', 'parent_phone' => '081234567891',
        'diploma_biodata_accurate' => true, 'status' => 'needs_review',
    ]);
    $graduation = \App\Models\GraduationRegistration::forceCreate([
        'graduation_period_id' => $graduationPeriod->id, 'graduation_period' => $graduationPeriod->name,
        'student_number' => $ta->student_number, 'student_name' => 'Pemilik Lain',
        'requirements_version' => 2, 'status' => 'needs_review',
    ]);

    $this->get(route('dashboard', ['student_number' => $ta->student_number]))->assertOk()
        ->assertDontSee($taPeriod->name)->assertDontSee($graduationPeriod->name);
    foreach (['sidang-ta-registrations' => $ta, 'graduation-registrations' => $graduation] as $resource => $registration) {
        $this->get(route($resource.'.show', $registration))->assertForbidden();
        $this->getJson(route($resource.'.history', $registration))->assertForbidden();
    }
});
