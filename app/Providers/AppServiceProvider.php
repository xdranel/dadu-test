<?php

namespace App\Providers;

use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\ExamPeriod;
use App\Models\GraduationRegistration;
use App\Policies\DocumentCategoryPolicy;
use App\Policies\DocumentPolicy;
use App\Policies\GraduationRegistrationPolicy;
use App\Services\ExamLecturerAccess;
use App\Services\ExamProctorAccess;
use App\Services\GraduationExecution;
use App\Services\GraduationProgramAccess;
use App\Services\SidangTaProgramAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     */
    protected $policies = [
        GraduationRegistration::class => GraduationRegistrationPolicy::class,
        DocumentCategory::class       => DocumentCategoryPolicy::class,
        Document::class               => DocumentPolicy::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register policies
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        // Implicitly grant "admin" role all permissions
        // This works in the app by bypassing gate checks for the admin role
        Gate::before(function ($user, $ability) {
            return $user->hasRole('Akademik') ? true : null;
        });

        foreach (array_keys(ExamPeriod::LABELS) as $type) {
            Gate::define('view-student-exam-'.$type, fn ($user) => $user->hasRole('mahasiswa')
                && $user->can('exams_view_student') && ExamPeriod::visibleToStudents()->where('type', $type)->exists());
        }

        Gate::define('view-exam-proctor-schedule', fn ($user) => $user->hasAnyRole(['mahasiswa', 'Pelaksana'])
            && app(ExamProctorAccess::class)->ownAssignments($user)->exists());

        Gate::define('plot-exam-as-lecturer', fn ($user) => app(ExamLecturerAccess::class)->lecturerFor($user) !== null);

        Gate::define('view-guide-center', fn ($user) => $user->hasRole('admin'));

        Gate::define('view-graduation-execution', fn ($user) => GraduationExecution::canManage($user)
            || app(GraduationProgramAccess::class)->programFor($user, GraduationProgramAccess::EXECUTION_PERMISSION) !== null);

        $operationalRole = static fn ($user) => ! $user->hasAnyRole(['Pelaksana', 'mahasiswa', 'Mahasiswa', 'Pengamat']);
        Gate::define('edit-graduation-payment', $operationalRole);

        Gate::define('review-sidang-ta', fn ($user) => $operationalRole($user)
            && $user->can('sidang_ta_registration_review'));

        Gate::define('view-sidang-ta-review', fn ($user) => $user->canAny(['review-sidang-ta', 'sidang_ta_period_read'])
            || app(SidangTaProgramAccess::class)->canViewProgram($user));

        Gate::define('view-sidang-ta-execution', fn ($user) => $user->can('review-sidang-ta')
            || app(SidangTaProgramAccess::class)->canViewProgram($user, SidangTaProgramAccess::EXECUTION_PERMISSION));

        Gate::define('manage-sidang-ta-statement-validation', fn ($user) => $user->hasRole('admin')
            && $user->can('review-sidang-ta'));

        // Daftarkan Observers
        Document::observe(\App\Observers\DocumentObserver::class);

        // Rate Limiters untuk Modul Antrian
        \Illuminate\Support\Facades\RateLimiter::for('queue-status', function (\Illuminate\Http\Request $request) {
            $key = $request->cookie('device_token') ?: $request->ip();
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by($key);
        });

        \Illuminate\Support\Facades\RateLimiter::for('queue-take', function (\Illuminate\Http\Request $request) {
            $key = $request->cookie('device_token') ?: $request->ip();
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($key);
        });
    }
}
