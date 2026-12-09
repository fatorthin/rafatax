<?php

namespace Tests\Unit;

use App\Filament\Widgets\CreatedInvoiceMonthlyChartWidget;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CreatedInvoiceMonthlyChartWidgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('activity_logs');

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

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name')->nullable();
            $table->string('description')->nullable();
            $table->string('resource')->nullable();
            $table->string('action')->nullable();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('role_id');
            $table->unsignedBigInteger('permission_id');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->string('invoice_type')->default('pt');
            $table->string('invoice_status')->default('unpaid');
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

    public function test_monthly_chart_data_aggregates_invoices_by_invoice_date_and_type(): void
    {
        DB::table('invoices')->insert([
            [
                'invoice_number' => 'INV-001',
                'invoice_date' => '2026-02-05',
                'invoice_type' => 'pt',
                'invoice_status' => 'paid',
                'deleted_at' => null,
            ],
            [
                'invoice_number' => 'INV-002',
                'invoice_date' => '2026-02-18',
                'invoice_type' => 'pt',
                'invoice_status' => 'unpaid',
                'deleted_at' => null,
            ],
            [
                'invoice_number' => 'INV-003',
                'invoice_date' => '2026-02-25',
                'invoice_type' => 'kkp',
                'invoice_status' => 'unpaid',
                'deleted_at' => null,
            ],
            [
                'invoice_number' => 'INV-004',
                'invoice_date' => '2026-07-10',
                'invoice_type' => 'kkp',
                'invoice_status' => 'overdue',
                'deleted_at' => null,
            ],
            // Excluded: soft-deleted, null invoice_date, other year
            [
                'invoice_number' => 'INV-005',
                'invoice_date' => '2026-02-28',
                'invoice_type' => 'pt',
                'invoice_status' => 'unpaid',
                'deleted_at' => now(),
            ],
            [
                'invoice_number' => 'INV-006',
                'invoice_date' => null,
                'invoice_type' => 'pt',
                'invoice_status' => 'unpaid',
                'deleted_at' => null,
            ],
            [
                'invoice_number' => 'INV-007',
                'invoice_date' => '2025-11-12',
                'invoice_type' => 'pt',
                'invoice_status' => 'paid',
                'deleted_at' => null,
            ],
        ]);

        $widget = new CreatedInvoiceMonthlyChartWidget();
        $data2026 = $widget->getMonthlyChartData(2026);

        $this->assertSame(['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'], $data2026['labels']);
        $this->assertSame([0, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $data2026['pt']);
        $this->assertSame([0, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0], $data2026['kkp']);
        $this->assertSame(2, $data2026['total_pt']);
        $this->assertSame(2, $data2026['total_kkp']);
        $this->assertSame(4, $data2026['total']);

        $data2025 = $widget->getMonthlyChartData(2025);
        $this->assertSame([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0], $data2025['pt']);
        $this->assertSame(1, $data2025['total']);

        $ref = new \ReflectionMethod($widget, 'getFilters');
        $ref->setAccessible(true);
        $filters = $ref->invoke($widget);
        $this->assertSame([
            '2026' => 'Tahun 2026',
            '2025' => 'Tahun 2025',
        ], $filters);
    }

    public function test_can_view_restricts_access_to_admin_or_invoice_view_permission(): void
    {
        $this->assertFalse(CreatedInvoiceMonthlyChartWidget::canView());

        $adminRoleId = DB::table('roles')->insertGetId(['name' => 'admin']);
        $staffRoleId = DB::table('roles')->insertGetId(['name' => 'staff']);
        $invViewerRoleId = DB::table('roles')->insertGetId(['name' => 'invoice-viewer']);
        $invViewPermId = DB::table('permissions')->insertGetId(['name' => 'invoice.view']);

        DB::table('role_permissions')->insert([
            'role_id' => $invViewerRoleId,
            'permission_id' => $invViewPermId,
        ]);

        $adminUser = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('secret'),
        ]);
        DB::table('role_user')->insert(['role_id' => $adminRoleId, 'user_id' => $adminUser->id]);

        $invUser = User::create([
            'name' => 'Staff Invoice',
            'email' => 'invoice@example.com',
            'password' => bcrypt('secret'),
        ]);
        DB::table('role_user')->insert(['role_id' => $invViewerRoleId, 'user_id' => $invUser->id]);

        $plainUser = User::create([
            'name' => 'Staff Biasa',
            'email' => 'staff@example.com',
            'password' => bcrypt('secret'),
        ]);
        DB::table('role_user')->insert(['role_id' => $staffRoleId, 'user_id' => $plainUser->id]);

        $this->actingAs($adminUser);
        $this->assertTrue(CreatedInvoiceMonthlyChartWidget::canView());

        $this->actingAs($invUser);
        $this->assertTrue(CreatedInvoiceMonthlyChartWidget::canView());

        $this->actingAs($plainUser);
        $this->assertFalse(CreatedInvoiceMonthlyChartWidget::canView());
    }
}
