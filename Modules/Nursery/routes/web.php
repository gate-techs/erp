<?php

use Illuminate\Support\Facades\Route;
use Modules\Nursery\Http\Controllers\EventController;
use Modules\Nursery\Http\Controllers\NurseryBranchController;
use Modules\Nursery\Http\Controllers\NurseryController;
use Modules\Nursery\Http\Controllers\PackageController;
use Modules\Nursery\Http\Controllers\ParentController;
use Modules\Nursery\Http\Controllers\StudentAttendanceReportController;
use Modules\Nursery\Http\Controllers\StudentController;
use Modules\Nursery\Http\Controllers\SemesterFeeController;
use Modules\Nursery\Http\Controllers\StudentSemesterFeeController;
use Modules\Nursery\Http\Controllers\StudentWithdrawalRequestController;

Route::middleware(['auth'])->group(function () {
    // =============================================================
    // 1. Nurseries Routes (الحضانات)
    // =============================================================
    Route::middleware('permission:nursery.view')->group(function () {
        Route::get('nurseries', [NurseryController::class, 'index'])->name('nursery.index');
        Route::get('nurseries/data', [NurseryController::class, 'data'])->name('nursery.data');
        Route::get('nurseries/{id}', [NurseryController::class, 'show'])->name('nursery.show')->whereNumber('id');
    });

    Route::middleware('permission:nursery.create')->group(function () {
        Route::get('nurseries/create', [NurseryController::class, 'create'])->name('nursery.create');
        Route::post('nurseries', [NurseryController::class, 'store'])->name('nursery.store');
    });

    Route::middleware('permission:nursery.edit')->group(function () {
        Route::get('nurseries/{id}/edit', [NurseryController::class, 'edit'])->name('nursery.edit')->whereNumber('id');
        Route::match(['put', 'patch'], 'nurseries/{id}', [NurseryController::class, 'update'])->name('nursery.update')->whereNumber('id');
    });

    Route::delete('nurseries/{id}', [NurseryController::class, 'destroy'])
        ->middleware('permission:nursery.delete')
        ->name('nursery.destroy')
        ->whereNumber('id');

    Route::patch('nurseries/{id}/toggle-status', [NurseryController::class, 'toggleStatus'])
        ->middleware('permission:nursery.toggle-status')
        ->name('nursery.toggle-status')
        ->whereNumber('id');

    // =============================================================
    // 2. Nursery Branches Routes (فروع الحضانات)
    // =============================================================
    Route::middleware('permission:nursery.branches.view')->group(function () {
        Route::get('nursery-branches', [NurseryBranchController::class, 'index'])->name('nursery.branches.index');
        Route::get('nursery-branches/data', [NurseryBranchController::class, 'data'])->name('nursery.branches.data');
        Route::get('nursery-branches/cities/{governmentId}', [NurseryBranchController::class, 'getCities'])->name('nursery.branches.cities');
        Route::get('nursery-branches/{id}', [NurseryBranchController::class, 'show'])->name('nursery.branches.show')->whereNumber('id');
    });

    Route::middleware('permission:nursery.branches.create')->group(function () {
        Route::get('nursery-branches/create', [NurseryBranchController::class, 'create'])->name('nursery.branches.create');
        Route::post('nursery-branches', [NurseryBranchController::class, 'store'])->name('nursery.branches.store');
    });

    Route::middleware('permission:nursery.branches.edit')->group(function () {
        Route::get('nursery-branches/{id}/edit', [NurseryBranchController::class, 'edit'])->name('nursery.branches.edit')->whereNumber('id');
        Route::match(['put', 'patch'], 'nursery-branches/{id}', [NurseryBranchController::class, 'update'])->name('nursery.branches.update')->whereNumber('id');
    });

    Route::delete('nursery-branches/{id}', [NurseryBranchController::class, 'destroy'])
        ->middleware('permission:nursery.branches.delete')
        ->name('nursery.branches.destroy')
        ->whereNumber('id');

    Route::patch('nursery-branches/{id}/toggle-status', [NurseryBranchController::class, 'toggleStatus'])
        ->middleware('permission:nursery.branches.toggle-status')
        ->name('nursery.branches.toggle-status')
        ->whereNumber('id');

    // =============================================================
    // 3. Packages Routes / الباقات
    // =============================================================
    Route::middleware('permission:nursery.packages.create')->group(function () {
        Route::get('packages/create', [PackageController::class, 'create'])->name('packages.create');
        Route::post('packages', [PackageController::class, 'store'])->name('packages.store');
    });
    Route::middleware('permission:nursery.packages.view')->group(function () {
        Route::get('packages', [PackageController::class, 'index'])->name('packages.index');
        Route::get('packages/data', [PackageController::class, 'data'])->name('packages.data');
        Route::get('packages/{package}', [PackageController::class, 'show'])->name('packages.show')->whereNumber('package');
    });
    Route::middleware('permission:nursery.packages.edit')->group(function () {
        Route::get('packages/{package}/edit', [PackageController::class, 'edit'])->name('packages.edit')->whereNumber('package');
        Route::match(['put', 'patch'], 'packages/{package}', [PackageController::class, 'update'])->name('packages.update')->whereNumber('package');
    });
    Route::delete('packages/{package}', [PackageController::class, 'destroy'])
        ->middleware('permission:nursery.packages.delete')
        ->name('packages.destroy')
        ->whereNumber('package');
    Route::patch('packages/{id}/toggle-status', [PackageController::class, 'toggleStatus'])
        ->middleware('permission:nursery.packages.toggle-status')
        ->name('packages.toggle-status')
        ->whereNumber('id');

    // =============================================================
    // 4. Student Withdrawal Requests / طلبات انسحاب الطلاب
    // =============================================================
    Route::prefix('academic/withdrawal-requests')->name('academic.withdrawal-requests.')->group(function () {
        Route::middleware('permission:academic.withdrawal-requests.view')->group(function () {
            Route::get('/', [StudentWithdrawalRequestController::class, 'index'])->name('index');
            Route::get('/data', [StudentWithdrawalRequestController::class, 'data'])->name('data');
            Route::get('/export', [StudentWithdrawalRequestController::class, 'export'])->name('export');
            Route::get('/students-by-parent', [StudentWithdrawalRequestController::class, 'studentsByParent'])->name('students-by-parent');
            Route::get('/{id}/pdf', [StudentWithdrawalRequestController::class, 'pdf'])->name('pdf')->whereNumber('id');
        });

        Route::middleware('permission:academic.withdrawal-requests.create')->group(function () {
            Route::get('/create', [StudentWithdrawalRequestController::class, 'create'])->name('create');
            Route::post('/', [StudentWithdrawalRequestController::class, 'store'])->name('store');
        });

        Route::middleware('permission:academic.withdrawal-requests.edit')->group(function () {
            Route::get('/{id}/edit', [StudentWithdrawalRequestController::class, 'edit'])->name('edit')->whereNumber('id');
            Route::match(['put', 'patch'], '/{id}', [StudentWithdrawalRequestController::class, 'update'])->name('update')->whereNumber('id');
        });

        Route::delete('/{id}', [StudentWithdrawalRequestController::class, 'destroy'])
            ->middleware('permission:academic.withdrawal-requests.delete')
            ->name('destroy')
            ->whereNumber('id');
    });

    // =============================================================
    // 5. Academic Fees / الرسوم الدراسية
    // =============================================================
    Route::prefix('academic/fees')->name('academic.fees.')->group(function () {
        Route::middleware('permission:academic.fees.view')->group(function () {
            Route::get('/', [SemesterFeeController::class, 'index'])->name('index');
            Route::get('/data', [SemesterFeeController::class, 'data'])->name('data');
            Route::get('/{id}', [SemesterFeeController::class, 'show'])->name('show')->whereNumber('id');
        });

        Route::middleware('permission:academic.fees.create')->group(function () {
            Route::post('/', [SemesterFeeController::class, 'store'])->name('store');
            Route::post('/{id}/duplicate', [SemesterFeeController::class, 'duplicate'])->name('duplicate')->whereNumber('id');
        });

        Route::match(['put', 'patch'], '/{id}', [SemesterFeeController::class, 'update'])
            ->middleware('permission:academic.fees.edit')
            ->name('update')
            ->whereNumber('id');

        Route::patch('/{id}/toggle-status', [SemesterFeeController::class, 'toggleStatus'])
            ->middleware('permission:academic.fees.toggle-status')
            ->name('toggle-status')
            ->whereNumber('id');

        Route::delete('/{id}', [SemesterFeeController::class, 'destroy'])
            ->middleware('permission:academic.fees.delete')
            ->name('destroy')
            ->whereNumber('id');
    });

    // =============================================================
    // 6. Student Fees / رسوم الطلاب
    // =============================================================
    Route::prefix('academic/student-fees')->name('academic.student-fees.')->group(function () {
        Route::middleware('permission:academic.student-fees.view')->group(function () {
            Route::get('/', [StudentSemesterFeeController::class, 'index'])->name('index');
            Route::get('/data', [StudentSemesterFeeController::class, 'data'])->name('data');
            Route::get('/{id}', [StudentSemesterFeeController::class, 'show'])->name('show')->whereNumber('id');
            Route::get('/{id}/payments', [StudentSemesterFeeController::class, 'paymentsIndex'])->name('payments.index')->whereNumber('id');
            Route::get('/{id}/payments/data', [StudentSemesterFeeController::class, 'paymentsData'])->name('payments.data')->whereNumber('id');
            Route::get('/{id}/payments/{paymentId}', [StudentSemesterFeeController::class, 'showPayment'])->name('payments.show')->whereNumber(['id', 'paymentId']);
            Route::get('/{id}/payments/{paymentId}/json', [StudentSemesterFeeController::class, 'paymentJson'])->name('payments.json')->whereNumber(['id', 'paymentId']);
        });

        Route::middleware('permission:academic.student-fees.create')->group(function () {
            Route::post('/', [StudentSemesterFeeController::class, 'store'])->name('store');
            Route::match(['put', 'patch'], '/{id}', [StudentSemesterFeeController::class, 'update'])->name('update')->whereNumber('id');
            Route::delete('/{id}', [StudentSemesterFeeController::class, 'destroy'])->name('destroy')->whereNumber('id');
        });

        Route::post('/{id}/payments', [StudentSemesterFeeController::class, 'storePayment'])
            ->middleware('permission:academic.student-fees.payments.create')
            ->name('payments.store')
            ->whereNumber('id');

        Route::match(['put', 'patch'], '/{id}/payments/{paymentId}', [StudentSemesterFeeController::class, 'updatePayment'])
            ->middleware('permission:academic.student-fees.payments.create|academic.student-fees.create')
            ->name('payments.update')
            ->whereNumber(['id', 'paymentId']);

        Route::delete('/{id}/payments/{paymentId}', [StudentSemesterFeeController::class, 'destroyPayment'])
            ->middleware('permission:academic.student-fees.payments.create|academic.student-fees.create')
            ->name('payments.destroy')
            ->whereNumber(['id', 'paymentId']);
    });

    // =============================================================
    // Parents / أولياء الأمور
    // =============================================================
    Route::prefix('academic/parents')->name('academic.parents.')->group(function () {
        Route::middleware('permission:academic.guardians.view')->group(function () {
            Route::get('/', [ParentController::class, 'index'])->name('index');
            Route::get('/data', [ParentController::class, 'data'])->name('data');
            Route::get('/export', [ParentController::class, 'export'])->name('export');
            Route::get('/branches', [ParentController::class, 'branches'])->name('branches');
            Route::get('/{id}', [ParentController::class, 'show'])->name('show')->whereNumber('id');
        });
        Route::post('/', [ParentController::class, 'store'])->middleware('permission:academic.guardians.create')->name('store');
        Route::match(['put', 'patch', 'post'], '/{id}/update', [ParentController::class, 'update'])->middleware('permission:academic.guardians.edit')->name('update')->whereNumber('id');
        Route::patch('/{id}/toggle-status', [ParentController::class, 'toggleStatus'])->middleware('permission:academic.guardians.toggle-status')->name('toggle-status')->whereNumber('id');
        Route::delete('/{id}', [ParentController::class, 'destroy'])->middleware('permission:academic.guardians.delete')->name('destroy')->whereNumber('id');
    });

    // =============================================================
    // Students / الطلاب
    // =============================================================
    Route::prefix('academic/students')->name('academic.students.')->whereNumber(['id', 'documentId'])->group(function () {
        Route::middleware('permission:academic.students.view')->group(function () {
            Route::get('/', [StudentController::class, 'index'])->name('index');
            Route::get('/data', [StudentController::class, 'data'])->name('data');
            Route::get('/export', [StudentController::class, 'export'])->name('export');
            Route::get('/{id}', [StudentController::class, 'show'])->name('show');
            Route::get('/{id}/print', [StudentController::class, 'print'])->name('print');
            Route::get('/{id}/card', [StudentController::class, 'card'])->name('card');
            Route::get('/{id}/documents', [StudentController::class, 'documents'])->name('documents');
        });
        Route::middleware('permission:academic.students.edit')->group(function () {
            Route::post('/{id}/quick-update', [StudentController::class, 'quickUpdate'])->name('quick-update');
            Route::post('/{id}/documents', [StudentController::class, 'uploadDocument'])->name('documents.upload');
            Route::patch('/{id}/documents/{documentId}/review', [StudentController::class, 'reviewDocument'])->name('documents.review');
            Route::patch('/{id}/documents/{documentId}/expiry', [StudentController::class, 'documentExpiry'])->name('documents.expiry');
            Route::delete('/{id}/documents/{documentId}', [StudentController::class, 'deleteDocument'])->name('documents.destroy');
        });
        Route::post('/{id}/attendance', [StudentController::class, 'attendance'])
            ->middleware('permission:academic.attendance.create|academic.attendance.edit')->name('attendance');
        Route::delete('/{id}', [StudentController::class, 'destroy'])->middleware('permission:academic.students.delete')->name('destroy');
    });

    // =============================================================
    // Student Attendance Reports / تقارير حضور الطلاب
    // =============================================================
    Route::prefix('academic/attendance-report')->name('academic.attendance-report.')
        ->middleware('permission:academic.attendance.view')->group(function () {
            Route::get('/', [StudentAttendanceReportController::class, 'index'])->name('index');
            Route::get('/data', [StudentAttendanceReportController::class, 'data'])->name('data');
            Route::get('/export', [StudentAttendanceReportController::class, 'export'])->name('export');
            Route::get('/{id}/history', [StudentAttendanceReportController::class, 'history'])->name('history')->whereNumber('id');
        });

    // =============================================================
    // Events / الفعاليات
    // =============================================================
    Route::prefix('academic/events')->name('academic.events.')->whereNumber(['id', 'registrationId'])->group(function () {
        Route::middleware('permission:academic.events.view')->group(function () {
            Route::get('/', [EventController::class, 'index'])->name('index');
            Route::get('/data', [EventController::class, 'data'])->name('data');
            Route::get('/export', [EventController::class, 'export'])->name('export');
            Route::get('/{id}', [EventController::class, 'show'])->name('show');
            Route::get('/{id}/students', [EventController::class, 'students'])->name('students');
        });
        Route::post('/', [EventController::class, 'store'])->middleware('permission:academic.events.create')->name('store');
        Route::middleware('permission:academic.events.edit')->group(function () {
            Route::post('/{id}/update', [EventController::class, 'update'])->name('update');
            Route::patch('/{id}/toggle-status', [EventController::class, 'toggleStatus'])->name('toggle-status');
            Route::patch('/{id}/students/{registrationId}/approve', [EventController::class, 'approveStudent'])->name('students.approve');
        });
        Route::delete('/{id}', [EventController::class, 'destroy'])->middleware('permission:academic.events.delete')->name('destroy');
    });});
