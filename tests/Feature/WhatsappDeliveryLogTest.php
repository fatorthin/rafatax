<?php

namespace Tests\Feature;

use App\Filament\App\Resources\WhatsappDeliveryLogResource;
use App\Filament\App\Resources\WhatsappDeliveryLogResource\Pages\ListWhatsappDeliveryLogs;
use App\Http\Controllers\InvoicePrintController;
use App\Http\Controllers\MouPrintViewController;
use App\Jobs\SendInvoiceWhatsapp;
use App\Jobs\SendMouWhatsapp;
use App\Models\Invoice;
use App\Models\MoU;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsappDeliveryLog;
use App\Services\WhatsappDeliveryService;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappDeliveryLogTest extends TestCase
{
    private WhatsappDeliveryService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareSchema();
        $this->service = app(WhatsappDeliveryService::class);

        // PDF asli tidak perlu dirender di sini.
        $pdf = new class {
            public function save(string $path): void {}
        };
        $this->mock(InvoicePrintController::class)->shouldReceive('preparePdf')->andReturn([$pdf, 'x.pdf']);
        $this->mock(MouPrintViewController::class)->shouldReceive('preparePdf')->andReturn([$pdf, 'x.pdf']);
        config(['services.whatsapp_gateway.enabled' => true, 'services.whatsapp_gateway.url' => 'https://gateway.test']);
        Http::preventStrayRequests();
    }

    private function prepareSchema(): void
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
            $table->foreignId('user_id');
            $table->foreignId('role_id');
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id');
            $table->foreignId('permission_id');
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
            $table->string('company_name')->nullable();
            $table->string('owner_name')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('category_mous', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('mous', function (Blueprint $table) {
            $table->id();
            $table->string('mou_number');
            $table->foreignId('client_id')->nullable();
            $table->foreignId('category_mou_id')->nullable();
            $table->string('type')->default('pt');
            $table->boolean('is_send_mou')->default(false);
            $table->date('send_mou_date')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mou_id')->nullable();
            $table->foreignId('memo_id')->nullable();
            $table->foreignId('client_id')->nullable();
            $table->string('invoice_number');
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('tgl_transfer')->nullable();
            $table->string('invoice_status')->default('unpaid');
            $table->string('invoice_type')->default('pt');
            $table->boolean('is_send_invoice')->default(false);
            $table->date('send_invoice_date')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('cost_list_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id');
            $table->foreignId('mou_id')->nullable();
            $table->double('amount')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });

        (require database_path('migrations/2026_12_29_090000_create_whatsapp_delivery_logs_table.php'))->up();
    }

    private function loginAs(string ...$roles): User
    {
        $user = User::forceCreate([
            'name' => 'Kasir',
            'email' => uniqid() . '@example.test',
            'email_verified_at' => now(),
            'password' => 'secret',
        ]);
        foreach ($roles as $role) {
            $user->roles()->attach(Role::firstOrCreate(['name' => $role]));
        }
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('app'));

        return $user;
    }

    private function mou(): MoU
    {
        $clientId = DB::table('clients')->insertGetId(['company_name' => 'PT Maju', 'owner_name' => 'Budi']);

        return MoU::create(['mou_number' => 'MOU/001', 'client_id' => $clientId, 'type' => 'pt']);
    }

    private function invoice(array $attributes = []): Invoice
    {
        return Invoice::create($attributes + ['invoice_number' => 'INV/' . uniqid(), 'mou_id' => $this->mou()->id]);
    }

    private function failedLog(Invoice $invoice, array $attributes = []): WhatsappDeliveryLog
    {
        return WhatsappDeliveryLog::create($attributes + [
            'document_type' => 'invoice',
            'document_id' => $invoice->id,
            'document_number' => $invoice->invoice_number,
            'phone' => '6281234567890',
            'status' => 'failed',
        ]);
    }

    private function fakeGateway(int $text = 200, int $file = 200, int $download = 500): void
    {
        Http::fake([
            'gateway.test/send/message' => Http::response(['message' => 'text'], $text),
            'gateway.test/send/*' => Http::response(['message' => 'file'], $file),
            '*' => Http::response('', $download),
        ]);
    }

    private function countRequests(string $path): int
    {
        return Http::recorded(fn ($request) => str_ends_with($request->url(), $path))->count();
    }

    public function test_successful_deliveries_are_logged_with_sender(): void
    {
        $this->fakeGateway();
        $user = $this->loginAs('staff');
        $mou = $this->mou();
        $invoice = $this->invoice();

        $mouLog = $this->service->sendMou($mou, '081234567890', false)->fresh();
        $invoiceLog = $this->service->sendInvoice($invoice, '081234567890', 'Ibu Ani')->fresh();

        $this->assertSame('sent', $mouLog->status);
        $this->assertSame('6281234567890', $mouLog->phone);
        $this->assertSame('PT Maju', $mouLog->client_name);
        $this->assertFalse($mouLog->with_signature);
        $this->assertSame($user->id, $mouLog->sent_by);
        $this->assertSame(1, (int) $mouLog->attempts);
        $this->assertNotNull($mouLog->delivered_at);
        $this->assertSame('sent', $invoiceLog->status);
        $this->assertSame('Ibu Ani', $invoiceLog->recipient_name);
        $this->assertTrue((bool) $mou->fresh()->is_send_mou);
        $this->assertTrue((bool) $invoice->fresh()->is_send_invoice);
    }

    public function test_link_fallback_is_not_reported_as_pdf(): void
    {
        $this->fakeGateway(file: 500);

        $log = $this->service->sendInvoice($this->invoice(), '081234567890')->fresh();

        $this->assertSame('link_only', $log->status);
        $this->assertTrue($log->canBeResent());
    }

    public function test_total_failure_is_logged_and_document_is_not_marked_sent(): void
    {
        $this->fakeGateway(text: 500, file: 500);
        $mou = $this->mou();
        $invoice = $this->invoice();

        $this->assertSame('failed', $this->service->sendMou($mou, '081234567890')->fresh()->status);
        $log = $this->service->sendInvoice($invoice, '081234567890')->fresh();

        $this->assertSame('failed', $log->status);
        $this->assertNotEmpty($log->error_message);
        $this->assertFalse((bool) $mou->fresh()->is_send_mou);
        $this->assertFalse((bool) $invoice->fresh()->is_send_invoice);
    }

    public function test_resend_sends_only_the_pdf_when_caption_already_arrived(): void
    {
        $this->fakeGateway(file: 500);
        $first = $this->service->sendInvoice($this->invoice(), '081234567890', 'Ibu Ani')->fresh();
        $this->assertTrue($first->text_sent);

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeGateway();
        $second = $this->service->resend($first)->fresh();

        $this->assertSame('sent', $second->status);
        $this->assertSame($first->id, $second->resend_of_id);
        $this->assertSame('Ibu Ani', $second->recipient_name);
        $this->assertSame(0, $this->countRequests('/send/message'));
        $this->assertSame(1, $this->countRequests('/send/file'));
        $this->assertSame('link_only', $first->fresh()->status);
    }

    public function test_resend_repeats_caption_for_new_phone_or_changed_amount(): void
    {
        $this->fakeGateway(file: 500);
        $a = $this->service->sendInvoice($this->invoice(), '081234567890')->fresh();
        $b = $this->service->sendInvoice($invoiceB = $this->invoice(), '081234567890')->fresh();
        DB::table('cost_list_invoices')->insert(['invoice_id' => $invoiceB->id, 'amount' => 500000]);

        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeGateway();
        $this->assertSame('6289999999999', $this->service->resend($a, '089999999999')->phone);
        $this->service->resend($b);

        $this->assertSame(2, $this->countRequests('/send/message'));
    }

    public function test_resend_guards(): void
    {
        Queue::fake();
        $invoice = $this->invoice();
        $log = $this->failedLog($invoice);
        $duplicate = $this->failedLog($invoice);
        $deletedInvoice = $this->invoice();
        $deleted = $this->failedLog($deletedInvoice);
        DB::table('invoices')->where('id', $deletedInvoice->id)->update(['deleted_at' => now()]);
        $paid = $this->failedLog($this->invoice(['invoice_status' => 'paid']));
        $sent = $this->failedLog($this->invoice(), ['status' => 'sent']);

        $this->service->resend($log);

        foreach ([$log, $duplicate, $deleted, $paid, $sent] as $blocked) {
            try {
                $this->service->resend($blocked, allowPaidInvoice: false);
                $this->fail("Log #{$blocked->id} seharusnya ditolak");
            } catch (DomainException) {
            }
        }

        Queue::assertPushed(SendInvoiceWhatsapp::class, 1);
    }

    public function test_job_retry_does_not_send_twice_and_exhausted_job_is_failed(): void
    {
        Queue::fake();
        Http::fake();
        $invoice = $this->invoice();
        $sent = $this->failedLog($invoice, ['status' => 'sent']);
        app()->call([new SendInvoiceWhatsapp($invoice->id, $sent->phone, null, $sent->id), 'handle']);
        Http::assertNothingSent();

        $pending = $this->failedLog($invoice, ['status' => 'pending']);
        (new SendInvoiceWhatsapp($invoice->id, $pending->phone, null, $pending->id))->failed(new \Exception('timeout'));
        $this->assertSame('failed', $pending->fresh()->status);
        $this->assertSame('timeout', $pending->fresh()->error_message);

        (new SendInvoiceWhatsapp($invoice->id, $sent->phone, null, $sent->id))->failed(new \Exception('timeout'));
        $this->assertSame('sent', $sent->fresh()->status);
    }

    public function test_jobs_queued_before_deployment_still_run(): void
    {
        $this->fakeGateway();
        $mou = $this->mou();
        // Payload lama tidak memuat deliveryLogId.
        $payload = str_replace('"deliveryLogId"', '"unknownField1"', serialize(new SendMouWhatsapp($mou->id, '6281234567890')));

        app()->call([@unserialize($payload), 'handle']);

        $this->assertTrue((bool) $mou->fresh()->is_send_mou);
        $this->assertSame(0, WhatsappDeliveryLog::count());
    }

    public function test_cash_manager_can_open_the_page(): void
    {
        // User belum mengimplementasikan FilamentUser, jadi Filament menolak semua user di luar env local.
        config(['app.env' => 'local']);
        $url = '/app/log-pengiriman-whatsapp';
        $this->loginAs('cash-manager');
        $this->get($url)->assertOk()->assertSee('Log Pengiriman WhatsApp');

    }

    public function test_other_roles_do_not_see_the_menu_and_are_rejected(): void
    {
        config(['app.env' => 'local']);
        $url = '/app/log-pengiriman-whatsapp';
        $this->loginAs('manager');
        $this->get('/app/profile')->assertOk()->assertDontSee('Log Pengiriman WhatsApp');
        $this->get($url)->assertForbidden();

        $this->assertContains(WhatsappDeliveryLogResource::class, Filament::getPanel('app')->getResources());
        $this->assertNotContains(WhatsappDeliveryLogResource::class, Filament::getPanel('admin')->getResources());
    }

    public function test_table_resend_actions(): void
    {
        Queue::fake();
        $user = $this->loginAs('cash-manager');
        $single = $this->failedLog($this->invoice());
        $bulk = $this->failedLog($this->invoice());
        $paid = $this->failedLog($this->invoice(['invoice_status' => 'paid']));
        $sent = $this->failedLog($this->invoice(), ['status' => 'sent']);

        Livewire::test(ListWhatsappDeliveryLogs::class)
            ->assertCanSeeTableRecords([$single, $bulk, $paid, $sent])
            ->assertTableActionHidden('resend', $sent)
            ->callTableAction('resend', $single, ['phone_number' => '123'])
            ->assertHasTableActionErrors(['phone_number'])
            ->callTableAction('resend', $single, ['phone_number' => '089999999999'])
            ->assertHasNoTableActionErrors()
            ->assertTableActionHidden('resend', $single)
            ->callTableBulkAction('resendSelected', [$bulk, $paid])
            ->mountTableAction('view', $bulk)
            ->assertSuccessful()
            ->filterTable('status', ['sent'])
            ->assertCanSeeTableRecords([$sent])
            ->assertCanNotSeeTableRecords([$bulk]);

        $this->assertSame('6289999999999', $single->resend->phone);
        $this->assertSame($user->id, $single->resend->sent_by);
        $this->assertNotNull($bulk->resend);
        $this->assertNull($paid->resend);
        Queue::assertPushed(SendInvoiceWhatsapp::class, 2);
    }
}
