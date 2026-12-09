<?php

namespace Tests\Unit;

use App\Filament\Widgets\ApprovedMouMonthlyChartWidget;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApprovedMouMonthlyChartWidgetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
        Schema::dropIfExists('mous');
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

        Schema::create('mous', function (Blueprint $table) {
            $table->id();
            $table->string('mou_number')->nullable();
            $table->string('status')->default('unapproved');
            $table->string('type')->default('pt');
            $table->boolean('mou_piutang_lama')->default(false);
            $table->date('approved_date')->nullable();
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

    public function test_monthly_chart_data_aggregates_approved_regular_mous_by_approved_date_and_type(): void
    {
        // Included in 2026: Jan (2 PT, 1 KKP), Mar (1 PT), Dec (1 KKP)
        DB::table('mous')->insert([
            [
                'mou_number' => 'MOU-001',
                'status' => 'approved',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-01-05',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-002',
                'status' => 'approved',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-01-20',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-003',
                'status' => 'approved',
                'type' => 'kkp',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-01-25',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-004',
                'status' => 'approved',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-03-11',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-005',
                'status' => 'approved',
                'type' => 'kkp',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-12-01',
                'deleted_at' => null,
            ],
            // Excluded: unapproved, cancel, null approved_date, mou_piutang_lama=true, soft deleted, other year
            [
                'mou_number' => 'MOU-006',
                'status' => 'unapproved',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-01-10',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-007',
                'status' => 'cancel',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-02-10',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-008',
                'status' => 'approved',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => null,
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-009',
                'status' => 'approved',
                'type' => 'pt',
                'mou_piutang_lama' => true,
                'approved_date' => '2026-01-15',
                'deleted_at' => null,
            ],
            [
                'mou_number' => 'MOU-010',
                'status' => 'approved',
                'type' => 'pt',
                'mou_piutang_lama' => false,
                'approved_date' => '2026-01-18',
                'deleted_at' => now(),
            ],
            [
                'mou_number' => 'MOU-011',
                'status' => 'approved',
                'type' => 'kkp',
                'mou_piutang_lama' => false,
                'approved_date' => '2025-06-15',
                'deleted_at' => null,
            ],
        ]);

        $widget = new ApprovedMouMonthlyChartWidget();
        $data2026 = $widget->getMonthlyChartData(2026);

        $this->assertSame(['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'], $data2026['labels']);
        $this->assertSame([2, 0, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0], $data2026['pt']);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1], $data2026['kkp']);
        $this->assertSame(3, $data2026['total_pt']);
        $this->assertSame(2, $data2026['total_kkp']);
        $this->assertSame(5, $data2026['total']);

        $data2025 = $widget->getMonthlyChartData(2025);
        $this->assertSame([0, 0, 0, 0, 0, 1, 0, 0, 0, 0, 0, 0], $data2025['kkp']);
        $this->assertSame(1, $data2025['total']);

        // Verify filter years include 2026 and 2025 sorted desc
        $ref = new \ReflectionMethod($widget, 'getFilters');
        $ref->setAccessible(true);
        $filters = $ref->invoke($widget);
        $this->assertSame([
            '2026' => 'Tahun 2026',
            '2025' => 'Tahun 2025',
        ], $filters);
    }

    public function test_can_view_restricts_access_to_admin_or_mou_view_permission(): void
    {
        $this->assertFalse(ApprovedMouMonthlyChartWidget::canView());

        $adminRoleId = DB::table('roles')->insertGetId(['name' => 'admin']);
        $staffRoleId = DB::table('roles')->insertGetId(['name' => 'staff']);
        $mouViewerRoleId = DB::table('roles')->insertGetId(['name' => 'mou-viewer']);
        $mouViewPermId = DB::table('permissions')->insertGetId(['name' => 'mou.view']);

        DB::table('role_permissions')->insert([
            'role_id' => $mouViewerRoleId,
            'permission_id' => $mouViewPermId,
        ]);

        $adminUser = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('secret'),
        ]);
        DB::table('role_user')->insert(['role_id' => $adminRoleId, 'user_id' => $adminUser->id]);

        $mouUser = User::create([
            'name' => 'Staff MoU',
            'email' => 'mou@example.com',
            'password' => bcrypt('secret'),
        ]);
        DB::table('role_user')->insert(['role_id' => $mouViewerRoleId, 'user_id' => $mouUser->id]);

        $plainUser = User::create([
            'name' => 'Staff Biasa',
            'email' => 'staff@example.com',
            'password' => bcrypt('secret'),
        ]);
        DB::table('role_user')->insert(['role_id' => $staffRoleId, 'user_id' => $plainUser->id]);

        $this->actingAs($adminUser);
        $this->assertTrue(ApprovedMouMonthlyChartWidget::canView());

        $this->actingAs($mouUser);
        $this->assertTrue(ApprovedMouMonthlyChartWidget::canView());

        $this->actingAs($plainUser);
        $this->assertFalse(ApprovedMouMonthlyChartWidget::canView());
    }
}
