<?php

use App\Http\Controllers\Account;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Accounts;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Admin\SchoolController as AdminSchoolController;
use App\Http\Controllers\Admin\SchoolDomainController as AdminSchoolDomainController;
use App\Http\Controllers\Admissions;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\Assistant;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\Campus;
use App\Http\Controllers\Cbt;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\Fees;
use App\Http\Controllers\GuardianController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\Insights;
use App\Http\Controllers\Inventory;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\Payroll;
use App\Http\Controllers\Portal;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Results;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SchoolAssetController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Session;
use App\Http\Controllers\Setup;
use App\Http\Controllers\Staff as StaffArea;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentPhotoController;
use App\Http\Controllers\Study;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\Transport;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WhatsAppController;
use App\Http\Middleware\RecordPlatformAction;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Support\Facades\Route;

/*
| Figuraid back office: admin.{platform domain}. Registered first so the
| domain-specific routes win over the host-agnostic school routes below.
*/
Route::domain(config('figureedu.admin_subdomain').'.'.config('figureedu.domain'))
    ->middleware(['auth', 'platform', RecordPlatformAction::class])
    ->name('admin.')
    ->group(function () {
        Route::redirect('/', '/schools')->name('home');
        Route::get('/schools', [AdminSchoolController::class, 'index'])->name('schools.index');
        Route::get('/schools/create', [AdminSchoolController::class, 'create'])->name('schools.create');
        Route::post('/schools', [AdminSchoolController::class, 'store'])->name('schools.store');
        Route::get('/schools/{school}', [AdminSchoolController::class, 'show'])->name('schools.show');
        Route::get('/schools/{school}/edit', [AdminSchoolController::class, 'edit'])->name('schools.edit');
        Route::put('/schools/{school}', [AdminSchoolController::class, 'update'])->name('schools.update');
        Route::post('/schools/{school}/support-access', [Admin\SupportAccessController::class, 'store'])->middleware('throttle:10,1')->name('schools.support-access');
        Route::post('/schools/{school}/link-owner', [AdminSchoolController::class, 'linkOwner'])->name('schools.link-owner');
        Route::post('/schools/{school}/domains', [AdminSchoolDomainController::class, 'store'])->name('schools.domains.store');
        Route::delete('/schools/{school}/domains/{domain}', [AdminSchoolDomainController::class, 'destroy'])
            ->scopeBindings()->name('schools.domains.destroy');

        // Milestone 6: support, visits, billing and tours
        Route::get('/support', [Admin\SupportController::class, 'index'])->name('support.index');
        Route::get('/support/{ticket}', [Admin\SupportController::class, 'show'])->name('support.show');
        Route::post('/support/{ticket}/reply', [Admin\SupportController::class, 'reply'])->name('support.reply');
        Route::get('/support/{ticket}/files/{message}', [Admin\SupportController::class, 'attachment'])->whereNumber('message')->name('support.attachment');
        Route::get('/visits', [Admin\SupportController::class, 'visits'])->name('visits.index');
        Route::post('/visits', [Admin\SupportController::class, 'storeVisit'])->name('visits.store');
        Route::get('/billing', [Admin\BillingController::class, 'index'])->name('billing.index');
        Route::post('/billing/generate', [Admin\BillingController::class, 'generate'])->name('billing.generate');
        Route::post('/billing/{invoice}/paid', [Admin\BillingController::class, 'markPaid'])->name('billing.paid');
        Route::post('/billing/{invoice}/void', [Admin\BillingController::class, 'void'])->name('billing.void');
        Route::get('/tours', [Admin\TourController::class, 'index'])->name('tours.index');
        // Milestone 7: per-school health view
        Route::get('/health', [Admin\HealthController::class, 'index'])->name('health.index');
        Route::get('/tours/{tour}/edit', [Admin\TourController::class, 'edit'])->name('tours.edit');
        Route::put('/tours/{tour}', [Admin\TourController::class, 'update'])->name('tours.update');
        // Milestone 10: back office completeness
        Route::get('/catalogue', [Admin\CatalogueController::class, 'edit'])->name('catalogue.edit');
        Route::put('/catalogue', [Admin\CatalogueController::class, 'update'])->name('catalogue.update');
        Route::get('/usage', [Admin\UsageController::class, 'index'])->name('usage.index');
        Route::get('/contracts', [Admin\ContractController::class, 'index'])->name('contracts.index');
        Route::post('/schools/{school}/contracts', [Admin\ContractController::class, 'store'])->name('contracts.store');
        Route::get('/schools/{school}/contracts/{contract}', [Admin\ContractController::class, 'download'])->scopeBindings()->name('contracts.download');
        Route::delete('/schools/{school}/contracts/{contract}', [Admin\ContractController::class, 'destroy'])->scopeBindings()->name('contracts.destroy');
        Route::get('/audit', [Admin\AuditController::class, 'index'])->name('audit.index');
    });

/*
| Public platform site (bare domain) and school home.
*/
Route::get('/', function (CurrentSchool $current) {
    if ($current->check()) {
        return redirect()->route(auth()->check() ? 'dashboard' : 'login');
    }

    if ($current->isPlatform()) {
        return redirect()->route('admin.home');
    }

    return view('welcome');
})->name('home');

/*
| School area: {slug}.{platform domain} or the school's custom domain.
*/
// Milestone 4: Paystack webhook (platform-wide; the school is found from the payment) and public pay links.
Route::post('/webhooks/paystack', Fees\PaystackWebhookController::class)->middleware('throttle:120,1')->name('webhooks.paystack');
Route::middleware(['tenant', 'module:fees', 'throttle:30,1'])->group(function () {
    Route::get('/pay/callback', [Fees\PayController::class, 'callback'])->name('pay.callback');
    Route::get('/pay/{invoice}', [Fees\PayController::class, 'show'])->middleware('signed')->name('pay.show');
    Route::post('/pay/{invoice}', [Fees\PayController::class, 'start'])->middleware('signed')->name('pay.start');
});

// Milestone 10: public admission form and the applicant's tracking page (signed link, no login).
Route::middleware(['tenant', 'module:admissions', 'throttle:30,1,applicants'])->prefix('apply')->name('apply.')->group(function () {
    Route::get('/', [Admissions\ApplyController::class, 'create'])->name('create');
    Route::post('/', [Admissions\ApplyController::class, 'store'])->middleware('throttle:6,1,apply')->name('store');
    Route::get('/callback', [Admissions\ApplyController::class, 'callback'])->name('callback');
    Route::middleware('signed')->group(function () {
        Route::get('/{application}', [Admissions\ApplyController::class, 'status'])->name('status');
        Route::post('/{application}/pay', [Admissions\ApplyController::class, 'pay'])->name('pay');
        Route::post('/{application}/accept', [Admissions\ApplyController::class, 'accept'])->name('accept');
        Route::get('/{application}/offer-letter', [Admissions\ApplyController::class, 'offerLetter'])->name('offer');
    });
});

// Enquiries: prospective parents leave their details on the school's address.
Route::middleware(['tenant', 'module:enquiries', 'throttle:30,1,enquire'])->prefix('enquire')->name('enquire.')->group(function () {
    Route::get('/', [Admissions\EnquireController::class, 'create'])->name('create');
    Route::post('/', [Admissions\EnquireController::class, 'store'])->middleware('throttle:5,1,enquire-post')->name('store');
});

// Milestone 10: CBT, the student's side (admission number + PIN from the slip, no account).
Route::middleware(['tenant', 'module:cbt', 'throttle:240,1,cbt'])->prefix('cbt')->name('cbt.sit.')->group(function () {
    Route::get('/', [Cbt\SitController::class, 'login'])->name('login');
    Route::post('/', [Cbt\SitController::class, 'signIn'])->middleware('throttle:10,1,cbt-login')->name('sign-in');
    Route::get('/exam', [Cbt\SitController::class, 'exam'])->name('exam');
    Route::post('/start', [Cbt\SitController::class, 'start'])->name('start');
    Route::post('/answer', [Cbt\SitController::class, 'answer'])->name('answer');
    Route::post('/submit', [Cbt\SitController::class, 'submit'])->name('submit');
    Route::get('/done', [Cbt\SitController::class, 'done'])->name('done');
    Route::get('/practice', [Cbt\SitController::class, 'practice'])->name('practice');
    Route::post('/practice/{attempt}', [Cbt\SitController::class, 'openPractice'])->name('practice.open');
    Route::post('/sign-out', [Cbt\SitController::class, 'signOut'])->name('sign-out');

    // AI study helper (students): screened, limited, readable by the school.
    Route::middleware('module:study_helper')->group(function () {
        Route::get('/study', [Study\StudentStudyController::class, 'show'])->name('study');
        Route::post('/study', [Study\StudentStudyController::class, 'ask'])->middleware('throttle:12,1,study')->name('study.ask');
        Route::post('/study/language', [Study\StudentStudyController::class, 'language'])->name('study.language');
        Route::get('/study/{chat}', [Study\StudentStudyController::class, 'show'])->name('study.chat');
        Route::post('/study/{chat}', [Study\StudentStudyController::class, 'ask'])->middleware('throttle:12,1,study')->name('study.reply');
        Route::post('/study/{chat}/report', [Study\StudentStudyController::class, 'report'])->middleware('throttle:10,1')->name('study.report');
    });
});

// Milestone 7: WhatsApp Cloud API webhook (platform-wide; the school is found from the number).
Route::get('/webhooks/whatsapp', [Assistant\WhatsAppWebhookController::class, 'verify'])->middleware('throttle:30,1')->name('webhooks.whatsapp.verify');
Route::post('/webhooks/whatsapp', [Assistant\WhatsAppWebhookController::class, 'receive'])->middleware('throttle:600,1')->name('webhooks.whatsapp');
Route::get('/webhooks/whatsapp/s/{key}', [Assistant\WhatsAppWebhookController::class, 'verifySchool'])->middleware('throttle:30,1')->name('webhooks.whatsapp.school.verify');
Route::post('/webhooks/whatsapp/s/{key}', [Assistant\WhatsAppWebhookController::class, 'receiveSchool'])->middleware('throttle:600,1')->name('webhooks.whatsapp.school');

// Milestone 5: parent sign-in by phone code (school host, guests only).
Route::middleware(['tenant', 'guest', 'module:parent_portal'])->prefix('parent')->name('portal.')->group(function () {
    Route::get('/login', [Portal\ParentLoginController::class, 'create'])->name('login');
    Route::post('/login', [Portal\ParentLoginController::class, 'send'])->middleware('throttle:6,1')->name('login.send');
    Route::get('/verify', [Portal\ParentLoginController::class, 'verifyForm'])->name('verify');
    Route::post('/verify', [Portal\ParentLoginController::class, 'verify'])->middleware('throttle:10,1')->name('verify.check');
});

Route::get('/verify/{code}', Results\VerifyController::class)->middleware(['tenant', 'throttle:30,1'])->name('results.verify');
Route::get('/school-logo', [SchoolAssetController::class, 'logo'])->middleware('tenant')->name('school.logo');

// Multi-campus: arrival end of a campus hop (one-time token, signs in here).
Route::get('/support-access/enter/{token}', [Account\SupportVisitController::class, 'enter'])->middleware(['tenant', 'throttle:20,1'])->name('support-access.enter');
Route::post('/support-access/end', [Account\SupportVisitController::class, 'end'])->middleware(['tenant', 'auth'])->name('support-access.end');
Route::get('/campus/enter/{token}', [Campus\CampusController::class, 'enter'])->middleware(['tenant', 'throttle:20,1'])->name('campus.enter');

Route::middleware(['tenant', 'auth'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/group', [Campus\CampusController::class, 'dashboard'])->name('campus.dashboard');

    // AI study helper: safeguarding alerts, transcripts and settings.
    Route::get('/study/class', [Study\ClassQuestionsController::class, 'index'])->middleware('module:study_helper')->name('study.class');
    Route::middleware(['module:study_helper', 'can:safeguarding.review'])->prefix('safeguarding')->name('safeguarding.')->group(function () {
        Route::get('/', [Study\SafeguardingController::class, 'index'])->name('index');
        Route::put('/settings', [Study\SafeguardingController::class, 'settings'])->name('settings');
        Route::post('/ask-parents', [Study\SafeguardingController::class, 'askParents'])->middleware('throttle:5,1')->name('ask-parents');
        Route::get('/chats/{chat}', [Study\SafeguardingController::class, 'chat'])->name('chat');
        Route::delete('/answers/{studyAnswer}', [Study\SafeguardingController::class, 'forgetAnswer'])->name('answers.forget');
        Route::get('/{flag}', [Study\SafeguardingController::class, 'show'])->name('show');
        Route::post('/{flag}/review', [Study\SafeguardingController::class, 'review'])->name('review');
    });
    Route::post('/campuses/{campus}/switch', [Campus\CampusController::class, 'switch'])->middleware('throttle:20,1')->name('campus.switch');
    Route::get('/campuses/{campus}/arms', [Campus\CampusController::class, 'arms'])->name('campus.arms');
    Route::post('/students/{student}/transfer', [Campus\CampusController::class, 'transfer'])->middleware('module:students')->name('students.transfer');
    Route::get('/search', SearchController::class)->middleware('throttle:120,1,search')->name('search');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/reset-two-factor', [SecurityController::class, 'reset'])->name('users.reset-two-factor');

    Route::get('/audit-log', AuditLogController::class)->name('audit.index');

    // Milestone 2: setup wizard
    Route::middleware(['can:setup.manage', 'module:setup'])->prefix('setup')->name('setup.')->group(function () {
        Route::get('/', [Setup\SetupController::class, 'index'])->name('index');
        Route::post('/standard', [Setup\SetupController::class, 'applyStandard'])->name('standard');
        Route::get('/sessions', [Setup\SessionController::class, 'index'])->name('sessions');
        Route::post('/sessions', [Setup\SessionController::class, 'store'])->name('sessions.store');
        Route::put('/terms/{term}', [Setup\SessionController::class, 'updateTerm'])->name('terms.update');
        Route::post('/terms/{term}/current', [Setup\SessionController::class, 'makeCurrent'])->name('terms.current');
        Route::get('/sections', [Setup\SectionController::class, 'index'])->name('sections');
        Route::put('/sections/{section}', [Setup\SectionController::class, 'update'])->name('sections.update');
        Route::post('/sections/{section}/profile', [Setup\SectionController::class, 'profile'])->name('sections.profile');
        Route::get('/sections/{section}/report-design', [Setup\ReportDesignController::class, 'edit'])->name('report-design');
        Route::put('/sections/{section}/report-design', [Setup\ReportDesignController::class, 'update'])->name('report-design.update');
        Route::post('/sections/{section}/report-design/preview', [Setup\ReportDesignController::class, 'preview'])->name('report-design.preview');
        Route::get('/behaviour-and-skills', [Setup\TraitController::class, 'edit'])->name('traits');
        Route::put('/behaviour-and-skills', [Setup\TraitController::class, 'update'])->name('traits.update');
        Route::post('/grading-scales', [Setup\SectionController::class, 'storeScale'])->name('scales.store');
        Route::put('/grading-scales/{scale}', [Setup\SectionController::class, 'updateScale'])->name('scales.update');
        Route::get('/classes', [Setup\ClassController::class, 'index'])->name('classes');
        Route::post('/classes', [Setup\ClassController::class, 'store'])->name('classes.store');
        Route::put('/classes/{class}', [Setup\ClassController::class, 'update'])->name('classes.update');
        Route::post('/class-names', [Setup\ClassController::class, 'naming'])->name('classes.naming');
        Route::post('/classes/{class}/arms', [Setup\ClassController::class, 'storeArm'])->name('arms.store');
        Route::put('/arms/{arm}', [Setup\ClassController::class, 'updateArm'])->name('arms.update');
        Route::delete('/arms/{arm}', [Setup\ClassController::class, 'destroyArm'])->name('arms.destroy');
        Route::get('/arms/{arm}/teachers', [Setup\ClassController::class, 'teachers'])->name('arms.teachers');
        Route::put('/arms/{arm}/teachers', [Setup\ClassController::class, 'updateTeachers'])->name('arms.teachers.update');
        Route::get('/subjects', [Setup\SubjectController::class, 'index'])->name('subjects');
        Route::post('/subjects', [Setup\SubjectController::class, 'store'])->name('subjects.store');
        Route::put('/classes/{class}/subjects', [Setup\SubjectController::class, 'updateClass'])->name('classes.subjects');
        Route::get('/branding', [Setup\BrandingController::class, 'edit'])->name('branding');
        Route::post('/branding', [Setup\BrandingController::class, 'update'])->name('branding.update');
    });

    // Milestone 2: people
    Route::middleware(['can:students.view', 'module:students'])->group(function () {
        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        Route::get('/students/create', [StudentController::class, 'create'])->middleware('can:students.manage')->name('students.create');
        Route::post('/students', [StudentController::class, 'store'])->middleware('can:students.manage')->name('students.store');
        Route::get('/students/photos', [StudentPhotoController::class, 'index'])->middleware('can:students.manage')->name('students.photos');
        Route::post('/students/photos', [StudentPhotoController::class, 'bulk'])->middleware('can:students.manage')->name('students.photos.bulk');
        Route::post('/students/{student}/photo', [StudentPhotoController::class, 'store'])->middleware('can:students.manage')->name('students.photo.store');
        Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');
        Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->middleware('can:students.manage')->name('students.edit');
        Route::put('/students/{student}', [StudentController::class, 'update'])->middleware('can:students.manage')->name('students.update');
        Route::post('/students/{student}/leave', [StudentController::class, 'leave'])->name('students.leave');
        Route::post('/students/{student}/reinstate', [StudentController::class, 'reinstate'])->name('students.reinstate');
        Route::get('/students/{student}/photo', [StudentController::class, 'photo'])->name('students.photo');
        Route::get('/students/{student}/id-card', [StudentController::class, 'idCard'])->name('students.id-card');
        Route::post('/students/{student}/guardians', [GuardianController::class, 'attach'])->name('students.guardians.attach');
        Route::delete('/students/{student}/guardians/{guardian}', [GuardianController::class, 'detach'])->name('students.guardians.detach');
    });

    Route::middleware(['can:guardians.view', 'module:students'])->group(function () {
        Route::get('/parents', [GuardianController::class, 'index'])->name('guardians.index');
        Route::get('/parents/{guardian}', [GuardianController::class, 'show'])->name('guardians.show');
        Route::get('/parents/{guardian}/edit', [GuardianController::class, 'edit'])->middleware('can:guardians.manage')->name('guardians.edit');
        Route::put('/parents/{guardian}', [GuardianController::class, 'update'])->name('guardians.update');
    });

    Route::middleware(['can:staff.view', 'module:staff'])->group(function () {
        Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
        Route::get('/staff/create', [StaffController::class, 'create'])->middleware('can:staff.manage')->name('staff.create');
        Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
        Route::get('/staff/{staff}', [StaffController::class, 'show'])->name('staff.show');
        Route::get('/staff/{staff}/edit', [StaffController::class, 'edit'])->middleware('can:staff.manage')->name('staff.edit');
        Route::put('/staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
        Route::put('/staff/{staff}/login', [StaffController::class, 'updateLogin'])->name('staff.login');
        Route::post('/staff/{staff}/exit', [StaffController::class, 'exit'])->name('staff.exit');
    });

    // AI insights
    Route::middleware(['module:ai_insights', 'can:results.review'])->prefix('insights')->name('insights.')->group(function () {
        Route::get('/', [Insights\InsightsController::class, 'index'])->name('index');
        Route::post('/refresh', [Insights\InsightsController::class, 'refresh'])->middleware('throttle:6,1')->name('refresh');
    });

    // Milestone 3: results
    Route::middleware('module:results')->prefix('results')->name('results.')->group(function () {
        Route::get('/', Results\ResultsHome::class)->name('home');
        Route::get('/grid/{arm}/{subject}', [Results\ScoreGridController::class, 'show'])->middleware('can:results.enter')->name('grid');
        Route::post('/grid/{arm}/{subject}', [Results\ScoreGridController::class, 'save'])->middleware('can:results.enter')->name('grid.save');
        Route::get('/observations/{arm}/{subject}', [Results\ObservationController::class, 'show'])->middleware('can:results.enter')->name('observations');
        Route::post('/observations/{arm}/{subject}', [Results\ObservationController::class, 'save'])->middleware('can:results.enter')->name('observations.save');
        Route::post('/sync', [Results\ScoreGridController::class, 'sync'])->middleware(['can:results.enter', 'throttle:60,1'])->name('sync');
        Route::get('/class/{arm}', [Results\ClassTeacherController::class, 'show'])->name('class');
        Route::put('/class/{arm}', [Results\ClassTeacherController::class, 'update'])->name('class.update');
        Route::post('/class/{arm}/draft', [Results\ClassTeacherController::class, 'draft'])->middleware(['module:ai_insights', 'throttle:10,1'])->name('class.draft');

        Route::middleware('can:results.review')->group(function () {
            Route::get('/broadsheet/{arm}', [Results\BroadsheetController::class, 'show'])->name('broadsheet');
            Route::post('/broadsheet/{arm}/compute', [Results\BroadsheetController::class, 'compute'])->name('compute');
            Route::get('/broadsheet/{arm}/export', [Results\BroadsheetController::class, 'export'])->name('export');
            Route::get('/national-ca', [Results\NationalCaController::class, 'index'])->name('national-ca');
            Route::get('/national-ca/export', [Results\NationalCaController::class, 'export'])->name('national-ca.export');
            Route::put('/broadsheet/{arm}/comments', [Results\BroadsheetController::class, 'comments'])->name('comments');
            Route::post('/broadsheet/{arm}/comments/draft', [Results\BroadsheetController::class, 'draftComments'])->middleware(['module:ai_insights', 'throttle:10,1'])->name('comments.draft');
            Route::post('/broadsheet/{arm}/approve', [Results\BroadsheetController::class, 'approve'])->name('approve');
            Route::post('/broadsheet/{arm}/publish', [Results\BroadsheetController::class, 'publish'])->name('publish');
            Route::post('/broadsheet/{arm}/reopen', [Results\BroadsheetController::class, 'reopen'])->name('reopen');
        });

        Route::middleware('can:reports.print')->group(function () {
            Route::get('/report/{student}', [Results\ReportCardController::class, 'student'])->name('report');
            Route::post('/reports/{arm}', [Results\ReportCardController::class, 'bulk'])->name('bulk');
            Route::get('/batches', [Results\ReportCardController::class, 'batches'])->name('batches');
            Route::get('/batches/{batch}', [Results\ReportCardController::class, 'downloadLink'])->name('batches.download');
            Route::get('/batches/{batch}/file', [Results\ReportCardController::class, 'file'])->middleware('signed')->name('batches.file');
        });
    });

    // Milestone 4: fees and payments
    // Expenses and simple accounts
    Route::middleware('module:accounts')->prefix('accounts')->name('accounts.')->group(function () {
        Route::middleware('can:accounts.view')->group(function () {
            Route::get('/', [Accounts\StatementController::class, 'index'])->name('statement');
            Route::get('/cash-book', [Accounts\StatementController::class, 'cashBook'])->name('cashbook');
            Route::get('/cash-book/export', [Accounts\StatementController::class, 'export'])->name('export');
        });
        Route::group([], function () { // anyone who records, approves or reads the accounts (checked in the controller)
            Route::get('/expenses', [Accounts\ExpenseController::class, 'index'])->name('expenses');
            Route::get('/expenses/{expense}/receipt', [Accounts\ExpenseController::class, 'receipt'])->name('expenses.receipt');
        });
        Route::post('/expenses', [Accounts\ExpenseController::class, 'store'])->middleware(['can:expenses.record', 'throttle:60,1'])->name('expenses.store');
        Route::middleware('can:expenses.approve')->group(function () {
            Route::post('/expenses/{expense}/approve', [Accounts\ExpenseController::class, 'approve'])->name('expenses.approve');
            Route::post('/expenses/{expense}/reject', [Accounts\ExpenseController::class, 'reject'])->name('expenses.reject');
            Route::post('/categories', [Accounts\ExpenseController::class, 'storeCategory'])->name('categories.store');
        });
    });

    Route::middleware(['module:fees', 'can:fees.view'])->prefix('fees')->name('fees.')->group(function () {
        Route::get('/invoices', [Fees\InvoiceController::class, 'index'])->name('invoices');
        Route::get('/invoices/{invoice}', [Fees\InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [Fees\InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('/students/{student}', [Fees\StudentFeesController::class, 'show'])->name('students.show');
        Route::get('/payments', [Fees\PaymentController::class, 'index'])->name('payments');
        Route::get('/payments/{payment}/receipt', [Fees\PaymentController::class, 'receipt'])->name('payments.receipt');
        Route::get('/payments/{payment}/evidence', [Fees\PaymentController::class, 'evidence'])->name('payments.evidence');
        Route::get('/debtors', [Fees\DebtorsController::class, 'index'])->name('debtors');
        Route::get('/debtors/export', [Fees\DebtorsController::class, 'export'])->name('debtors.export');

        Route::post('/students/{student}/payments', [Fees\PaymentController::class, 'store'])->middleware('can:payments.record')->name('payments.store');
        Route::post('/payments/{payment}/approve', [Fees\PaymentController::class, 'approve'])->middleware('can:payments.approve')->name('payments.approve');
        Route::post('/payments/{payment}/reject', [Fees\PaymentController::class, 'reject'])->middleware('can:payments.approve')->name('payments.reject');

        Route::middleware('can:fees.manage')->group(function () {
            Route::get('/items', [Fees\FeeSetupController::class, 'items'])->name('items');
            Route::post('/items', [Fees\FeeSetupController::class, 'storeItem'])->name('items.store');
            Route::put('/items/{item}', [Fees\FeeSetupController::class, 'updateItem'])->name('items.update');
            Route::post('/discounts', [Fees\FeeSetupController::class, 'storeDiscount'])->name('discounts.store');
            Route::get('/structure', [Fees\FeeSetupController::class, 'structure'])->name('structure');
            Route::put('/structure', [Fees\FeeSetupController::class, 'updateStructure'])->name('structure.update');
            Route::post('/structure/copy', [Fees\FeeSetupController::class, 'copyStructure'])->name('structure.copy');
            Route::post('/invoices/generate', [Fees\InvoiceController::class, 'generate'])->name('invoices.generate');
            Route::put('/invoices/{invoice}/instalments', [Fees\InvoiceController::class, 'instalments'])->name('invoices.instalments');
            Route::delete('/invoices/{invoice}', [Fees\InvoiceController::class, 'void'])->name('invoices.void');
            Route::put('/students/{student}/extras', [Fees\StudentFeesController::class, 'extras'])->name('students.extras');
            Route::post('/students/{student}/dedicated-account', [Fees\StudentFeesController::class, 'dedicatedAccount'])->name('students.dedicated');
        });
    });

    // Milestone 5: parent portal
    Route::middleware(['module:parent_portal', 'can:portal.view'])->prefix('parent')->name('portal.')->group(function () {
        Route::get('/', [Portal\PortalController::class, 'home'])->name('home');
        Route::get('/children/{student}', [Portal\PortalController::class, 'child'])->name('child');
        Route::get('/children/{student}/study-helper', [Portal\StudyConsentController::class, 'form'])->middleware('module:study_helper')->name('study.consent.form');
        Route::put('/children/{student}/study-helper', [Portal\StudyConsentController::class, 'update'])->middleware('module:study_helper')->name('study.consent');
        Route::get('/children/{student}/study-chats', [Portal\StudyConsentController::class, 'chats'])->middleware('module:study_helper')->name('study.chats');
        Route::delete('/children/{student}/study-chats', [Portal\StudyConsentController::class, 'deleteChats'])->middleware('module:study_helper')->name('study.chats.delete');
        Route::get('/children/{student}/results/{term}', [Portal\PortalController::class, 'result'])->name('result');
        Route::get('/children/{student}/results/{term}/report-card', [Portal\PortalController::class, 'reportCard'])->name('report-card');
        Route::get('/receipts/{payment}', [Portal\PortalController::class, 'receipt'])->name('receipt');
        Route::get('/assignments/{assignment}/attachment', [Portal\PortalController::class, 'attachment'])->name('attachment');
        Route::middleware('module:communication')->group(function () {
            Route::get('/inbox', [ChatController::class, 'index'])->name('inbox');
            Route::get('/inbox/{thread}', [ChatController::class, 'show'])->name('inbox.show');
            Route::post('/inbox/{thread}', [ChatController::class, 'store'])->middleware('throttle:30,1,chat-post')->name('inbox.store');
            Route::get('/inbox/{thread}/poll', [ChatController::class, 'poll'])->name('inbox.poll');
        });
    });

    // Parent chat, staff side
    Route::middleware(['module:communication'])->prefix('chat')->name('chat.')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::post('/start', [ChatController::class, 'start'])->name('start');
        Route::get('/families', [ChatController::class, 'families'])->name('families');
        Route::put('/settings', [ChatController::class, 'nudgeSettings'])->name('nudge-settings');
        Route::post('/posts/{post}/hide', [ChatController::class, 'hide'])->name('hide');
        Route::get('/{thread}', [ChatController::class, 'show'])->name('show');
        Route::post('/{thread}', [ChatController::class, 'store'])->middleware('throttle:60,1,chat-post')->name('store');
        Route::get('/{thread}/poll', [ChatController::class, 'poll'])->name('poll');
        Route::put('/{thread}/settings', [ChatController::class, 'settings'])->name('settings');
    });

    // Milestone 7: the assistant in the parent portal
    Route::middleware(['module:parent_portal', 'module:ai_assistant', 'can:portal.view'])->prefix('parent/chat')->name('portal.chat')->group(function () {
        Route::get('/', [Portal\ChatController::class, 'show']);
        Route::post('/', [Portal\ChatController::class, 'send'])->middleware('throttle:20,1')->name('.send');
        Route::post('/staff', [Portal\ChatController::class, 'human'])->middleware('throttle:10,1')->name('.human');
    });

    // Milestone 7: staff inbox, knowledge base and assistant settings
    Route::middleware(['module:ai_assistant', 'can:assistant.inbox'])->prefix('assistant')->name('assistant.')->group(function () {
        Route::get('/', [Assistant\InboxController::class, 'index'])->name('inbox');
        Route::get('/conversations/{conversation}', [Assistant\InboxController::class, 'show'])->name('conversations.show');
        Route::post('/conversations/{conversation}/reply', [Assistant\InboxController::class, 'reply'])->middleware('throttle:30,1')->name('conversations.reply');
        Route::post('/messages/{aiMessage}/approve', [Assistant\InboxController::class, 'approve'])->whereNumber('aiMessage')->name('messages.approve');
        Route::post('/handovers/{handover}/resolve', [Assistant\InboxController::class, 'resolve'])->name('tickets.resolve');

        Route::middleware('can:assistant.manage')->group(function () {
            Route::get('/knowledge', [Assistant\KnowledgeController::class, 'index'])->name('knowledge');
            Route::post('/knowledge', [Assistant\KnowledgeController::class, 'store'])->name('knowledge.store');
            Route::put('/knowledge/{knowledgeItem}', [Assistant\KnowledgeController::class, 'update'])->name('knowledge.update');
            Route::delete('/knowledge/{knowledgeItem}', [Assistant\KnowledgeController::class, 'destroy'])->name('knowledge.destroy');
            Route::post('/documents', [Assistant\KnowledgeController::class, 'upload'])->middleware('throttle:20,1')->name('documents.store');
            Route::post('/documents/{document}/publish', [Assistant\KnowledgeController::class, 'publishDocument'])->name('documents.publish');
            Route::delete('/documents/{document}', [Assistant\KnowledgeController::class, 'destroyDocument'])->name('documents.destroy');
            Route::post('/gaps/{gap}/dismiss', [Assistant\KnowledgeController::class, 'dismissGap'])->whereNumber('gap')->name('gaps.dismiss');
            Route::get('/settings', [Assistant\SettingsController::class, 'edit'])->name('settings');
            Route::put('/settings', [Assistant\SettingsController::class, 'update'])->name('settings.update');
        });
    });

    // Milestone 9: where is my child's bus
    Route::middleware(['module:parent_portal', 'module:bus_tracking', 'can:portal.view'])->prefix('parent/bus')->name('portal.bus')->group(function () {
        Route::get('/', [Portal\BusController::class, 'index']);
        Route::get('/status', [Portal\BusController::class, 'status'])->middleware('throttle:30,1')->name('.status');
    });

    // Milestone 8: the school store in the parent portal
    Route::middleware(['module:parent_portal', 'module:inventory', 'can:portal.view'])->prefix('parent/store')->name('portal.store')->group(function () {
        Route::get('/', [Portal\StoreController::class, 'index']);
        Route::post('/checkout', [Portal\StoreController::class, 'checkout'])->middleware('throttle:20,1')->name('.checkout');
        Route::get('/callback', [Portal\StoreController::class, 'callback'])->name('.callback');
        Route::get('/orders/{storeOrder}', [Portal\StoreController::class, 'show'])->name('.order');
        Route::post('/orders/{storeOrder}/pay', [Portal\StoreController::class, 'pay'])->middleware('throttle:10,1')->name('.pay');
        Route::post('/orders/{storeOrder}/cancel', [Portal\StoreController::class, 'cancel'])->name('.cancel');
    });

    // Milestone 8: inventory (staff side)
    Route::middleware(['module:inventory', 'can:inventory.view'])->prefix('inventory')->name('inventory.')->group(function () {
        Route::get('/', [Inventory\OverviewController::class, 'index'])->name('index');
        Route::get('/export', [Inventory\OverviewController::class, 'export'])->name('export');
        Route::get('/movements', [Inventory\StockController::class, 'movements'])->name('movements');
        Route::get('/items', [Inventory\CatalogueController::class, 'index'])->name('items');
        Route::get('/items/{inventoryItem}', [Inventory\CatalogueController::class, 'show'])->name('items.show');
        Route::get('/book-lists', [Inventory\CatalogueController::class, 'bookLists'])->name('book-lists');
        Route::get('/deliveries', [Inventory\StockController::class, 'deliveries'])->name('deliveries');
        Route::get('/suppliers', [Inventory\SupplierController::class, 'index'])->name('suppliers');
        Route::get('/suppliers/{supplier}', [Inventory\SupplierController::class, 'show'])->name('suppliers.show');
        Route::get('/deliveries/{stockDelivery}/invoice', [Inventory\StockController::class, 'invoiceFile'])->name('deliveries.invoice');
        Route::get('/counts', [Inventory\StockController::class, 'counts'])->name('counts');
        Route::get('/counts/{stockCount}', [Inventory\StockController::class, 'showCount'])->name('counts.show');
        Route::get('/approvals', [Inventory\ApprovalController::class, 'index'])->name('approvals');

        Route::middleware('can:inventory.manage')->group(function () {
            Route::post('/items', [Inventory\CatalogueController::class, 'store'])->name('items.store');
            Route::put('/items/{inventoryItem}', [Inventory\CatalogueController::class, 'update'])->name('items.update');
            Route::post('/items/{inventoryItem}/variants', [Inventory\CatalogueController::class, 'storeVariant'])->name('variants.store');
            Route::put('/variants/{itemVariant}', [Inventory\CatalogueController::class, 'updateVariant'])->name('variants.update');
            Route::post('/categories', [Inventory\CatalogueController::class, 'storeCategory'])->name('categories.store');
            Route::post('/suppliers', [Inventory\CatalogueController::class, 'storeSupplier'])->name('suppliers.store');
            Route::put('/suppliers/{supplier}', [Inventory\SupplierController::class, 'update'])->name('suppliers.update');
            Route::post('/book-lists', [Inventory\CatalogueController::class, 'storeBookList'])->name('book-lists.store');
            Route::delete('/book-lists/{bookList}', [Inventory\CatalogueController::class, 'destroyBookList'])->whereNumber('bookList')->name('book-lists.destroy');
            Route::post('/deliveries', [Inventory\StockController::class, 'storeDelivery'])->name('deliveries.store');
            Route::post('/stock-out', [Inventory\StockController::class, 'stockOut'])->name('stock-out');
            Route::post('/counts', [Inventory\StockController::class, 'startCount'])->name('counts.store');
            Route::put('/counts/{stockCount}', [Inventory\StockController::class, 'updateCount'])->name('counts.update');
            Route::post('/counts/{stockCount}/close', [Inventory\StockController::class, 'closeCount'])->name('counts.close');
        });

        Route::middleware('can:inventory.approve')->group(function () {
            Route::post('/deliveries/{stockDelivery}/pay', [Inventory\StockController::class, 'paySupplier'])->name('deliveries.pay');
            Route::post('/approvals/{inventoryRequest}', [Inventory\ApprovalController::class, 'decide'])->name('approvals.decide');
            Route::post('/cash', [Inventory\ApprovalController::class, 'reconcile'])->name('cash.reconcile');
        });
    });

    // Milestone 8: the store counter (orders, pickup, counter sales)
    Route::middleware(['module:inventory'])->prefix('store')->name('store.')->group(function () {
        Route::get('/orders', [Inventory\OrderController::class, 'index'])->name('orders');
        Route::get('/orders/{storeOrder}', [Inventory\OrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{storeOrder}/refund', [Inventory\OrderController::class, 'refund'])->name('orders.refund');
        Route::middleware('can:store.pickup')->group(function () {
            Route::get('/pickup', [Inventory\PickupController::class, 'show'])->name('pickup');
            Route::post('/pickup/sync', [Inventory\PickupController::class, 'sync'])->middleware('throttle:60,1')->name('pickup.sync');
            Route::post('/orders/{storeOrder}/payment', [Inventory\OrderController::class, 'recordPayment'])->name('orders.payment');
            Route::post('/orders/{storeOrder}/collect', [Inventory\OrderController::class, 'collect'])->name('orders.collect');
            Route::post('/orders/{storeOrder}/cancel', [Inventory\OrderController::class, 'cancel'])->name('orders.cancel');
        });
        Route::middleware('can:inventory.manage')->group(function () {
            Route::get('/counter', [Inventory\OrderController::class, 'counter'])->name('counter');
            Route::post('/counter', [Inventory\OrderController::class, 'counterSale'])->name('counter.store');
        });
    });

    // Milestone 9: bus tracking (an add-on module)
    Route::middleware(['module:bus_tracking', 'can:transport.manage'])->prefix('transport')->name('transport.')->group(function () {
        Route::get('/', [Transport\ManageController::class, 'index'])->name('index');
        Route::get('/live', [Transport\ManageController::class, 'live'])->name('live');
        Route::get('/routes', [Transport\ManageController::class, 'routes'])->name('routes');
        Route::post('/routes', [Transport\ManageController::class, 'storeRoute'])->name('routes.store');
        Route::get('/routes/{busRoute}', [Transport\ManageController::class, 'showRoute'])->name('routes.show');
        Route::put('/routes/{busRoute}', [Transport\ManageController::class, 'updateRoute'])->name('routes.update');
        Route::post('/routes/{busRoute}/stops', [Transport\ManageController::class, 'storeStop'])->name('stops.store');
        Route::post('/routes/{busRoute}/assign', [Transport\ManageController::class, 'assign'])->name('routes.assign');
        Route::put('/stops/{busStop}', [Transport\ManageController::class, 'updateStop'])->name('stops.update');
        Route::delete('/stops/{busStop}', [Transport\ManageController::class, 'destroyStop'])->name('stops.destroy');
        Route::delete('/assignments/{busAssignment}', [Transport\ManageController::class, 'unassign'])->whereNumber('busAssignment')->name('assignments.destroy');
        Route::get('/buses', [Transport\ManageController::class, 'buses'])->name('buses');
        Route::post('/buses', [Transport\ManageController::class, 'storeBus'])->name('buses.store');
        Route::put('/buses/{bus}', [Transport\ManageController::class, 'updateBus'])->name('buses.update');
        Route::get('/trips', [Transport\ManageController::class, 'trips'])->name('trips');
        Route::get('/trips/{busTrip}', [Transport\ManageController::class, 'showTrip'])->name('trips.show');
    });
    Route::middleware(['module:bus_tracking', 'can:transport.drive'])->prefix('bus')->name('bus.')->group(function () {
        Route::get('/', [Transport\CrewController::class, 'index'])->name('index');
        Route::post('/start', [Transport\CrewController::class, 'start'])->name('start');
        Route::get('/trips/{busTrip}', [Transport\CrewController::class, 'trip'])->name('trip');
        Route::post('/trips/{busTrip}/location', [Transport\CrewController::class, 'location'])->middleware('throttle:30,1')->name('location');
        Route::post('/trips/{busTrip}/mark', [Transport\CrewController::class, 'mark'])->middleware('throttle:120,1')->name('mark');
        Route::post('/trips/{busTrip}/end', [Transport\CrewController::class, 'end'])->name('end');
    });

    // Milestone 5: attendance
    Route::middleware(['module:attendance'])->prefix('attendance')->name('attendance.')->group(function () {
        Route::get('/', [AttendanceController::class, 'index'])->name('index');
        Route::post('/sync', [AttendanceController::class, 'sync'])->middleware('throttle:60,1')->name('sync');
        Route::get('/{arm}', [AttendanceController::class, 'show'])->name('show');
        Route::post('/{arm}', [AttendanceController::class, 'store'])->name('store');
    });

    // Milestone 5: communication
    Route::middleware(['module:communication', 'can:messages.view'])->prefix('messages')->name('messages.')->group(function () {
        Route::get('/', [MessageController::class, 'index'])->name('index');
        Route::middleware('can:messages.send')->group(function () {
            Route::get('/broadcast', [MessageController::class, 'compose'])->name('compose');
            Route::get('/broadcast/preview', [MessageController::class, 'preview'])->name('preview');
            Route::post('/broadcast', [MessageController::class, 'broadcast'])->middleware('throttle:10,1')->name('broadcast');
            Route::get('/templates', [MessageController::class, 'templates'])->name('templates');
            Route::put('/templates/{key}', [MessageController::class, 'updateTemplate'])->name('templates.update');
            Route::delete('/opt-outs/{optOut}', [MessageController::class, 'removeOptOut'])->name('optouts.destroy');
        });
    });

    // The school's own WhatsApp Business number
    Route::middleware(['module:communication', 'can:school.settings'])->prefix('messages/whatsapp')->name('whatsapp.')->group(function () {
        Route::get('/', [WhatsAppController::class, 'show'])->name('show');
        Route::put('/', [WhatsAppController::class, 'save'])->middleware('throttle:10,1')->name('save');
        Route::post('/check', [WhatsAppController::class, 'check'])->middleware('throttle:10,1')->name('check');
        Route::post('/test', [WhatsAppController::class, 'test'])->middleware('throttle:5,1')->name('test');
        Route::post('/toggle', [WhatsAppController::class, 'toggle'])->name('toggle');
        Route::delete('/', [WhatsAppController::class, 'destroy'])->name('destroy');
    });

    // Milestone 5: assignments
    Route::middleware(['module:assignments'])->prefix('assignments')->name('assignments.')->group(function () {
        Route::get('/', [AssignmentController::class, 'index'])->name('index');
        Route::post('/', [AssignmentController::class, 'store'])->middleware('can:assignments.create')->name('store');
        Route::delete('/{assignment}', [AssignmentController::class, 'destroy'])->name('destroy');
        Route::get('/{assignment}/attachment', [AssignmentController::class, 'attachment'])->name('attachment');
    });

    // Milestone 5: staff attendance, leave and lesson notes
    Route::middleware(['module:staff_attendance'])->group(function () {
        Route::post('/me/clock', [StaffArea\StaffAttendanceController::class, 'clock'])->middleware('can:staff_attendance.self')->name('staff-attendance.clock');
        Route::get('/staff-attendance', [StaffArea\StaffAttendanceController::class, 'sheet'])->middleware('can:staff_attendance.manage')->name('staff-attendance.sheet');
        Route::post('/staff-attendance', [StaffArea\StaffAttendanceController::class, 'save'])->middleware('can:staff_attendance.manage')->name('staff-attendance.save');
        Route::get('/leave', [StaffArea\LeaveController::class, 'index'])->name('leave.index');
        Route::post('/leave', [StaffArea\LeaveController::class, 'store'])->middleware('can:leave.apply')->name('leave.store');
        Route::post('/leave/{leave}/decide', [StaffArea\LeaveController::class, 'decide'])->name('leave.decide');
        Route::post('/leave/{leave}/cancel', [StaffArea\LeaveController::class, 'cancel'])->name('leave.cancel');
        Route::get('/lesson-notes', [StaffArea\LessonNoteController::class, 'index'])->name('lesson-notes.index');
        Route::post('/lesson-notes', [StaffArea\LessonNoteController::class, 'store'])->middleware('can:lesson_notes.submit')->name('lesson-notes.store');
        Route::post('/lesson-notes/draft', [StaffArea\LessonNoteController::class, 'draft'])->middleware(['can:lesson_notes.submit', 'module:ai_insights', 'throttle:10,1'])->name('lesson-notes.draft');
        Route::get('/lesson-notes/{note}', [StaffArea\LessonNoteController::class, 'show'])->name('lesson-notes.show');
        Route::put('/lesson-notes/{note}', [StaffArea\LessonNoteController::class, 'update'])->name('lesson-notes.update');
        Route::post('/lesson-notes/{note}/review', [StaffArea\LessonNoteController::class, 'review'])->name('lesson-notes.review');
        Route::get('/schemes-of-work', [StaffArea\SchemeOfWorkController::class, 'index'])->name('schemes.index');
        Route::post('/schemes-of-work', [StaffArea\SchemeOfWorkController::class, 'store'])->middleware('can:lesson_notes.submit')->name('schemes.store');
        Route::get('/schemes-of-work/{scheme}', [StaffArea\SchemeOfWorkController::class, 'show'])->name('schemes.show');
        Route::put('/schemes-of-work/{scheme}', [StaffArea\SchemeOfWorkController::class, 'update'])->name('schemes.update');
        Route::post('/schemes-of-work/{scheme}/review', [StaffArea\SchemeOfWorkController::class, 'review'])->name('schemes.review');
    });

    // Milestone 10: CBT, teachers' side (scoped to the subjects and classes they teach)
    Route::middleware(['module:cbt'])->prefix('tests')->name('cbt.')->group(function () {
        Route::get('/', [Cbt\TestController::class, 'index'])->name('index');
        Route::get('/bank/{pair}', [Cbt\TestController::class, 'questions'])->name('questions');
        Route::post('/bank/{pair}', [Cbt\TestController::class, 'storeQuestions'])->name('questions.store');
        Route::delete('/questions/{question}', [Cbt\TestController::class, 'destroyQuestion'])->name('questions.destroy');
        Route::get('/new/{pair}', [Cbt\TestController::class, 'create'])->name('create');
        Route::post('/new/{pair}', [Cbt\TestController::class, 'store'])->name('store');
        Route::get('/{test}', [Cbt\TestController::class, 'show'])->name('show');
        Route::post('/{test}', [Cbt\TestController::class, 'act'])->name('act');
        Route::get('/{test}/slips', [Cbt\TestController::class, 'slips'])->name('slips');
        Route::get('/practice/cards', [Cbt\PracticeController::class, 'cards'])->name('practice.cards');
        Route::put('/practice/settings', [Cbt\PracticeController::class, 'settings'])->name('practice.settings');
        Route::post('/practice/notes/{note}', [Cbt\PracticeController::class, 'fromNote'])->name('practice.from-note');
        Route::post('/{test}/practice', [Cbt\PracticeController::class, 'act'])->name('practice.act');
    });

    // Enquiries board and follow-up
    Route::middleware(['module:enquiries', 'can:enquiries.manage'])->prefix('enquiries')->name('enquiries.')->group(function () {
        Route::get('/', [Admissions\EnquiryController::class, 'index'])->name('index');
        Route::post('/', [Admissions\EnquiryController::class, 'store'])->name('store');
        Route::get('/export', [Admissions\EnquiryController::class, 'export'])->name('export');
        Route::put('/settings', [Admissions\EnquiryController::class, 'settings'])->name('settings');
        Route::get('/{enquiry}', [Admissions\EnquiryController::class, 'show'])->name('show');
        Route::post('/{enquiry}', [Admissions\EnquiryController::class, 'act'])->name('act');
    });

    // Milestone 10: online admissions
    Route::middleware(['module:admissions', 'can:admissions.manage'])->prefix('admissions')->name('admissions.')->group(function () {
        Route::get('/', [Admissions\AdmissionController::class, 'index'])->name('index');
        Route::put('/settings', [Admissions\AdmissionController::class, 'settings'])->name('settings');
        Route::get('/{application}', [Admissions\AdmissionController::class, 'show'])->name('show');
        Route::post('/{application}', [Admissions\AdmissionController::class, 'act'])->name('act');
        Route::get('/{application}/documents/{index}', [Admissions\AdmissionController::class, 'document'])->whereNumber('index')->name('document');
    });

    // Milestone 10: payroll and appraisals
    Route::middleware(['module:payroll'])->group(function () {
        Route::prefix('payroll')->name('payroll.')->group(function () {
            Route::middleware('can:payroll.manage')->group(function () {
                Route::get('/', [Payroll\PayrollController::class, 'index'])->name('index');
                Route::post('/', [Payroll\PayrollController::class, 'prepare'])->name('prepare');
                Route::get('/salaries', [Payroll\PayrollController::class, 'salaries'])->name('salaries');
                Route::get('/salaries/{staff}', [Payroll\PayrollController::class, 'editSalary'])->name('salary.edit');
                Route::put('/salaries/{staff}', [Payroll\PayrollController::class, 'updateSalary'])->name('salary.update');
                Route::get('/loans', [Payroll\PayrollController::class, 'loans'])->name('loans');
                Route::post('/loans', [Payroll\PayrollController::class, 'storeLoan'])->name('loans.store');
                Route::post('/loans/{loan}/clear', [Payroll\PayrollController::class, 'clearLoan'])->name('loans.clear');
                Route::get('/runs/{run}', [Payroll\PayrollController::class, 'show'])->name('show');
                Route::post('/runs/{run}/paid', [Payroll\PayrollController::class, 'paid'])->name('paid');
                Route::get('/runs/{run}/bank-schedule', [Payroll\PayrollController::class, 'bankSchedule'])->middleware('can:staff.bank')->name('bank');
            });
            Route::middleware('can:payroll.approve')->group(function () {
                Route::post('/runs/{run}/approve', [Payroll\PayrollController::class, 'approve'])->name('approve');
                Route::post('/runs/{run}/reopen', [Payroll\PayrollController::class, 'reopen'])->name('reopen');
                Route::put('/settings', [Payroll\PayrollController::class, 'settings'])->name('settings');
            });
        });
        Route::get('/payslips', [Payroll\PayrollController::class, 'mine'])->name('payslips.mine');
        Route::get('/payslips/{payslip}', [Payroll\PayrollController::class, 'payslip'])->name('payslips.show');
        Route::get('/appraisals', [Payroll\AppraisalController::class, 'index'])->name('appraisals.index');
        Route::post('/appraisals/staff/{staff}', [Payroll\AppraisalController::class, 'open'])->name('appraisals.open');
        Route::get('/appraisals/{appraisal}', [Payroll\AppraisalController::class, 'show'])->name('appraisals.show');
        Route::put('/appraisals/{appraisal}', [Payroll\AppraisalController::class, 'update'])->name('appraisals.update');
        Route::post('/appraisals/{appraisal}/acknowledge', [Payroll\AppraisalController::class, 'acknowledge'])->name('appraisals.acknowledge');
        Route::post('/queries', [Payroll\AppraisalController::class, 'storeQuery'])->name('queries.store');
        Route::get('/queries/{query}', [Payroll\AppraisalController::class, 'showQuery'])->name('queries.show');
        Route::post('/queries/{query}/respond', [Payroll\AppraisalController::class, 'respond'])->name('queries.respond');
    });

    // Milestone 6: term close and promotion
    Route::middleware('can:session.manage')->prefix('session')->name('session.')->group(function () {
        Route::get('/', [Session\TermCloseController::class, 'index'])->name('index');
        Route::post('/close', [Session\TermCloseController::class, 'close'])->name('close');
        Route::get('/promotion', [Session\TermCloseController::class, 'promotion'])->name('promotion');
        Route::post('/promotion', [Session\TermCloseController::class, 'promote'])->name('promote');
        Route::post('/start', [Session\TermCloseController::class, 'startSession'])->name('start');
    });

    // Milestone 6: Figuraid support room and visit log
    Route::middleware('can:support.use')->prefix('support')->name('support.')->group(function () {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::post('/', [SupportController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{ticket}', [SupportController::class, 'show'])->name('show');
        Route::post('/{ticket}/reply', [SupportController::class, 'reply'])->middleware('throttle:30,1')->name('reply');
        Route::post('/{ticket}/resolve', [SupportController::class, 'resolve'])->name('resolve');
        Route::get('/{ticket}/files/{message}', [SupportController::class, 'attachment'])->name('attachment');
        Route::post('/visits/{visit}/sign', [SupportController::class, 'signOff'])->name('visits.sign');
    });

    // Milestone 6: the school's FigureEdu invoices (allowed in read-only mode)
    Route::middleware('can:school.settings')->prefix('billing')->name('billing.')->group(function () {
        Route::get('/', [BillingController::class, 'index'])->name('index');
        Route::get('/callback', [BillingController::class, 'callback'])->name('callback');
        Route::post('/{platformInvoice}/pay', [BillingController::class, 'pay'])->middleware('throttle:10,1')->name('pay');
    });

    // Milestone 6: guided tours
    Route::post('/tours/{tour}/progress', [TourController::class, 'progress'])->middleware('throttle:30,1')->name('tours.progress');
    Route::get('/tours/language/{lang}', [TourController::class, 'language'])->name('tours.language');

    // Departments and roles
    Route::middleware(['can:staff.view', 'module:staff'])->group(function () {
        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::get('/departments/{department}', [DepartmentController::class, 'show'])->name('departments.show');
        Route::get('/roles', [RoleController::class, 'index'])->name('roles.index');
        Route::middleware('can:roles.manage')->group(function () {
            Route::get('/roles/new', [RoleController::class, 'create'])->name('roles.create');
            Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
            Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            Route::put('/roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::post('/roles/{role}/reset', [RoleController::class, 'reset'])->name('roles.reset');
            Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });
        Route::middleware('can:departments.manage')->group(function () {
            Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
            Route::put('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
            Route::post('/departments/{department}/members', [DepartmentController::class, 'members'])->name('departments.members');
            Route::delete('/departments/{department}', [DepartmentController::class, 'destroy'])->name('departments.destroy');
        });
    });

    // Full data export (proprietor; asks for the password again).
    Route::middleware(['can:data.export', 'password.confirm'])->group(function () {
        Route::get('/data-export', [DataExportController::class, 'show'])->name('data-export.show');
        Route::post('/data-export', [DataExportController::class, 'download'])->middleware('throttle:5,60')->name('data-export.download');
    });

    Route::middleware('can:imports.run')->prefix('import')->name('imports.')->group(function () {
        Route::get('/{type}', [ImportController::class, 'create'])->name('create');
        Route::get('/{type}/template', [ImportController::class, 'template'])->name('template');
        Route::post('/{type}', [ImportController::class, 'store'])->name('store');
    });
});

Route::middleware('apphost')->group(__DIR__.'/auth.php');
