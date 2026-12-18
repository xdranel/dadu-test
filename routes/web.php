<?php

use App\Http\Controllers\AcademicPeriodController;
use App\Http\Controllers\Admin\GradeAppealPeriodController;
use App\Http\Controllers\Admin\GraduationPeriodController;
use App\Http\Controllers\Admin\ModulePermissionController;
use App\Http\Controllers\Admin\QueueHistoryController;
use App\Http\Controllers\Admin\SidangTaExecutionBulkOutcomeController;
use App\Http\Controllers\Admin\SidangTaExecutionController;
use App\Http\Controllers\Admin\SidangTaStatementValidationController;
use App\Http\Controllers\Admin\SidangTaFormGuideController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentCategoryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentImportController;
use App\Http\Controllers\ExamScheduleController;
use App\Http\Controllers\GradeAppealController;
use App\Http\Controllers\GraduationRegistrationController;
use App\Http\Controllers\GraduationRegistrationDocumentController;
use App\Http\Controllers\KrsController;
use App\Http\Controllers\LecturerController;
use App\Http\Controllers\ManualUserController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicDocumentController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RoleSwitchController;
use App\Http\Controllers\RoomBookingController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SidangTaBookingController;
use App\Http\Controllers\SidangTaDraftController;
use App\Http\Controllers\SidangTaRegistrationController;
use App\Http\Controllers\StudentAcademicDataController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentCourseController;
use App\Http\Controllers\SyncController;
use App\Http\Controllers\UserRoleController;
use App\Http\Middleware\EnsurePublicDocumentAccess;
use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Register a resource route with granular Spatie permissions.
 */
if (! function_exists('registerResourceWithPermissions')) {
    function registerResourceWithPermissions(string $name, string $controller, string $permission, ?string $param = null): void
    {
        $param ??= $permission;

        Route::get($name, [$controller, 'index'])->name("{$name}.index")->middleware("permission:{$permission}_read");
        Route::get("{$name}/create", [$controller, 'create'])->name("{$name}.create")->middleware("permission:{$permission}_create");
        Route::post($name, [$controller, 'store'])->name("{$name}.store")->middleware("permission:{$permission}_create");
        Route::get("{$name}/{{$param}}", [$controller, 'show'])->name("{$name}.show")->middleware("permission:{$permission}_read");
        Route::get("{$name}/{{$param}}/edit", [$controller, 'edit'])->name("{$name}.edit")->middleware("permission:{$permission}_update");
        Route::put("{$name}/{{$param}}", [$controller, 'update'])->name("{$name}.update")->middleware("permission:{$permission}_update");
        Route::patch("{$name}/{{$param}}", [$controller, 'update'])->middleware("permission:{$permission}_update");
        Route::delete("{$name}/{{$param}}", [$controller, 'destroy'])->name("{$name}.destroy")->middleware("permission:{$permission}_delete");
    }
}

// Root redirect
Route::get('/', fn () => auth()->check()
    ? redirect()->route('dashboard')
    : redirect()->route('login')
);

// Auth (guest)
Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => view('auth.login'))->name('login');
    Route::post('/auth/login-proses', [SsoController::class, 'loginApi'])->name('sso.api.login');

    // Forgot Password (Self-Service Reset)
    Route::get('/forgot-password', [ForgotPasswordController::class, 'showStep1'])
        ->name('forgot-password.step1');
    Route::post('/forgot-password/verify', [ForgotPasswordController::class, 'submitStep1'])
        ->middleware('throttle:3,15')
        ->name('forgot-password.verify');
    Route::get('/forgot-password/reset', [ForgotPasswordController::class, 'showStep2'])
        ->name('forgot-password.step2');
    Route::post('/forgot-password/reset', [ForgotPasswordController::class, 'submitStep2'])
        ->middleware('throttle:3,15')
        ->name('forgot-password.reset');

    // Backward compatibility: redirect old route to new route
    Route::get('/lupa-password', fn () => redirect()->route('forgot-password.step1'))
        ->name('lupa-password.redirect');
});

// Force Change Password (harus di luar middleware password.changed agar bisa diakses)
Route::middleware('auth')->group(function () {
    Route::get('/password/force-change', [PasswordController::class, 'forceChange'])
        ->name('password.force-change');
    Route::post('/password/force-change', [PasswordController::class, 'forceChangeUpdate'])
        ->name('password.force-change.update');
});

// Public documents / Portal Dokumen (accessible by Guest and authenticated users with public_document_read permission)
Route::prefix('public-documents')
    ->name('public_documents.')
    ->middleware(EnsurePublicDocumentAccess::class)
    ->group(function () {
        Route::get('/', [PublicDocumentController::class, 'index'])->name('index');
        Route::get('/{document}/preview', [PublicDocumentController::class, 'preview'])->name('preview');
        Route::get('/{document}', [PublicDocumentController::class, 'show'])->name('show');
        Route::get('/{document}/download', [PublicDocumentController::class, 'download'])
            ->middleware('throttle:30,1')
            ->name('download');
    });

// Protected routes (auth required, not under /dashboard)
Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::post('/logout', [SsoController::class, 'logout'])->name('logout');
    Route::post('/switch-role', [RoleSwitchController::class, 'switch'])->name('role.switch');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // All dashboard routes
    Route::prefix('dashboard')->group(function () {

        Route::prefix('admin/exams')->name('admin.exams.period.')
            ->middleware(['role:Akademik|admin', 'can:exams_read'])
            ->controller(\App\Http\Controllers\Admin\ExamPeriodController::class)->group(function () {
                foreach (['uts', 'uas'] as $type) {
                    Route::get($type, 'index')->defaults('type', $type)->name($type);
                    Route::get($type.'/settings', 'settings')->defaults('type', $type)
                        ->middleware('permission:exams_manage_period|exams_publish')->name($type.'.settings');
                }
                Route::put('{type}', 'save')->where('type', 'uts|uas')->middleware('can:exams_manage_period')->name('save');
                Route::post('{type}/import-preview', 'preview')->where('type', 'uts|uas')->middleware('can:exams_import')->name('preview');
                Route::post('{type}/import-confirm', 'confirmImport')->where('type', 'uts|uas')->middleware('can:exams_import')->name('confirm');
                Route::put('{type}/schedules/{schedule}/rooms', 'assignRoom')->where('type', 'uts|uas')
                    ->middleware('can:exams_assign_room')->name('rooms.assign');
                Route::delete('{type}/schedules/{schedule}/rooms', 'cancelRoomAssignment')->where('type', 'uts|uas')
                    ->middleware('can:exams_assign_room')->name('rooms.cancel');
                Route::put('{type}/publication', 'publication')->where('type', 'uts|uas')->middleware('can:exams_publish')->name('publication');
                Route::prefix('{type}')->where(['type' => 'uts|uas'])
                    ->controller(\App\Http\Controllers\Admin\ExamAssessmentController::class)->group(function () {
                        Route::get('periods/{period}/schedules/create', 'create')->middleware('can:exams_create')->name('schedules.create');
                        Route::post('periods/{period}/schedules', 'store')->middleware('can:exams_create')->name('schedules.store');
                        Route::get('schedules/{schedule}/assessment/edit', 'edit')->middleware('can:exams_update')->name('assessment.edit');
                        Route::put('schedules/{schedule}/assessment', 'update')->middleware('can:exams_update')->name('assessment.update');
                    });
                Route::get('{type}/schedules/{schedule}', [\App\Http\Controllers\Admin\ExamScheduleController::class, 'show'])
                    ->where('type', 'uts|uas')->name('schedules.show');
                Route::put('{type}/schedules/{schedule}', [\App\Http\Controllers\Admin\ExamScheduleController::class, 'update'])
                    ->where('type', 'uts|uas')->middleware('can:exams_update')->name('schedules.update');
                Route::get('{type}/schedules/{schedule}/attendance/{booking}', [\App\Http\Controllers\Admin\ExamPrintController::class, 'attendance'])
                    ->where('type', 'uts|uas')->middleware('can:exams_print_attendance')->name('attendance');
                Route::post('{type}/periods/{period}/attendance', [\App\Http\Controllers\Admin\ExamPrintController::class, 'attendanceBatch'])
                    ->where('type', 'uts|uas')->middleware('can:exams_print_attendance')->name('attendance.batch');
                Route::prefix('{type}/schedules/{schedule}/notes')->where(['type' => 'uts|uas'])
                    ->middleware('can:exams_update')->controller(\App\Http\Controllers\Admin\ExamProctorNoteController::class)
                    ->group(function () {
                        Route::patch('{note}', 'update')->name('notes.update');
                        Route::delete('{note}', 'destroy')->name('notes.destroy');
                    });
            });
        Route::prefix('admin/exam-proctors')->name('admin.exam-proctors.')
            ->middleware(['role:Akademik|admin', 'can:exams_read'])
            ->controller(\App\Http\Controllers\Admin\ExamProctorController::class)->group(function () {
                Route::get('/', 'index')->name('index');
                Route::get('candidates', 'candidates')->middleware(['can:exams_assign_proctor', 'throttle:60,1'])->name('candidates');
                Route::get('{booking}', 'show')->name('show');
                Route::put('{booking}', 'assign')->middleware('can:exams_assign_proctor')->name('assign');
                Route::post('{period}/identities', [\App\Http\Controllers\Admin\ExamPrintController::class, 'identities'])
                    ->middleware('can:exams_print_identities')->name('identities');
            });

        Route::get('admin/employees', [\App\Http\Controllers\Admin\EmployeeController::class, 'index'])
            ->middleware(['role:Akademik|admin', 'can:employee_read'])->name('admin.employees.index');

        Route::prefix('exam-proctor-schedule')->name('exams.proctor.')->middleware('role:mahasiswa|Pelaksana')->group(function () {
            Route::get('/', [\App\Http\Controllers\ExamProctorScheduleController::class, 'index'])->name('index');
            Route::get('{booking}', [\App\Http\Controllers\ExamProctorSessionController::class, 'show'])->name('show');
            Route::post('{booking}/notes', [\App\Http\Controllers\ExamProctorSessionController::class, 'store'])->name('notes.store');
            Route::delete('{booking}/notes/{note}', [\App\Http\Controllers\ExamProctorSessionController::class, 'destroy'])->name('notes.destroy');
            Route::get('{booking}/profile', [\App\Http\Controllers\ExamProctorProfileController::class, 'show'])->name('profile.show');
            Route::post('{booking}/profile', [\App\Http\Controllers\ExamProctorProfileController::class, 'store'])->name('profile.store');
            Route::get('{booking}/profile/photo', [\App\Http\Controllers\ExamProctorProfileController::class, 'photo'])->name('profile.photo');
        });

        Route::prefix('student/exams')->name('exams.student.')
            ->middleware(['role:mahasiswa', 'can:exams_view_student'])
            ->controller(\App\Http\Controllers\ExamStudentController::class)->group(function () {
                foreach (['uts', 'uas'] as $type) {
                    Route::get($type, 'index')->defaults('type', $type)->name($type);
                }
            });
        Route::prefix('lecturer/exams')->name('exams.lecturer.')
            ->middleware('role:Pelaksana')
            ->controller(\App\Http\Controllers\ExamLecturerController::class)->group(function () {
                foreach (['uts', 'uas'] as $type) {
                    Route::get($type, 'index')->defaults('type', $type)->name($type);
                }
                Route::get('{type}/{period}/detail', 'show')->where('type', 'uts|uas')->name('show');
                Route::get('{type}/{period}/plotting', 'form')->where('type', 'uts|uas')->name('form');
                Route::put('{type}/{period}/plotting', 'save')->where('type', 'uts|uas')->name('save');
            });
        Route::view('admin/panduan', 'admin.guide-center')
            ->middleware('can:view-guide-center')->name('admin.guide-center');

        Route::get('graduation-form-guides/{guide}/preview', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'preview'])->name('graduation-form-guides.preview');
        Route::get('graduation-form-guides/{guide}/download', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'download'])->name('graduation-form-guides.download');
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('graduation-form-guides', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'index'])->middleware('permission:graduation_form_guide_read')->name('graduation-form-guides.index');
            Route::get('graduation-form-guides/create', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'create'])->middleware('permission:graduation_form_guide_create')->name('graduation-form-guides.create');
            Route::post('graduation-form-guides', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'store'])->middleware('permission:graduation_form_guide_create')->name('graduation-form-guides.store');
            Route::get('graduation-form-guides/{guide}/edit', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'edit'])->middleware('permission:graduation_form_guide_update')->name('graduation-form-guides.edit');
            Route::match(['put','patch'], 'graduation-form-guides/{guide}', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'update'])->middleware('permission:graduation_form_guide_update')->name('graduation-form-guides.update');
            Route::delete('graduation-form-guides/{guide}', [\App\Http\Controllers\Admin\GraduationFormGuideController::class, 'destroy'])->middleware('permission:graduation_form_guide_delete')->name('graduation-form-guides.destroy');
        });
        Route::get('sidang-ta-guides/{guide}/media', [SidangTaFormGuideController::class, 'media'])
            ->name('sidang-ta-guides.media');
        Route::get('kerja-praktik-guides/{guide}/media', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'media'])
            ->middleware('permission:kerja_praktik_read')->name('kerja-praktik-guides.media');
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('sidang-ta-guides', [SidangTaFormGuideController::class, 'index'])
                ->middleware('permission:sidang_ta_form_guide_read')->name('sidang-ta-guides.index');
            Route::get('sidang-ta-guides/create', [SidangTaFormGuideController::class, 'create'])
                ->middleware('permission:sidang_ta_form_guide_create')->name('sidang-ta-guides.create');
            Route::post('sidang-ta-guides', [SidangTaFormGuideController::class, 'store'])
                ->middleware('permission:sidang_ta_form_guide_create')->name('sidang-ta-guides.store');
            Route::get('sidang-ta-guides/{guide}/edit', [SidangTaFormGuideController::class, 'edit'])
                ->middleware('permission:sidang_ta_form_guide_update')->name('sidang-ta-guides.edit');
            Route::put('sidang-ta-guides/{guide}', [SidangTaFormGuideController::class, 'update'])
                ->middleware('permission:sidang_ta_form_guide_update')->name('sidang-ta-guides.update');
            Route::patch('sidang-ta-guides/{guide}', [SidangTaFormGuideController::class, 'update'])
                ->middleware('permission:sidang_ta_form_guide_update');
            Route::delete('sidang-ta-guides/{guide}', [SidangTaFormGuideController::class, 'destroy'])
                ->middleware('permission:sidang_ta_form_guide_delete')->name('sidang-ta-guides.destroy');
            Route::get('kerja-praktik-guides', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'index'])
                ->middleware('permission:kerja_praktik_form_guide_read')->name('kerja-praktik-guides.index');
            Route::get('kerja-praktik-guides/create', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'create'])
                ->middleware('permission:kerja_praktik_form_guide_create')->name('kerja-praktik-guides.create');
            Route::post('kerja-praktik-guides', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'store'])
                ->middleware('permission:kerja_praktik_form_guide_create')->name('kerja-praktik-guides.store');
            Route::get('kerja-praktik-guides/{guide}/edit', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'edit'])
                ->middleware('permission:kerja_praktik_form_guide_update')->name('kerja-praktik-guides.edit');
            Route::put('kerja-praktik-guides/{guide}', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'update'])
                ->middleware('permission:kerja_praktik_form_guide_update')->name('kerja-praktik-guides.update');
            Route::patch('kerja-praktik-guides/{guide}', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'update'])
                ->middleware('permission:kerja_praktik_form_guide_update');
            Route::delete('kerja-praktik-guides/{guide}', [App\Http\Controllers\Admin\KerjaPraktikFormGuideController::class, 'destroy'])
                ->middleware('permission:kerja_praktik_form_guide_delete')->name('kerja-praktik-guides.destroy');
        });

        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        Route::middleware(['role:mahasiswa', 'permission:kerja_praktik_read'])->prefix('kerja-praktik')->name('kerja-praktik.')->group(function () {
            Route::get('/', [App\Http\Controllers\KerjaPraktikController::class, 'index'])->name('index');
            Route::get('/form', [App\Http\Controllers\KerjaPraktikController::class, 'form'])->name('form');
            Route::get('/cari-anggota/{nim}', [App\Http\Controllers\KerjaPraktikController::class, 'memberLookup'])->middleware('throttle:60,1')->name('member-lookup');
            Route::post('/', [App\Http\Controllers\KerjaPraktikController::class, 'store'])->middleware('permission:kerja_praktik_create')->name('store');
            Route::post('/{application}/laporan', [App\Http\Controllers\KerjaPraktikController::class, 'report'])->name('report');
            Route::post('/{application}/dokumen/{key}/revisi', [App\Http\Controllers\KerjaPraktikController::class, 'resubmitDocument'])->name('document-resubmit');
        });
        Route::middleware('permission:kerja_praktik_review')->prefix('admin/kerja-praktik')->name('admin.kerja-praktik.')->group(function () {
            Route::get('/', [App\Http\Controllers\KerjaPraktikController::class, 'adminIndex'])->name('index');
            Route::get('/export', [App\Http\Controllers\KerjaPraktikController::class, 'export'])->name('export');
            Route::post('/{application}/review', [App\Http\Controllers\KerjaPraktikController::class, 'review'])->name('review');
            Route::get('/{application}/dokumen/{key}/preview', [App\Http\Controllers\KerjaPraktikController::class, 'previewReviewDocument'])->name('document-preview');
            Route::get('/dokumen-versi/{event}/preview', [App\Http\Controllers\KerjaPraktikController::class, 'previewReviewEvent'])->name('document-version-preview');
            Route::post('/{application}/dokumen/{key}/review', [App\Http\Controllers\KerjaPraktikController::class, 'reviewDocument'])->name('document-review');
        });
        Route::get('kerja-praktik/dokumen/{type}/{id}/{key}', [App\Http\Controllers\KerjaPraktikController::class, 'download'])
            ->middleware('auth')->name('kerja-praktik.download');

        // Mahasiswa (Students)
        Route::post('students/preview-cookies', [StudentController::class, 'previewCookies'])
            ->middleware(['permission:student_read', 'throttle:10,1'])
            ->name('students.preview-cookies');
        Route::post('students/import-cookies', [StudentController::class, 'importFromCookies'])
            ->middleware(['permission:student_create', 'throttle:5,1'])
            ->name('students.import-cookies');
        Route::post('students/scrape-portal', [StudentController::class, 'scrapePortal'])
            ->middleware(['permission:student_create', 'throttle:5,1'])
            ->name('students.scrape-portal');
        Route::get('students/export', [StudentController::class, 'export'])
            ->middleware('permission:student_read')->name('students.export');
        Route::get('students/{student}/academic-data/edit', [StudentAcademicDataController::class, 'edit'])
            ->middleware('permission:student_update')->name('students.academic-data.edit');
        Route::put('students/{student}/academic-data', [StudentAcademicDataController::class, 'update'])
            ->middleware('permission:student_update')->name('students.academic-data.update');
        registerResourceWithPermissions('students', StudentController::class, 'student');

        // Dosen (Lecturers)
        Route::get('lecturers/export', [LecturerController::class, 'export'])
            ->middleware('permission:lecturer_read')
            ->name('lecturers.export');
        Route::get('lecturers/template', [LecturerController::class, 'downloadTemplate'])
            ->middleware('permission:lecturer_read')
            ->name('lecturers.template');
        Route::post('lecturers/import', [LecturerController::class, 'import'])
            ->middleware('permission:lecturer_create')
            ->name('lecturers.import');
        registerResourceWithPermissions('lecturers', LecturerController::class, 'lecturer');

        // Matakuliah (Courses)
        Route::post('courses/preview-cookies', [CourseController::class, 'previewCookies'])
            ->middleware(['permission:course_read', 'throttle:10,1'])
            ->name('courses.preview-cookies');
        Route::post('courses/import-cookies', [CourseController::class, 'importFromCookies'])
            ->middleware(['permission:course_create', 'throttle:5,1'])
            ->name('courses.import-cookies');
        Route::post('courses/scrape-portal', [CourseController::class, 'scrapePortal'])
            ->middleware(['permission:course_create', 'throttle:5,1'])
            ->name('courses.scrape-portal');
        Route::get('courses/export', [CourseController::class, 'export'])
            ->middleware('permission:course_read')
            ->name('courses.export');
        registerResourceWithPermissions('courses', CourseController::class, 'course');

        // Ruangan (Rooms)
        Route::get('room-bookings', [RoomBookingController::class, 'dashboard'])->name('room-bookings.index');
        Route::get('room-bookings/my', [RoomBookingController::class, 'index'])->name('room-bookings.my');
        Route::get('room-bookings/create', [RoomBookingController::class, 'create'])->middleware('permission:room_booking_create|room_booking_borrow_lecturer')->name('room-bookings.create');
        Route::post('room-bookings/availability', [RoomBookingController::class, 'checkAvailability'])->middleware('permission:room_booking_create|room_booking_borrow_lecturer')->name('room-bookings.availability');
        Route::post('room-bookings', [RoomBookingController::class, 'store'])->middleware('permission:room_booking_create|room_booking_borrow_lecturer')->name('room-bookings.store');
        Route::post('room-bookings/{booking}/cancel', [RoomBookingController::class, 'cancel'])->middleware('permission:room_booking_update|room_booking_borrow_lecturer')->name('room-bookings.cancel');
        Route::get('admin/room-bookings', [RoomBookingController::class, 'review'])->name('admin.room-bookings.review');
        Route::get('admin/room-bookings/history', [RoomBookingController::class, 'reviewHistory'])->name('admin.room-bookings.history');
        Route::get('admin/room-bookings/{booking}', [RoomBookingController::class, 'reviewDetail'])->where('booking', '[0-9]+')->name('admin.room-bookings.show');
        Route::get('admin/room-bookings/{booking}/edit', [RoomBookingController::class, 'edit'])->name('admin.room-bookings.edit');
        Route::post('admin/room-bookings/{booking}/availability', [RoomBookingController::class, 'checkEditAvailability'])->name('admin.room-bookings.availability');
        Route::put('admin/room-bookings/{booking}', [RoomBookingController::class, 'update'])->name('admin.room-bookings.update');
        Route::post('admin/room-bookings/{booking}/decision', [RoomBookingController::class, 'decide'])->name('admin.room-bookings.decision');
        Route::post('admin/room-bookings/{booking}/cancel', [RoomBookingController::class, 'adminCancel'])->name('admin.room-bookings.cancel');
        Route::post('admin/room-bookings/{booking}/cancel-pending', [RoomBookingController::class, 'adminCancelPending'])->name('admin.room-bookings.cancel-pending');
        Route::get('room-bookings/calendar-detail', [RoomBookingController::class, 'calendarDayDetail'])->middleware('permission:room_booking_read|room_booking_borrow_lecturer')->name('room-bookings.calendar.detail');
        Route::get('admin/room-bookings/calendar-detail', [RoomBookingController::class, 'calendarDayDetail'])->middleware('permission:room_booking_review')->name('admin.room-bookings.calendar.detail');
        Route::get('rooms/export', [RoomController::class, 'export'])
            ->middleware('permission:room_read')
            ->name('rooms.export');
        Route::post('rooms/import', [RoomController::class, 'import'])
            ->middleware('permission:room_create')
            ->name('rooms.import');
        registerResourceWithPermissions('rooms', RoomController::class, 'room');

        // Modul Dokumen (Kelola Dokumen/CRUD folder+file: Superadmin & Admin)
        Route::group([], function () {
            // Kategori Dokumen
            registerResourceWithPermissions('document_categories', DocumentCategoryController::class, 'document_category');
            Route::match(['post', 'patch'], 'document_categories/{document_category}/move', [DocumentCategoryController::class, 'move'])
                ->middleware(['permission:document_category_update', 'throttle:15,1'])
                ->name('document_categories.move');
            Route::match(['post', 'patch'], 'document-categories/{documentCategory}/move', [DocumentCategoryController::class, 'move'])
                ->middleware(['permission:document_category_update', 'throttle:15,1']);
            Route::patch('document-categories/{documentCategory}/pin', [DocumentCategoryController::class, 'togglePin'])
                ->middleware('permission:document_category_update')
                ->name('document_categories.pin');
            Route::patch('document-categories/{documentCategory}/visibility', [DocumentCategoryController::class, 'setVisibility'])
                ->middleware('permission:document_category_update')
                ->name('document_categories.visibility');
            Route::post('document-categories/{id}/restore', [DocumentCategoryController::class, 'restore'])
                ->middleware('permission:document_category_delete')
                ->name('document_categories.restore');
            // Throttle folder creation
            Route::post('document_categories', [DocumentCategoryController::class, 'store'])
                ->middleware(['permission:document_category_create', 'throttle:15,1'])
                ->name('document_categories.store');

            // Dokumen Import Massal
            Route::prefix('documents/import')->name('documents.import.')->group(function () {
                Route::get('/', [DocumentImportController::class, 'create'])
                    ->middleware('permission:document_create|document_update')
                    ->name('create');
                Route::get('/template', [DocumentImportController::class, 'template'])
                    ->middleware('permission:document_create|document_update')
                    ->name('template');
                Route::post('/', [DocumentImportController::class, 'store'])
                    ->middleware(['permission:document_create|document_update', 'throttle:10,1'])
                    ->name('store');
                Route::get('/{batch}', [DocumentImportController::class, 'preview'])
                    ->middleware('permission:document_create|document_update')
                    ->name('preview');
                Route::patch('/{batch}/row/{row}', [DocumentImportController::class, 'updateRow'])
                    ->middleware('permission:document_create|document_update')
                    ->name('row.update');
                Route::post('/{batch}/row/{row}/toggle-skip', [DocumentImportController::class, 'toggleSkip'])
                    ->middleware('permission:document_create|document_update')
                    ->name('row.toggle-skip');
                Route::post('/{batch}/confirm', [DocumentImportController::class, 'confirm'])
                    ->middleware(['permission:document_create|document_update', 'throttle:10,1'])
                    ->name('confirm');
                Route::delete('/{batch}', [DocumentImportController::class, 'cancel'])
                    ->middleware('permission:document_create|document_update')
                    ->name('cancel');
                Route::get('/{batch}/status', [DocumentImportController::class, 'status'])
                    ->middleware('permission:document_create|document_update')
                    ->name('status');
            });

            // Dokumen
            Route::get('documents/{document}/preview', [DocumentController::class, 'preview'])
                ->middleware('permission:document_read')
                ->name('documents.preview');
            Route::get('documents/{document}/download', [DocumentController::class, 'download'])
                ->middleware(['permission:document_read', 'throttle:60,1'])
                ->name('documents.download');
            Route::get('documents/move-targets', [DocumentController::class, 'moveTargets'])
                ->middleware('permission:document_read')
                ->name('documents.move-targets');
            Route::get('documents/folder/{documentCategory}', [DocumentController::class, 'folder'])
                ->middleware('permission:document_read')
                ->name('documents.folder');
            Route::patch('documents/{document}/visibility', [DocumentController::class, 'setVisibility'])
                ->middleware('permission:document_update')
                ->name('documents.visibility');
            Route::post('documents/{id}/restore', [DocumentController::class, 'restore'])
                ->middleware('permission:document_delete')
                ->name('documents.restore');
            Route::post('documents/bulk-restore', [DocumentController::class, 'bulkRestore'])
                ->middleware('permission:document_delete')
                ->name('documents.bulk-restore');
            // Bulk actions
            Route::post('documents/bulk-delete', [DocumentController::class, 'bulkDelete'])
                ->middleware(['permission:document_delete', 'throttle:30,1'])
                ->name('documents.bulk-delete');
            Route::post('documents/bulk-download', [DocumentController::class, 'bulkDownload'])
                ->middleware(['permission:document_read', 'throttle:20,1'])
                ->name('documents.bulk-download');
            // Throttle document upload
            Route::post('documents', [DocumentController::class, 'store'])
                ->middleware(['permission:document_create', 'throttle:10,1'])
                ->name('documents.store');
            registerResourceWithPermissions('documents', DocumentController::class, 'document');
        });

        // IT Panel: Pengaturan Role, Akun Manual & Sinkronisasi.
        // Default hanya role Akademik (bypass via Gate::before). Role lain hanya dapat mengakses
        // jika Akademik memberi permission secara eksplisit lewat Edit Role. Tiap operasi dicek terpisah.
        Route::get('role/assign', [UserRoleController::class, 'create'])
            ->middleware('permission:role_assign_user')->name('user-role.create');
        Route::post('role/assign', [UserRoleController::class, 'store'])
            ->middleware('permission:role_assign_user')->name('user-role.store');
        Route::get('role', [RoleController::class, 'index'])
            ->middleware('permission:role_read')->name('role.index');
        Route::get('role/{role}/edit', [RoleController::class, 'edit'])
            ->middleware('permission:role_read')->name('role.edit');
        Route::match(['put', 'patch'], 'role/{role}', [RoleController::class, 'update'])
            ->middleware('permission:role_update')->name('role.update');
        Route::post('role/{role}/assign-user', [RoleController::class, 'assignUser'])
            ->middleware('permission:role_assign_user')->name('role.assign-user');
        Route::post('role/{role}/revoke-user', [RoleController::class, 'revokeUser'])
            ->middleware('permission:role_revoke_user')->name('role.revoke-user');

        // Kelola Akun Manual
        Route::get('manual-users', [ManualUserController::class, 'index'])
            ->middleware('permission:manual_user_read')->name('manual-users.index');
        Route::get('manual-users/create', [ManualUserController::class, 'create'])
            ->middleware('permission:manual_user_create')->name('manual-users.create');
        Route::post('manual-users', [ManualUserController::class, 'store'])
            ->middleware('permission:manual_user_create')->name('manual-users.store');
        Route::get('manual-users/{manual_user}/edit', [ManualUserController::class, 'edit'])
            ->middleware('permission:manual_user_update')->name('manual-users.edit');
        Route::match(['put', 'patch'], 'manual-users/{manual_user}', [ManualUserController::class, 'update'])
            ->middleware('permission:manual_user_update')->name('manual-users.update');
        Route::delete('manual-users/{manual_user}', [ManualUserController::class, 'destroy'])
            ->middleware('permission:manual_user_delete')->name('manual-users.destroy');
        // Reset password butuh DUA permission agar pemegang user_reset_password lama
        // (mis. admin/Pelaksana) tidak otomatis mendapat akses setelah gerbang role dilepas.
        Route::post('manual-users/{manual_user}/reset-password', [ManualUserController::class, 'resetPassword'])
            ->middleware(['permission:manual_user_update', 'permission:user_reset_password'])
            ->name('manual-users.reset-password');

        // Sinkronisasi
        Route::get('sync', [SyncController::class, 'index'])
            ->middleware('permission:sync_read')->name('sync.index');
        Route::get('sync/settings', [SyncController::class, 'settings'])
            ->middleware('permission:sync_read')->name('sync.settings');
        Route::put('sync/settings', [SyncController::class, 'saveSettings'])
            ->middleware('permission:sync_update')->name('sync.save-settings');
        Route::get('sync/logs/{syncLog}/details', [SyncController::class, 'logDetails'])
            ->middleware('permission:sync_read')->name('sync.logs.details');
        Route::get('sync/room-logs/{roomLog}/details', [SyncController::class, 'roomLogDetails'])
            ->where('roomLog', '[0-9]+')->middleware('permission:sync_read')->name('sync.room-logs.details');
        Route::get('sync/status', [SyncController::class, 'status'])
            ->middleware('permission:sync_read')->name('sync.status');
        Route::get('sync/data-stats', [SyncController::class, 'dataStats'])
            ->middleware('permission:sync_read')->name('sync.data-stats');
        Route::post('sync/scrape-portal', [SyncController::class, 'scrapePortal'])
            ->middleware(['permission:sync_execute', 'throttle:5,1'])->name('sync.scrape-portal');
        Route::post('sync/dispatch', [SyncController::class, 'dispatch'])
            ->middleware(['permission:sync_execute', 'throttle:5,1'])->name('sync.dispatch');
        Route::post('sync/import-json', [SyncController::class, 'importJson'])
            ->middleware('permission:sync_execute')->name('sync.import-json');
        Route::post('sync/krs-term-apply', [SyncController::class, 'applyFlatTermKrs'])
            ->middleware('permission:sync_execute')->name('sync.krs-term-apply');
        Route::post('sync/import-academic-profile', [SyncController::class, 'importAcademicProfile'])
            ->middleware('permission:sync_execute')->name('sync.import-academic-profile');

        // KRS
        Route::post('krs/preview-cookies', [KrsController::class, 'previewCookies'])
            ->middleware(['permission:student_read', 'throttle:10,1'])
            ->name('krs.preview-cookies');
        Route::post('krs/import-cookies', [KrsController::class, 'importFromCookies'])
            ->middleware(['permission:student_create', 'throttle:5,1'])
            ->name('krs.import-cookies');
        Route::resource('krs', KrsController::class)
            ->middleware('permission:student_read')
            ->only(['index']);

        Route::get('student-courses/periods', [AcademicPeriodController::class, 'index'])
            ->middleware('permission:student_read')->name('academic_periods.index');
        Route::post('student-courses/periods', [AcademicPeriodController::class, 'store'])
            ->middleware('permission:student_update')->name('academic_periods.store');
        Route::put('student-courses/periods/{academicPeriod}', [AcademicPeriodController::class, 'update'])
            ->middleware('permission:student_update')->name('academic_periods.update');
        Route::post('student-courses/periods/{academicPeriod}/activate', [AcademicPeriodController::class, 'activate'])
            ->middleware('permission:student_update')->name('academic_periods.activate');

        // Student Courses (KRS Module)
        Route::get('student_courses/template', [StudentCourseController::class, 'downloadTemplate'])
            ->middleware('permission:student_read')
            ->name('student_courses.template');
        Route::post('student_courses/import', [StudentCourseController::class, 'import'])
            ->middleware('permission:student_create')
            ->name('student_courses.import');
        Route::resource('student_courses', StudentCourseController::class)
            ->middleware('permission:student_read')
            ->only(['index', 'show']);

        // Jadwal Ujian (Exam Schedules)
        Route::get('exam_schedules/course-data', [ExamScheduleController::class, 'getCourseData'])
            ->middleware('permission:jadwal_read')
            ->name('exam_schedules.course-data');
        Route::get('exam_schedules/check-availability', [ExamScheduleController::class, 'checkAvailability'])
            ->middleware('permission:jadwal_read')
            ->name('exam_schedules.check-availability');
        Route::get('exam_schedules/template', [ExamScheduleController::class, 'downloadTemplate'])
            ->middleware('permission:jadwal_read')
            ->name('exam_schedules.template');
        Route::post('exam_schedules/import', [ExamScheduleController::class, 'import'])
            ->middleware('permission:jadwal_create')
            ->name('exam_schedules.import');
        Route::get('exam_schedules/{exam_schedule}/export-pdf', [ExamScheduleController::class, 'exportPdf'])
            ->middleware('permission:jadwal_read')
            ->name('exam_schedules.export-pdf');
        Route::get('exam-schedules/{exam_schedule}/export-pdf', [ExamScheduleController::class, 'exportPdf'])
            ->middleware('permission:jadwal_read')
            ->name('exam-schedules.export-pdf');
        registerResourceWithPermissions('exam_schedules', ExamScheduleController::class, 'jadwal', 'exam_schedule');

        // Autocomplete search
        Route::get('api/search/courses', [SearchController::class, 'courses'])->name('api.search.courses');

        Route::get('sidang-ta-bookings/{sidang_ta_registration}', [SidangTaBookingController::class, 'show'])->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-bookings.index');
        Route::post('sidang-ta-bookings/{sidang_ta_registration}/search', [SidangTaBookingController::class, 'preview'])->middleware('permission:sidang_ta_registration_create')->name('sidang-ta-bookings.search');
        Route::post('sidang-ta-bookings/{sidang_ta_registration}/confirm', [SidangTaBookingController::class, 'confirm'])->middleware('permission:sidang_ta_registration_create')->name('sidang-ta-bookings.confirm');
        Route::prefix('admin/sidang-ta-bookings')->name('admin.sidang-ta-bookings.')->can('review-sidang-ta')->group(function () {
            Route::get('{sidang_ta_registration}', [App\Http\Controllers\Admin\SidangTaBookingController::class, 'show'])->name('show');
            foreach (['mark-lecturer' => 'mark_lecturer', 'link-lecturer' => 'link', 'reschedule' => 'reschedule', 'cancel' => 'cancel'] as $path => $operation) {
                Route::post('{sidang_ta_registration}/'.$path, [App\Http\Controllers\Admin\SidangTaBookingController::class, 'update'])->defaults('operation', $operation)->name($path);
            }
        });

        // Graduation Registration
        Route::controller(\App\Http\Controllers\GraduationDraftController::class)->group(function () {
            Route::post('graduation-drafts', 'store')->middleware('permission:graduation_registration_create')->name('graduation-drafts.store');
            Route::get('graduation-drafts/{draft}/edit', 'edit')->middleware('permission:graduation_registration_create|graduation_registration_update')->name('graduation-drafts.edit');
            Route::put('graduation-drafts/{draft}/steps/{step}', 'saveStep')->middleware('permission:graduation_registration_create|graduation_registration_update')->name('graduation-drafts.save-step');
            Route::post('graduation-drafts/{draft}/review', 'prepareReview')->middleware('permission:graduation_registration_create|graduation_registration_update')->name('graduation-drafts.review.prepare');
            Route::get('graduation-drafts/{draft}/review', 'reviewPage')->middleware('permission:graduation_registration_read')->name('graduation-drafts.review');
            Route::post('graduation-drafts/{draft}/submit', 'submit')->middleware('permission:graduation_registration_create|graduation_registration_update')->name('graduation-drafts.submit');
            Route::delete('graduation-drafts/{draft}', 'destroy')->middleware('permission:graduation_registration_create|graduation_registration_update')->name('graduation-drafts.destroy');
            Route::post('graduation-registrations/{registration}/revision-draft', 'startRevision')->middleware('permission:graduation_registration_update')->name('graduation-drafts.revision');
            Route::get('graduation-draft-documents/{document}/preview', 'preview')->middleware('permission:graduation_registration_read')->name('graduation-draft-documents.preview');
            Route::get('graduation-draft-documents/{document}/download', 'download')->middleware('permission:graduation_registration_read')->name('graduation-draft-documents.download');
        });

        Route::get('graduation-registrations', [GraduationRegistrationController::class, 'index'])
            ->middleware('permission:graduation_registration_read')
            ->name('graduation-registrations.index');
        Route::get('graduation-registrations/create', [GraduationRegistrationController::class, 'create'])
            ->middleware('permission:graduation_registration_create')
            ->name('graduation-registrations.create');
        Route::post('graduation-registrations', [GraduationRegistrationController::class, 'store'])
            ->middleware('permission:graduation_registration_create')
            ->name('graduation-registrations.store');
        Route::get('graduation-registrations/{graduation_registration}', [GraduationRegistrationController::class, 'show'])
            ->middleware('permission:graduation_registration_read')
            ->name('graduation-registrations.show');
        Route::get('graduation-registrations/{graduation_registration}/history', [GraduationRegistrationController::class, 'history'])
            ->middleware('permission:graduation_registration_read')
            ->name('graduation-registrations.history');
        Route::get('graduation-registrations/{graduation_registration}/edit', [GraduationRegistrationController::class, 'edit'])
            ->middleware('permission:graduation_registration_update')
            ->name('graduation-registrations.edit');
        Route::put('graduation-registrations/{graduation_registration}', [GraduationRegistrationController::class, 'update'])
            ->middleware('permission:graduation_registration_update')
            ->name('graduation-registrations.update');
        // Sync campus data endpoint
        Route::post('graduation-registrations/{graduation_registration}/sync-campus-data', [GraduationRegistrationController::class, 'syncCampusData'])
            ->middleware('permission:graduation_registration_update')
            ->name('graduation-registrations.sync-campus-data');

        Route::get('sidang-ta-execution', [App\Http\Controllers\SidangTaExecutionController::class, 'index'])
            ->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-execution.index');
        Route::get('sidang-ta-execution/{sidang_ta_registration}', [App\Http\Controllers\SidangTaExecutionController::class, 'show'])
            ->whereUuid('sidang_ta_registration')->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-execution.show');

        // Pendaftaran Sidang Tugas Akhir
        Route::get('sidang-ta-registrations', [SidangTaRegistrationController::class, 'index'])
            ->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-registrations.index');
        Route::get('sidang-ta-registrations/create', [SidangTaRegistrationController::class, 'create'])
            ->middleware('permission:sidang_ta_registration_create')->name('sidang-ta-registrations.create');
        Route::post('sidang-ta-registrations', [SidangTaRegistrationController::class, 'store'])
            ->middleware('permission:sidang_ta_registration_create')->name('sidang-ta-registrations.store');
        Route::get('sidang-ta-registrations/{sidang_ta_registration}/edit', [SidangTaRegistrationController::class, 'edit'])
            ->middleware('permission:sidang_ta_registration_update')->name('sidang-ta-registrations.edit');
        Route::put('sidang-ta-registrations/{sidang_ta_registration}', [SidangTaRegistrationController::class, 'update'])
            ->middleware('permission:sidang_ta_registration_update')->name('sidang-ta-registrations.update');
        Route::get('sidang-ta-registrations/{sidang_ta_registration}/history', [SidangTaRegistrationController::class, 'history'])
            ->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-registrations.history');
        Route::get('sidang-ta-registrations/{sidang_ta_registration}', [SidangTaRegistrationController::class, 'show'])
            ->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-registrations.show');
        Route::get('sidang-ta-registration-documents/{document}/download', [SidangTaRegistrationController::class, 'downloadDocument'])
            ->middleware('permission:sidang_ta_registration_read|sidang_ta_registration_review|sidang_ta_registration_view_program')->name('sidang-ta-registration-documents.download');

        Route::post('sidang-ta-drafts', [SidangTaDraftController::class, 'store'])
            ->middleware('permission:sidang_ta_registration_create')->name('sidang-ta-drafts.store');
        Route::get('sidang-ta-drafts/{draft}/edit', [SidangTaDraftController::class, 'edit'])
            ->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-drafts.edit');
        Route::post('sidang-ta-drafts/{draft}/steps/{step}', [SidangTaDraftController::class, 'saveStep'])
            ->where('step', '[1-4]')->middleware('permission:sidang_ta_registration_create|sidang_ta_registration_update')
            ->name('sidang-ta-drafts.steps.store');
        Route::get('sidang-ta-draft-documents/{document}/preview',
            [SidangTaDraftController::class, 'previewDocument'])
            ->middleware('permission:sidang_ta_registration_read')
            ->name('sidang-ta-draft-documents.preview');
        Route::get('sidang-ta-registration-documents/{document}/preview',
            [SidangTaRegistrationController::class, 'previewDocument'])
            ->middleware('permission:sidang_ta_registration_read|sidang_ta_registration_review|sidang_ta_registration_view_program')
            ->name('sidang-ta-registration-documents.preview');
        Route::get('sidang-ta-draft-documents/{document}/download',
            [SidangTaDraftController::class, 'downloadDocument'])
            ->middleware('permission:sidang_ta_registration_read')
            ->name('sidang-ta-draft-documents.download');
        Route::post('sidang-ta-registrations/{registration}/draft',
            [SidangTaDraftController::class, 'startRevision'])
            ->middleware('permission:sidang_ta_registration_update')->name('sidang-ta-drafts.revision');
        Route::delete('sidang-ta-drafts/{draft}',
            [SidangTaDraftController::class, 'destroy'])
            ->middleware('permission:sidang_ta_registration_create|sidang_ta_registration_update')
            ->name('sidang-ta-drafts.destroy');
        Route::post('sidang-ta-drafts/{draft}/review',
            [SidangTaDraftController::class, 'review'])
            ->middleware('permission:sidang_ta_registration_create|sidang_ta_registration_update')
            ->name('sidang-ta-drafts.review');
        Route::get('sidang-ta-drafts/{draft}/review',
            [SidangTaDraftController::class, 'preview'])
            ->middleware('permission:sidang_ta_registration_read')->name('sidang-ta-drafts.preview');

        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('sidang-ta-registrations', [SidangTaRegistrationController::class, 'adminIndex'])
                ->middleware('permission:sidang_ta_registration_review|sidang_ta_period_read|sidang_ta_registration_view_program')
                ->name('sidang-ta-registrations.index');
            Route::get('sidang-ta-registrations/export', [SidangTaRegistrationController::class, 'exportExcel'])
                ->can('review-sidang-ta')
                ->name('sidang-ta-registrations.export');
            Route::get('sidang-ta-registrations/statement-validation/template', [SidangTaStatementValidationController::class, 'template'])
                ->can('manage-sidang-ta-statement-validation')
                ->name('sidang-ta-registrations.statement-validation.template');
            Route::post('sidang-ta-registrations/statement-validation', [SidangTaStatementValidationController::class, 'update'])
                ->can('manage-sidang-ta-statement-validation')
                ->name('sidang-ta-registrations.statement-validation.update');
            Route::post('sidang-ta-registrations/statement-validation/import', [SidangTaStatementValidationController::class, 'import'])
                ->can('manage-sidang-ta-statement-validation')
                ->name('sidang-ta-registrations.statement-validation.import');
            Route::get('sidang-ta-registrations/{sidang_ta_registration}', [SidangTaRegistrationController::class, 'adminShow'])
                ->middleware('permission:sidang_ta_registration_review|sidang_ta_registration_view_program')
                ->name('sidang-ta-registrations.show');
            Route::post('sidang-ta-registrations/{sidang_ta_registration}/review', [SidangTaRegistrationController::class, 'review'])
                ->can('review-sidang-ta')
                ->name('sidang-ta-registrations.review');
            Route::post('sidang-ta-registrations/{sidang_ta_registration}/documents/{document}/review',
                [SidangTaRegistrationController::class, 'reviewDocument'])
                ->can('review-sidang-ta')
                ->name('sidang-ta-registrations.documents.review');
        });

        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('sidang-ta-execution', [SidangTaExecutionController::class, 'index'])->middleware('permission:sidang_ta_registration_review|sidang_ta_registration_view_execution')->name('sidang-ta-execution.index');
            Route::get('sidang-ta-execution/settings', [SidangTaExecutionController::class, 'settings'])->middleware('permission:sidang_ta_period_read')->name('sidang-ta-execution.settings');
            Route::get('sidang-ta-execution/export', [SidangTaExecutionController::class, 'export'])->can('review-sidang-ta')->name('sidang-ta-execution.export');
            Route::get('sidang-ta-execution/template', [SidangTaExecutionController::class, 'plottingTemplate'])->can('review-sidang-ta')->name('sidang-ta-execution.template');
            Route::post('sidang-ta-execution/import', [SidangTaExecutionController::class, 'import'])->can('review-sidang-ta')->name('sidang-ta-execution.import');
            Route::post('sidang-ta-execution/bulk-outcome', SidangTaExecutionBulkOutcomeController::class)->can('review-sidang-ta')->name('sidang-ta-execution.bulk-outcome');
            Route::get('sidang-ta-execution/{sidang_ta_registration}', [SidangTaExecutionController::class, 'show'])->whereUuid('sidang_ta_registration')->middleware('permission:sidang_ta_registration_review|sidang_ta_registration_view_execution')->name('sidang-ta-execution.show');
            Route::get('sidang-ta-execution/{sidang_ta_registration}/plotting-rooms', [SidangTaExecutionController::class, 'plottingRooms'])->whereUuid('sidang_ta_registration')->can('review-sidang-ta')->name('sidang-ta-execution.plotting-rooms');
            foreach (['preview', 'confirm', 'outcome', 'plotting'] as $operation) {
                Route::post('sidang-ta-execution/{sidang_ta_registration}/'.$operation, [SidangTaExecutionController::class, $operation])->whereUuid('sidang_ta_registration')->can('review-sidang-ta')->name('sidang-ta-execution.'.$operation);
            }
            Route::put('sidang-ta-execution/{period}', [SidangTaExecutionController::class, 'update'])->middleware('permission:sidang_ta_period_update')->name('sidang-ta-execution.update');
            Route::get('sidang-ta-periods', [SidangTaRegistrationController::class, 'managePeriods'])
                ->middleware('permission:sidang_ta_period_read')->name('sidang-ta-periods.index');
            Route::post('sidang-ta-periods', [SidangTaRegistrationController::class, 'storePeriod'])
                ->middleware('permission:sidang_ta_period_create')->name('sidang-ta-periods.store');
            Route::put('sidang-ta-periods/{period}', [SidangTaRegistrationController::class, 'updatePeriod'])
                ->middleware('permission:sidang_ta_period_update')->name('sidang-ta-periods.update');
            Route::post('sidang-ta-periods/{period}/activate', [SidangTaRegistrationController::class, 'setActivePeriod'])
                ->middleware('permission:sidang_ta_period_update')->name('sidang-ta-periods.activate');
            Route::delete('sidang-ta-periods/{period}', [SidangTaRegistrationController::class, 'deletePeriod'])
                ->middleware('permission:sidang_ta_period_delete')->name('sidang-ta-periods.destroy');
        });

        // Graduation Registration
        Route::middleware('permission:graduation_registration_review|graduation_registration_view_program')->prefix('admin')->name('admin.')->group(function () {
            Route::get('graduation-registrations', [GraduationRegistrationController::class, 'adminIndex'])
                ->name('graduation-registrations.index');
            Route::get('graduation-registrations/{graduation_registration}', [GraduationRegistrationController::class, 'adminShow'])
                ->name('graduation-registrations.show');
        });

        Route::prefix('admin/graduation-execution')->name('admin.graduation-execution.')
            ->controller(\App\Http\Controllers\Admin\GraduationExecutionController::class)->group(function () {
                Route::middleware(['role:Akademik|admin', 'permission:graduation_registration_review'])->group(function () {
                    Route::get('/settings', 'settings')->name('settings');
                    Route::put('/settings/{period}', 'updateSettings')->name('settings.update');
                    Route::get('/export', 'export')->name('export');
                    Route::post('/outcomes', 'outcomes')->name('outcomes');
                    Route::patch('/{registration}/note', 'note')->name('note');
                    Route::post('/{registration}/undo', 'undo')->name('undo');
                });
                Route::middleware('can:view-graduation-execution')->group(function () {
                    Route::get('/', 'index')->name('index');
                    Route::get('/{registration}', 'show')->name('show');
                });
            });

        Route::middleware('permission:graduation_registration_review')->prefix('admin')->name('admin.')->group(function () {
            Route::post('graduation-registrations/list-status', [\App\Http\Controllers\Admin\GraduationReviewController::class, 'updateListStatus'])
                ->name('graduation-registrations.list-status');
            Route::get('graduation-registrations-export', [GraduationRegistrationController::class, 'exportExcel'])->name('graduation-registrations.export');
            Route::post('graduation-registrations/{graduation_registration}/review', [GraduationRegistrationController::class, 'review'])
                ->name('graduation-registrations.review');
            Route::post('graduation-registrations/{graduation_registration}/cancel-approval', [\App\Http\Controllers\Admin\GraduationReviewController::class, 'cancelApproval'])
                ->name('graduation-registrations.cancel-approval');
            Route::post('graduation-registrations/{graduation_registration}/reopen', [\App\Http\Controllers\Admin\GraduationReviewController::class, 'reopenRejected'])
                ->name('graduation-registrations.reopen');
            Route::post('graduation-registrations/{graduationRegistration}/plagiarism', [\App\Http\Controllers\Admin\GraduationReviewController::class, 'updatePlagiarism'])->name('graduation-registrations.plagiarism');
            Route::post('graduation-registrations/{graduationRegistration}/predicate', [\App\Http\Controllers\Admin\GraduationReviewController::class, 'updatePredicate'])
                ->name('graduation-registrations.predicate');
            Route::delete('graduation-registrations/{graduation_registration}', [GraduationRegistrationController::class, 'adminDestroy'])
                ->middleware('permission:graduation_registration_delete')
                ->name('graduation-registrations.destroy');

            // Graduation Period Settings
            Route::middleware('can:edit-graduation-payment')->group(function () {
                Route::get('graduation-periods', [\App\Http\Controllers\Admin\GraduationPeriodController::class, 'index'])->name('graduation-periods.index');
                Route::post('graduation-periods', [GraduationPeriodController::class, 'store'])
                    ->name('graduation-periods.store');
                Route::put('graduation-periods/{period}', [GraduationPeriodController::class, 'update'])
                    ->name('graduation-periods.update');
                Route::post('graduation-periods/{period}/set-active', [GraduationPeriodController::class, 'setActive'])
                    ->name('graduation-periods.set-active');
                Route::delete('graduation-periods/{period}', [GraduationPeriodController::class, 'destroy'])
                    ->name('graduation-periods.destroy');
            });

            // Module Permission Settings (Super Admin only)
            Route::get('module-permissions', [ModulePermissionController::class, 'index'])
                ->middleware('permission:role_read')
                ->name('module-permissions.index');
            Route::put('module-permissions/{module}', [ModulePermissionController::class, 'update'])
                ->middleware('permission:role_update')
                ->name('module-permissions.update');
            Route::post('module-permissions/{module}/reset', [ModulePermissionController::class, 'reset'])
                ->middleware('permission:role_update')
                ->name('module-permissions.reset');
        });

        // Graduation Registration Document download, preview & delete
        Route::get('graduation-registration-documents/{document}/preview', [GraduationRegistrationDocumentController::class, 'preview'])
            ->middleware('permission:graduation_registration_read|graduation_registration_review|graduation_registration_view_program')
            ->name('graduation-registration-documents.preview');
        Route::get('graduation-registration-documents/{document}/download', [GraduationRegistrationDocumentController::class, 'download'])
            ->middleware('permission:graduation_registration_read|graduation_registration_review|graduation_registration_view_program')
            ->name('graduation-registration-documents.download');
        Route::get('graduation-registrations/{registration}/predicate-document/preview', [GraduationRegistrationDocumentController::class, 'predicatePreview'])
            ->middleware('permission:graduation_registration_read|graduation_registration_review')
            ->name('graduation-predicate-document.preview');
        Route::get('graduation-registrations/{registration}/predicate-document/download', [GraduationRegistrationDocumentController::class, 'predicateDownload'])
            ->middleware('permission:graduation_registration_read|graduation_registration_review')
            ->name('graduation-predicate-document.download');
        Route::get('graduation-ta-waivers/{document}/preview', [GraduationRegistrationDocumentController::class, 'taWaiver'])
            ->whereUuid('document')->middleware('permission:graduation_registration_read|graduation_registration_review|graduation_registration_view_program')
            ->name('graduation-ta-waivers.preview');
        Route::get('graduation-ta-biodata/{document}/preview', [GraduationRegistrationDocumentController::class, 'taBiodata'])
            ->whereUuid('document')->middleware('permission:graduation_registration_read')
            ->name('graduation-ta-biodata.preview');
        Route::get('graduation-registrations/{registration}/ta-biodata/{document}/preview', [GraduationRegistrationDocumentController::class, 'taBiodataForRegistration'])
            ->whereUuid('document')->middleware('permission:graduation_registration_read|graduation_registration_review|graduation_registration_view_program')
            ->name('graduation-ta-biodata.registration-preview');
        Route::delete('graduation-registration-documents/{document}', [GraduationRegistrationDocumentController::class, 'destroy'])
            ->middleware('permission:graduation_registration_update')
            ->name('graduation-registration-documents.destroy');
        Route::post('graduation-registration-documents/{document}/review', [GraduationRegistrationDocumentController::class, 'review'])
            ->middleware('permission:graduation_registration_review')
            ->name('graduation-registration-documents.review');

        // Grade Appeal / Banding Nilai (Student-facing)
        Route::get('grade-appeals', [GradeAppealController::class, 'index'])
            ->middleware('permission:grade_appeal_read')
            ->name('grade-appeals.index');
        Route::get('grade-appeals/create', [GradeAppealController::class, 'create'])
            ->middleware('permission:grade_appeal_create')
            ->name('grade-appeals.create');
        Route::post('grade-appeals', [GradeAppealController::class, 'store'])
            ->middleware('permission:grade_appeal_create')
            ->name('grade-appeals.store');
        Route::get('grade-appeals/{grade_appeal}', [GradeAppealController::class, 'show'])
            ->middleware('permission:grade_appeal_read')
            ->name('grade-appeals.show');

        // Grade Appeal / Banding Nilai (Admin/Staff-facing)
        Route::middleware('permission:grade_appeal_review')->prefix('admin')->name('admin.')->group(function () {
            Route::get('grade-appeals', [GradeAppealController::class, 'adminIndex'])
                ->name('grade-appeals.index');
            Route::get('grade-appeals/{grade_appeal}', [GradeAppealController::class, 'adminShow'])
                ->name('grade-appeals.show');
            Route::post('grade-appeals/{grade_appeal}/review', [GradeAppealController::class, 'review'])
                ->name('grade-appeals.review');

            // Grade Appeal Period Management
            Route::post('grade-appeal-periods', [GradeAppealPeriodController::class, 'store'])
                ->name('grade-appeal-periods.store');
            Route::put('grade-appeal-periods/{period}', [GradeAppealPeriodController::class, 'update'])
                ->name('grade-appeal-periods.update');
            Route::post('grade-appeal-periods/{period}/set-active', [GradeAppealPeriodController::class, 'setActive'])
                ->name('grade-appeal-periods.set-active');
            Route::delete('grade-appeal-periods/{period}', [GradeAppealPeriodController::class, 'destroy'])
                ->name('grade-appeal-periods.destroy');
        });
    });

    // Chatbot Proxy Route
    Route::post('chatbot/chat', function (Request $request) {
        $question = $request->input('question');
        if (! $question) {
            return response()->json(['error' => 'Pertanyaan tidak boleh kosong'], 400);
        }

        $history = [];
        $rawHistory = $request->input('history', []);
        if (is_array($rawHistory)) {
            $rawHistory = array_slice($rawHistory, 0, 10);
            foreach ($rawHistory as $item) {
                if (
                    is_array($item)
                    && isset($item['role'], $item['content'])
                    && is_string($item['role'])
                    && is_string($item['content'])
                    && in_array($item['role'], ['user', 'assistant'], true)
                ) {
                    $history[] = [
                        'role' => $item['role'],
                        'content' => $item['content'],
                    ];
                }
            }
        }

        try {
            $response = Http::withHeaders([
                'X-API-Key' => env('CHATBOT_API_KEY', 'ganti-dengan-api-key-yang-aman'),
            ])->timeout(65)->post(env('CHATBOT_API_URL', 'http://127.0.0.1:8005').'/chat', [
                'question' => $question,
                'history' => $history,
            ]);

            if ($response->failed()) {
                return response()->json([
                    'answer' => 'Maaf, terjadi masalah pada layanan asisten akademik. Silakan coba beberapa saat lagi.',
                    'sources' => [],
                    'chunks_used' => 0,
                ], 200);
            }

            $data = $response->json();
            $answer = $data['answer'] ?? '';

            $answer = preg_replace('/(?:\n+\s*)*(?:Sumber|Rujukan|📄 Sumber|📄 Rujukan):\s*.*$/i', '', $answer);
            $answer = trim($answer);

            $enrichedSources = [];
            $rawSources = $data['sources'] ?? [];
            foreach ($rawSources as $srcFilename) {
                $doc = Document::where('file_path', 'like', "%{$srcFilename}")->first();
                if ($doc) {
                    $enrichedSources[] = [
                        'filename' => $srcFilename,
                        'id' => $doc->id,
                        'title' => $doc->title,
                    ];
                } else {
                    $cleanTitle = preg_replace('/^\d{14}_/', '', $srcFilename);
                    $cleanTitle = preg_replace('/^(PU|SK|SE|BA)_/i', '', $cleanTitle);
                    $cleanTitle = pathinfo($cleanTitle, PATHINFO_FILENAME);
                    $cleanTitle = str_replace(['_', '-'], ' ', $cleanTitle);
                    $cleanTitle = mb_strtolower($cleanTitle);
                    $cleanTitle = Str::title($cleanTitle);
                    $cleanTitle = preg_replace_callback(
                        '/\b(Dan|Atau|Di|Ke|Dari|Yang|Untuk|Dengan|Pada|Serta|Versi)\b/',
                        fn ($m) => mb_strtolower($m[0]),
                        $cleanTitle
                    );
                    $enrichedSources[] = [
                        'filename' => $srcFilename,
                        'id' => null,
                        'title' => $cleanTitle,
                    ];
                }
            }

            return response()->json([
                'answer' => $answer,
                'sources' => $enrichedSources,
                'interaction_id' => $data['interaction_id'] ?? null,
                'chunks_used' => $data['chunks_used'] ?? 0,
            ]);

        } catch (Exception $e) {
            return response()->json([
                'answer' => 'Maaf, koneksi ke asisten akademik terputus. Silakan hubungi administrator.',
                'sources' => [],
                'chunks_used' => 0,
            ], 200);
        }
    })->name('chatbot.chat');
});

// Visitor / Student Queue Routes
Route::prefix('queue')->name('queue.')->group(function () {
    Route::get('/take', [QueueController::class, 'take'])->name('take');
    Route::get('/lookup-student', [QueueController::class, 'lookupStudent'])
        ->middleware('throttle:60,1')
        ->name('lookup-student');
    Route::post('/take', [QueueController::class, 'store'])
        ->middleware('throttle:queue-take')
        ->name('store');
    Route::get('/status', [QueueController::class, 'status'])->name('status');
    Route::get('/status/json', [QueueController::class, 'statusJson'])
        ->middleware('throttle:queue-status')
        ->name('status.json');
    // Monitor publik — tanpa login
    Route::get('/display', [QueueController::class, 'display'])->name('display');
    Route::get('/display/json', [QueueController::class, 'displayJson'])
        ->middleware('throttle:120,1')
        ->name('display.json');
});

// Admin Queue Routes
Route::middleware(['auth'])->prefix('admin/queue')->name('admin.queue.')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\QueueController::class, 'index'])->middleware('permission:queue_ticket_read')->name('index');
    Route::get('/json', [App\Http\Controllers\Admin\QueueController::class, 'indexJson'])->middleware('permission:queue_ticket_read')->name('json');
    Route::get('/stats', [App\Http\Controllers\Admin\QueueController::class, 'stats'])->middleware('permission:queue_ticket_read')->name('stats');
    Route::post('/claim', [App\Http\Controllers\Admin\QueueController::class, 'claim'])->middleware('permission:queue_ticket_update')->name('claim');
    Route::post('/release', [App\Http\Controllers\Admin\QueueController::class, 'release'])->middleware('permission:queue_ticket_update')->name('release');
    Route::post('/force-release', [App\Http\Controllers\Admin\QueueController::class, 'forceRelease'])->name('force-release');
    Route::post('/next', [App\Http\Controllers\Admin\QueueController::class, 'next'])->middleware('permission:queue_ticket_update')->name('next');
    Route::post('/skip', [App\Http\Controllers\Admin\QueueController::class, 'skip'])->middleware('permission:queue_ticket_update')->name('skip');
    Route::post('/back', [App\Http\Controllers\Admin\QueueController::class, 'back'])->middleware('permission:queue_ticket_update')->name('back');
    Route::match(['patch', 'post'], '/tickets/{ticket}/staff-notes', [App\Http\Controllers\Admin\QueueController::class, 'updateStaffNotes'])
        ->middleware(['permission:queue_ticket_update', 'throttle:60,1'])
        ->name('tickets.staff-notes');

    // Riwayat, Detail, dan Export Antrian
    Route::get('/history', [QueueHistoryController::class, 'index'])->middleware('permission:queue_ticket_read')->name('history');
    Route::get('/history/export', [QueueHistoryController::class, 'exportCsv'])->middleware(['permission:queue_ticket_read', 'throttle:10,1'])->name('history.export');
    Route::get('/history/exports/{filename}', [QueueHistoryController::class, 'downloadExport'])->middleware('permission:queue_ticket_read')->name('history.download-export');
    Route::get('/history/{id}', [QueueHistoryController::class, 'show'])->middleware('permission:queue_ticket_read')->name('history.show');
});

// Alias matching /dashboard/admin/queue/
Route::post('/dashboard/admin/queue/skip', [App\Http\Controllers\Admin\QueueController::class, 'skip'])
    ->middleware(['auth', 'permission:queue_ticket_update']);
Route::get('/dashboard/admin/queue/history', [QueueHistoryController::class, 'index'])
    ->middleware(['auth', 'permission:queue_ticket_read']);
Route::get('/dashboard/admin/queue/history/export', [QueueHistoryController::class, 'exportCsv'])
    ->middleware(['auth', 'permission:queue_ticket_read', 'throttle:10,1']);
Route::get('/dashboard/admin/queue/history/exports/{filename}', [QueueHistoryController::class, 'downloadExport'])
    ->middleware(['auth', 'permission:queue_ticket_read']);
Route::get('/dashboard/admin/queue/history/{id}', [QueueHistoryController::class, 'show'])
    ->middleware(['auth', 'permission:queue_ticket_read']);

Route::match(['patch', 'post'], '/queue/tickets/{ticket}/staff-notes', [App\Http\Controllers\Admin\QueueController::class, 'updateStaffNotes'])
    ->middleware(['auth', 'permission:queue_ticket_update', 'throttle:60,1'])
    ->name('queue.tickets.staff-notes');
Route::match(['patch', 'post'], '/dashboard/admin/queue/tickets/{ticket}/staff-notes', [App\Http\Controllers\Admin\QueueController::class, 'updateStaffNotes'])
    ->middleware(['auth', 'permission:queue_ticket_update', 'throttle:60,1']);

require __DIR__.'/auth.php';
