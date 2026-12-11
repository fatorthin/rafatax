<?php


use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\NeracaLajurController;
use App\Http\Controllers\NeracaLajurPiutangController;
use App\Http\Controllers\MouPrintViewController;
use App\Http\Controllers\InvoicePrintController;
use App\Http\Controllers\ExportPayrollController;
use App\Http\Controllers\PayrollWhatsAppController;
use App\Http\Controllers\ExportAttendanceController;
use App\Http\Controllers\DaftarAktivaExportController;
use App\Http\Controllers\CashReferenceMonthController;
use App\Http\Controllers\CaseProjectDocumentController;
use App\Http\Controllers\EofficeLetterPdfController;
use App\Filament\Resources\MouResource\Pages\CostListMou;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Redirect / to public homepage or desired location
// Route::get('/', fn () => view('welcome'));

// Unified login entry: /login -> app panel login


Route::get('/', function () {
    return redirect('/login');
});

Route::get('/admin/login', function () {
    return redirect('/login');
});

Route::get('/app/login', function () {
    return redirect('/login');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});

// Redirect root ke app panel jika sudah login
Route::get('/home', function () {
    return redirect('/app');
})->middleware('auth');

Route::get('/test-mou', function () {
    return view('format-mous.spk-tahunan-pt');
});

Route::middleware(['auth'])->group(function () {
    Route::resource('activity-logs', ActivityLogController::class)->only(['index', 'show']);
    Route::get('activity-logs/filter', [ActivityLogController::class, 'filter'])->name('activity-logs.filter');

    // Neraca Lajur Export & Save
    Route::get('/neraca-lajur/export', [NeracaLajurController::class, 'export'])->name('neraca-lajur.export');
    Route::get('/neraca-lajur/save-cutoff', [NeracaLajurController::class, 'saveCutOff'])->name('neraca-lajur.save-cutoff');

    // Neraca Lajur Piutang Export & Detail (Bank, BMT, Kas Besar, Kas Kecil, Jurnal Pendapatan) & Cut-Off
    Route::get('/neraca-lajur-piutang/export-detail-jp', [NeracaLajurPiutangController::class, 'exportDetailJP'])->name('neraca-lajur-piutang.export-detail-jp');
    Route::get('/neraca-lajur-piutang/export', [NeracaLajurPiutangController::class, 'exportNeraca'])->name('neraca-lajur-piutang.export');
    Route::get('/neraca-lajur-piutang/save-cutoff', [NeracaLajurPiutangController::class, 'saveCutOff'])->name('neraca-lajur-piutang.save-cutoff');
    Route::get('/neraca-lajur-piutang/detail-bank', [NeracaLajurPiutangController::class, 'detailBank'])->name('neraca-lajur-piutang.detail-bank');
    Route::get('/neraca-lajur-piutang/detail-bank/export', [NeracaLajurPiutangController::class, 'exportDetailBank'])->name('neraca-lajur-piutang.detail-bank.export');
    Route::get('/neraca-lajur-piutang/detail-bmt', [NeracaLajurPiutangController::class, 'detailBmt'])->name('neraca-lajur-piutang.detail-bmt');
    Route::get('/neraca-lajur-piutang/detail-bmt/export', [NeracaLajurPiutangController::class, 'exportDetailBmt'])->name('neraca-lajur-piutang.detail-bmt.export');
    Route::get('/neraca-lajur-piutang/detail-kas-besar', [NeracaLajurPiutangController::class, 'detailKasBesar'])->name('neraca-lajur-piutang.detail-kas-besar');
    Route::get('/neraca-lajur-piutang/detail-kas-besar/export', [NeracaLajurPiutangController::class, 'exportDetailKasBesar'])->name('neraca-lajur-piutang.detail-kas-besar.export');
    Route::get('/neraca-lajur-piutang/detail-kas-kecil', [NeracaLajurPiutangController::class, 'detailKasKecil'])->name('neraca-lajur-piutang.detail-kas-kecil');
    Route::get('/neraca-lajur-piutang/detail-kas-kecil/export', [NeracaLajurPiutangController::class, 'exportDetailKasKecil'])->name('neraca-lajur-piutang.detail-kas-kecil.export');
    Route::get('/neraca-lajur-piutang/detail-jurnal-pendapatan', [NeracaLajurPiutangController::class, 'detailJurnalPendapatan'])->name('neraca-lajur-piutang.detail-jurnal-pendapatan');
    Route::get('/neraca-lajur-piutang/detail-jurnal-pendapatan/export', [NeracaLajurPiutangController::class, 'exportDetailJurnalPendapatan'])->name('neraca-lajur-piutang.detail-jurnal-pendapatan.export');
    Route::post('/neraca-lajur-piutang/update-transaction', [NeracaLajurPiutangController::class, 'updateTransaction'])->name('neraca-lajur-piutang.update-transaction');

    // Neraca Export
    Route::get('/neraca/export', [\App\Http\Controllers\NeracaController::class, 'export'])->name('neraca.export');
});

Route::get('/mou/{id}/print-view', [MouPrintViewController::class, 'show'])->name('mou.print.view');
Route::get('/mou/{id}/document/{filename?}', [MouPrintViewController::class, 'streamPublicPdf'])->name('mou.pdf.document');
Route::get('/mou/{id}/pdf/download', [MouPrintViewController::class, 'downloadPdf'])->name('mou.pdf.download')->middleware('auth');
Route::get('/mou/{id}/pdf/preview', [MouPrintViewController::class, 'previewPdf'])->name('mou.pdf.preview')->middleware('auth');
Route::get('/mou/{id}/pdf/test', [MouPrintViewController::class, 'previewPdfTest'])->name('mou.pdf.test')->middleware('auth');
Route::get('/invoices/{id}/document/{filename?}', [InvoicePrintController::class, 'streamPublicPdf'])->name('invoices.pdf.document');
Route::get('/invoices/{id}/preview', [InvoicePrintController::class, 'preview'])->name('invoices.preview')->middleware('auth');
Route::get('/invoices/{id}/pdf', [InvoicePrintController::class, 'download'])->name('invoices.pdf')->middleware('auth');
Route::get('/invoices/{id}/jpg', [InvoicePrintController::class, 'previewJpg'])->name('invoices.jpg')->middleware('auth');
Route::get('/daftar-aktiva/export/{bulan}/{tahun}', [DaftarAktivaExportController::class, 'export'])->name('daftar-aktiva.export');
Route::get('/exports/attendance/monthly', [ExportAttendanceController::class, 'exportMonthly'])
    ->name('exports.attendance.monthly');

Route::get('/exports/payroll/{payroll}/excel', [ExportPayrollController::class, 'exportDetailExcel'])
    ->name('exports.payroll.excel');

Route::get('/exports/payroll-detail/{detail}/payslip', [ExportPayrollController::class, 'payslipPdf'])
    ->name('exports.payroll.payslip');

Route::get('/exports/payroll-bonus-detail/{detail}/slip', [\App\Http\Controllers\PayrollBonusExportController::class, 'downloadSlip'])
    ->name('exports.payroll-bonus.slip')
    ->middleware('auth');

Route::post('/payroll-detail/{detail}/send-whatsapp', [PayrollWhatsAppController::class, 'sendPayslip'])
    ->name('payroll.send-whatsapp')
    ->middleware('auth');

Route::post('/payroll-detail/{detail}/send-whatsapp-pdf', [PayrollWhatsAppController::class, 'sendPayslipWithPdf'])
    ->name('payroll.send-whatsapp-pdf')
    ->middleware('auth');

Route::get('/case-projects/{id}/dokumen-kuasa/preview', [CaseProjectDocumentController::class, 'previewDokumenKuasa'])
    ->name('case-projects.dokumen-kuasa.preview')
    ->middleware('auth');

Route::get('/case-projects/{id}/dokumen-kuasa/download', [CaseProjectDocumentController::class, 'downloadDokumenKuasa'])
    ->name('case-projects.dokumen-kuasa.download')
    ->middleware('auth');

// Route untuk panel App
Route::post('/app/payroll-detail/{detail}/send-wablas', [PayrollWhatsAppController::class, 'sendPayslipWithPdf'])
    ->name('app.payroll.send-wablas')
    ->middleware('auth');

// Download Payroll Slip
Route::get('/payroll-detail/{detail}/download-slip', [PayrollWhatsAppController::class, 'downloadSlip'])
    ->name('payroll.download-slip')
    ->middleware('auth');

// Cash Reference Month Detail - Custom View
Route::get('/cash-reference/{id}/month-detail', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'show'])
    ->name('cash-reference.month-detail')
    ->middleware('auth');

Route::get('/piutang-per-client/{id}/detail', [\App\Http\Controllers\PiutangDetailController::class, 'show'])
    ->name('piutang-per-client.detail')
    ->middleware('auth');

Route::get('/piutang-category-mou/{id}/detail', [\App\Http\Controllers\PiutangCategoryMouController::class, 'show'])
    ->name('piutang-category-mou.detail')
    ->middleware('auth');

Route::get('/piutang-category-mou/{id}/export-detail', [\App\Http\Controllers\PiutangCategoryMouController::class, 'exportDetail'])
    ->name('piutang-category-mou.export-detail')
    ->middleware('auth');

Route::get('/piutang-category-mou/export-summary', [\App\Http\Controllers\PiutangCategoryMouController::class, 'exportSummary'])
    ->name('piutang-category-mou.export-summary')
    ->middleware('auth');

Route::post('/piutang-per-client/{id}/saldo-awal', [\App\Http\Controllers\PiutangDetailController::class, 'updateSaldoAwal'])
    ->name('piutang-per-client.saldo-awal.update')
    ->middleware('auth');

Route::post('/piutang-per-client/invoice/{invoiceId}/update-date', [\App\Http\Controllers\PiutangDetailController::class, 'updateInvoiceDate'])
    ->name('piutang-per-client.invoice.update-date')
    ->middleware('auth');

Route::get('/piutang-lama-per-client/{id}/detail', [\App\Http\Controllers\PiutangLamaDetailController::class, 'show'])
    ->name('piutang-lama-per-client.detail')
    ->middleware('auth');

Route::post('/piutang-lama-per-client/{id}/saldo-awal', [\App\Http\Controllers\PiutangLamaDetailController::class, 'updateSaldoAwal'])
    ->name('piutang-lama-per-client.saldo-awal.update')
    ->middleware('auth');

Route::get('/cash-reference/{id}/month-detail/export', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'export'])
    ->name('cash-reference.month-detail.export')
    ->middleware('auth');

Route::post('/cash-reference/{id}/transaction/store', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'store'])
    ->name('cash-reference.transaction.store')
    ->middleware('auth');

Route::put('/cash-reference/transaction/{transactionId}/update', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'update'])
    ->name('cash-reference.transaction.update')
    ->middleware('auth');

Route::delete('/cash-reference/{id}/transaction/{transactionId}/delete', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'destroy'])
    ->name('cash-reference.transaction.delete')
    ->middleware('auth');

Route::post('/cash-reference/transaction/reorder', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'reorder'])
    ->name('cash-reference.transaction.reorder')
    ->middleware('auth');

Route::get('/invoices/search', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'searchInvoices'])
    ->name('invoices.search')
    ->middleware('auth');

Route::post('/cash-reference/transaction/{transactionId}/link-invoice', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'linkInvoice'])
    ->name('cash-reference.transaction.link-invoice')
    ->middleware('auth');

Route::get('/clients/search', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'searchClients'])
    ->name('clients.search')
    ->middleware('auth');

Route::post('/cash-reference/transaction/{transactionId}/link-client', [\App\Http\Controllers\CashReferenceMonthDetailController::class, 'linkClient'])
    ->name('cash-reference.transaction.link-client')
    ->middleware('auth');

Route::get('/memos/{id}/document/{filename?}', [App\Http\Controllers\MemoPrintController::class, 'streamPublicPdf'])->name('memos.pdf.document');
Route::get('/memos/{id}/pdf', [App\Http\Controllers\MemoPrintController::class, 'previewPdf'])->name('memos.pdf')->middleware('auth');
Route::get('/memos/{id}/pdf/download', [App\Http\Controllers\MemoPrintController::class, 'downloadPdf'])->name('memos.pdf.download')->middleware('auth');

Route::middleware('auth')->prefix('eoffice/letters')->name('eoffice.letters.')->group(function () {
    Route::get('/{letter}/preview', [EofficeLetterPdfController::class, 'preview'])->name('preview');
    Route::get('/{letter}/download', [EofficeLetterPdfController::class, 'download'])->name('download');
});

// Route khusus untuk menjalankan queue worker via HTTP (karena kendala cron job CLI)
// Akses: https://domain.com/run-queue-worker?key=rafatax-secret-worker
Route::get('/run-queue-worker', function () {
    // Simple security check
    if (request('key') !== 'rafatax-secret-worker') {
        abort(403, 'Unauthorized');
    }

    @set_time_limit(120);
    @ini_set('max_execution_time', '120');

    try {
        // Jalankan worker untuk antrian whatsapp & default
        // Batasi hanya berjalan max 20 detik agar tidak timeout gateway web server (biasanya 30-60s)
        \Illuminate\Support\Facades\Artisan::call('queue:work', [
            '--queue' => 'whatsapp,default',
            '--stop-when-empty' => true,
            '--max-time' => 20, // Stop before web server gateway timeout
            '--tries' => 3
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Queue worker executed successfully',
            'output' => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
});

// Route khusus untuk menjalankan update invoice overdue via HTTP (cron job Hostinger)
// Akses: https://domain.com/run-invoice-overdue?key=rafatax-secret-worker
Route::get('/run-invoice-overdue', function () {
    if (request('key') !== 'rafatax-secret-worker') {
        abort(403, 'Unauthorized');
    }

    try {
        \Illuminate\Support\Facades\Artisan::call('invoices:update-overdue');

        return response()->json([
            'success' => true,
            'message' => 'Invoice overdue update executed successfully',
            'output'  => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
});

// Route khusus untuk menjalankan hitung depresiasi aktiva tetap via HTTP (cron job Hostinger)
// Akses: https://keu.rafatax.id/run-generate-depreciation?key=rafatax-secret-worker
Route::get('/run-generate-depreciation', function () {
    if (request('key') !== 'rafatax-secret-worker') {
        abort(403, 'Unauthorized');
    }

    try {
        $params = [];
        if (request()->filled('periode')) {
            $params['--periode'] = request('periode');
        }

        \Illuminate\Support\Facades\Artisan::call('aktiva:generate-depreciation', $params);

        return response()->json([
            'success' => true,
            'message' => 'Hitung depresiasi aktiva tetap executed successfully',
            'output'  => \Illuminate\Support\Facades\Artisan::output()
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage()
        ], 500);
    }
});

