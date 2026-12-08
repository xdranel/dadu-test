<x-app-layout>
    <x-slot name="header">Dashboard Utama</x-slot>

    @if($graduationReminder > 0 || $graduationWaitingDocuments > 0)
        <x-modal name="graduation-execution-reminder" :show="true" maxWidth="2xl" focusable>
            <section role="dialog" aria-modal="true" aria-labelledby="graduation-reminder-title" class="space-y-5 p-6 sm:p-8">
                <h2 id="graduation-reminder-title" class="text-xl font-bold text-slate-900">Pengingat Pelaksanaan Yudisium</h2>
                @if($graduationReminder > 0)
                    <p class="text-sm text-slate-700"><strong>{{ $graduationReminder }} peserta</strong> dari semester sebelumnya masih berstatus Pending di semester akademik aktif. Atur jadwal pelaksanaan periode tujuan sebelum menetapkan hasil.</p>
                @endif
                @if($graduationWaitingDocuments > 0)
                    <p class="text-sm text-slate-700"><strong>{{ $graduationWaitingDocuments }} peserta</strong> masih menunggu berkas pada periode pelaksanaan semester sebelumnya.</p>
                @endif
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-modal', 'graduation-execution-reminder')">Tutup</button>
                    @if($graduationWaitingDocuments > 0)
                        <a class="btn btn-secondary" href="{{ route('admin.graduation-execution.index', ['academic_period' => 'all', 'status' => 'pending', 'pending_reason' => 'documents']) }}">Lihat Menunggu Berkas</a>
                    @endif
                    @if($graduationReminder > 0)
                        <a class="btn btn-primary" href="{{ route('admin.graduation-execution.index', ['status' => 'pending']) }}">Lihat peserta semester aktif</a>
                    @endif
                </div>
            </section>
        </x-modal>
    @endif

    <div class="space-y-6">
        <!-- Header Welcome Banner -->
        <div
            class="w-full box-border p-5 sm:p-6 bg-gradient-to-r from-slate-900 via-slate-800 to-red-900 text-white rounded-2xl shadow-sm flex flex-col md:flex-row items-start md:items-center justify-between gap-4 overflow-hidden">
            <div class="min-w-0 max-w-full">
                <h2 class="text-lg sm:text-xl font-extrabold tracking-tight break-words">
                    Selamat datang kembali, {{ auth()->user()->name }}!
                </h2>
                <p class="text-slate-300 mt-1 text-xs sm:text-sm leading-relaxed">
                    Dashboard Akademik Terpadu.
                </p>
            </div>
        </div>

        <!-- 1. CARD SHORTCUT YUDISIUM MAHASISWA - Style iBasila -->
        @if($roles['mahasiswa'])
            <div class="space-y-3">
                <h2 class="text-base font-bold text-slate-800">
                    Layanan Akademik
                </h2>
                <p class="text-xs text-slate-500">
                    Pilih layanan yang ingin Anda akses.
                </p>

                <div class="grid grid-cols-1 items-stretch gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    @canany(['graduation_registration_read', 'graduation_registration_create'])
                        <x-student-registration-card data-graduation-dashboard-card title="Pendaftaran Yudisium"
                            description="Pengajuan berkas kelulusan dan pengecekan syarat akademik."
                            :periods="$graduationOpenPeriods" :upcoming="$graduationUpcoming"
                            :index-url="route($permissions['graduation_registration_read'] ? 'graduation-registrations.index' : 'graduation-registrations.create')"
                            :can-register="$permissions['graduation_registration_create']"
                            :application-url="$myGraduationRegistration && $permissions['graduation_registration_read'] ? route('graduation-registrations.show', $myGraduationRegistration) : null">
                            <x-slot:icon>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 14l9-5-9-5-9 5 9 5z M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.083 12.083 0 01.665-6.479L12 14z"/>
                            </x-slot:icon>
                        </x-student-registration-card>
                    @endcanany
                    @can('sidang_ta_registration_read')
                        <x-student-registration-card data-ta-dashboard-card title="Pendaftaran Sidang TA"
                            description="Pengajuan sidang tugas akhir dan pemeriksaan kelengkapan berkas."
                            :periods="$taOpenPeriods" :upcoming="$taUpcomingPeriod"
                            :index-url="route('sidang-ta-registrations.index')" :is-ta="true"
                            :can-register="$permissions['sidang_ta_registration_create']" :registration-locked="$taRegistrationLocked">
                            <x-slot:icon>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 4h6a3 3 0 0 1 3 3v14a4 4 0 0 0-4-2H4V4Zm16 0h-4a3 3 0 0 0-3 3v14a4 4 0 0 1 4-2h3V4Z"/>
                            </x-slot:icon>
                        </x-student-registration-card>
                    @endcan
                </div>
            </div>
        @endif

    </div>

</x-app-layout>
