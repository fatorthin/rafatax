<?php

namespace Tests\Feature;

use App\Filament\App\Resources\EofficeLetterResource as AppEofficeLetterResource;
use App\Filament\App\Resources\EofficeLetterResource\Pages\CreateEofficeLetter as AppCreateEofficeLetter;
use App\Filament\App\Resources\EofficeLetterResource\Pages\ListEofficeLetters as AppListEofficeLetters;
use App\Filament\App\Resources\EofficeLetterTemplateResource as AppEofficeLetterTemplateResource;
use App\Filament\App\Resources\EofficeLetterTemplateResource\Pages\ListEofficeLetterTemplates as AppListEofficeLetterTemplates;
use App\Filament\Resources\EofficeLetterResource\Pages\CreateEofficeLetter as AdminCreateEofficeLetter;
use App\Filament\Resources\EofficeLetterResource\Pages\ListEofficeLetters as AdminListEofficeLetters;
use App\Filament\Resources\EofficeLetterTemplateResource\Pages\ListEofficeLetterTemplates as AdminListEofficeLetterTemplates;
use App\Models\Client;
use App\Models\EofficeLetter;
use App\Models\EofficeLetterTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\EofficeNumberGenerator;
use Database\Seeders\EofficeLetterTemplateSeeder;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class EofficeLetterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareTestingSchema();
        $this->seed(EofficeLetterTemplateSeeder::class);
        $this->seed(PermissionSeeder::class);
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

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('code')->nullable();
            $table->string('company_name')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('owner_name')->nullable();
            $table->string('owner_role')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('npwp')->nullable();
            $table->string('jenis_wp')->nullable();
            $table->string('grade')->nullable();
            $table->string('status')->nullable();
            $table->string('type')->default('pt');
            $table->timestamps();
            $table->softDeletes();
        });

        $templateMigration = require database_path('migrations/2026_12_09_153500_create_eoffice_letter_templates_table.php');
        $templateMigration->up();

        $letterMigration = require database_path('migrations/2026_12_09_153510_create_eoffice_letters_table.php');
        $letterMigration->up();

        $titleOptionsMigration = require database_path('migrations/2026_12_11_150000_add_document_title_options_to_eoffice_tables.php');
        $titleOptionsMigration->up();
    }

    public function test_number_generator_formats_pt_and_kkp_independently(): void
    {
        $template = EofficeLetterTemplate::where('code', 'tanda-terima-serah-terima')->firstOrFail();

        $firstPt = EofficeNumberGenerator::generate($template, 'pt', '2026-08-24');
        $this->assertSame('001/PT.AOK/TIM/VIII/2026', $firstPt);

        $firstKkp = EofficeNumberGenerator::generate($template, 'kkp', '2026-08-24');
        $this->assertSame('001/KKP.AO/TIM/VIII/2026', $firstKkp);

        $letter = EofficeLetter::create([
            'letter_template_id' => $template->id,
            'letter_number' => $firstPt,
            'company_type' => 'pt',
            'client_input_type' => 'manual',
            'client_name' => 'SUNWOO GARMENT INDONESIA PT',
            'client_npwp' => '0742910524532000',
            'letter_city' => 'Sukoharjo',
            'letter_date' => '2026-08-24',
        ]);

        $secondPt = EofficeNumberGenerator::generate($template, 'pt', '2026-09-01');
        $this->assertSame('002/PT.AOK/TIM/IX/2026', $secondPt);

        // KKP sequence remains independent at 001
        $stillFirstKkp = EofficeNumberGenerator::generate($template, 'kkp', '2026-09-01');
        $this->assertSame('001/KKP.AO/TIM/IX/2026', $stillFirstKkp);

        // Preserves existing sequence within the same year when updating month
        $preservedPt = EofficeNumberGenerator::generate($template, 'pt', '2026-10-01', null, $firstPt);
        $this->assertSame('001/PT.AOK/TIM/X/2026', $preservedPt);

        // Soft-deleted records should not block or inflate the next sequence if deleted
        $letter->delete();
        $reusedPt = EofficeNumberGenerator::generate($template, 'pt', '2026-09-01');
        $this->assertSame('001/PT.AOK/TIM/IX/2026', $reusedPt);
    }

    public function test_hrd_manager_has_full_access_and_unauthorized_staff_is_blocked(): void
    {
        $template = EofficeLetterTemplate::where('code', 'tanda-terima-serah-terima')->firstOrFail();

        $letter = EofficeLetter::create([
            'letter_template_id' => $template->id,
            'letter_number' => '202/PT.AOK/TIM/VIII/2026',
            'company_type' => 'pt',
            'client_input_type' => 'manual',
            'client_name' => 'SUNWOO GARMENT INDONESIA PT',
            'client_npwp' => '0742910524532000',
            'letter_city' => 'Sukoharjo',
            'letter_date' => '2026-08-24',
            'payload' => [
                'purpose' => 'administrasi perpajakan',
                'delivery_type' => 'hardfile',
                'items' => [
                    [
                        'title' => 'Data Hardfile Sunwoo Garment Indonesia PT, meliputi:',
                        'sub_items' => [
                            ['text' => 'File BPJS Ketenegakerjaan dan Kesehatan Tahun 2018-2019'],
                        ],
                    ],
                ],
            ],
            'signatures' => [
                ['role' => 'Penerima Data,', 'name' => '', 'position' => ''],
                ['role' => 'Pemberi Data', 'name' => '', 'position' => ''],
            ],
        ]);

        $hrdRole = Role::create(['name' => 'hrd-manager', 'description' => 'HRD Manager']);
        $staffRole = Role::create(['name' => 'staff', 'description' => 'Staff']);

        $hrdUser = User::factory()->create();
        $hrdUser->roles()->attach($hrdRole);

        $staffUser = User::factory()->create();
        $staffUser->roles()->attach($staffRole);

        // HRD Manager access checks
        $this->actingAs($hrdUser);
        $this->assertTrue(AppEofficeLetterResource::canAccess());
        $this->assertTrue(AppEofficeLetterResource::canCreate());
        $this->assertTrue(AppEofficeLetterResource::canEdit($letter));
        $this->assertTrue(AppEofficeLetterResource::canDelete($letter));
        $this->assertTrue(AppEofficeLetterTemplateResource::canAccess());

        $response = $this->get(route('eoffice.letters.preview', $letter));
        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());

        // Plain staff without permission is denied
        $this->actingAs($staffUser);
        $this->assertFalse(AppEofficeLetterResource::canAccess());
        $this->assertFalse(AppEofficeLetterTemplateResource::canAccess());
        $this->get(route('eoffice.letters.preview', $letter))->assertForbidden();

        // Staff with eoffice-letter.view permission can view & preview, but cannot create
        $viewPerm = Permission::where('name', 'eoffice-letter.view')->firstOrFail();
        $staffRole->permissions()->attach($viewPerm);

        $this->assertTrue(AppEofficeLetterResource::canAccess());
        $this->assertFalse(AppEofficeLetterResource::canCreate());
        $this->get(route('eoffice.letters.preview', $letter))->assertOk();
    }

    public function test_filament_panel_pages_render_and_create_letter_for_admin_and_hrd_manager(): void
    {
        $adminRole = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $hrdRole = Role::create(['name' => 'hrd-manager', 'description' => 'HRD Manager']);

        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);

        $hrdManager = User::factory()->create();
        $hrdManager->roles()->attach($hrdRole);

        $kkpClient = Client::create([
            'code' => 'AO-001',
            'company_name' => 'CV BINTANG TERANG',
            'npwp' => '1122334455667788',
            'type' => 'kkp',
        ]);

        // Admin panel Livewire rendering
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(AdminListEofficeLetters::class)->assertSuccessful();
        Livewire::test(AdminListEofficeLetterTemplates::class)->assertSuccessful();
        Livewire::test(AdminCreateEofficeLetter::class)
            ->assertSuccessful()
            ->assertFormSet([
                'document_title' => 'TANDA TERIMA',
                'company_type' => 'pt',
                'letter_city' => 'Sukoharjo',
            ]);

        // App panel Livewire rendering & client auto-fill for HRD Manager
        Filament::setCurrentPanel(Filament::getPanel('app'));
        $this->actingAs($hrdManager);

        Livewire::test(AppListEofficeLetters::class)->assertSuccessful();
        Livewire::test(AppListEofficeLetterTemplates::class)->assertSuccessful();

        $expectedKkpNumber = sprintf('001/KKP.AO/TIM/%s/%s', EofficeNumberGenerator::getRomanMonth(now()->month), now()->year);

        $undoRepeaterFake = Repeater::fake();

        try {
            Livewire::test(AppCreateEofficeLetter::class)
                ->assertSuccessful()
                ->fillForm([
                    'document_title' => 'SERAH TERIMA DOKUMEN',
                    'client_input_type' => 'database',
                    'client_id' => $kkpClient->id,
                    'payload' => [
                        'purpose' => 'administrasi perpajakan',
                        'delivery_type' => 'hardfile',
                        'items' => [
                            [
                                'title' => 'Data Hardfile CV BINTANG TERANG, meliputi:',
                                'sub_items' => [
                                    ['text' => 'File SPT Masa PPN 2025'],
                                ],
                            ],
                        ],
                    ],
                ])
                ->assertFormSet([
                    'document_title' => 'SERAH TERIMA DOKUMEN',
                    'client_name' => 'CV BINTANG TERANG',
                    'client_npwp' => '1122334455667788',
                    'company_type' => 'kkp',
                    'letter_number' => $expectedKkpNumber,
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        } finally {
            $undoRepeaterFake();
        }

        $this->assertDatabaseHas('eoffice_letters', [
            'document_title' => 'SERAH TERIMA DOKUMEN',
            'letter_number' => $expectedKkpNumber,
            'company_type' => 'kkp',
            'client_name' => 'CV BINTANG TERANG',
            'created_by' => $hrdManager->id,
        ]);
    }

    public function test_kkp_handover_and_extensible_rich_text_template_render_valid_pdf(): void
    {
        $adminRole = Role::create(['name' => 'admin', 'description' => 'Admin']);
        $admin = User::factory()->create();
        $admin->roles()->attach($adminRole);
        $this->actingAs($admin);

        // 1. KKP handover receipt with 3 signatures and custom selected title
        $handoverTemplate = EofficeLetterTemplate::where('code', 'tanda-terima-serah-terima')->firstOrFail();
        $this->assertSame([
            'TANDA TERIMA' => 'TANDA TERIMA',
            'SERAH TERIMA DOKUMEN' => 'SERAH TERIMA DOKUMEN',
        ], $handoverTemplate->getTitleOptions());

        $kkpLetter = EofficeLetter::create([
            'letter_template_id' => $handoverTemplate->id,
            'document_title' => 'SERAH TERIMA DOKUMEN',
            'letter_number' => '001/KKP.AO/TIM/VIII/2026',
            'company_type' => 'kkp',
            'client_input_type' => 'manual',
            'client_name' => 'CV MAJU JAYA',
            'client_npwp' => '123456789012345',
            'letter_city' => 'Sukoharjo',
            'letter_date' => '2026-08-24',
            'payload' => [
                'purpose' => 'pelaporan SPT Tahunan',
                'delivery_type' => 'hardfile & softfile',
                'items' => [
                    [
                        'title' => 'Dokumen Perpajakan 2025, meliputi:',
                        'sub_items' => [
                            ['text' => 'Rekening Koran Januari - Desember 2025'],
                            ['text' => 'Faktur Pajak Keluaran & Masukan'],
                        ],
                    ],
                ],
            ],
            'signatures' => [
                ['role' => 'Penerima Data,', 'name' => 'Andi', 'position' => 'Staff'],
                ['role' => 'Pemberi Data', 'name' => 'Budi', 'position' => 'Direktur'],
                ['role' => 'Mengetahui,', 'name' => '', 'position' => ''],
            ],
        ]);

        $renderedHtml = view('pdf.eoffice.templates.handover-receipt', [
            'letter' => $kkpLetter->load('template'),
            'title' => $kkpLetter->resolved_document_title,
        ])->render();
        $this->assertStringContainsString('SERAH TERIMA DOKUMEN', $renderedHtml);

        $kkpResponse = $this->get(route('eoffice.letters.download', $kkpLetter));
        $kkpResponse->assertOk();
        $this->assertStringContainsString('SERAH-TERIMA-DOKUMEN-', (string) $kkpResponse->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $kkpResponse->getContent());

        // 2. Future custom rich_text template
        $customTemplate = EofficeLetterTemplate::create([
            'code' => 'surat-keterangan',
            'name' => 'Surat Keterangan',
            'document_title' => 'SURAT KETERANGAN',
            'form_type' => EofficeLetterTemplate::FORM_RICH_TEXT,
            'company_type' => 'both',
            'number_pattern_pt' => '{SEQ}/PT.AOK/SK/{ROMAN}/{YEAR}',
            'number_pattern_kkp' => '{SEQ}/KKP.AO/SK/{ROMAN}/{YEAR}',
            'default_city' => 'Sukoharjo',
            'body_template' => '<p>Dengan ini {PERUSAHAAN_PENGIRIM} menerangkan bahwa {NAMA_KLIEN} (NPWP: {NPWP_KLIEN}) tercatat sebagai klien aktif pada {TANGGAL}.</p>',
            'default_signatures' => [
                ['role' => 'Hormat kami,', 'name' => 'Antin Okfitasari', 'position' => 'Direktur'],
            ],
            'is_active' => true,
        ]);

        $customLetter = EofficeLetter::create([
            'letter_template_id' => $customTemplate->id,
            'letter_number' => EofficeNumberGenerator::generate($customTemplate, 'pt', '2026-08-24'),
            'company_type' => 'pt',
            'client_input_type' => 'manual',
            'client_name' => 'PT CONTOH SEJAHTERA',
            'client_npwp' => '9988776655443322',
            'letter_city' => 'Sukoharjo',
            'letter_date' => '2026-08-24',
            'subject' => 'Keterangan Klien Aktif',
            'payload' => [
                'body_html' => $customTemplate->body_template,
            ],
            'signatures' => $customTemplate->default_signatures,
        ]);

        $this->assertSame('001/PT.AOK/SK/VIII/2026', $customLetter->letter_number);
        $this->assertStringContainsString('PT CONTOH SEJAHTERA', $customLetter->renderRichTextBody());
        $this->assertStringContainsString('PT Aghnia Oasis Konsultindo', $customLetter->renderRichTextBody());

        $customResponse = $this->get(route('eoffice.letters.preview', $customLetter));
        $customResponse->assertOk();
        $this->assertStringStartsWith('%PDF', $customResponse->getContent());
    }
}
