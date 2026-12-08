<?php

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('academics see a single guide menu and can select all five guide sections', function () {
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole(Role::findOrCreate('Akademik'));
    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee('href="'.route('admin.guide-center').'"', false)
        ->assertDontSee('href="'.route('admin.graduation-form-guides.index').'"', false)
        ->assertDontSee('href="'.route('admin.sidang-ta-guides.index').'"', false);

    $center = $this->get(route('admin.guide-center'))->assertOk()->assertSee('Pusat Panduan')
        ->assertSeeInOrder(['Manajemen Panduan Form', 'Aturan & Hak Akses (Role)', 'Panduan Operasional Admin',
            'Panduan Operasional Dosen', 'Panduan Operasional Mahasiswa'])
        ->assertSee(route('admin.graduation-form-guides.index'))->assertSee(route('admin.sidang-ta-guides.index'))
        ->assertDontSee('Semangat Pagi');
    $crawler = new \Symfony\Component\DomCrawler\Crawler($center->getContent());
    expect($crawler->filter('nav a[aria-current="page"][href$="#isi-panduan"]')->attr('href'))
        ->toBe(route('admin.guide-center', ['bagian' => 'form']).'#isi-panduan');

    foreach ([
        'akses' => 'Pelaksana · Unit Dosen',
        'admin' => 'Aktifkan periode akademik',
        'dosen' => 'Lihat peserta prodi',
        'mahasiswa' => 'Isi form dan kirim pengajuan',
    ] as $section => $content) {
        $this->get(route('admin.guide-center', ['bagian' => $section]))->assertOk()->assertSee($content)
            ->assertDontSee(route('admin.sidang-ta-guides.index'));
    }
    $this->get(route('admin.guide-center', ['bagian' => ['form']]))->assertOk()
        ->assertSee(route('admin.sidang-ta-guides.index'));
});

test('the guide center is admin only and form links still require their individual permissions', function () {
    $guidePermission = Permission::findOrCreate('graduation_form_guide_read');
    foreach (['Pelaksana', 'mahasiswa', 'Petugas'] as $roleName) {
        $user = User::factory()->create(['status' => 'active']);
        $user->assignRole(Role::findOrCreate($roleName));
        $user->givePermissionTo($guidePermission);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertDontSee(route('admin.guide-center'));
        $this->get(route('admin.guide-center'))->assertForbidden();
    }

    $admin = User::factory()->create(['status' => 'active']);
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin)->get(route('admin.guide-center'))->assertOk()
        ->assertSee('belum memiliki izin baca')
        ->assertDontSee(route('admin.graduation-form-guides.index'))
        ->assertDontSee(route('admin.sidang-ta-guides.index'));

    $admin->givePermissionTo($guidePermission);
    $this->actingAs($admin->fresh())->get(route('admin.guide-center'))->assertOk()
        ->assertSee(route('admin.graduation-form-guides.index'))->assertDontSee(route('admin.sidang-ta-guides.index'));
    $this->get(route('admin.graduation-form-guides.index'))->assertOk()->assertSee('Kembali ke Pusat Panduan');
    $this->get(route('admin.sidang-ta-guides.index'))->assertForbidden();
});
