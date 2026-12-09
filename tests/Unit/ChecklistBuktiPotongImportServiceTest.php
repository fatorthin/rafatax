<?php

namespace Tests\Unit;

use App\Services\ChecklistBuktiPotongImportService;
use App\Services\WhatsAppGatewayService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Mockery;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ChecklistBuktiPotongImportServiceTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pph23_import_tests_' . uniqid();
        mkdir($this->tempDir, 0777, true);

        Schema::dropIfExists('cost_list_invoices');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('mous');
        Schema::dropIfExists('memos');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('activity_logs');

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->nullable();
            $table->string('type')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('mous', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('memos', function (Blueprint $table) {
            $table->id();
            $table->string('nama_klien')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mou_id')->nullable();
            $table->unsignedBigInteger('memo_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('invoice_number');
            $table->string('description')->nullable();
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->string('invoice_status')->default('unpaid');
            $table->string('invoice_type')->default('pt');
            $table->boolean('is_include_pph23')->default(false);
            $table->boolean('is_send_invoice')->default(false);
            $table->date('send_invoice_date')->nullable();
            $table->boolean('is_pph23_checked')->default(false);
            $table->date('tanggal_bukti_potong_pph23')->nullable();
            $table->string('link_bukti_potong_pph23')->nullable();
            $table->double('nominal_bukti_potong_pph23')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('cost_list_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('mou_id')->nullable();
            $table->unsignedBigInteger('invoice_id');
            $table->unsignedBigInteger('coa_id')->nullable();
            $table->string('description')->nullable();
            $table->double('amount')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id')->nullable();
            $table->text('old_data')->nullable();
            $table->text('new_data')->nullable();
            $table->string('ip_address')->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);

        parent::tearDown();
    }

    public function test_preview_and_execute_aggregates_multi_row_invoices_and_skips_already_checked(): void
    {
        $ptClientId = DB::table('clients')->insertGetId([
            'company_name' => 'PT Maju Bersama',
            'type' => 'pt',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $kkpClientId = DB::table('clients')->insertGetId([
            'company_name' => 'Klien Pribadi KKP',
            'type' => 'kkp',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ptMouId = DB::table('mous')->insertGetId(['client_id' => $ptClientId]);
        $kkpMouId = DB::table('mous')->insertGetId(['client_id' => $kkpClientId]);

        // 1. Multi-row PT invoice (unchecked) -> 3 rows of 46,939 = 140,817 (calc 6,900,000/98*2 = 140,816 -> diff 1 <= 10)
        $invMultiId = DB::table('invoices')->insertGetId([
            'mou_id' => $ptMouId,
            'invoice_number' => 'INV/085/PT/BTH/V/2026',
            'invoice_date' => '2026-05-20',
            'invoice_type' => 'pt',
            'is_pph23_checked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cost_list_invoices')->insert([
            'mou_id' => $ptMouId,
            'invoice_id' => $invMultiId,
            'amount' => 6900000,
        ]);

        // 2. Discrepancy PT invoice (unchecked) -> total 2,250,000 => calc 45,918, excel 15,306
        $invDiscId = DB::table('invoices')->insertGetId([
            'client_id' => $ptClientId,
            'invoice_number' => 'INV/065/PT/BTH/V/2026',
            'invoice_date' => '2026-05-15',
            'invoice_type' => 'pt',
            'is_pph23_checked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cost_list_invoices')->insert([
            'invoice_id' => $invDiscId,
            'amount' => 2250000,
        ]);

        // 3. Already checked PT invoice -> must be skipped and untouched
        $invCheckedId = DB::table('invoices')->insertGetId([
            'mou_id' => $ptMouId,
            'invoice_number' => 'INV/013/PT/BTH/V/2026',
            'invoice_date' => '2026-05-04',
            'invoice_type' => 'pt',
            'is_pph23_checked' => true,
            'tanggal_bukti_potong_pph23' => '2026-06-01',
            'nominal_bukti_potong_pph23' => 25510,
            'link_bukti_potong_pph23' => 'https://example.com/bp-013',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cost_list_invoices')->insert([
            'mou_id' => $ptMouId,
            'invoice_id' => $invCheckedId,
            'amount' => 1250000,
        ]);

        // 4. PT invoice whose MoU client is KKP -> must STILL be included because invoice_type = 'pt'
        $invPtWithKkpClientId = DB::table('invoices')->insertGetId([
            'mou_id' => $kkpMouId,
            'invoice_number' => 'INV/001/PT/BTH/VI/2026',
            'invoice_date' => '2026-06-01',
            'invoice_type' => 'pt',
            'is_pph23_checked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cost_list_invoices')->insert([
            'mou_id' => $kkpMouId,
            'invoice_id' => $invPtWithKkpClientId,
            'amount' => 2750000,
        ]);

        // 5. Out-of-scope invoice (invoice_type = 'kkp')
        $invOutOfScopeId = DB::table('invoices')->insertGetId([
            'mou_id' => $ptMouId,
            'invoice_number' => 'INV/002/KKP/BTH/VI/2026',
            'invoice_date' => '2026-06-01',
            'invoice_type' => 'kkp',
            'is_pph23_checked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('cost_list_invoices')->insert([
            'mou_id' => $ptMouId,
            'invoice_id' => $invOutOfScopeId,
            'amount' => 1000000,
        ]);

        // Build multi-sheet Excel where sheet 2 is active, so service must pick 'Rincian Bukti Potong'
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rincian Bukti Potong');

        $sheet->fromArray(['tgl_bukti_potong', 'nominal', 'no_invoice'], null, 'A1');

        // Row 2: Excel date serial (6/1/2026) & already checked invoice (with different nominal to confirm skip)
        $sheet->setCellValue('A2', ExcelDate::PHPToExcel(new \DateTime('2026-06-01')));
        $sheet->getStyle('A2')->getNumberFormat()->setFormatCode('M/D/YYYY');
        $sheet->setCellValue('B2', 99999);
        $sheet->setCellValue('C2', 'INV/013/PT/BTH/V/2026');

        // Row 3, 4, 6 (non-adjacent!): INV/085/PT/BTH/V/2026 with mixed date formats & formatted string nominal
        $sheet->setCellValue('A3', ExcelDate::PHPToExcel(new \DateTime('2026-06-10')));
        $sheet->getStyle('A3')->getNumberFormat()->setFormatCode('M/D/YYYY');
        $sheet->setCellValue('B3', ' 46,939 ');
        $sheet->setCellValue('C3', 'INV/085/PT/BTH/V/2026');

        $sheet->setCellValue('A4', '6/11/2026');
        $sheet->setCellValue('B4', 46939);
        $sheet->setCellValue('C4', 'INV/085/PT/BTH/V/2026');

        // Row 5: Discrepancy invoice
        $sheet->setCellValue('A5', '6/1/2026');
        $sheet->setCellValue('B5', 'Rp 15.306');
        $sheet->setCellValue('C5', 'inv/065/pt/bth/v/2026');

        // Row 6: Third piece of INV/085/PT/BTH/V/2026 (non-adjacent)
        $sheet->setCellValue('A6', '6/11/2026');
        $sheet->setCellValue('B6', 46939);
        $sheet->setCellValue('C6', 'INV/085/PT/BTH/V/2026');

        // Row 7: Not found invoice
        $sheet->setCellValue('A7', '6/30/2026');
        $sheet->setCellValue('B7', 71429);
        $sheet->setCellValue('C7', 'INV/011/PT/BTH/II/2026');

        // Row 8: PT invoice with KKP client (included because invoice_type = 'pt')
        $sheet->setCellValue('A8', '6/30/2026');
        $sheet->setCellValue('B8', 56122);
        $sheet->setCellValue('C8', 'INV/001/PT/BTH/VI/2026');

        // Row 9: Out-of-scope invoice (invoice_type = 'kkp')
        $sheet->setCellValue('A9', '6/30/2026');
        $sheet->setCellValue('B9', 20408);
        $sheet->setCellValue('C9', 'INV/002/KKP/BTH/VI/2026');

        // Row 10: Invalid row (bad date and nominal)
        $sheet->setCellValue('A10', 'bukan-tanggal');
        $sheet->setCellValue('B10', '-');
        $sheet->setCellValue('C10', 'INV/999/PT/BTH/VI/2026');

        // Second sheet made active to verify sheet selection by name
        $secondSheet = $spreadsheet->createSheet();
        $secondSheet->setTitle('Rekap per Masa');
        $secondSheet->fromArray(['Masa Pajak', 'Total'], null, 'A1');
        $spreadsheet->setActiveSheetIndex(1);

        $filePath = $this->tempDir . DIRECTORY_SEPARATOR . 'test_import.xlsx';
        (new Xlsx($spreadsheet))->save($filePath);

        $service = new ChecklistBuktiPotongImportService();
        $preview = $service->preview($filePath);

        $this->assertSame('Rincian Bukti Potong', $preview['sheet_name']);
        $this->assertSame(9, $preview['total_data_rows']);
        $this->assertSame(3, $preview['summary']['ready_count']);
        $this->assertSame(1, $preview['summary']['already_checked_count']);
        $this->assertSame(1, $preview['summary']['not_found_count']);
        $this->assertSame(1, $preview['summary']['out_of_scope_count']);
        $this->assertSame(1, $preview['summary']['invalid_rows_count']);
        $this->assertSame(1, $preview['summary']['discrepancy_count']);

        $readyByNumber = collect($preview['ready'])->keyBy('invoice_number');

        $multi = $readyByNumber->get('INV/085/PT/BTH/V/2026');
        $this->assertNotNull($multi);
        $this->assertSame(140817.0, $multi['nominal']);
        $this->assertSame('2026-06-11', $multi['tgl_bukti_potong']);
        $this->assertTrue($multi['has_multiple_dates']);
        $this->assertSame(3, $multi['row_count']);
        $this->assertFalse($multi['has_discrepancy']);

        $disc = $readyByNumber->get('INV/065/PT/BTH/V/2026');
        $this->assertNotNull($disc);
        $this->assertSame(15306.0, $disc['nominal']);
        $this->assertSame('2026-06-01', $disc['tgl_bukti_potong']);
        $this->assertTrue($disc['has_discrepancy']);

        $ptWithKkpClient = $readyByNumber->get('INV/001/PT/BTH/VI/2026');
        $this->assertNotNull($ptWithKkpClient);
        $this->assertSame(56122.0, $ptWithKkpClient['nominal']);

        // Render preview with manual skip checked on discrepancy invoice
        $previewHtml = view('filament.components.checklist-pph23-import-preview', [
            'preview' => $preview,
            'error' => null,
            'skippedInvoiceIds' => [(string) $invDiscId],
        ])->render();

        $this->assertStringContainsString('skippedImportInvoiceIds', $previewHtml);
        $this->assertStringContainsString('Ditandai Lewati', $previewHtml);
        $this->assertStringContainsString('1 sudah checklist &bull; 1 ditandai lewati', $previewHtml);
        $this->assertStringContainsString('sendSkippedReportToWhatsapp', $previewHtml);

        // Verify WhatsApp report text and sending to default target (+62 819-9269-0202)
        $reportText = $service->buildWhatsappSkippedReport($preview, [(string) $invDiscId]);
        $this->assertNotNull($reportText);
        $this->assertStringContainsString('1. Ditandai Lewati (Perlu Konfirmasi) - 1 invoice:', $reportText);
        $this->assertStringContainsString('INV/065/PT/BTH/V/2026', $reportText);
        $this->assertStringContainsString('2. Sudah Ter-checklist Sebelumnya - 1 invoice:', $reportText);
        $this->assertStringContainsString('INV/013/PT/BTH/V/2026', $reportText);
        $this->assertStringContainsString('3. Tidak Dapat Diimport - 3 item:', $reportText);
        $this->assertStringContainsString('INV/011/PT/BTH/II/2026', $reportText);
        $this->assertStringContainsString('INV/002/KKP/BTH/VI/2026', $reportText);
        $this->assertStringContainsString('Baris #10', $reportText);

        $mockGateway = Mockery::mock(WhatsAppGatewayService::class);
        $mockGateway->shouldReceive('sendMessage')
            ->once()
            ->with('+62 819-9269-0202', $reportText)
            ->andReturn(['success' => true, 'message' => 'Pesan berhasil terkirim']);

        $waResult = $service->sendSkippedReportToWhatsapp(
            $preview,
            [(string) $invDiscId],
            ChecklistBuktiPotongImportService::DEFAULT_WHATSAPP_REPORT_PHONE,
            $mockGateway
        );
        $this->assertTrue($waResult['sent']);
        $this->assertFalse($waResult['empty']);

        // Execute ready items with manual skip on $invDiscId (plus pass the already-checked ID manually to verify execute() protects against overwrite)
        $itemsToExecute = $preview['ready'];
        $itemsToExecute[] = [
            'invoice_id' => $invCheckedId,
            'nominal' => 99999.0,
            'tgl_bukti_potong' => '2026-07-01',
        ];

        $result = $service->execute($itemsToExecute, [(string) $invDiscId]);

        $this->assertSame(2, $result['imported_count']);
        $this->assertSame(1, $result['skipped_count']);
        $this->assertSame(1, $result['manual_skipped_count']);
        $this->assertSame(140817.0 + 56122.0, $result['imported_nominal']);

        // Verify DB updates
        $dbMulti = DB::table('invoices')->where('id', $invMultiId)->first();
        $this->assertEquals(1, $dbMulti->is_pph23_checked);
        $this->assertSame('2026-06-11', $dbMulti->tanggal_bukti_potong_pph23);
        $this->assertEquals(140817.0, $dbMulti->nominal_bukti_potong_pph23);

        // Manually skipped discrepancy invoice must remain unchecked
        $dbDisc = DB::table('invoices')->where('id', $invDiscId)->first();
        $this->assertEquals(0, $dbDisc->is_pph23_checked);
        $this->assertNull($dbDisc->tanggal_bukti_potong_pph23);
        $this->assertNull($dbDisc->nominal_bukti_potong_pph23);

        $dbPtKkp = DB::table('invoices')->where('id', $invPtWithKkpClientId)->first();
        $this->assertEquals(1, $dbPtKkp->is_pph23_checked);
        $this->assertSame('2026-06-30', $dbPtKkp->tanggal_bukti_potong_pph23);
        $this->assertEquals(56122.0, $dbPtKkp->nominal_bukti_potong_pph23);

        // Already checked invoice must remain untouched
        $dbChecked = DB::table('invoices')->where('id', $invCheckedId)->first();
        $this->assertEquals(25510.0, $dbChecked->nominal_bukti_potong_pph23);
        $this->assertSame('2026-06-01', $dbChecked->tanggal_bukti_potong_pph23);
        $this->assertSame('https://example.com/bp-013', $dbChecked->link_bukti_potong_pph23);

        // Out-of-scope invoice (invoice_type = 'kkp') must remain unchecked
        $dbOutOfScope = DB::table('invoices')->where('id', $invOutOfScopeId)->first();
        $this->assertEquals(0, $dbOutOfScope->is_pph23_checked);
    }

    public function test_parse_file_throws_exception_when_required_columns_are_missing(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['no_invoice', 'pph23'], null, 'A1');
        $sheet->fromArray(['INV/001/PT/BTH/V/2026', 25510], null, 'A2');

        $filePath = $this->tempDir . DIRECTORY_SEPARATOR . 'missing_col.xlsx';
        (new Xlsx($spreadsheet))->save($filePath);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('tgl_bukti_potong');

        (new ChecklistBuktiPotongImportService())->parseFile($filePath);
    }

    public function test_stream_template_produces_valid_three_column_workbook_and_preview_view_renders(): void
    {
        $service = new ChecklistBuktiPotongImportService();
        $response = $service->streamTemplate();

        ob_start();
        $response->sendContent();
        $binary = ob_get_clean();

        $templatePath = $this->tempDir . DIRECTORY_SEPARATOR . 'template.xlsx';
        file_put_contents($templatePath, $binary);

        $parsed = $service->parseFile($templatePath);

        $this->assertSame('Rincian Bukti Potong', $parsed['sheet_name']);
        $this->assertSame(3, $parsed['total_data_rows']);
        $this->assertCount(2, $parsed['grouped_items']);
        $this->assertSame(93878.0, $parsed['grouped_items']['inv/002/pt/bth/v/2026']['nominal']);
        $this->assertSame(2, $parsed['grouped_items']['inv/002/pt/bth/v/2026']['row_count']);

        $preview = $service->preview($templatePath);
        $html = view('filament.components.checklist-pph23-import-preview', [
            'preview' => $preview,
            'error' => null,
        ])->render();

        $this->assertStringContainsString('Rincian Bukti Potong', $html);
        $this->assertStringContainsString('INV/001/PT/BTH/V/2026', $html);
    }

    public function test_build_whatsapp_skipped_report_returns_null_when_nothing_to_report(): void
    {
        $service = new ChecklistBuktiPotongImportService();
        $emptyPreview = [
            'sheet_name' => 'Rincian Bukti Potong',
            'ready' => [
                ['invoice_id' => 1, 'invoice_number' => 'INV/001/PT/BTH/V/2026'],
            ],
            'already_checked' => [],
            'not_found' => [],
            'out_of_scope' => [],
            'ambiguous' => [],
            'invalid_rows' => [],
        ];

        $this->assertNull($service->buildWhatsappSkippedReport($emptyPreview, []));

        $res = $service->sendSkippedReportToWhatsapp($emptyPreview, []);
        $this->assertFalse($res['sent']);
        $this->assertTrue($res['empty']);
    }
}
