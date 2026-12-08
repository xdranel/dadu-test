<?php

use App\Models\Lecturer;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    app()->detectEnvironment(fn () => 'production');
    config(['app.env' => 'production', 'services.recaptcha.enabled' => false, 'logging.default' => 'null']);
    $this->role = Role::findOrCreate('Pelaksana', 'web');
    $this->role->syncPermissions(array_map(fn ($permission) => Permission::findOrCreate($permission, 'web'), [
        'sidang_ta_registration_view_program', 'graduation_registration_view_program',
        'room_booking_borrow_lecturer',
    ]));
    $this->lecturer = Lecturer::create([
        'name' => 'Dosen dengan email alternatif', 'lecturer_code' => 'DSSO',
        'email_domain' => 'dosen.kampus@telkomuniversity.ac.id', 'nip_ypt' => '0012345',
        'study_program' => 'Informatika',
    ]);
    $this->roomPages = ['room-bookings.index', 'room-bookings.create', 'room-bookings.my'];
    $this->loginSso = function (array $claims) {
        Http::preventStrayRequests();
        Http::fake([
            '*/issueauth' => Http::response(['token' => 'trusted-test-token']),
            '*/issueprofile' => Http::response($claims + ['user' => 'dosen.sso', 'fullname' => 'Dosen SSO']),
        ]);

        $this->withSession(['_token' => 'csrf-test'])->post(route('sso.api.login'), [
            '_token' => 'csrf-test', 'username' => 'dosen.sso', 'password' => 'sso-test-password',
        ])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    };
});

test('the authenticated SSO staff number can identify a lecturer when the directory email differs or is absent from SSO', function (?string $email) {
    if ($email === null) {
        $this->lecturer->update(['email_domain' => 'dosen.sso@telkomuniversity.ac.id']);
        $staff = User::factory()->unverified()->create([
            'username' => 'dosen.sso', 'email' => $this->lecturer->email_domain,
            'auth_source' => 'sso', 'status' => 'active', 'employee_id' => '0012345',
        ]);
        $staff->assignRole($this->role);
    }

    ($this->loginSso)(['numberid' => '0012345', 'email' => $email]);
    if ($email === null) {
        expect(auth()->user()->email)->toBe($this->lecturer->email_domain)
            ->and(auth()->user()->email_verified_at)->toBeNull();
    }
    $pages = [...$this->roomPages, 'admin.sidang-ta-registrations.index', 'admin.graduation-registrations.index'];
    $dashboard = $this->get(route('dashboard'))->assertOk();
    foreach ($pages as $page) {
        $dashboard->assertSee('href="'.route($page).'"', false);
        $this->get(route($page))->assertOk();
    }
    $this->get(route('admin.room-bookings.review'))->assertForbidden();
    $this->get(route('admin.sidang-ta-registrations.export'))->assertForbidden();
})->with(['alternate email' => ['dosen.sso@telkomuniversity.ac.id'], 'missing email' => [null]]);

test('a unique verified SSO email still works when the gateway has no staff number', function () {
    ($this->loginSso)(['email' => $this->lecturer->email_domain]);

    $this->get(route('room-bookings.index'))->assertOk();
    $this->get(route('admin.sidang-ta-registrations.index'))->assertOk();
    $this->get(route('admin.graduation-registrations.index'))->assertOk();
});

test('SSO claims that match different lecturers fail closed', function (bool $duplicateNumber) {
    Lecturer::create([
        'name' => 'Dosen lain', 'lecturer_code' => 'LAIN',
        'email_domain' => 'dosen.lain@telkomuniversity.ac.id',
        'nip_ypt' => $duplicateNumber ? '0012345' : '0054321', 'study_program' => 'Sistem Informasi',
    ]);
    ($this->loginSso)(['numberid' => '0012345',
        'email' => $duplicateNumber ? 'dosen.kampus@telkomuniversity.ac.id' : 'dosen.lain@telkomuniversity.ac.id']);
    $this->get(route('room-bookings.index'))->assertForbidden();
    $this->get(route('admin.sidang-ta-registrations.index'))->assertForbidden();
    $this->get(route('admin.graduation-registrations.index'))->assertForbidden();
})->with(['conflicting email' => false, 'ambiguous staff number' => true]);

test('a preassigned employee number and an unverified profile email do not establish lecturer access', function () {
    $staff = User::factory()->unverified()->create([
        'auth_source' => 'sso', 'status' => 'active', 'employee_id' => '0012345', 'email' => $this->lecturer->email_domain,
    ]);
    $staff->assignRole($this->role);

    $this->actingAs($staff)->get(route('room-bookings.index'))->assertForbidden();
    $this->get(route('admin.sidang-ta-registrations.index'))->assertForbidden();
    $this->get(route('admin.graduation-registrations.index'))->assertForbidden();
});
