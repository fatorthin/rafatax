<?php

namespace Tests\Feature;

use App\Filament\App\Resources\ClientResource\Pages\ManageClients;
use App\Filament\Resources\ClientResource\Pages\CreateClient;
use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Actions\EditAction as TableEditAction;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ClientInactiveDateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareSchema();
        $this->registerSqliteSubstringIndex();
    }

    protected function registerSqliteSubstringIndex(): void
    {
        $pdo = DB::connection()->getPdo();
        if (method_exists($pdo, 'sqliteCreateFunction')) {
            $pdo->sqliteCreateFunction('SUBSTRING_INDEX', function (?string $str, string $delim, int $count): string {
                if ($str === null) {
                    return '';
                }
                $parts = explode($delim, $str);
                if ($count < 0) {
                    return implode($delim, array_slice($parts, $count));
                }

                return implode($delim, array_slice($parts, 0, $count));
            }, 3);
        }
    }

    protected function prepareSchema(): void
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

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('display_name');
            $table->string('description')->nullable();
            $table->string('resource');
            $table->string('action');
            $table->timestamps();
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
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

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        $clientsMigration = require database_path('migrations/2025_04_18_155412_create_clients_table.php');
        $clientsMigration->up();

        $caseReportingMigration = require database_path('migrations/2026_12_09_104330_add_case_reporting_to_clients_table.php');
        $caseReportingMigration->up();

        $inactiveDateMigration = require database_path('migrations/2026_12_28_103500_add_inactive_date_to_clients_table.php');
        $inactiveDateMigration->up();

        $clientStaffMigration = require database_path('migrations/2025_05_26_044945_create_client_staff_table.php');
        $clientStaffMigration->up();

        Schema::create('category_mous', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('mous', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id');
            $table->foreignId('category_mou_id')->nullable();
            $table->string('status')->nullable();
            $table->date('approved_date')->nullable();
            $table->date('start_date')->nullable();
            $table->year('tahun_pajak')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('case_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable();
            $table->foreignId('mou_id')->nullable();
            $table->date('case_date')->nullable();
            $table->date('filling_drive')->nullable();
            $table->date('report_date')->nullable();
            $table->date('share_client_date')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function actingAsAdmin(): User
    {
        $adminRole = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);

        $this->actingAs($admin);

        return $admin;
    }

    public function test_admin_create_form_shows_inactive_date_only_when_status_is_inactive(): void
    {
        $this->actingAsAdmin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateClient::class)
            ->assertFormFieldIsHidden('inactive_date')
            ->fillForm([
                'code' => 'PT-001',
                'company_name' => 'PT CONTOH INACTIVE',
                'contact_person' => 'Budi',
                'phone' => '081234567890',
                'owner_name' => 'Budi Santoso',
                'owner_role' => 'Direktur',
                'npwp' => '0123456789012345',
                'jenis_wp' => 'badan',
                'type' => 'pt',
                'status' => 'inactive',
            ])
            ->assertFormFieldIsVisible('inactive_date')
            ->fillForm([
                'inactive_date' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['inactive_date' => 'required'])
            ->fillForm([
                'inactive_date' => '2026-12-15',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $client = Client::where('code', 'PT-001')->firstOrFail();
        $this->assertSame('inactive', $client->status);
        $this->assertSame('2026-12-15', $client->inactive_date?->toDateString());
    }

    public function test_admin_edit_form_clears_inactive_date_when_status_changes_from_inactive(): void
    {
        $this->actingAsAdmin();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $client = Client::create([
            'code' => 'PT-002',
            'company_name' => 'PT AKTIF KEMBALI',
            'contact_person' => 'Siti',
            'phone' => '081298765432',
            'owner_name' => 'Siti Aminah',
            'owner_role' => 'Direktur',
            'npwp' => '9876543210987654',
            'jenis_wp' => 'badan',
            'type' => 'pt',
            'status' => 'inactive',
            'inactive_date' => '2026-11-20',
        ]);

        Livewire::test(EditClient::class, ['record' => $client->getRouteKey()])
            ->assertFormFieldIsVisible('inactive_date')
            ->assertFormSet([
                'status' => 'inactive',
                'inactive_date' => '2026-11-20 00:00:00',
            ])
            ->fillForm([
                'status' => 'active',
            ])
            ->assertFormFieldIsHidden('inactive_date')
            ->assertFormSet([
                'inactive_date' => null,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $client->refresh();
        $this->assertSame('active', $client->status);
        $this->assertNull($client->inactive_date);
    }

    public function test_app_panel_manage_clients_handles_conditional_inactive_date(): void
    {
        $this->actingAsAdmin();
        Filament::setCurrentPanel(Filament::getPanel('app'));

        $client = Client::create([
            'code' => 'AO-001',
            'company_name' => 'CV MAJU TERUS',
            'contact_person' => 'Andi',
            'phone' => '081333444555',
            'owner_name' => 'Andi Wijaya',
            'owner_role' => 'Pemilik',
            'npwp' => '1122334455667788',
            'jenis_wp' => 'perseorangan',
            'type' => 'kkp',
            'status' => 'active',
        ]);

        Livewire::test(ManageClients::class)
            ->callTableAction(TableEditAction::class, $client, data: [
                'status' => 'inactive',
                'inactive_date' => '2026-12-20',
            ])
            ->assertHasNoTableActionErrors();

        $client->refresh();
        $this->assertSame('inactive', $client->status);
        $this->assertSame('2026-12-20', $client->inactive_date?->toDateString());
    }
}
