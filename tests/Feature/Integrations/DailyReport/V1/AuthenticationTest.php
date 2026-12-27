<?php

namespace Tests\Feature\Integrations\DailyReport\V1;

use Illuminate\Support\Facades\Config;
use Tests\Feature\Integrations\DailyReport\V1\Concerns\BuildsIntegrationSchema;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use BuildsIntegrationSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIntegrationEnvironment();
    }

    public function test_health_endpoint_succeeds_with_valid_token_and_returns_minimal_payload(): void
    {
        $response = $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders());

        $response->assertOk()
            ->assertHeader('X-Request-Id')
            ->assertJsonStructure(['status', 'service', 'server_time'])
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'finance-daily-report-api');

        $this->assertSame(['status', 'service', 'server_time'], array_keys($response->json()));
    }

    public function test_missing_or_invalid_token_returns_401(): void
    {
        $this->get('/api/integrations/daily-report/v1/health', ['Accept' => 'application/json'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthorized.');

        $this->get('/api/integrations/daily-report/v1/clients', $this->integrationHeaders('wrong-token'))
            ->assertStatus(401);

        $this->get('/api/integrations/daily-report/v1/mou-records', $this->integrationHeaders(''))
            ->assertStatus(401);
    }

    public function test_previous_token_is_accepted_for_zero_downtime_rotation(): void
    {
        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders($this->previousIntegrationToken))
            ->assertOk();
    }

    public function test_short_or_unconfigured_server_token_fails_closed_with_503(): void
    {
        Config::set('services.daily_report_integration.token', 'too-short');

        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders('too-short'))
            ->assertStatus(503)
            ->assertJsonPath('message', 'Integration API is not configured.');

        Config::set('services.daily_report_integration.token', '');

        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders())
            ->assertStatus(503);
    }

    public function test_ip_allowlist_blocks_unlisted_ip_and_allows_listed_ip(): void
    {
        Config::set('services.daily_report_integration.allowed_ips', ['203.0.113.10']);

        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders())
            ->assertStatus(403)
            ->assertJsonPath('message', 'Forbidden.');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders())
            ->assertOk();
    }

    public function test_integration_token_cannot_access_legacy_sanctum_crud_routes(): void
    {
        $this->get('/api/clients', $this->integrationHeaders())->assertStatus(401);
        $this->get('/api/staff', $this->integrationHeaders())->assertStatus(401);
    }

    public function test_write_methods_are_rejected_on_integration_endpoints(): void
    {
        $this->post('/api/integrations/daily-report/v1/clients', [], $this->integrationHeaders())
            ->assertStatus(405);

        $this->put('/api/integrations/daily-report/v1/clients/1', [], $this->integrationHeaders())
            ->assertStatus(405);

        $this->patch('/api/integrations/daily-report/v1/mou-records/1', [], $this->integrationHeaders())
            ->assertStatus(405);

        $this->delete('/api/integrations/daily-report/v1/mou-records/1', [], $this->integrationHeaders())
            ->assertStatus(405);
    }

    public function test_rate_limit_returns_429_json(): void
    {
        Config::set('services.daily_report_integration.rate_limit_per_minute', 2);

        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders())->assertOk();
        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders())->assertOk();
        $this->get('/api/integrations/daily-report/v1/health', $this->integrationHeaders())
            ->assertStatus(429)
            ->assertJsonPath('message', 'Too many requests.');
    }

    public function test_audit_log_never_records_bearer_token_or_authorization_header(): void
    {
        $this->get('/api/integrations/daily-report/v1/clients', $this->integrationHeaders())
            ->assertOk();

        $logs = implode("\n", $this->serializedAuditLogs());
        $this->assertNotEmpty($logs);
        $this->assertStringNotContainsString($this->integrationToken, $logs);
        $this->assertStringNotContainsString('Bearer ', $logs);
        $this->assertStringNotContainsString('Authorization', $logs);
        $this->assertStringContainsString('integration_api_access', $logs);
    }
}
