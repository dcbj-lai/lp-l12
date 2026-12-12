<?php

use App\Http\Controllers\AdjustmentController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\ClinicConsultationController;
use App\Http\Controllers\ConsultationsController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\GoogleController;
use App\Http\Controllers\ImportCSVClinicController;
use App\Http\Controllers\ImportCsvController;
use App\Http\Controllers\LeaveCreditController;
use App\Http\Controllers\OnlineDayController;
use App\Http\Controllers\OrgSettingController;
use App\Http\Controllers\PasswordLoginController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PreEnrollmentMedicalClearanceController;
use App\Http\Controllers\PrivateRequestDocumentController;
use App\Http\Controllers\PublicCardController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\StepController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UtilityController;
use App\Http\Controllers\VisitorLogController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;
use SimpleSoftwareIO\QrCode\Facades\QrCode;



Route::get('/', function () {
    return redirect()->route('login');
})->name('home');

Route::get('dashboard', function () {
    return view('dashboard');
})
    ->middleware(['auth', 'verified'])
    ->name('dashboard');


Route::middleware(['auth'])->prefix('settings')->name('settings.')->group(function () {

    Route::redirect('/', 'settings/profile-2');

    Route::view('/profile-2', 'settings.profile-2')
        ->name('profile-2');

    Route::view('/password-2', 'settings.password-2')
        ->name('password-2');

    Route::view('/appearance-2', 'settings.appearance-2')
        ->name('appearance-2');

});

// Google Routes
Route::controller(GoogleController::class)->group(function () {
    Route::get('auth/google', 'googleLogin')->name('auth.google');
    Route::get('auth/google-callback', 'googleAuthenticate')->name('auth.google-callback');
});

Route::middleware(['auth', 'can:is-admin'])->group(function () {
    Route::get('/google-credentials', [GoogleController::class, 'showForm'])->name('google.credentials.form');
    Route::post('/google-credentials', [GoogleController::class, 'upload'])->name('google.credentials.upload');
});

/**Attendance routes */
Route::middleware('auth')->group(function () {
    Route::post('/attendance/check-in', [AttendanceController::class, 'checkIn'])
        ->name('attendance.check_in');

    Route::post('/attendance/check-out', [AttendanceController::class, 'checkOut'])
        ->name('attendance.check_out');

    // Scan check in/out
    Route::get('/qr_check_in/{token}', [AttendanceController::class, 'qrCheckIn'])->name('attendance.qr_check_in');
    Route::get('/qr_check_out/{token}', [AttendanceController::class, 'qrCheckOut'])->name('attendance.qr_check_out');

    Route::post('/attendance/qr/stop', [AttendanceController::class, 'stopQr'])
        ->name('attendance.qr.stop');


    // Confirmation view
    Route::get('/attendance/qr-result', function (Request $request) {
        return view('attendance.qr-result', [
            'status' => $request->get('status'),
            'message' => $request->get('message'),
        ]);
    })->name('attendance.qr-result');

});


Route::get('/my-attendance', [AttendanceController::class, 'myAttendance'])
    ->middleware('auth')
    ->name('attendance.my_attendance');


// HR-Only Routes

Route::middleware(['auth'])
    ->prefix('attendance')
    ->name('attendance.')
    ->controller(AttendanceController::class)
    ->group(function () {

        Route::get('/', 'index')
            ->middleware('permission:attendance.view')
            ->name('index');

        Route::get('/create', 'create')
            ->middleware('permission:attendance.create')
            ->name('create');

        Route::post('/', 'store')
            ->middleware('permission:attendance.create')
            ->name('store');

        Route::get('/{attendance}/edit', 'edit')
            ->middleware('permission:attendance.update')
            ->name('edit');

        Route::put('/{attendance}', 'update')
            ->middleware('permission:attendance.update')
            ->name('update');
    });


Route::middleware(['auth'])->group(function () {

    Route::get('/users', [UserController::class, 'index'])
        ->middleware('permission:users.list')
        ->name('users.index');

    Route::get('/users/export/csv', [UserController::class, 'exportCsv'])
        ->middleware('permission:users.list')
        ->name('users.export.csv');

    Route::get('/users/export/pdf', [UserController::class, 'exportPdf'])
        ->middleware('permission:users.list')
        ->name('users.export.pdf');

    Route::middleware('permission:users.edit')->group(function () {
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    });

    Route::put('/users/{user}/payroll', [UserController::class, 'togglePayroll'])
        ->middleware('permission:users.payroll.toggle')
        ->name('users.togglePayroll');
});

// Acad Admin

Route::middleware(['auth', 'can:is-acad-admin'])->group(function () {
    Route::get('/attendance/qr', [AttendanceController::class, 'showQr'])
        ->name('attendance.show_qr');
});

// For declaring online days to allow teachers to check-in virtually

Route::middleware(['auth', 'can:is-acad-admin'])
    ->prefix('onlinedays')
    ->name('onlinedays.')
    ->controller(OnlineDayController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{onlineday}/edit', 'edit')->name('edit');
        Route::put('/{onlineday}', 'update')->name('update');
        Route::delete('/{onlineday}', 'destroy')->name('destroy');
    });



// Finance Routes
Route::middleware(['auth', 'can:is-finance'])->group(function () {
    Route::get('/payouts', [PayrollController::class, 'index'])->name('payouts.index');
    Route::get('/payouts/{control_number}/edit', [PayrollController::class, 'edit'])->name('payouts.edit');
    Route::post('/payouts', [PayrollController::class, 'store'])->name('payouts.store');
    Route::post('/payroll/generate/{control_number}', [PayrollController::class, 'generate'])->name('payroll.generate');

    Route::post('/users/{user}/adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
    Route::delete('/adjustments/{adjustment}', [AdjustmentController::class, 'destroy'])->name('adjustments.destroy');

    Route::post('/adjustments/package', [AdjustmentController::class, 'applyPackage'])->name('adjustments.package');
    Route::delete('/adjustments/package', [AdjustmentController::class, 'applyPackage'])->name('adjustments.package');

});

Route::middleware(['auth'])->group(function () {
    Route::get('/payslips', [PayrollController::class, 'userPayslips'])->name('payslips.index');
    Route::get('/payslips/{payslip}', [PayrollController::class, 'showPayslip'])->name('payslips.show');
    Route::get('/payslips/{payslip}/download', [PayrollController::class, 'downloadPayslip'])->name('payslips.download');

});


/**Steps */


Route::middleware('auth')->group(function () {
    Route::get('/my-steps', [StepController::class, 'index'])->name('my-steps.index');
    Route::post('/my-steps', [StepController::class, 'store'])->name('my-steps.store');
    Route::get('/my-steps/{step}/edit', [StepController::class, 'edit'])->name('my-steps.edit');
    Route::put('/my-steps/{step}', [StepController::class, 'update'])->name('my-steps.update');
    Route::delete('/my-steps/{step}', [StepController::class, 'destroy'])
        ->name('my-steps.destroy');
});


Route::get('/steps', fn() => view('steps.index'))
    ->name('steps.index')
    ->middleware('auth');

// About

Route::get('/about', [UtilityController::class, 'about'])->name('about');


// HR Admin for Leaves
Route::middleware(['auth'])->group(function () {

    Route::get('/requests/manage-hr', [RequestController::class, 'manageHr'])
        ->middleware('permission:requests.hr.view')
        ->name('requests.manage-hr');

    Route::get('/requests/hr/{requestModel}', [RequestController::class, 'showHr'])
        ->middleware('permission:requests.hr.view.detail')
        ->name('requests.show-hr');

    Route::delete('/requests/purge-cancelled', [RequestController::class, 'purgeCancelled'])
        ->middleware('permission:requests.hr.purge')
        ->name('requests.purgeCancelled');

});



// HR Admin for Leaves


// Requests

Route::middleware(['auth'])->group(function () {
    Route::get('/my-requests', [RequestController::class, 'index'])->name('my-requests');
    Route::get('/requests/create', [RequestController::class, 'create'])->name('requests.create');
    Route::post('/requests', [RequestController::class, 'store'])->name('requests.store');
    Route::delete('/requests/{request}', [RequestController::class, 'destroy'])->name('requests.destroy');
    Route::get('/requests/view/{requestModel}', [RequestController::class, 'view'])->name('requests.view');
    Route::put('/requests/{requestModel}', [RequestController::class, 'update'])->name('requests.update');

});

Route::middleware(['auth', 'can:is-manager-or-hr'])->group(function () {
    Route::get('/requests/manage', [RequestController::class, 'manage'])->name('requests.manage');
    Route::post('/requests/{request}/process', [RequestController::class, 'process'])->name('requests.process');
    Route::get('/requests/{request}', [RequestController::class, 'show'])->name('requests.show');
});

Route::middleware(['auth'])->group(function () {
    Route::put('/requests/{request}/archive', [RequestController::class, 'archive'])
        ->name('requests.archive');
});


Route::middleware(['auth'])->group(function () {

    Route::post('/initiate-leave', [RequestController::class, 'initiateLeave'])
        ->middleware('permission:leave-credits.initialize')
        ->name('org-settings.initiate-leave');

    Route::get('/org-settings', [OrgSettingController::class, 'index'])
        ->middleware('permission:leave-credits.view')
        ->name('org-settings.index');

    Route::get('/leave-credits', [LeaveCreditController::class, 'index'])
        ->middleware('permission:leave-credits.view')
        ->name('leave-credits.index');

    Route::get('/leave-credits.csv', [LeaveCreditController::class, 'csv'])
        ->middleware('permission:leave-credits.view')
        ->name('leave-credits.csv');

    Route::get('/leave-credits.pdf', [LeaveCreditController::class, 'pdf'])
        ->middleware('permission:leave-credits.view')
        ->name('leave-credits.pdf');

    Route::patch('/leave-credits/{user}/balance', [LeaveCreditController::class, 'updateBalance'])
        ->middleware('permission:leave-credits.assign')
        ->name('leave-credits.balance.update');

    Route::post('/org-settings', [OrgSettingController::class, 'update'])
        ->middleware('permission:leave-credits.update')
        ->name('org-settings.update');

    Route::put('/users/{user}/leave-credits', [UserController::class, 'updateLeaveCredits'])
        ->middleware('permission:leave-credits.assign')
        ->name('users.leave-credits.update');

});

// Super Admin Clean up

Route::get('/users/{user}/delete', [UserController::class, 'delete'])
    ->middleware(['auth', 'can:is-super-admin'])
    ->name('users.delete');

Route::get('/requests/{request}/delete', [RequestController::class, 'forceDestroy'])
    ->middleware('can:is-super-admin')
    ->name('requests.forceDestroy.get');

Route::get('/frontdesk/visitors/{visitor}/delete', [VisitorLogController::class, 'visitorDestroy'])
    ->middleware('can:is-super-admin')
    ->name('requests.visitorDestroy.get');

Route::get('/frontdesk/visitors/clean-up', [VisitorLogController::class, 'cleanUp'])
    ->middleware(['auth', 'can:is-super-admin']);

Route::get('/attendance/{attendance}/delete', [AttendanceController::class, 'forceDestroy'])
    ->middleware('can:is-super-admin')
    ->name('attendance.forceDestroy.get');


/**Visitor */


Route::get('/visitor/start', [VisitorLogController::class, 'showStart'])->name('visitor.start');
Route::post('/visitor/start', [VisitorLogController::class, 'sendOtp'])->name('visitor.sendOtp');
Route::post('/visitor/verify', [VisitorLogController::class, 'verifyOtp'])->name('visitor.verifyOtp');

Route::get('/visitor/form/{id}', [VisitorLogController::class, 'showForm'])->name('visitor.form');
Route::post('/visitor/form/{id}', [VisitorLogController::class, 'submitForm'])->name('visitor.form.submit');

Route::get('/visitor/thankyou', function () {
    return view('visitor.thankyou');
})->name('visitor.thankyou');

Route::middleware(['auth', 'can:is-frontdesk'])->group(function () {
    // Route::get('/visitors/verify/{batch_id}', [VisitorLogController::class, 'showValidQr'])
    // ->name('visitors.verify');
    Route::get('/visitors/{visitor_id}/verify/{batch_id}', [VisitorLogController::class, 'showValidQr'])
        ->name('visitors.verify');
    Route::get('frontdesk/visitors', [VisitorLogController::class, 'frontdeskIndex'])->name('frontdesk.visitors');
    Route::post('frontdesk/visitors/{visitor}/endorse', [VisitorLogController::class, 'endorse'])->name('frontdesk.endorse');
    Route::post('frontdesk/visitors/{visitor}/checkin', [VisitorLogController::class, 'checkIn'])->name('frontdesk.checkin');
    Route::post('frontdesk/visitors/{visitor}/checkout', [VisitorLogController::class, 'checkOut'])->name('frontdesk.checkout');
    Route::get('/frontdesk/visitors/csv', [VisitorLogController::class, 'downloadCsv'])
        ->name('frontdesk.visitors.csv')
        ->middleware('auth');

});


Route::middleware(['auth'])->group(function () {
    Route::post('visitor/{visitor}/approve', [VisitorLogController::class, 'approveVisit'])
        ->name('visitor.approve');
});


// Visited-user routes
Route::middleware(['auth'])->group(function () {
    // Logged-in user's own visitor logs
    Route::get('/visitors/mine', [VisitorLogController::class, 'mine'])
        ->name('visitors.mine');

    // View a single visitor's details
    Route::get('/visitors/{visitor}', [VisitorLogController::class, 'showVisitor'])
        ->name('visitors.show');

    Route::get('/visitors/preapproved/create', [VisitorLogController::class, 'createPreapproved'])
        ->name('visitors.create-preapproved');

    Route::get('/visitors/preapproved/template', [VisitorLogController::class, 'preapprovedTemplate'])
        ->name('visitors.preapproved.template');

});


Route::get('/frontdesk/visitors/{visitor}', [VisitorLogController::class, 'show'])
    ->name('frontdesk.visitors.show');

// Pre-approved visit creation (by visited user)
Route::get('/visitors/pre-approve', [VisitorLogController::class, 'createPreApproved'])
    ->middleware('auth')
    ->name('visitors.preapprove.create');

Route::post('/visitors/pre-approve', [VisitorLogController::class, 'storePreApproved'])
    ->middleware('auth')
    ->name('visitors.preapprove.store');

Route::delete('/visitors/cancel-batch/{batchId}', [VisitorLogController::class, 'cancelBatch'])
    ->name('visitor.cancel-batch');

// Test

Route::get('/phpinfo', function () {
    phpinfo();
});

// HR Admin for Leaves

// Password login routes
Route::get('/pwd/login', [PasswordLoginController::class, 'create'])->name('pwd.login');
Route::post('/pwd/login', [PasswordLoginController::class, 'store'])->name('pwd.login.store');

require __DIR__ . '/auth.php';

// Document Controller

Route::get('/requests/private/{path}', [PrivateRequestDocumentController::class, 'show'])
    ->where('path', '.*')
    ->middleware(['auth'])
    ->name('requests.private');

Route::get(
    '/requests/offset-proof/{request}',
    [RequestController::class, 'previewOffsetProof']
)->middleware(['auth'])->name('requests.offset-proof');

Route::get('/requests/documents/{path}', [PrivateRequestDocumentController::class, 'show'])
    ->where('path', '.*')
    ->middleware('auth')
    ->name('requests.documents.show');

// Guidance
// Clients and Consultations

Route::middleware(['auth', 'can:guidance'])->group(function () {
    Route::get('/guidance/clients', [ClientsController::class, 'index'])
        ->name('guidance.clients.index');

    Route::get('/guidance/clients/create', [ClientsController::class, 'create'])
        ->name('guidance.clients.create');

    Route::post('/guidance/clients', [ClientsController::class, 'store'])
        ->name('guidance.clients.store');

    Route::get('/guidance/clients/{client}/edit', [ClientsController::class, 'edit'])
        ->name('guidance.clients.edit');

    Route::put('/guidance/clients/{client}', [ClientsController::class, 'update'])
        ->name('guidance.clients.update');

    Route::get('/guidance/clients/{client}', [ClientsController::class, 'show'])
        ->name('guidance.clients.show');

    Route::view('/guidance/consultations', 'guidance.consultations.index')->name('guidance.consultations.index');

    Route::get('/guidance/clients/{client}/consultations/create', [ConsultationsController::class, 'create'])
        ->name('guidance.consultations.create');

    Route::post('/guidance/clients/{client}/consultations', [ConsultationsController::class, 'store'])
        ->name('guidance.consultations.store');

    Route::post('/guidance/consultations/{consultation}/email/retry', [ConsultationsController::class, 'retryEmail'])
        ->name('guidance.consultations.email.retry');

    Route::get('/guidance/consultations/{consultation}', [ConsultationsController::class, 'show'])
        ->name('guidance.consultations.show');

    Route::get('/guidance/consultations', [ConsultationsController::class, 'index'])
        ->name('guidance.consultations.index');

    Route::post('/guidance/clients/{client}/consultations/check-in', [ConsultationsController::class, 'checkIn'])
        ->name('guidance.consultations.checkin');

    Route::delete(
        '/guidance/consultations/{consultation}/archive',
        [ConsultationsController::class, 'archive']
    )
        ->name('guidance.consultations.archive');

    Route::get(
        '/guidance/consultations/{consultation}/edit',
        [ConsultationsController::class, 'edit']
    )
        ->name('guidance.consultations.edit');

    Route::put('/guidance/consultations/{consultation}', [ConsultationsController::class, 'update'])
        ->name('guidance.consultations.update');

});

//Import Csv
Route::middleware(['auth', 'can:guidance'])->group(function () {
    Route::view('/guidance/import-csv', 'guidance.import-csv.index')->name('guidance.import-csv.index');

    Route::post('/guidance/import-csv', [ImportCsvController::class, 'store'])->name('guidance.import-csv.store');
});


Route::prefix('clinic')
    ->name('clinic.')
    ->middleware(['auth', 'can:is-clinic'])
    ->group(function () {
        Route::get('/patients', [PatientController::class, 'index'])->name('patients.index');
        Route::get('/patients/create', [PatientController::class, 'create'])->name('patients.create');
        Route::post('/patients', [PatientController::class, 'store'])->name('patients.store');
        Route::get('/patients/{patient}', [PatientController::class, 'show'])->name('patients.show');
        Route::get('/patients/{patient}/edit', [PatientController::class, 'edit'])->name('patients.edit');
        Route::put('/patients/{patient}', [PatientController::class, 'update'])->name('patients.update');

        Route::get('/patients/{patient}/consultations/create', [ClinicConsultationController::class, 'create'])
            ->name('consultations.create');

        Route::post('/patients/{patient}/consultations', [ClinicConsultationController::class, 'store'])
            ->name('consultations.store');

        Route::post('/consultations/{consultation}/email/retry', [ClinicConsultationController::class, 'retryEmail'])
            ->name('consultations.email.retry');

        Route::get('/consultations', [ClinicConsultationController::class, 'index'])
            ->name('consultations.index');

        Route::get('/consultations/{consultation}', [ClinicConsultationController::class, 'show'])
            ->name('consultations.show');

        Route::get('/consultations/{consultation}/edit', [ClinicConsultationController::class, 'edit'])
            ->name('consultations.edit');

        Route::put('/consultations/{consultation}', [ClinicConsultationController::class, 'update'])
            ->name('consultations.update');

        Route::delete('/consultations/{consultation}/archive', [ClinicConsultationController::class, 'archive'])
            ->name('consultations.archive');

        Route::get('/pre-enrollment-clearances', [PreEnrollmentMedicalClearanceController::class, 'index'])
            ->name('pre-enrollment-clearances.index');
        Route::get('/pre-enrollment-clearances/create', [PreEnrollmentMedicalClearanceController::class, 'create'])
            ->name('pre-enrollment-clearances.create');
        Route::post('/pre-enrollment-clearances', [PreEnrollmentMedicalClearanceController::class, 'store'])
            ->name('pre-enrollment-clearances.store');
        Route::get('/pre-enrollment-clearances/{clearance}', [PreEnrollmentMedicalClearanceController::class, 'show'])
            ->name('pre-enrollment-clearances.show');
        Route::get('/pre-enrollment-clearances/{clearance}/pdf', [PreEnrollmentMedicalClearanceController::class, 'pdf'])
            ->name('pre-enrollment-clearances.pdf');

        Route::get('/import-csv', [ImportCsvClinicController::class, 'index'])
            ->name('import-csv.index');

        Route::post('/import-csv', [ImportCsvClinicController::class, 'store'])
            ->name('import-csv.store');
    });


//access denied students
Route::get('/access-denied', function () {
    return view('auth.access-denied');
})->name('access.denied');

/**Holiday Campaign Email */
Route::get('/holiday/campaign', function () {
    return view('holiday.campaign-page');
})->middleware(['auth', 'can:is-comms-admin'])->name('holiday.campaign');


/**Business Card */
Route::get('/card/{slug}', [PublicCardController::class, 'show'])
    ->name('card.show');

Route::get('/card/{slug}/vcard', [PublicCardController::class, 'vcard'])
    ->name('card.vcard');


/**Resources Management and booking */
/*
|--------------------------------------------------------------------------
| Protected (Internal)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {

    Route::get('/resources', function () {
        return view('resources.index');
    })->name('resources.index');

});

Route::middleware(['auth'])->group(function () {

    Route::prefix('resources')
        ->name('resources.')
        ->group(function () {

            Route::get('/reservations', [\App\Http\Controllers\FacilityViewerController::class, 'index'])
                ->name('reservations.index');
            Route::get('/reservations/{reservation}/floor-plan', [\App\Http\Controllers\FacilityViewerController::class, 'floorPlan'])
                ->withTrashed()->name('reservations.floor-plan');
            Route::get('/reservations/{reservation}/billing-file/{kind}/{proof?}', [\App\Http\Controllers\FacilityBillingAttachmentController::class, 'show'])
                ->whereIn('kind', ['soa', 'payment'])->whereNumber('proof')->withTrashed()->name('reservations.billing-file');

        });

});


/*
|--------------------------------------------------------------------------
| Public Booking
|--------------------------------------------------------------------------
*/
Route::get('/resources/book', function () {
    return view('public.resources.book');
})->name('resources.book');

Route::view('/resources/room-use-terms', 'public.resources.room-terms')->name('resources.room-terms');
Route::view('/resources/terms-configuration', 'resources.room-terms-configuration')
    ->middleware(['auth', 'role:facility.admin'])->name('resources.terms-configuration');

Route::view('/resources/billing-configuration', 'resources.billing-configuration')
    ->middleware(['auth', 'role:facility.admin'])->name('resources.billing-configuration');

Route::get('/resources/manage/{token}', [\App\Http\Controllers\FacilityRequesterCancellationController::class, 'show'])
    ->middleware('throttle:30,1')->name('facilities.requester.show');

Route::controller(\App\Http\Controllers\FacilityPaymentVerificationController::class)->group(function () {
    Route::get('/resources/payment/{token}', 'show')->middleware('throttle:30,1')->name('facilities.payment.show');
    Route::post('/resources/payment/{token}', 'upload')->middleware('throttle:10,1')->name('facilities.payment.upload');
    Route::get('/resources/payment/{token}/soa', 'soa')->middleware('throttle:30,1')->name('facilities.payment.soa');
    Route::middleware(['auth', 'role:facility.payment-verifier|facility.admin'])->group(function () {
        Route::get('/resources/payment-reviews', 'index')->name('facilities.payments.index');
        Route::get('/resources/payment-reviews/{reservation}', 'detail')->withTrashed()->name('facilities.payments.review');
        Route::get('/resources/payment-reviews/{reservation}/soa', 'financeSoa')->withTrashed()->name('facilities.payments.soa');
        Route::post('/resources/payment-submissions/{submission}/review', 'review')->name('facilities.payments.decide');
        Route::get('/resources/payment-submissions/{submission}/files/{file}', 'file')->whereNumber('file')->name('facilities.payments.file');
    });
});
Route::post('/resources/manage/{token}', [\App\Http\Controllers\FacilityRequesterCancellationController::class, 'cancel'])
    ->middleware('throttle:10,1')->name('facilities.requester.cancel');
Route::get('/resources/manage/{token}/edit', [\App\Http\Controllers\FacilityRequesterRevisionController::class, 'edit'])
    ->middleware('throttle:30,1')->name('facilities.requester.edit');
Route::post('/resources/manage/{token}/edit', [\App\Http\Controllers\FacilityRequesterRevisionController::class, 'update'])
    ->middleware('throttle:10,1')->name('facilities.requester.update');

Route::get('/dev/facilities/billing-email/{scenario?}', \App\Http\Controllers\FacilityBillingPreviewController::class);
Route::get('/dev/facilities/revision-email', function () {
    abort_unless(app()->environment('local'), 404);
    $revision = \App\Models\FacilityRequesterRevision::whereIn('reservation_id',
        \App\Models\ResourceReservation::where('title', 'like', '[LOCAL TEST Dec1]%')->select('id'))
        ->latest('id')->firstOrFail();
    $booking = \App\Models\ResourceReservation::findOrFail($revision->reservation_id);
    return response((new \App\Mail\FacilityReservationRevised($booking, $revision))->to($booking->requester_email)->render())
        ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
});

/**App Launcher */
Route::get('/launcher', function () {
    return view('launcher');
});


/**Events */
Route::middleware(['auth'])->group(function () {

    // Staff list + shared detail (any authenticated user)
    Route::get('/events', fn() => view('events.index'))->name('events.index');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::get('/events/{event}/registrants', [EventController::class, 'registrants'])
        ->name('events.registrants');
    Route::get('/event-attachments/{attachment}', [EventController::class, 'attachment'])
        ->name('events.attachment');

    // PNC / HR management (Spatie-gated)
    Route::middleware('permission:events.manage')->group(function () {
        Route::view('/manage/events', 'events.manage.index')->name('events.manage');
        Route::get('/manage/events/{event}/registrants/csv', [EventController::class, 'registrantsCsv'])
            ->name('events.registrants.csv');
        Route::get('/manage/events/{event}/registrants/pdf', [EventController::class, 'registrantsPdf'])
            ->name('events.registrants.pdf');
    });
});


Route::middleware(['auth', 'role:access.admin'])
    ->prefix('admin/access')
    ->name('admin.access.')
    ->group(function () {

        Route::view('/permissions', 'admin.access.permissions')
            ->name('permissions.index');

        Route::view('/roles', 'admin.access.roles')
            ->name('roles.index');

        Route::view('/users', 'admin.access.users')
            ->name('users.index');
    });
