<?php

use App\Enums\CompetencyTrack;
use App\Http\Controllers\Admin\BeneficiaryCvFileDownloadController;
use App\Http\Controllers\Admin\BeneficiaryCvPdfController;
use App\Http\Controllers\Admin\BeneficiaryIdentityRevealController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\EmailVerificationNoticeController;
use App\Http\Controllers\Auth\EmailVerificationResendController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Auth\SignupVerificationController;
use App\Http\Controllers\CertificateDownloadController;
use App\Http\Controllers\Certificates\CertificateDesignerController;
use App\Http\Controllers\ExperienceHouses\ManageController as ExperienceHousesManageController;
use App\Http\Controllers\Gate\GateAttendanceController;
use App\Http\Controllers\NotificationPreferenceController;
use App\Http\Controllers\Portal\PortalAccountDeletionController;
use App\Http\Controllers\Portal\PortalAttendanceCheckInController;
use App\Http\Controllers\Portal\PortalAttendanceSessionController;
use App\Http\Controllers\Portal\PortalCandidatePoolConsentController;
use App\Http\Controllers\Portal\PortalCandidatePoolSettingsController;
use App\Http\Controllers\Portal\PortalCertificateController;
use App\Http\Controllers\Portal\PortalCertificateSurveyController;
use App\Http\Controllers\Portal\PortalCompetencyController;
use App\Http\Controllers\Portal\PortalCompetencyEmploymentConsentController;
use App\Http\Controllers\Portal\PortalCompetencyExportController;
use App\Http\Controllers\Portal\PortalCvDocumentController;
use App\Http\Controllers\Portal\PortalDashboardController;
use App\Http\Controllers\Portal\PortalEmailChangeController;
use App\Http\Controllers\Portal\PortalInboxController;
use App\Http\Controllers\Portal\PortalPasswordController;
use App\Http\Controllers\Portal\PortalPrivacyPolicyAcknowledgeController;
use App\Http\Controllers\Portal\PortalProfileCompleteController;
use App\Http\Controllers\Portal\PortalProfileController;
use App\Http\Controllers\Portal\PortalProgramController;
use App\Http\Controllers\Portal\PortalProgramDetailController;
use App\Http\Controllers\Portal\PortalSettingsController;
use App\Http\Controllers\Portal\PortalSupportController;
use App\Http\Controllers\Portal\PortalSupportWidgetController;
use App\Http\Controllers\Public\AttendanceDeskController;
use App\Http\Controllers\Public\AttendanceLinkScanController;
use App\Http\Controllers\Public\CertificateVerificationController;
use App\Http\Controllers\Public\ExperienceHouseRequestController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\ProgramSuccessStoryController;
use App\Http\Controllers\Public\PublicAttendanceController;
use App\Http\Controllers\Public\PublicCompetencyTracksController;
use App\Http\Controllers\Public\PublicGovernanceController;
use App\Http\Controllers\Public\PublicMediaController;
use App\Http\Controllers\Public\PublicNewsController;
use App\Http\Controllers\Public\PublicRegulationController;
use App\Http\Controllers\Public\PublicSurveyController;
use App\Http\Controllers\Public\PublicTrainingProgramController;
use App\Http\Controllers\Public\PublicVolunteerOpportunityController;
use App\Http\Controllers\Public\SupportTicketController;
use App\Http\Controllers\PublicPrivacyPolicyController;
use App\Http\Controllers\StaffAlerts\StaffAlertController;
use App\Http\Controllers\StaffUi\StaffBeneficiaryController;
use App\Http\Controllers\StaffUi\StaffDirectoryController;
use App\Http\Controllers\StaffUi\StaffInboxController;
use App\Http\Controllers\StaffUi\StaffProfileController;
use App\Http\Controllers\StaffUi\StaffProgramAttendanceController;
use App\Http\Controllers\StaffUi\StaffProgramBroadcastController;
use App\Http\Controllers\StaffUi\StaffProgramCertificateController;
use App\Http\Controllers\StaffUi\StaffProgramController;
use App\Http\Controllers\StaffUi\StaffProgramLifecycleController;
use App\Http\Controllers\StaffUi\StaffProgramPageController;
use App\Http\Controllers\StaffUi\StaffProgramRegistrationController;
use App\Http\Controllers\StaffUi\StaffProgramStoryController;
use App\Http\Controllers\StaffUi\StaffProgramSurveyController;
use App\Http\Controllers\StaffUi\StaffProgramWizardController;
use App\Http\Controllers\StaffUi\StaffUiDemoController;
use App\Http\Controllers\StaffUi\StaffVolunteerOpportunityController;
use App\Http\Middleware\EnsureExperienceHouseManager;
use App\Services\StaffUi\StaffProgramSettings;
use App\Support\StaffUi\StaffUiModule;
use Illuminate\Support\Facades\Route;

// ─── Authentication ───────────────────────────────────────────────────────────

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login');
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/verify', [SignupVerificationController::class, 'show'])->name('register.verify.show');
    Route::post('/register/verify', [SignupVerificationController::class, 'verify'])
        ->middleware('throttle:signup-verify')
        ->name('register.verify');
    Route::post('/register/verify/resend', [SignupVerificationController::class, 'resend'])
        ->middleware('throttle:signup-resend')
        ->name('register.verify.resend');

    // Password Reset
    Route::get('/forgot-password', [ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->name('password.email')->middleware('throttle:forgot-password');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'show'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('password.store');
});

Route::post('/logout', LogoutController::class)->middleware('auth')->name('logout');

// Email Verification
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', EmailVerificationNoticeController::class)->name('verification.notice');
    Route::post('/email/verify', EmailVerificationController::class)
        ->middleware('throttle:6,1')
        ->name('verification.verify');
    Route::post('/email/verification-notification', EmailVerificationResendController::class)
        ->middleware('throttle:3,1')
        ->name('verification.send');
});

Route::middleware(['auth', 'otp.verified', 'operational'])->group(function () {
    Route::get('/certificates/{certificate}/download', CertificateDownloadController::class)
        ->name('certificates.download');

    Route::middleware('staff-ui.maintenance:'.StaffUiModule::USERS)
        ->group(function () {
            Route::get('/admin/beneficiaries/{user}/cv-pdf', BeneficiaryCvPdfController::class)
                ->name('admin.beneficiaries.cv-pdf');

            Route::get('/admin/beneficiaries/{user}/cv/download', BeneficiaryCvFileDownloadController::class)
                ->name('admin.beneficiaries.cv-file.download');

            Route::post('/admin/beneficiaries/{user}/identity/reveal', BeneficiaryIdentityRevealController::class)
                ->middleware('throttle:10,1')
                ->name('admin.beneficiaries.identity.reveal');
        });

    // تفضيل إشعارات البريد (النافذة المنبثقة لمرة واحدة) — متاح لكل المستخدمين التشغيليين.
    Route::post('/notification-prefs/ack', [NotificationPreferenceController::class, 'acknowledge'])
        ->name('notification-prefs.ack');
});

Route::middleware(['auth', 'otp.verified', 'operational'])
    ->prefix('staff-alerts')
    ->name('staff-alerts.')
    ->group(function () {
        Route::get('/{alert}', [StaffAlertController::class, 'open'])->whereNumber('alert')->name('open');
        Route::post('/read-all', [StaffAlertController::class, 'readAll'])->name('read-all');
        Route::post('/{alert}/dismiss', [StaffAlertController::class, 'dismiss'])->whereNumber('alert')->name('dismiss');
    });

Route::middleware(['auth', 'otp.verified', 'operational'])
    ->prefix('admin-tools/programs/{program}')
    ->name('certificate-designer.')
    ->group(function () {
        Route::get('/certificate', [CertificateDesignerController::class, 'edit'])->name('edit');
        Route::post('/certificate', [CertificateDesignerController::class, 'update'])->name('update');
        Route::post('/certificate/background', [CertificateDesignerController::class, 'background'])->name('background');
        Route::post('/certificate/logo', [CertificateDesignerController::class, 'storeLogo'])->name('logo');
        Route::delete('/certificate/logo', [CertificateDesignerController::class, 'removeLogo'])->name('logo.remove');
        Route::get('/certificate/preview', [CertificateDesignerController::class, 'preview'])->name('preview');
        Route::get('/certificate/preview-page', [CertificateDesignerController::class, 'previewPage'])->name('preview-page');
    });

Route::middleware(['auth', 'otp.verified', 'operational', 'staff-ui.preview:'.StaffUiModule::USERS, 'staff-ui.maintenance:'.StaffUiModule::USERS])
    ->prefix('staff-ui')
    ->name('staff-ui.')
    ->group(function () {
        Route::get('/users', [StaffBeneficiaryController::class, 'index'])->name('users.index');
        Route::post('/users/export', [StaffBeneficiaryController::class, 'export'])->name('users.export');
        Route::get('/users/exports/{token}', [StaffBeneficiaryController::class, 'downloadExport'])
            ->middleware('signed')
            ->name('users.export.download');
        Route::get('/users/staff', [StaffDirectoryController::class, 'index'])->name('users.staff.index');
        Route::post('/users/staff', [StaffDirectoryController::class, 'store'])->name('users.staff.store');
        Route::get('/users/staff/{user}', [StaffDirectoryController::class, 'show'])->name('users.staff.show');
        Route::post('/users/staff/{user}', [StaffDirectoryController::class, 'update'])->name('users.staff.update');
        Route::post('/users/staff/{user}/role', [StaffDirectoryController::class, 'updateRole'])->name('users.staff.role');
        Route::post('/users/staff/{user}/activation', [StaffDirectoryController::class, 'activation'])->name('users.staff.activation');
        Route::post('/users/staff/{user}/invitation', [StaffDirectoryController::class, 'invitation'])->name('users.staff.invitation');
        Route::post('/users/staff/{user}/password-reset', [StaffDirectoryController::class, 'sendPasswordReset'])->name('users.staff.password-reset');
        Route::get('/users/{user}', [StaffBeneficiaryController::class, 'show'])->name('users.show');
        Route::post('/users/{user}', [StaffBeneficiaryController::class, 'update'])->name('users.update');
        Route::post('/users/{user}/identity', [StaffBeneficiaryController::class, 'updateIdentity'])->name('users.identity.update');
        Route::post('/users/{user}/activation', [StaffBeneficiaryController::class, 'activation'])->name('users.activation');
        Route::post('/users/{user}/notes', [StaffBeneficiaryController::class, 'storeNote'])->name('users.notes.store');
    });

Route::middleware(['auth', 'otp.verified', 'operational', 'staff-ui.preview:'.StaffUiModule::VOLUNTEERING, 'staff-ui.maintenance:'.StaffUiModule::VOLUNTEERING])
    ->prefix('staff-ui')
    ->name('staff-ui.')
    ->group(function () {
        Route::get('/volunteering', [StaffVolunteerOpportunityController::class, 'index'])->name('volunteering.index');
        Route::get('/volunteering/create', [StaffVolunteerOpportunityController::class, 'create'])->name('volunteering.create');
        Route::post('/volunteering', [StaffVolunteerOpportunityController::class, 'store'])->name('volunteering.store');
        Route::get('/volunteering/{opportunity}', [StaffVolunteerOpportunityController::class, 'edit'])->whereNumber('opportunity')->name('volunteering.edit');
        Route::post('/volunteering/{opportunity}', [StaffVolunteerOpportunityController::class, 'update'])->whereNumber('opportunity')->name('volunteering.update');
        Route::post('/volunteering/{opportunity}/status', [StaffVolunteerOpportunityController::class, 'status'])->whereNumber('opportunity')->name('volunteering.status');
        Route::post('/volunteering/{opportunity}/delete', [StaffVolunteerOpportunityController::class, 'destroy'])->whereNumber('opportunity')->name('volunteering.delete');
    });

Route::middleware(['auth', 'otp.verified', 'operational', 'staff-ui.preview:'.StaffUiModule::TRAINING, 'staff-ui.maintenance:'.StaffUiModule::TRAINING])
    ->prefix('staff-ui')
    ->name('staff-ui.')
    ->group(function () {
        Route::get('/programs/create', [StaffProgramWizardController::class, 'create'])->name('programs.create');
        Route::post('/programs/create', [StaffProgramWizardController::class, 'storeNew'])->name('programs.wizard.store-new');
        Route::get('/programs/{program}/wizard/{step}', [StaffProgramWizardController::class, 'show'])->whereNumber('step')->name('programs.wizard');
        Route::post('/programs/{program}/wizard/{step}', [StaffProgramWizardController::class, 'store'])->whereNumber('step')->name('programs.wizard.store');
        Route::post('/programs/{program}/wizard-preview-mail', [StaffProgramWizardController::class, 'previewMail'])->name('programs.wizard.preview-mail');
        Route::post('/programs/{program}/wizard-acceptance-preview', [StaffProgramWizardController::class, 'acceptancePreview'])->name('programs.wizard.acceptance-preview');
        Route::get('/programs/{program}/preview', [StaffProgramWizardController::class, 'preview'])->name('programs.wizard.preview');
        Route::get('/programs', [StaffProgramController::class, 'index'])->name('programs.index');
        Route::post('/programs/trash/{program}/restore', [StaffProgramLifecycleController::class, 'restore'])->whereNumber('program')->name('programs.restore');
        Route::post('/programs/{program}/copy', [StaffProgramLifecycleController::class, 'copy'])->name('programs.copy');
        Route::post('/programs/{program}/delete', [StaffProgramLifecycleController::class, 'destroy'])->name('programs.delete');
        Route::get('/programs/{program}', [StaffProgramPageController::class, 'show'])->name('programs.show');
        Route::get('/programs/{program}/{tab}', [StaffProgramPageController::class, 'show'])
            ->whereIn('tab', array_keys(StaffProgramPageController::TABS))
            ->name('programs.tab');
        Route::post('/programs/{program}/settings/{section}', [StaffProgramPageController::class, 'updateSettings'])
            ->whereIn('section', array_keys(StaffProgramSettings::SECTIONS))
            ->name('programs.settings.update');
        Route::post('/programs/{program}/status', [StaffProgramPageController::class, 'updateStatus'])->name('programs.status');
        Route::post('/programs/{program}/broadcasts', [StaffProgramBroadcastController::class, 'store'])->name('programs.broadcasts.store');
        Route::post('/programs/{program}/broadcasts/preview', [StaffProgramBroadcastController::class, 'preview'])->name('programs.broadcasts.preview');
        Route::post('/programs/{program}/broadcasts/{broadcast}', [StaffProgramBroadcastController::class, 'update'])->whereNumber('broadcast')->name('programs.broadcasts.update');
        Route::post('/programs/{program}/broadcasts/{broadcast}/action', [StaffProgramBroadcastController::class, 'action'])->whereNumber('broadcast')->name('programs.broadcasts.action');
        Route::post('/programs/{program}/surveys', [StaffProgramSurveyController::class, 'provision'])->name('programs.surveys.provision');
        Route::post('/programs/{program}/surveys/{survey}', [StaffProgramSurveyController::class, 'update'])->name('programs.surveys.update');
        Route::post('/programs/{program}/surveys/{survey}/window', [StaffProgramSurveyController::class, 'window'])->name('programs.surveys.window');
        Route::get('/programs/{program}/surveys/{survey}/export', [StaffProgramSurveyController::class, 'export'])->name('programs.surveys.export');
        Route::post('/programs/{program}/certificates/issue', [StaffProgramCertificateController::class, 'issue'])->name('programs.certificates.issue');
        Route::post('/programs/{program}/certificates/export', [StaffProgramCertificateController::class, 'export'])->name('programs.certificates.export');
        Route::post('/programs/{program}/stories/{story}/review', [StaffProgramStoryController::class, 'review'])->whereNumber('story')->name('programs.stories.review');
        Route::post('/programs/{program}/attendance', [StaffProgramAttendanceController::class, 'store'])->name('programs.attendance.store');
        Route::post('/programs/{program}/attendance/{link}', [StaffProgramAttendanceController::class, 'update'])->name('programs.attendance.update');
        Route::post('/programs/{program}/attendance/{link}/action', [StaffProgramAttendanceController::class, 'action'])->name('programs.attendance.action');
        Route::post('/programs/{program}/attendance/{link}/manual/{registration}', [StaffProgramAttendanceController::class, 'manual'])->name('programs.attendance.manual');
        Route::post('/programs/{program}/registrations/bulk', [StaffProgramRegistrationController::class, 'bulk'])->name('programs.registrations.bulk');
        Route::get('/programs/{program}/registrations/export', [StaffProgramRegistrationController::class, 'exportAll'])->name('programs.registrations.export');
        Route::get('/programs/{program}/registrations/email-preview', [StaffProgramRegistrationController::class, 'preview'])->name('programs.registrations.preview');
        Route::post('/programs/{program}/registrations/window', [StaffProgramRegistrationController::class, 'window'])->name('programs.registrations.window');
        Route::post('/programs/{program}/registrations/{registration}/approve', [StaffProgramRegistrationController::class, 'approve'])->name('programs.registrations.approve');
        Route::post('/programs/{program}/registrations/{registration}/reject', [StaffProgramRegistrationController::class, 'reject'])->name('programs.registrations.reject');
        Route::post('/programs/{program}/settings-preview-mail', [StaffProgramPageController::class, 'previewMail'])->name('programs.settings.preview-mail');
        Route::post('/programs/{program}/settings-acceptance-preview', [StaffProgramPageController::class, 'acceptancePreview'])->name('programs.settings.acceptance-preview');
    });

Route::middleware(['auth', 'otp.verified', 'operational', 'staff-ui.preview:'.StaffUiModule::SHELL, 'staff-ui.maintenance:'.StaffUiModule::SHELL])
    ->prefix('staff-ui')
    ->name('staff-ui.')
    ->group(function () {
        Route::get('/demo', StaffUiDemoController::class)->name('demo');

        Route::get('/profile', [StaffProfileController::class, 'show'])->name('profile');
        Route::post('/profile', [StaffProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/email', [StaffProfileController::class, 'requestEmailChange'])->name('profile.email');
        Route::post('/profile/email/verify', [StaffProfileController::class, 'verifyEmailChange'])->name('profile.email.verify');
        Route::post('/profile/email/resend', [StaffProfileController::class, 'resendEmailChange'])->name('profile.email.resend');
        Route::post('/profile/email/cancel', [StaffProfileController::class, 'cancelEmailChange'])->name('profile.email.cancel');
        Route::post('/profile/password', [StaffProfileController::class, 'changePassword'])->name('profile.password');

        Route::post('/notifications/read-all', [StaffInboxController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [StaffInboxController::class, 'markRead'])->name('notifications.read');
    });

// ─── Public website ───────────────────────────────────────────────────────────

Route::get('/', HomeController::class)->name('home');

Route::post('/support-tickets', [SupportTicketController::class, 'store'])
    ->middleware('throttle:support-ticket')
    ->name('public.support-tickets.store');

// Certificate verification (public, no auth required)
Route::get('/certificates/verify/{code}', CertificateVerificationController::class)
    ->middleware('throttle:certificate-verify')
    ->name('certificates.verify');

// ─── Gate QR / prep-officer attendance ───────────────────────────────────────

Route::prefix('gate/{program:slug}')->name('gate.')->group(function () {
    Route::get('/', [GateAttendanceController::class, 'login'])->name('login');

    Route::get('/access/{token}', [GateAttendanceController::class, 'access'])
        ->middleware('throttle:20,1')
        ->where('token', '[A-Fa-f0-9]{64}')
        ->name('access');

    Route::middleware('gate.attendance')->group(function () {
        Route::get('/portal', [GateAttendanceController::class, 'portal'])->name('portal');
        Route::get('/scan', [GateAttendanceController::class, 'scan'])->name('scan');
        Route::post('/scan', [GateAttendanceController::class, 'mark'])
            ->middleware('throttle:60,1')
            ->name('scan.store');
        Route::post('/registrations/{registration}/attendance', [GateAttendanceController::class, 'toggleAttendance'])
            ->middleware('throttle:60,1')
            ->name('attendance.toggle');
        Route::get('/live-session', [GateAttendanceController::class, 'liveSessionStatus'])
            ->middleware('throttle:120,1')
            ->name('live-session.status');
        Route::post('/live-session/start', [GateAttendanceController::class, 'startLiveSession'])
            ->middleware('throttle:30,1')
            ->name('live-session.start');
        Route::post('/live-session/end', [GateAttendanceController::class, 'endLiveSession'])
            ->middleware('throttle:30,1')
            ->name('live-session.end');
        Route::post('/logout', [GateAttendanceController::class, 'logout'])->name('logout');
    });
});

// QR attendance day: the prep officer's scan page. Named under gate.* so the camera is allowed.
Route::get('/q/{token}', [AttendanceLinkScanController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->name('gate.link-scan.show');
Route::post('/q/{token}', [AttendanceLinkScanController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->middleware('throttle:120,1')
    ->name('gate.link-scan.store');

Route::get('/a/{token}', [AttendanceDeskController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->name('public.attendance.desk');

Route::get('/h/{token}', [PublicAttendanceController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->name('public.attendance.show');
Route::post('/h/{token}/identify', [PublicAttendanceController::class, 'identify'])
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->middleware(['throttle:attendance-public-ip', 'throttle:attendance-public-identity'])
    ->name('public.attendance.identify');
Route::post('/h/{token}/confirm', [PublicAttendanceController::class, 'confirm'])
    ->where('token', '[A-Za-z0-9]{32,80}')
    ->middleware('throttle:attendance-public-ip')
    ->name('public.attendance.confirm');

// مشروع بيوت الخبرة — نموذج طلبات الجمعيات (غير مدرج في القوائم، يُوصل إليه برابط مباشر)
Route::prefix('experience-houses')->name('public.experience-houses.')->group(function () {
    Route::get('/', [ExperienceHouseRequestController::class, 'cover'])->name('cover');
    Route::get('/request', [ExperienceHouseRequestController::class, 'create'])->name('create');
    Route::post('/', [ExperienceHouseRequestController::class, 'store'])
        ->middleware('throttle:6,10')
        ->name('store');
    Route::get('/done', [ExperienceHouseRequestController::class, 'done'])->name('done');
});

// الواجهة المبسطة لفريق بيوت الخبرة — دخول برابط يُرسل للبريد
Route::prefix('experience-houses/manage')->name('experience-houses.manage.')->group(function () {
    Route::get('/login', [ExperienceHousesManageController::class, 'loginForm'])->name('login');
    Route::post('/login', [ExperienceHousesManageController::class, 'login'])->middleware('throttle:10,10')->name('login.attempt');
    Route::get('/password', [ExperienceHousesManageController::class, 'forgotForm'])->name('forgot');
    Route::post('/password', [ExperienceHousesManageController::class, 'sendLoginLink'])->middleware('throttle:5,10')->name('login.send');
    Route::get('/auth/{token}', [ExperienceHousesManageController::class, 'authenticate'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:20,10')
        ->name('auth');
    Route::post('/auth/{token}', [ExperienceHousesManageController::class, 'setPassword'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware('throttle:20,10')
        ->name('auth.password');
    Route::post('/logout', [ExperienceHousesManageController::class, 'logout'])->name('logout');

    Route::middleware(EnsureExperienceHouseManager::class)->group(function () {
        Route::get('/', [ExperienceHousesManageController::class, 'index'])->name('index');
        Route::get('/requests/{experienceRequest}', [ExperienceHousesManageController::class, 'show'])->name('show');
        Route::post('/requests/{experienceRequest}/status', [ExperienceHousesManageController::class, 'updateStatus'])->name('status');
        Route::post('/requests/{experienceRequest}/note', [ExperienceHousesManageController::class, 'saveNote'])->name('note');
        Route::get('/requests/{experienceRequest}/attachment', [ExperienceHousesManageController::class, 'attachment'])->name('attachment');
        Route::get('/team', [ExperienceHousesManageController::class, 'team'])->name('team');
        Route::post('/team', [ExperienceHousesManageController::class, 'invite'])->middleware('throttle:20,10')->name('team.invite');
        Route::post('/team/{member}/resend', [ExperienceHousesManageController::class, 'resend'])->middleware('throttle:10,10')->name('team.resend');
        Route::post('/team/{member}/remove', [ExperienceHousesManageController::class, 'remove'])->name('team.remove');
    });
});

Route::get('/s/{publicToken}', [PublicSurveyController::class, 'show'])
    ->where('publicToken', '[A-Za-z0-9]{32,80}')
    ->name('public.surveys.show');
Route::post('/s/{publicToken}/identify', [PublicSurveyController::class, 'identify'])
    ->where('publicToken', '[A-Za-z0-9]{32,80}')
    ->middleware(['throttle:survey-public-ip', 'throttle:survey-public-identity'])
    ->name('public.surveys.identify');
Route::post('/s/{publicToken}/confirm', [PublicSurveyController::class, 'confirm'])
    ->where('publicToken', '[A-Za-z0-9]{32,80}')
    ->name('public.surveys.confirm');
Route::post('/s/{publicToken}', [PublicSurveyController::class, 'submit'])
    ->where('publicToken', '[A-Za-z0-9]{32,80}')
    ->name('public.surveys.submit');

// Learning paths were removed; old links land on the programs catalog.
Route::redirect('/paths', '/programs', 301);
Route::get('/paths/{any}', fn () => redirect('/programs', 301))->where('any', '.*');

Route::get('/tracks', PublicCompetencyTracksController::class)->name('public.tracks.index');

Route::prefix('programs')->name('public.programs.')->group(function () {
    Route::get('/', [PublicTrainingProgramController::class, 'index'])->name('index');
    Route::get('/{track}', [PublicTrainingProgramController::class, 'track'])
        ->whereIn('track', array_column(CompetencyTrack::cases(), 'value'))
        ->name('track');
    Route::get('/{trainingProgram:slug}', [PublicTrainingProgramController::class, 'show'])->name('show');
    Route::post('/{trainingProgram:slug}/register', [PublicTrainingProgramController::class, 'register'])->middleware('auth')->name('register');
    Route::get('/{trainingProgram:slug}/registered/{registration}', [PublicTrainingProgramController::class, 'registered'])
        ->middleware('auth')
        ->name('registered');
    // The link staff send to beneficiaries; visitors see a sign-in prompt, only beneficiaries can write.
    Route::get('/{trainingProgram:slug}/success-story', [ProgramSuccessStoryController::class, 'show'])
        ->middleware(['otp.verified', 'operational'])
        ->name('story');
    Route::post('/{trainingProgram:slug}/success-story', [ProgramSuccessStoryController::class, 'store'])
        ->middleware(['auth', 'otp.verified', 'operational', 'throttle:10,1'])
        ->name('story.store');
});

Route::prefix('volunteering')->name('public.volunteering.')->group(function () {
    Route::get('/', [PublicVolunteerOpportunityController::class, 'index'])->name('index');
    Route::get('/{volunteerOpportunity:slug}', [PublicVolunteerOpportunityController::class, 'show'])->name('show');
});

Route::prefix('news')->name('public.news.')->group(function () {
    Route::get('/', [PublicNewsController::class, 'index'])->name('index');
    Route::get('/{news:slug}', [PublicNewsController::class, 'show'])->name('show');
});

Route::get('/regulations', PublicRegulationController::class)->name('public.regulations.index');

Route::get('/governance', PublicGovernanceController::class)->name('public.governance.index');

Route::get('/media', PublicMediaController::class)->name('public.media.index');

Route::get('/privacy', [PublicPrivacyPolicyController::class, 'current'])->name('public.privacy');
Route::get('/privacy/versions/{version}', [PublicPrivacyPolicyController::class, 'version'])->name('public.privacy.version');
Route::view('/terms', 'public.terms')->name('public.terms');

// ─── Beneficiary Portal ───────────────────────────────────────────────────────

Route::middleware(['auth', 'otp.verified', 'operational', 'beneficiary', 'privacy.acknowledged'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function () {

        Route::get('/', PortalDashboardController::class)->name('dashboard');

        Route::get('/notifications', [PortalInboxController::class, 'index'])->name('notifications');
        Route::get('/notifications/settings', [PortalInboxController::class, 'settings'])->name('notifications.settings');
        Route::patch('/notifications/settings', [PortalInboxController::class, 'updateSettings'])->name('notifications.settings.update');
        Route::post('/notifications/read-all', [PortalInboxController::class, 'markAllRead'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [PortalInboxController::class, 'markRead'])
            ->name('notifications.read');
        Route::post('/notifications/{notification}/registration-action', [PortalInboxController::class, 'registrationAction'])
            ->name('notifications.registration-action');
        Route::get('/paths/{any?}', fn () => redirect()->route('portal.programs'))->where('any', '.*');
        Route::get('/programs', PortalProgramController::class)->name('programs');
        Route::get('/programs/{trainingProgram}', PortalProgramDetailController::class)->name('programs.show');
        Route::post('/programs/{trainingProgram}/attendance/check-in', [PortalAttendanceCheckInController::class, 'checkInProgram'])
            ->name('programs.attendance.check-in');
        Route::get('/programs/{trainingProgram}/attendance/session', [PortalAttendanceSessionController::class, 'program'])
            ->name('programs.attendance.session');
        Route::get('/certificates', PortalCertificateController::class)->name('certificates');
        Route::post('/certificates/{certificate}/surveys', PortalCertificateSurveyController::class)
            ->middleware('throttle:30,1')
            ->name('certificates.surveys');

        Route::get('/support', [PortalSupportController::class, 'index'])->name('support.index');
        Route::get('/support/create', [PortalSupportController::class, 'create'])->name('support.create');
        Route::post('/support', [PortalSupportController::class, 'store'])
            ->middleware('throttle:support-ticket')
            ->name('support.store');
        Route::get('/support/unread-count', [PortalSupportController::class, 'unreadCount'])
            ->middleware('throttle:60,1')
            ->name('support.unread-count');
        Route::get('/support/widget/state', [PortalSupportWidgetController::class, 'state'])
            ->middleware('throttle:60,1')
            ->name('support.widget.state');
        Route::post('/support/widget', [PortalSupportWidgetController::class, 'store'])
            ->middleware('throttle:support-ticket')
            ->name('support.widget.store');
        Route::get('/support/widget/{supportTicket}', [PortalSupportWidgetController::class, 'show'])
            ->middleware('throttle:60,1')
            ->name('support.widget.show');
        Route::post('/support/widget/{supportTicket}/reply', [PortalSupportWidgetController::class, 'reply'])
            ->middleware('throttle:support-reply')
            ->name('support.widget.reply');
        Route::get('/support/{supportTicket}', [PortalSupportController::class, 'show'])->name('support.show');
        Route::post('/support/{supportTicket}/reply', [PortalSupportController::class, 'reply'])
            ->middleware('throttle:support-reply')
            ->name('support.reply');

        Route::get('/profile', [PortalProfileController::class, 'show'])->name('profile');
        Route::patch('/profile', [PortalProfileController::class, 'update'])->name('profile.update');
        Route::get('/profile/complete', [PortalProfileCompleteController::class, 'show'])->name('profile.complete');
        Route::post('/profile/complete', [PortalProfileCompleteController::class, 'store'])->name('profile.complete.store');

        Route::get('/settings', [PortalSettingsController::class, 'index'])->name('settings');
        Route::get('/settings/account', [PortalSettingsController::class, 'account'])->name('settings.account');
        Route::get('/settings/profile', [PortalSettingsController::class, 'profile'])->name('settings.profile');
        Route::get('/settings/legal', [PortalSettingsController::class, 'legal'])->name('settings.legal');
        Route::get('/settings/password', [PortalPasswordController::class, 'show'])->name('settings.password');
        Route::patch('/settings/password', [PortalPasswordController::class, 'update'])->name('settings.password.update');
        Route::post('/settings/email/change', [PortalEmailChangeController::class, 'start'])
            ->middleware('throttle:email-change-send')
            ->name('settings.email.change');
        Route::post('/settings/email/change/resend', [PortalEmailChangeController::class, 'resend'])
            ->middleware('throttle:email-change-resend')
            ->name('settings.email.change.resend');
        Route::post('/settings/email/change/verify', [PortalEmailChangeController::class, 'verify'])
            ->middleware('throttle:email-change-verify')
            ->name('settings.email.change.verify');
        Route::post('/settings/email/change/cancel', [PortalEmailChangeController::class, 'cancel'])
            ->name('settings.email.change.cancel');

        Route::get('/privacy-policy/acknowledge', [PortalPrivacyPolicyAcknowledgeController::class, 'show'])
            ->name('privacy-policy.acknowledge')
            ->withoutMiddleware('privacy.acknowledged');
        Route::post('/privacy-policy/acknowledge', [PortalPrivacyPolicyAcknowledgeController::class, 'store'])
            ->name('privacy-policy.acknowledge.store')
            ->withoutMiddleware('privacy.acknowledged');

        Route::get('/competency', [PortalCompetencyController::class, 'show'])->name('competency');
        Route::patch('/competency', [PortalCompetencyController::class, 'update'])->name('competency.update');
        Route::post('/competency/employment-consent', [PortalCompetencyEmploymentConsentController::class, 'update'])
            ->name('competency.employment-consent');
        Route::get('/competency/export-pdf', PortalCompetencyExportController::class)->name('competency.export-pdf');

        Route::post('/competency/cv', [PortalCvDocumentController::class, 'store'])->name('competency.cv.store');
        Route::get('/competency/cv/download', [PortalCvDocumentController::class, 'download'])->name('competency.cv.download');
        Route::delete('/competency/cv', [PortalCvDocumentController::class, 'destroy'])->name('competency.cv.destroy');

        Route::post('/candidate-pool/prompted', [PortalCandidatePoolConsentController::class, 'prompted'])
            ->name('candidate-pool.prompted');
        Route::post('/candidate-pool/grant', [PortalCandidatePoolConsentController::class, 'grant'])
            ->name('candidate-pool.grant');
        Route::post('/candidate-pool/decline', [PortalCandidatePoolConsentController::class, 'decline'])
            ->name('candidate-pool.decline');
        Route::get('/candidate-pool/settings', [PortalCandidatePoolSettingsController::class, 'show'])
            ->name('candidate-pool.settings');
        Route::post('/candidate-pool/settings/grant', [PortalCandidatePoolSettingsController::class, 'grant'])
            ->name('candidate-pool.settings.grant');
        Route::post('/candidate-pool/settings/withdraw', [PortalCandidatePoolSettingsController::class, 'withdraw'])
            ->name('candidate-pool.settings.withdraw');

        Route::post('/account-deletion', [PortalAccountDeletionController::class, 'store'])
            ->name('account-deletion.store');

    });

require __DIR__.'/local-screenshot.php';
