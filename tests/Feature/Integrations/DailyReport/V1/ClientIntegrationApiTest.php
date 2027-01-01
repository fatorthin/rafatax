<?php

namespace Tests\Feature\Integrations\DailyReport\V1;

use App\Support\Integrations\KeysetCursor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Integrations\DailyReport\V1\Concerns\BuildsIntegrationSchema;
use Tests\TestCase;

class ClientIntegrationApiTest extends TestCase
{
    use BuildsIntegrationSchema;

    private const SECRET_NPWP = '998877665544332';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIntegrationEnvironment();
    }

    public function test_clients_endpoint_uses_explicit_allowlist_boolean_flags_and_never_exposes_npwp(): void
    {
        DB::table('clients')->insert([
            'id' => 1,
            'code' => 'AO-001',
            'company_name' => 'PT CONTOH AMAN',
            'address' => 'Jl. Contoh No. 1',
            'email' => null,
            'phone' => '081234567890',
            'owner_name' => 'Pemilik Contoh',
            'owner_role' => 'DIREKTUR',
            'contact_person' => 'Kontak Contoh',
            'npwp' => self::SECRET_NPWP,
            'jenis_wp' => 'badan',
            'grade' => 'H',
            'pph_25_reporting' => 1,
            'pph_23_reporting' => 0,
            'pph_21_reporting' => 1,
            'pph_4_reporting' => 0,
            'pph_final_omset_reporting' => 1,
            'pph_final_lainnya_reporting' => 1,
            'pph_22_reporting' => 0,
            'ppn_reporting' => 1,
            'spt_reporting' => 1,
            'case_reporting' => 0,
            'status' => 'active',
            'type' => 'kkp',
            'deleted_at' => null,
            'created_at' => '2026-01-10 09:00:00',
            'updated_at' => '2026-02-15 10:30:00',
        ]);

        $response = $this->get('/api/integrations/daily-report/v1/clients?sort_by=npwp', $this->integrationHeaders());

        $response->assertOk();
        $rawContent = $response->getContent();
        $this->assertIsString($rawContent);
        $this->assertStringNotContainsString('npwp', $rawContent);
        $this->assertStringNotContainsString(self::SECRET_NPWP, $rawContent);

        $item = $response->json('data.0');
        $expectedKeys = [
            'id',
            'code',
            'company_name',
            'address',
            'email',
            'phone',
            'owner_name',
            'owner_role',
            'contact_person',
            'jenis_wp',
            'grade',
            'pph_25_reporting',
            'pph_23_reporting',
            'pph_21_reporting',
            'pph_4_reporting',
            'pph_final_omset_reporting',
            'pph_final_lainnya_reporting',
            'pph_22_reporting',
            'ppn_reporting',
            'spt_reporting',
            'case_reporting',
            'status',
            'type',
            'deleted_at',
            'created_at',
            'updated_at',
        ];
        $this->assertSame($expectedKeys, array_keys($item));
        $this->assertTrue($item['pph_25_reporting']);
        $this->assertFalse($item['pph_23_reporting']);
        $this->assertTrue($item['pph_21_reporting']);
        $this->assertFalse($item['pph_4_reporting']);
        $this->assertTrue($item['pph_final_omset_reporting']);
        $this->assertTrue($item['pph_final_lainnya_reporting']);
        $this->assertFalse($item['pph_22_reporting']);
        $this->assertTrue($item['ppn_reporting']);
        $this->assertTrue($item['spt_reporting']);
        $this->assertFalse($item['case_reporting']);
        $this->assertSame('2026-02-15T10:30:00+07:00', $item['updated_at']);

        $showResponse = $this->get('/api/integrations/daily-report/v1/clients/1', $this->integrationHeaders());
        $showResponse->assertOk();
        $this->assertStringNotContainsString('npwp', (string) $showResponse->getContent());
        $this->assertStringNotContainsString(self::SECRET_NPWP, (string) $showResponse->getContent());

        // Ensure NPWP and payload never appear in audit logs
        $logs = implode("\n", $this->serializedAuditLogs());
        $this->assertStringNotContainsString(self::SECRET_NPWP, $logs);
        $this->assertStringNotContainsString('npwp', $logs);
        $this->assertStringNotContainsString('PT CONTOH AMAN', $logs);
    }

    public function test_keyset_cursor_pagination_handles_same_second_updated_at_without_gaps_or_duplicates(): void
    {
        $sameTimestamp = '2026-03-01 11:10:15';

        for ($i = 1; $i <= 5; $i++) {
            DB::table('clients')->insert([
                'id' => $i,
                'code' => sprintf('PT-%03d', $i),
                'company_name' => "CLIENT {$i}",
                'status' => $i === 3 ? 'pending' : 'active',
                'type' => 'pt',
                'created_at' => $sameTimestamp,
                'updated_at' => $i <= 4 ? $sameTimestamp : '2026-03-02 08:00:00',
                'deleted_at' => null,
            ]);
        }

        $collectedIds = [];
        $cursor = null;
        $pages = 0;

        do {
            $url = '/api/integrations/daily-report/v1/clients?per_page=2' . ($cursor ? '&cursor=' . urlencode($cursor) : '');
            $response = $this->get($url, $this->integrationHeaders())->assertOk();
            $pages++;

            foreach ($response->json('data') as $row) {
                $collectedIds[] = $row['id'];
            }

            $hasMore = $response->json('meta.has_more');
            $cursor = $response->json('meta.next_cursor');
        } while ($hasMore);

        $this->assertSame([1, 2, 3, 4, 5], $collectedIds);
        $this->assertSame(3, $pages);
        $this->assertNull($cursor);
    }

    public function test_include_deleted_and_inclusive_updated_since_with_timezone(): void
    {
        DB::table('clients')->insert([
            [
                'id' => 1,
                'code' => 'PT-001',
                'company_name' => 'OLD CLIENT',
                'status' => 'active',
                'type' => 'pt',
                'created_at' => '2026-01-01 10:00:00',
                'updated_at' => '2026-01-01 10:00:00',
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'code' => 'PT-002',
                'company_name' => 'BOUNDARY CLIENT',
                'status' => 'inactive',
                'type' => 'pt',
                'created_at' => '2026-01-01 10:00:00',
                'updated_at' => '2026-06-01 10:00:00', // 03:00:00Z
                'deleted_at' => null,
            ],
            [
                'id' => 3,
                'code' => 'PT-003',
                'company_name' => 'DELETED CLIENT',
                'status' => 'batal',
                'type' => 'kkp',
                'created_at' => '2026-01-01 10:00:00',
                'updated_at' => '2026-06-02 10:00:00',
                'deleted_at' => '2026-06-02 10:00:00',
            ],
        ]);

        // Inclusive UTC watermark matching id=2 exactly in Asia/Jakarta
        $resDefault = $this->get(
            '/api/integrations/daily-report/v1/clients?updated_since=' . urlencode('2026-06-01T03:00:00Z'),
            $this->integrationHeaders()
        )->assertOk();
        $this->assertSame([2], array_column($resDefault->json('data'), 'id'));

        $resWithDeleted = $this->get(
            '/api/integrations/daily-report/v1/clients?updated_since=' . urlencode('2026-06-01T10:00:00+07:00') . '&include_deleted=true',
            $this->integrationHeaders()
        )->assertOk();
        $this->assertSame([2, 3], array_column($resWithDeleted->json('data'), 'id'));
        $this->assertNotNull($resWithDeleted->json('data.1.deleted_at'));

        // Show deleted client
        $this->get('/api/integrations/daily-report/v1/clients/3', $this->integrationHeaders())
            ->assertStatus(404);
        $this->get('/api/integrations/daily-report/v1/clients/3?include_deleted=true', $this->integrationHeaders())
            ->assertOk()
            ->assertJsonPath('data.id', 3);
    }

    public function test_query_validation_rejects_invalid_inputs_and_tampered_cursors(): void
    {
        $this->get('/api/integrations/daily-report/v1/clients?per_page=251', $this->integrationHeaders())
            ->assertStatus(422);

        $this->get('/api/integrations/daily-report/v1/clients?per_page=0', $this->integrationHeaders())
            ->assertStatus(422);

        $this->get('/api/integrations/daily-report/v1/clients?updated_since=2026-06-01T10:00:00', $this->integrationHeaders())
            ->assertStatus(422);

        $this->get('/api/integrations/daily-report/v1/clients?include_deleted=maybe', $this->integrationHeaders())
            ->assertStatus(422);

        $wrongResourceCursor = KeysetCursor::encode('mou-records', CarbonImmutable::parse('2026-06-01T10:00:00+07:00'), 1);
        $this->get('/api/integrations/daily-report/v1/clients?cursor=' . urlencode($wrongResourceCursor), $this->integrationHeaders())
            ->assertStatus(422);

        $this->get('/api/integrations/daily-report/v1/clients?cursor=tampered.cursor', $this->integrationHeaders())
            ->assertStatus(422);
    }
}
