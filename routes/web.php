<?php

use App\Http\Controllers\PrintQrController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

Route::middleware(['auth', EnsureUserIsActive::class])->group(function (): void {
    Route::get('/print-qr', PrintQrController::class)->name('print.qr');
    Route::post('/print-qr/mark-printed', [PrintQrController::class, 'markPrinted'])
        ->name('print.qr.mark-printed');
    Route::get('/print-qr/export-ptouch', [PrintQrController::class, 'exportPtouchCsv'])
        ->name('print.qr.export-ptouch');
    Route::get('/print-qr/export-ptouch-xlsx', [PrintQrController::class, 'exportPtouchXlsx'])
        ->name('print.qr.export-ptouch-xlsx');
    Route::get('/print-qr/export-ptouch-lbx', [PrintQrController::class, 'exportPtouchLbx'])
        ->name('print.qr.export-ptouch-lbx');
    Route::get('/print-qr/export-ptouch-lbxs', [PrintQrController::class, 'exportPtouchLbxs'])
        ->name('print.qr.export-ptouch-lbxs');
    Route::get('/print-qr/export-ptouch-zip', [PrintQrController::class, 'exportPtouchZip'])
        ->name('print.qr.export-ptouch-zip');

    Route::get('/files/loans/{loan}/return-photo', [PrivateFileController::class, 'loanReturnPhoto'])
        ->name('files.loans.return-photo');

    Route::get('/files/loan-returns/{loanReturn}/photo', [PrivateFileController::class, 'loanReturnBatchPhoto'])
        ->name('files.loan-returns.photo');

    Route::get('/files/damage-tickets/{damageTicket}/photo', [PrivateFileController::class, 'damageTicketPhoto'])
        ->name('files.damage-tickets.photo');

    Route::get('/files/procurements/{procurement}/photos/{index}', [PrivateFileController::class, 'procurementPhoto'])
        ->whereNumber('index')
        ->name('files.procurements.photo');
});

Route::redirect('/login', '/admin/login')->name('login');
