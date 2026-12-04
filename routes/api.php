<?php

use App\Http\Controllers\Api\AuthenticationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\TransportTransactionController;
use App\Http\Controllers\Api\WeighingController;
use App\Http\Controllers\Operational\TransportDocumentController;
use App\Http\Middleware\EnsureApiAccountIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->group(function (): void {
        Route::post('/auth/login', [AuthenticationController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('auth.login');

        Route::middleware('auth:sanctum')
            ->prefix('auth')
            ->name('auth.')
            ->group(function (): void {
                Route::get('/me', [AuthenticationController::class, 'show'])
                    ->middleware(EnsureApiAccountIsActive::class)
                    ->name('me');
                Route::post('/logout', [AuthenticationController::class, 'destroy'])
                    ->name('logout');
            });

        Route::get('/dashboard', DashboardController::class)
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:dashboard.view',
            ])
            ->name('dashboard');

        Route::get('/transactions', [TransportTransactionController::class, 'index'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transactions.view',
            ])
            ->name('transactions.index');

        Route::get('/transactions/options', [TransportTransactionController::class, 'options'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:any,transport.create,transport.update',
            ])
            ->name('transactions.options');
        Route::post('/transactions', [TransportTransactionController::class, 'store'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.create',
            ])
            ->name('transactions.store');
        Route::get('/transactions/{transaction}', [TransportTransactionController::class, 'show'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:any,transactions.view,weighing.access,weighing.record',
            ])
            ->whereNumber('transaction')
            ->name('transactions.show');
        Route::put('/transactions/{transaction}', [TransportTransactionController::class, 'update'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.update',
            ])
            ->whereNumber('transaction')
            ->name('transactions.update');
        Route::patch('/transactions/{transaction}/in-transit', [TransportTransactionController::class, 'markInTransit'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.update',
            ])
            ->whereNumber('transaction')
            ->name('transactions.in-transit');
        Route::patch('/transactions/{transaction}/send-to-weighing', [TransportTransactionController::class, 'sendToWeighing'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.submit',
            ])
            ->whereNumber('transaction')
            ->name('transactions.send-to-weighing');
        Route::patch('/transactions/{transaction}/loading-complete', [TransportTransactionController::class, 'markLoadingComplete'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.update',
            ])
            ->whereNumber('transaction')
            ->name('transactions.loading-complete');
        Route::patch('/transactions/{transaction}/monitoring', [TransportTransactionController::class, 'submitForMonitoring'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.submit',
            ])
            ->whereNumber('transaction')
            ->name('transactions.monitoring');
        Route::patch('/transactions/{transaction}/cancel', [TransportTransactionController::class, 'cancel'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:transport.update',
            ])
            ->whereNumber('transaction')
            ->name('transactions.cancel');

        Route::middleware([
            'auth:sanctum',
            EnsureApiAccountIsActive::class,
            'permission:weighing.record',
        ])->group(function (): void {
            Route::post('/transactions/{transaction}/weighings/tare', [WeighingController::class, 'recordTare'])
                ->whereNumber('transaction')
                ->name('transactions.weighings.tare');
            Route::post('/transactions/{transaction}/weighings/gross', [WeighingController::class, 'recordGross'])
                ->whereNumber('transaction')
                ->name('transactions.weighings.gross');
            Route::patch('/transactions/{transaction}/weighings/{record}/verify-tare', [WeighingController::class, 'verifyTare'])
                ->whereNumber('transaction')
                ->whereNumber('record')
                ->name('transactions.weighings.verify-tare');
            Route::patch('/transactions/{transaction}/weighings/{record}/verify-gross', [WeighingController::class, 'verifyGross'])
                ->whereNumber('transaction')
                ->whereNumber('record')
                ->name('transactions.weighings.verify-gross');
        });
        Route::patch('/transactions/{transaction}/weighings/{record}/correct', [WeighingController::class, 'correct'])
            ->middleware('permission:any,weighing.record,verification.approve')
            ->whereNumber('transaction')
            ->whereNumber('record')
            ->name('transactions.weighings.correct');
        Route::patch('/transactions/{transaction}/weighing-approval', [WeighingController::class, 'decide'])
            ->middleware([
                'role:supervisor',
                'permission:any,verification.approve,verification.reject,verification.revision',
            ])
            ->whereNumber('transaction')
            ->name('transactions.weighing-approval');
        Route::get('/transactions/{transaction}/weighings/{record}/document', [WeighingController::class, 'resultDocument'])
            ->middleware('permission:any,documents.download,weighing.access,approvals.access')
            ->whereNumber('transaction')
            ->whereNumber('record')
            ->name('transactions.weighings.document');

        Route::post('/transactions/{transaction}/documents', [TransportDocumentController::class, 'store'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:documents.manage',
            ])
            ->whereNumber('transaction')
            ->name('transactions.documents.store');
        Route::post('/transactions/{transaction}/documents/{document}/replace', [TransportDocumentController::class, 'replace'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:documents.manage',
            ])
            ->whereNumber('transaction')
            ->whereNumber('document')
            ->name('transactions.documents.replace');
        Route::delete('/transactions/{transaction}/documents/{document}', [TransportDocumentController::class, 'archive'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:documents.manage',
            ])
            ->whereNumber('transaction')
            ->whereNumber('document')
            ->name('transactions.documents.archive');
        Route::get('/transactions/{transaction}/documents/{document}/download', [TransportDocumentController::class, 'download'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:documents.download',
            ])
            ->whereNumber('transaction')
            ->whereNumber('document')
            ->name('transactions.documents.download');
        Route::get('/transactions/{transaction}/documents/{document}/preview', [TransportDocumentController::class, 'preview'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'permission:documents.download',
            ])
            ->whereNumber('transaction')
            ->whereNumber('document')
            ->name('transactions.documents.preview');
        Route::patch('/transactions/{transaction}/documents/{document}/verify', [TransportDocumentController::class, 'verify'])
            ->middleware([
                'auth:sanctum',
                EnsureApiAccountIsActive::class,
                'role:supervisor',
                'permission:documents.verify',
            ])
            ->whereNumber('transaction')
            ->whereNumber('document')
            ->name('transactions.documents.verify');
    });
