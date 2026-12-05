<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminAccessChangeRequestController;
use App\Http\Controllers\Admin\AdminAccountController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EducationQuizQuestionController;
use App\Http\Controllers\Admin\MasterDataController;
use App\Http\Controllers\Admin\MasterDataProposalController as AdminMasterDataProposalController;
use App\Http\Controllers\Admin\PublicContentController as AdminPublicContentController;
use App\Http\Controllers\Admin\PublicPageSectionController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\TonnageSimulatorSettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VendorInvoiceReminderSettingController;
use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Internal\ProfileController;
use App\Http\Controllers\Internal\UserGuideController;
use App\Http\Controllers\Internal\VendorInvoiceReminderController;
use App\Http\Controllers\Internal\WorkspaceDashboardController;
use App\Http\Controllers\Operational\MasterDataProposalController as OperationalMasterDataProposalController;
use App\Http\Controllers\Operational\QrScanController;
use App\Http\Controllers\Operational\TransportDocumentController;
use App\Http\Controllers\Operational\TransportQrController;
use App\Http\Controllers\Operational\TransportTransactionController;
use App\Http\Controllers\Operational\VendorBankAccountController;
use App\Http\Controllers\Operational\VendorInvoiceController;
use App\Http\Controllers\Operational\XenditPayoutController;
use App\Http\Controllers\PublicSite\GuestContentController;
use App\Http\Controllers\PublicSite\PublicContactMessageController;
use App\Http\Controllers\PublicSite\SitemapController;
use App\Http\Controllers\PublicSite\TransportDocumentVerificationController;
use App\Http\Controllers\Reports\InvoiceReportController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Supervisor\ApprovalController;
use App\Http\Controllers\Weighing\WeighingController;
use Illuminate\Support\Facades\Route;

Route::get('/sitemap.xml', [SitemapController::class, '__invoke'])
    ->name('sitemap.xml');

Route::get('/verifikasi/dokumen/{token}/iml/pdf', [TransportDocumentVerificationController::class, 'downloadIml'])
    ->where('token', '[a-f0-9]{64}')
    ->middleware(['tab.auth:public', 'throttle:30,1'])
    ->name('documents.public-iml-download');

Route::get('/verifikasi/dokumen/{token}/{type}', TransportDocumentVerificationController::class)
    ->where('token', '[a-f0-9]{64}')
    ->whereIn('type', ['iml', 'surat-jalan'])
    ->middleware(['tab.auth:public', 'throttle:60,1'])
    ->name('documents.public-verification');

Route::post('/webhooks/xendit/payouts', [XenditPayoutController::class, 'webhook'])
    ->name('webhooks.xendit.payouts');

Route::middleware('tab.auth:public')->group(function (): void {
    Route::view('/', 'guest_public.pages.home')->name('guest.home');
    Route::view('/pengangkutan-limbah', 'guest_public.pages.transport')->name('guest.transport');
    Route::view('/rekapitulasi-tonase', 'guest_public.pages.recap')->name('guest.recap');
    Route::view('/alur-sistem', 'guest_public.pages.flow')->name('guest.flow');
    Route::view('/informasi-limbah', 'guest_public.pages.waste-info')->name('guest.waste-info');
    Route::view('/kontak', 'guest_public.pages.contact')->name('guest.contact');
    Route::post('/kontak', [PublicContactMessageController::class, 'store'])->middleware('throttle:5,1')->name('guest.contact.store');
    Route::get('/digitalisasi-edukasi', [GuestContentController::class, 'digitalization'])->name('guest.digitalization');
    Route::get('/edukasi-limbah', [GuestContentController::class, 'education'])->name('guest.education');
    Route::get('/klasifikasi-limbah', [GuestContentController::class, 'classifications'])->name('guest.classification');
    Route::get('/panduan-pengelolaan', [GuestContentController::class, 'managementGuide'])->name('guest.management-guide');
    Route::get('/kamus-limbah', [GuestContentController::class, 'glossary'])->name('guest.glossary');
    Route::get('/regulasi-limbah', [GuestContentController::class, 'regulations'])->name('guest.regulations');
    Route::get('/simulasi-tonase', [GuestContentController::class, 'tonnageSimulator'])->name('guest.tonnage-simulator');
    Route::get('/kuis-limbah', [GuestContentController::class, 'quiz'])->name('guest.quiz');
    Route::get('/video-edukasi', [GuestContentController::class, 'videos'])->name('guest.videos');
    Route::get('/artikel-informasi', [GuestContentController::class, 'articles'])->name('guest.articles');
    Route::get('/artikel-informasi/{slug}', [GuestContentController::class, 'article'])->name('guest.articles.show');
    Route::get('/panduan-penggunaan', [UserGuideController::class, 'guest'])->name('guest.help.center');
    Route::get('/masuk', [AuthenticatedSessionController::class, 'create'])->name('guest.login');
    Route::post('/masuk', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:6,1')->name('login.store');
    Route::get('/lupa-password', [PasswordResetController::class, 'requestForm'])->middleware('guest:web')->name('password.request');
    Route::post('/lupa-password', [PasswordResetController::class, 'sendVerificationCode'])->middleware(['guest:web', 'throttle:6,1'])->name('password.email');
    Route::post('/lupa-password/verifikasi', [PasswordResetController::class, 'verifyCode'])->middleware(['guest:web', 'throttle:10,1'])->name('password.verify');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])->middleware('guest:web')->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware(['guest:web', 'throttle:6,1'])->name('password.update');
});

Route::middleware('tab.auth:admin')->group(function (): void {
    Route::get('/admin', [AdminLoginController::class, 'show'])->name('admin.login');
    Route::post('/admin', [AdminLoginController::class, 'store'])->middleware('throttle:6,1')->name('admin.login.store');
    Route::get('/admin/lupa-password', [PasswordResetController::class, 'requestForm'])->middleware('guest:admin')->name('admin.password.request');
    Route::post('/admin/lupa-password', [PasswordResetController::class, 'sendVerificationCode'])->middleware(['guest:admin', 'throttle:6,1'])->name('admin.password.email');
    Route::post('/admin/lupa-password/verifikasi', [PasswordResetController::class, 'verifyCode'])->middleware(['guest:admin', 'throttle:10,1'])->name('admin.password.verify');
});

Route::middleware(['tab.auth:workspace', 'tab.authenticated', 'account.active', 'role:operasional,timbang,supervisor'])->prefix('internal')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth:web')->name('logout');
    Route::get('/profile', ProfileController::class)
        ->middleware('permission:profile.view')
        ->name('profile.show');
    Route::get('/activity-logs', [ActivityLogController::class, '__invoke'])
        ->middleware('permission:activity.view')
        ->name('activities.index');
    Route::get('/dashboard', WorkspaceDashboardController::class)
        ->middleware('permission:dashboard.view')
        ->name('dashboard');
    Route::get('/panduan', [UserGuideController::class, 'internal'])
        ->name('help.center');
    Route::get('/qr-scan', [QrScanController::class, 'index'])
        ->middleware('permission:any,transactions.view,weighing.access,weighing.record,transport.submit')
        ->name('qr-scan.index');
    Route::post('/qr-scan/resolve', [QrScanController::class, 'resolve'])
        ->middleware(['permission:any,transactions.view,weighing.access,weighing.record,transport.submit', 'throttle:30,1'])
        ->name('qr-scan.resolve');
    Route::post('/qr-scan/arrival', [QrScanController::class, 'recordArrival'])
        ->middleware(['permission:transport.submit', 'throttle:10,1'])
        ->name('qr-scan.arrival');

    Route::redirect('/operasional', '/internal/dashboard')
        ->middleware('permission:dashboard.view')
        ->name('operasional.dashboard');
    Route::redirect('/timbang', '/internal/dashboard')
        ->middleware('permission:dashboard.view')
        ->name('timbang.dashboard');
    Route::redirect('/supervisor', '/internal/dashboard')
        ->middleware('permission:dashboard.view')
        ->name('supervisor.dashboard');

    Route::middleware('role:operasional')
        ->prefix('pengajuan-data-referensi')
        ->name('operasional.master-data-proposals.')
        ->group(function (): void {
            Route::get('/', [OperationalMasterDataProposalController::class, 'index'])
                ->middleware('permission:master-data.proposals.view')
                ->name('index');
            Route::get('/create', [OperationalMasterDataProposalController::class, 'create'])
                ->middleware('permission:master-data.proposals.submit')
                ->name('create');
            Route::post('/', [OperationalMasterDataProposalController::class, 'store'])
                ->middleware('permission:master-data.proposals.submit')
                ->name('store');
            Route::get('/{proposal}', [OperationalMasterDataProposalController::class, 'show'])
                ->whereNumber('proposal')
                ->middleware('permission:master-data.proposals.view')
                ->name('show');
        });

    Route::get('/transactions', [TransportTransactionController::class, 'index'])
        ->middleware('permission:transactions.view')
        ->name('transactions.index');
    Route::get('/transactions/iml-availability', [TransportTransactionController::class, 'checkImlAvailability'])
        ->middleware(['permission:any,transport.create,transport.update', 'throttle:30,1'])
        ->name('transactions.iml-availability');
    Route::get('/transactions/iml-suggestion', [TransportTransactionController::class, 'suggestNextImlNumber'])
        ->middleware(['permission:any,transport.create,transport.update', 'throttle:30,1'])
        ->name('transactions.iml-suggestion');
    Route::middleware('permission:transport.create')->group(function (): void {
        Route::get('/transactions/create', [TransportTransactionController::class, 'create'])->name('transactions.create');
        Route::post('/transactions', [TransportTransactionController::class, 'store'])->name('transactions.store');
    });
    Route::middleware('permission:transport.update')->group(function (): void {
        Route::get('/transactions/{transaction}/edit', [TransportTransactionController::class, 'edit'])->name('transactions.edit');
        Route::put('/transactions/{transaction}', [TransportTransactionController::class, 'update'])->name('transactions.update');
        Route::patch('/transactions/{transaction}/in-transit', [TransportTransactionController::class, 'markInTransit'])->name('transactions.in-transit');
        Route::patch('/transactions/{transaction}/loading-complete', [TransportTransactionController::class, 'markLoadingComplete'])->name('transactions.loading-complete');
        Route::patch('/transactions/{transaction}/cancel', [TransportTransactionController::class, 'cancel'])->name('transactions.cancel');
    });
    Route::middleware('permission:transport.submit')->group(function (): void {
        Route::patch('/transactions/{transaction}/send-to-weighing', [TransportTransactionController::class, 'sendToWeighing'])->name('transactions.send-to-weighing');
    });

    Route::get('/transactions/{transaction}', [TransportTransactionController::class, 'show'])
        ->middleware('permission:any,transactions.view,weighing.access,weighing.record')
        ->name('transactions.show');
    Route::middleware('permission:documents.download')->group(function (): void {
        Route::get('/transactions/{transaction}/documents/generated/{type}', [TransportQrController::class, 'document'])
            ->whereIn('type', ['iml', 'surat-jalan'])
            ->name('transactions.documents.generated');
        Route::get('/transactions/{transaction}/documents/generated/{type}/download', [TransportQrController::class, 'download'])
            ->whereIn('type', ['iml', 'surat-jalan'])
            ->name('transactions.documents.generated.download');
    });
    Route::post('/transactions/{transaction}/documents/generated/{type}/regenerate', [TransportTransactionController::class, 'regenerateDocument'])
        ->whereIn('type', ['iml', 'surat-jalan'])
        ->middleware('permission:transport.update')
        ->name('transactions.documents.generated.regenerate');

    Route::middleware('permission:documents.manage')->group(function (): void {
        Route::get('/transactions/{transaction}/documents/create', [TransportDocumentController::class, 'create'])->name('transactions.documents.create');
        Route::post('/transactions/{transaction}/documents', [TransportDocumentController::class, 'store'])->name('transactions.documents.store');
        Route::get('/transactions/{transaction}/documents/{document}/replace', [TransportDocumentController::class, 'replaceForm'])->name('transactions.documents.replace-form');
        Route::post('/transactions/{transaction}/documents/{document}/replace', [TransportDocumentController::class, 'replace'])->name('transactions.documents.replace');
        Route::delete('/transactions/{transaction}/documents/{document}', [TransportDocumentController::class, 'archive'])->name('transactions.documents.archive');
    });

    Route::middleware('permission:invoices.manage')->group(function (): void {
        Route::post('/transactions/{transaction}/vendor-bank-accounts', [VendorBankAccountController::class, 'store'])
            ->name('transactions.vendor-bank-accounts.store');
        Route::put('/transactions/{transaction}/vendor-bank-accounts/{bankAccount}', [VendorBankAccountController::class, 'update'])
            ->name('transactions.vendor-bank-accounts.update');
        Route::patch('/transactions/{transaction}/vendor-bank-accounts/{bankAccount}/status', [VendorBankAccountController::class, 'toggleStatus'])
            ->name('transactions.vendor-bank-accounts.status');
        Route::get('/transactions/{transaction}/invoices/create', [VendorInvoiceController::class, 'create'])->name('transactions.invoices.create');
        Route::post('/transactions/{transaction}/invoices', [VendorInvoiceController::class, 'store'])->name('transactions.invoices.store');
        Route::get('/transactions/{transaction}/invoices/{invoice}/edit', [VendorInvoiceController::class, 'edit'])->name('transactions.invoices.edit');
        Route::put('/transactions/{transaction}/invoices/{invoice}', [VendorInvoiceController::class, 'update'])->name('transactions.invoices.update');
        Route::post('/transactions/{transaction}/invoices/{invoice}/confirm-vendor', [VendorInvoiceController::class, 'confirmVendorInvoice'])->name('transactions.invoices.confirm-vendor');
        Route::post('/vendor-invoices/{invoice}/payments', [VendorInvoiceController::class, 'storePayment'])->name('vendor-invoices.payments.store');
        Route::get('/vendor-invoices/{invoice}/transfers/create', [VendorInvoiceController::class, 'xenditPayoutForm'])->name('vendor-invoices.xendit-payouts.create');
        Route::post('/vendor-invoices/{invoice}/transfers', [VendorInvoiceController::class, 'storeXenditPayout'])->name('vendor-invoices.xendit-payouts.store');
        Route::patch('/vendor-invoices/{invoice}/payments/{payment}', [VendorInvoiceController::class, 'updatePayment'])->name('vendor-invoices.payments.update');
        Route::post('/vendor-invoices/{invoice}/payments/{payment}/xendit-refresh', [XenditPayoutController::class, 'refresh'])
            ->name('vendor-invoices.payments.xendit-refresh');
    });
    Route::get('/vendor-invoices/{invoice}/payments/{payment}/evidence', [VendorInvoiceController::class, 'downloadEvidence'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('vendor-invoices.payments.evidence');
    Route::get('/vendor-invoices/{invoice}/payments/{payment}/evidence/preview', [VendorInvoiceController::class, 'previewEvidence'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('vendor-invoices.payments.evidence.preview');
    Route::get('/vendor-invoices/{invoice}/documents/{version}/preview', [VendorInvoiceController::class, 'previewInvoiceDocument'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('vendor-invoices.documents.preview');
    Route::get('/vendor-invoices/{invoice}/documents/{version}/download', [VendorInvoiceController::class, 'downloadInvoiceDocument'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('vendor-invoices.documents.download');
    Route::post('/vendor-invoices/{invoice}/payments/{payment}/xendit-approve', [XenditPayoutController::class, 'approve'])
        ->middleware(['role:supervisor', 'permission:verification.approve'])
        ->name('vendor-invoices.payments.xendit-approve');
    Route::get('/vendor-invoices/{invoice}/summary', [VendorInvoiceController::class, 'downloadSummary'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('vendor-invoices.summary.download');

    Route::get('/transactions/{transaction}/documents/{document}/download', [TransportDocumentController::class, 'download'])
        ->middleware('permission:documents.download')
        ->name('transactions.documents.download');
    Route::get('/transactions/{transaction}/documents/{document}/preview', [TransportDocumentController::class, 'preview'])
        ->middleware('permission:documents.download')
        ->name('transactions.documents.preview');

    Route::middleware('permission:documents.verify')->group(function (): void {
        Route::patch('/transactions/{transaction}/documents/{document}/verify', [TransportDocumentController::class, 'verify'])
            ->middleware('role:supervisor')
            ->name('transactions.documents.verify');
    });

    Route::middleware(['role:supervisor', 'permission:approvals.access'])->group(function (): void {
        Route::get('/approvals', [ApprovalController::class, 'index'])->name('supervisor.approvals.index');
    });

    Route::middleware(['role:supervisor', 'permission:any,verification.approve,verification.reject,verification.revision'])->group(function (): void {
        Route::post('/transactions/{transaction}/approval', [ApprovalController::class, 'decide'])->name('supervisor.approvals.decide');
        Route::patch('/transactions/{transaction}/weighing/{record}/verify/{stage}', [WeighingController::class, 'verifySupervisorStage'])
            ->whereIn('stage', ['tare', 'gross'])
            ->middleware('permission:verification.approve')
            ->name('weighing.supervisor-verify');
        Route::patch('/corrections/{correction}/decision', [ApprovalController::class, 'decideCorrection'])->name('supervisor.corrections.decide');
    });

    Route::middleware('permission:any,weighing.access,weighing.record,weighing.correction')->group(function (): void {
        Route::get('/weighing', [WeighingController::class, 'index'])->name('weighing.index');
    });

    Route::middleware('permission:weighing.record')->group(function (): void {
        Route::get('/transactions/{transaction}/weighing/create', [WeighingController::class, 'create'])->name('weighing.create');
        Route::post('/transactions/{transaction}/weighing', [WeighingController::class, 'store'])->name('weighing.store');
    });

    Route::middleware(['role:timbang', 'permission:weighing.record'])->group(function (): void {
        Route::patch('/transactions/{transaction}/weighing/{record}/verify-tare', [WeighingController::class, 'verifyTare'])
            ->name('weighing.verify-tare');
        Route::patch('/transactions/{transaction}/weighing/{record}/verify-gross', [WeighingController::class, 'verifyGross'])
            ->name('weighing.verify-gross');
    });

    Route::patch('/transactions/{transaction}/weighing/{record}/correct', [WeighingController::class, 'correctValue'])
        ->middleware('permission:any,weighing.record,verification.approve')
        ->name('weighing.correct');

    Route::middleware('permission:weighing.correction')->group(function (): void {
        Route::post('/transactions/{transaction}/weighing/{record}/correction', [WeighingController::class, 'requestCorrection'])->name('weighing.correction.request');
    });
    Route::get('/transactions/{transaction}/weighing/{record}/evidence', [WeighingController::class, 'evidence'])
        ->middleware('permission:documents.download')
        ->name('weighing.evidence');
    Route::get('/transactions/{transaction}/weighing/{record}/evidence-versions/{evidence}', [WeighingController::class, 'evidenceVersion'])
        ->middleware('permission:documents.download')
        ->name('weighing.evidence.version');
    Route::get('/transactions/{transaction}/weighing/{record}/result.pdf', [WeighingController::class, 'resultDocument'])
        ->middleware('permission:any,documents.download,weighing.access,approvals.access')
        ->name('weighing.result-document');

    Route::get('/reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')
        ->name('reports.index');
    Route::get('/reports/export.csv', [ReportController::class, 'export'])
        ->middleware('permission:reports.export')
        ->name('reports.export');
    Route::get('/reports/invoices', [InvoiceReportController::class, 'index'])
        ->middleware('permission:invoices.reports')
        ->name('reports.invoices.index');
    Route::get('/reports/invoices/export.csv', [InvoiceReportController::class, 'export'])
        ->middleware('permission:invoices.reports.export')
        ->name('reports.invoices.export');
    Route::get('/invoice-reminders', [VendorInvoiceReminderController::class, 'index'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('invoices.reminders.index');
    Route::patch('/invoice-reminders/{notificationId}/read', [VendorInvoiceReminderController::class, 'markAsRead'])
        ->middleware('permission:any,invoices.manage,invoices.reports')
        ->name('invoices.reminders.read');

});

Route::middleware(['tab.auth:admin', 'tab.authenticated', 'account.active', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function (): void {
        Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

        Route::get('/dashboard', AdminDashboardController::class)
            ->middleware('permission:dashboard.view')
            ->name('dashboard');
        Route::get('/panduan', [UserGuideController::class, 'internal'])->name('help.center');
        Route::get('/profile', ProfileController::class)
            ->middleware('permission:profile.view')
            ->name('profile.show');
        Route::get('/activities', ActivityLogController::class)
            ->middleware('permission:activity.view')
            ->name('activities.index');
        Route::get('/pengingat-invoice', [VendorInvoiceReminderSettingController::class, 'edit'])
            ->middleware('permission:settings.manage')
            ->name('vendor-invoice-reminders.edit');
        Route::put('/pengingat-invoice', [VendorInvoiceReminderSettingController::class, 'update'])
            ->middleware('permission:settings.manage')
            ->name('vendor-invoice-reminders.update');
        Route::get('/admins', [AdminAccountController::class, 'index'])->middleware('permission:admins.manage')->name('admins.index');
        Route::get('/admins/create', [AdminAccountController::class, 'create'])->middleware('permission:admins.manage')->name('admins.create');
        Route::post('/admins', [AdminAccountController::class, 'store'])->middleware('permission:admins.manage')->name('admins.store');
        Route::get('/admins/{admin}/edit', [AdminAccountController::class, 'edit'])->middleware('permission:admins.manage')->name('admins.edit');
        Route::put('/admins/{admin}', [AdminAccountController::class, 'update'])->middleware('permission:admins.manage')->name('admins.update');
        Route::patch('/admins/{admin}/status', [AdminAccountController::class, 'toggleStatus'])->middleware('permission:admins.manage')->name('admins.status');
        Route::post('/admins/{admin}/password-reset', [AdminAccountController::class, 'sendPasswordResetLink'])->middleware('permission:admins.manage')->name('admins.password-reset');
        Route::post('/access-requests/{accessChangeRequest}/approve', [AdminAccessChangeRequestController::class, 'approve'])
            ->middleware('permission:admins.manage')
            ->name('access-requests.approve');
        Route::post('/access-requests/{accessChangeRequest}/reject', [AdminAccessChangeRequestController::class, 'reject'])
            ->middleware('permission:admins.manage')
            ->name('access-requests.reject');

        Route::get('/users', [UserController::class, 'index'])->middleware('permission:users.view')->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->middleware('permission:users.create')->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->middleware('permission:users.create')->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('permission:users.update')->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->middleware('permission:users.update')->name('users.update');
        Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus'])->middleware('permission:users.deactivate')->name('users.status');
        Route::post('/users/{user}/password-reset', [UserController::class, 'sendPasswordResetLink'])->middleware('permission:users.update')->name('users.password-reset');

        Route::get('/roles', [RolePermissionController::class, 'index'])->middleware('permission:roles.view')->name('roles.index');
        Route::put('/roles/{role}', [RolePermissionController::class, 'update'])->middleware('permission:roles.manage')->name('roles.update');

        Route::get('/master-data/{resource}', [MasterDataController::class, 'index'])->name('master-data.index');
        Route::get('/master-data/{resource}/create', [MasterDataController::class, 'create'])->name('master-data.create');
        Route::post('/master-data/{resource}', [MasterDataController::class, 'store'])->name('master-data.store');
        Route::get('/master-data/{resource}/{record}/edit', [MasterDataController::class, 'edit'])->whereNumber('record')->name('master-data.edit');
        Route::put('/master-data/{resource}/{record}', [MasterDataController::class, 'update'])->whereNumber('record')->name('master-data.update');
        Route::patch('/master-data/{resource}/{record}/status', [MasterDataController::class, 'toggleStatus'])->whereNumber('record')->name('master-data.status');
        Route::delete('/master-data/{resource}/{record}', [MasterDataController::class, 'destroy'])->whereNumber('record')->name('master-data.destroy');

        Route::middleware('permission:master-data.proposals.review')->prefix('pengajuan-data')->name('master-data-proposals.')->group(function (): void {
            Route::get('/', [AdminMasterDataProposalController::class, 'index'])->name('index');
            Route::get('/{proposal}', [AdminMasterDataProposalController::class, 'show'])->whereNumber('proposal')->name('show');
            Route::patch('/{proposal}/approve', [AdminMasterDataProposalController::class, 'approve'])->whereNumber('proposal')->name('approve');
            Route::patch('/{proposal}/reject', [AdminMasterDataProposalController::class, 'reject'])->whereNumber('proposal')->name('reject');
            Route::post('/{proposal}/process', [AdminMasterDataProposalController::class, 'process'])->whereNumber('proposal')->name('process');
        });

        Route::middleware('permission:digital-education.manage')->prefix('konten-publik')->name('public-content.')->group(function (): void {
            Route::get('/', [AdminPublicContentController::class, 'index'])->name('index');
            Route::get('/create', [AdminPublicContentController::class, 'create'])->name('create');
            Route::post('/', [AdminPublicContentController::class, 'store'])->name('store');
            Route::get('/{publicContent}/edit', [AdminPublicContentController::class, 'edit'])->whereNumber('publicContent')->name('edit');
            Route::put('/{publicContent}', [AdminPublicContentController::class, 'update'])->whereNumber('publicContent')->name('update');
            Route::delete('/{publicContent}', [AdminPublicContentController::class, 'destroy'])->whereNumber('publicContent')->name('destroy');
        });

        Route::middleware('permission:digital-education.manage')->prefix('digitalisasi-edukasi')->name('digital-education.')->group(function (): void {
            Route::get('/kuis', [EducationQuizQuestionController::class, 'index'])->name('quiz.index');
            Route::get('/kuis/create', [EducationQuizQuestionController::class, 'create'])->name('quiz.create');
            Route::post('/kuis', [EducationQuizQuestionController::class, 'store'])->name('quiz.store');
            Route::get('/kuis/{question}/edit', [EducationQuizQuestionController::class, 'edit'])->whereNumber('question')->name('quiz.edit');
            Route::put('/kuis/{question}', [EducationQuizQuestionController::class, 'update'])->whereNumber('question')->name('quiz.update');
            Route::delete('/kuis/{question}', [EducationQuizQuestionController::class, 'destroy'])->whereNumber('question')->name('quiz.destroy');
            Route::get('/simulasi-tonase', [TonnageSimulatorSettingController::class, 'edit'])->name('simulator.edit');
            Route::put('/simulasi-tonase', [TonnageSimulatorSettingController::class, 'update'])->name('simulator.update');
        });

        Route::middleware('permission:public-pages.manage')
            ->prefix('halaman-publik/{page}')
            ->name('public-pages.')
            ->group(function (): void {
                Route::get('/', [PublicPageSectionController::class, 'index'])->name('index');
                Route::get('/blok/create', [PublicPageSectionController::class, 'create'])->name('sections.create');
                Route::post('/blok', [PublicPageSectionController::class, 'store'])->name('sections.store');
                Route::get('/blok/{section}/edit', [PublicPageSectionController::class, 'edit'])->whereNumber('section')->name('sections.edit');
                Route::put('/blok/{section}', [PublicPageSectionController::class, 'update'])->whereNumber('section')->name('sections.update');
                Route::patch('/blok/{section}/publication', [PublicPageSectionController::class, 'togglePublication'])
                    ->whereNumber('section')
                    ->name('sections.toggle-publication');
                Route::delete('/blok/{section}', [PublicPageSectionController::class, 'destroy'])->whereNumber('section')->name('sections.destroy');
                Route::post('/konten/{sectionKey}', [PublicPageSectionController::class, 'saveContent'])
                    ->where('sectionKey', '[a-z0-9-]+')
                    ->name('content.save');
                Route::delete('/konten/{sectionKey}', [PublicPageSectionController::class, 'resetContent'])
                    ->where('sectionKey', '[a-z0-9-]+')
                    ->name('content.reset');
            });
    });
