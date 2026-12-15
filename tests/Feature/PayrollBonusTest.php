<?php

namespace Tests\Feature;

use App\Filament\Resources\PayrollBonusResource\Pages\ManagePayrollBonuses;
use App\Helpers\RekapPayrollBonusExporter;
use App\Models\CaseProject;
use App\Models\CaseProjectDetail;
use App\Models\Client;
use App\Models\DepartmentReference;
use App\Models\MoU;
use App\Models\PayrollBonus;
use App\Models\PositionReference;
use App\Models\Role;
use App\Models\Staff;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PayrollBonusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareTestingSchema();
    }

    protected function prepareTestingSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_verified')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action')->nullable();
            $table->string('model_type')->nullable();
            $table->unsignedBigInteger('model_id')->nullable();
            $table->json('old_data')->nullable();
            $table->json('new_data')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });

        Schema::create('department_references', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('position_references', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->double('salary')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('department_reference_id')->nullable();
            $table->unsignedBigInteger('position_reference_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('company_name')->nullable();
            $table->string('type')->default('pt');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('mous', function (Blueprint $table) {
            $table->id();
            $table->string('mou_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('memos', function (Blueprint $table) {
            $table->id();
            $table->string('no_memo')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('case_projects', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->date('case_date')->nullable();
            $table->string('case_type')->nullable();
            $table->string('status')->default('case_done');
            $table->json('staff_id')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->string('client_name')->nullable();
            $table->unsignedBigInteger('mou_id')->nullable();
            $table->unsignedBigInteger('memo_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('case_project_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_project_id')->constrained('case_projects')->cascadeOnDelete();
            $table->foreignId('staff_id')->constrained('staff')->cascadeOnDelete();
            $table->double('bonus')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        $payrollBonusesMigration = require database_path('migrations/2025_10_30_160220_create_payroll_bonuses_table.php');
        $payrollBonusesMigration->up();

        $payrollBonusDetailsMigration = require database_path('migrations/2025_10_30_160714_create_payroll_bonus_details_table.php');
        $payrollBonusDetailsMigration->up();
    }

    protected function createAdminUser(): User
    {
        $role = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $user = User::factory()->create();
        $user->roles()->attach($role);

        return $user;
    }

    public function test_payroll_bonus_table_sorts_newest_first(): void
    {
        $admin = $this->createAdminUser();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        $oldest = PayrollBonus::create([
            'description' => 'Bonus Oktober 2026',
            'payroll_date' => '2026-10-15',
            'case_project_ids' => [],
        ]);

        $sameDateOlder = PayrollBonus::create([
            'description' => 'Bonus Desember Batch 1',
            'payroll_date' => '2026-12-15',
            'case_project_ids' => [],
        ]);

        $middle = PayrollBonus::create([
            'description' => 'Bonus November 2026',
            'payroll_date' => '2026-11-15',
            'case_project_ids' => [],
        ]);

        $sameDateNewer = PayrollBonus::create([
            'description' => 'Bonus Desember Batch 2',
            'payroll_date' => '2026-12-15',
            'case_project_ids' => [],
        ]);

        Livewire::test(ManagePayrollBonuses::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$sameDateNewer, $sameDateOlder, $middle, $oldest], inOrder: true);
    }

    public function test_rekap_payroll_bonus_monthly_and_yearly_excel_export(): void
    {
        $admin = $this->createAdminUser();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        $dept = DepartmentReference::create(['name' => 'Tax']);
        $pos = PositionReference::create(['name' => 'Senior Consultant', 'salary' => 5000000]);

        $budi = Staff::create([
            'name' => 'Budi Santoso',
            'department_reference_id' => $dept->id,
            'position_reference_id' => $pos->id,
        ]);

        $andi = Staff::create([
            'name' => 'Andi Wijaya',
            'department_reference_id' => $dept->id,
            'position_reference_id' => $pos->id,
        ]);

        $client = Client::create(['company_name' => 'PT Maju Jaya', 'type' => 'pt']);
        $mou = MoU::create(['mou_number' => 'MOU-001/2026']);

        $case1 = CaseProject::create([
            'description' => 'Pendampingan Pemeriksaan',
            'case_date' => '2026-11-05',
            'case_type' => 'Pemeriksaan',
            'status' => 'case_done',
            'client_id' => $client->id,
            'mou_id' => $mou->id,
        ]);

        CaseProjectDetail::create(['case_project_id' => $case1->id, 'staff_id' => $andi->id, 'bonus' => 1500000]);
        CaseProjectDetail::create(['case_project_id' => $case1->id, 'staff_id' => $budi->id, 'bonus' => 2000000]);

        $case2 = CaseProject::create([
            'description' => 'Keberatan Pajak',
            'case_date' => '2026-11-20',
            'case_type' => 'Keberatan',
            'status' => 'case_done',
            'client_id' => $client->id,
            'mou_id' => $mou->id,
        ]);

        CaseProjectDetail::create(['case_project_id' => $case2->id, 'staff_id' => $andi->id, 'bonus' => 500000]);

        $case3 = CaseProject::create([
            'description' => 'Restitusi PPN',
            'case_date' => '2026-12-03',
            'case_type' => 'Restitusi',
            'status' => 'case_done',
            'client_id' => $client->id,
            'mou_id' => $mou->id,
        ]);

        CaseProjectDetail::create(['case_project_id' => $case3->id, 'staff_id' => $budi->id, 'bonus' => 3000000]);

        // Two batches in November 2026 + one batch in December 2026
        PayrollBonus::create([
            'description' => 'Bonus Nov Batch 1',
            'payroll_date' => '2026-11-15',
            'case_project_ids' => [$case1->id],
        ]);

        PayrollBonus::create([
            'description' => 'Bonus Nov Batch 2',
            'payroll_date' => '2026-11-28',
            'case_project_ids' => [$case2->id],
        ]);

        PayrollBonus::create([
            'description' => 'Bonus Des 2026',
            'payroll_date' => '2026-12-15',
            'case_project_ids' => [$case3->id],
        ]);

        // 1. Test Single Month Spreadsheet (November 2026)
        $novBonuses = RekapPayrollBonusExporter::queryForPeriod(2026, 11);
        $this->assertCount(2, $novBonuses);

        $monthlyWorkbook = RekapPayrollBonusExporter::buildMonthlySpreadsheet($novBonuses, 2026, 11);
        $this->assertSame(['Rekap Per Staff', 'Rekap Payroll & Case', 'Rincian Staff & Case'], $monthlyWorkbook->getSheetNames());

        $staffSheet = $monthlyWorkbook->getSheetByName('Rekap Per Staff');
        // Sorted alphabetically: Row 5 = Andi Wijaya, Row 6 = Budi Santoso
        $this->assertSame('Andi Wijaya', $staffSheet->getCell('B5')->getValue());
        $this->assertSame(2, $staffSheet->getCell('E5')->getValue()); // 2 cases
        $this->assertSame(1500000.0, $staffSheet->getCell('F5')->getValue()); // Batch 1
        $this->assertSame(500000.0, $staffSheet->getCell('G5')->getValue());  // Batch 2
        $this->assertSame('=SUM(F5:G5)', $staffSheet->getCell('H5')->getValue());

        $this->assertSame('Budi Santoso', $staffSheet->getCell('B6')->getValue());
        $this->assertSame(1, $staffSheet->getCell('E6')->getValue());
        $this->assertSame(2000000.0, $staffSheet->getCell('F6')->getValue());
        $this->assertSame(0.0, $staffSheet->getCell('G6')->getValue());
        $this->assertSame('=SUM(H5:H6)', $staffSheet->getCell('H7')->getValue());

        $caseSheet = $monthlyWorkbook->getSheetByName('Rekap Payroll & Case');
        $this->assertSame('Pendampingan Pemeriksaan', $caseSheet->getCell('I5')->getValue());
        $this->assertSame(3500000.0, $caseSheet->getCell('J5')->getValue());
        $this->assertSame('Keberatan Pajak', $caseSheet->getCell('I6')->getValue());
        $this->assertSame(500000.0, $caseSheet->getCell('J6')->getValue());

        // 2. Test Yearly All-Months Spreadsheet (2026)
        $yearBonuses = RekapPayrollBonusExporter::queryForPeriod(2026, null);
        $this->assertCount(3, $yearBonuses);

        $yearlyWorkbook = RekapPayrollBonusExporter::buildYearlySpreadsheet($yearBonuses, 2026);
        $this->assertSame(['Rekap Per Staff (Bulanan)', 'Ringkasan Per Bulan', 'Daftar Batch Payroll'], $yearlyWorkbook->getSheetNames());

        $matrixSheet = $yearlyWorkbook->getSheetByName('Rekap Per Staff (Bulanan)');
        // Andi: Nov (Col N) = 2,000,000, Des (Col O) = 0
        $this->assertSame('Andi Wijaya', $matrixSheet->getCell('B5')->getValue());
        $this->assertSame(2000000.0, $matrixSheet->getCell('N5')->getValue());
        $this->assertSame(0.0, $matrixSheet->getCell('O5')->getValue());
        // Budi: Nov (Col N) = 2,000,000, Des (Col O) = 3,000,000
        $this->assertSame('Budi Santoso', $matrixSheet->getCell('B6')->getValue());
        $this->assertSame(2000000.0, $matrixSheet->getCell('N6')->getValue());
        $this->assertSame(3000000.0, $matrixSheet->getCell('O6')->getValue());

        $summarySheet = $yearlyWorkbook->getSheetByName('Ringkasan Per Bulan');
        // Row 15 = November (month 11 -> startRow 5 + 10 = 15), Row 16 = Desember
        $this->assertSame('November', $summarySheet->getCell('B15')->getValue());
        $this->assertSame(2, $summarySheet->getCell('C15')->getValue()); // 2 batches
        $this->assertSame(2, $summarySheet->getCell('D15')->getValue()); // 2 unique staff
        $this->assertSame(2, $summarySheet->getCell('E15')->getValue()); // 2 unique cases
        $this->assertSame(4000000.0, $summarySheet->getCell('F15')->getValue());

        $this->assertSame('Desember', $summarySheet->getCell('B16')->getValue());
        $this->assertSame(1, $summarySheet->getCell('C16')->getValue());
        $this->assertSame(3000000.0, $summarySheet->getCell('F16')->getValue());

        // 3. Test StreamedResponse produces valid readable .xlsx
        $response = RekapPayrollBonusExporter::export(2026, 11);
        $this->assertNotNull($response);

        ob_start();
        $response->sendContent();
        $binary = ob_get_clean();

        $tmpFile = tempnam(sys_get_temp_dir(), 'pb_test_').'.xlsx';
        file_put_contents($tmpFile, $binary);
        try {
            $loaded = IOFactory::load($tmpFile);
            $this->assertSame('Rekap Per Staff', $loaded->getSheet(0)->getTitle());
        } finally {
            @unlink($tmpFile);
        }

        // 4. Test empty period returns null without throwing
        $this->assertNull(RekapPayrollBonusExporter::export(2025, 1));

        // 5. Test Filament Livewire Header Action triggers download
        Livewire::test(ManagePayrollBonuses::class)
            ->callAction('export_rekap_bulanan', data: [
                'tahun' => 2026,
                'bulan' => '11',
            ])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded();
    }
}
