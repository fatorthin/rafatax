<?php

namespace Tests\Feature\Integrations\DailyReport\V1\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

trait BuildsIntegrationSchema
{
    protected string $integrationToken = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    protected string $previousIntegrationToken = 'fedcba9876543210fedcba9876543210fedcba9876543210fedcba9876543210';

    protected TestHandler $integrationLogHandler;

    protected function setUpIntegrationEnvironment(): void
    {
        Config::set('app.timezone', 'Asia/Jakarta');
        Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        Config::set('services.daily_report_integration', [
            'token' => $this->integrationToken,
            'previous_token' => $this->previousIntegrationToken,
            'allowed_ips' => [],
            'rate_limit_per_minute' => 60,
            'require_https' => true,
        ]);

        // Clear rate limiter state between tests
        RateLimiter::clear('daily-report-integration:127.0.0.1');

        // Capture integration audit log entries in memory
        $this->integrationLogHandler = new TestHandler();
        $logger = new Logger('integration_daily_report', [$this->integrationLogHandler]);
        $this->app->make('log')->forgetChannel('integration_daily_report');
        Config::set('logging.channels.integration_daily_report', [
            'driver' => 'monolog',
            'handler' => TestHandler::class,
        ]);
        $this->app->instance('integration_test_handler', $this->integrationLogHandler);
        $this->integrationLogHandler = $this->app->make('log')
            ->channel('integration_daily_report')
            ->getLogger()
            ->getHandlers()[0];

        $this->buildLiveMatchingSchema();
    }

    protected function buildLiveMatchingSchema(): void
    {
        Schema::dropIfExists('mous');
        Schema::dropIfExists('category_mous');
        Schema::dropIfExists('clients');
        Schema::dropIfExists('personal_access_tokens');

        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('company_name')->unique();
            $table->string('address')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('owner_name')->nullable();
            $table->string('owner_role')->nullable();
            $table->string('contact_person')->nullable();
            $table->string('npwp')->nullable();
            $table->string('jenis_wp')->nullable()->default('perseorangan');
            $table->string('grade')->nullable();
            $table->boolean('pph_25_reporting')->default(false);
            $table->boolean('pph_23_reporting')->default(false);
            $table->boolean('pph_21_reporting')->default(false);
            $table->boolean('pph_4_reporting')->default(false);
            $table->boolean('pph_final_omset_reporting')->default(false);
            $table->boolean('pph_final_lainnya_reporting')->default(false);
            $table->boolean('pph_22_reporting')->default(false);
            $table->boolean('ppn_reporting')->default(false);
            $table->boolean('spt_reporting')->default(false);
            $table->boolean('case_reporting')->default(false);
            $table->string('status')->default('active'); // active, inactive, pending, batal
            $table->string('type')->default('pt');       // pt, kkp
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('category_mous', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('format_mou_pt')->nullable();
            $table->string('format_mou_kkp')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('mous', function (Blueprint $table): void {
            $table->id();
            $table->string('mou_number'); // NOT unique in live DB
            $table->date('start_date');
            $table->date('end_date');
            $table->string('description');
            $table->string('status'); // approved, unapproved, cancel
            $table->string('type');   // pt, kkp
            $table->unsignedBigInteger('client_id');
            $table->unsignedBigInteger('category_mou_id');
            $table->unsignedBigInteger('mou_template_id')->nullable();
            $table->boolean('has_custom_builder')->default(false);
            $table->longText('custom_sections')->nullable();
            $table->double('percentage_restitution')->nullable();
            $table->year('tahun_pajak')->nullable();
            $table->text('link_mou')->nullable();
            $table->timestamp('tanggal_tagih_awal')->nullable();
            $table->timestamp('tanggal_tagih_akhir')->nullable();
            $table->tinyInteger('is_send_mou')->nullable()->default(0);
            $table->dateTime('send_mou_date')->nullable();
            $table->double('discount_amount')->nullable()->default(0);
            $table->tinyInteger('is_make_case_project')->nullable()->default(0);
            $table->bigInteger('case_project_id')->nullable();
            $table->dateTime('approved_date')->nullable();
            $table->tinyInteger('mou_piutang_lama')->nullable()->default(0);
            $table->dateTime('tgl_discount')->nullable();
            $table->double('cancel_mou_amount')->nullable();
            $table->dateTime('tgl_cancel_mou')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * @return array<string, string>
     */
    protected function integrationHeaders(?string $token = null): array
    {
        return [
            'Authorization' => 'Bearer ' . ($token ?? $this->integrationToken),
            'Accept' => 'application/json',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function serializedAuditLogs(): array
    {
        return array_map(
            fn ($record): string => json_encode($record->toArray()) ?: '',
            $this->integrationLogHandler->getRecords()
        );
    }
}
