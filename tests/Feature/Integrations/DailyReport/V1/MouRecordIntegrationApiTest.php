<?php

namespace Tests\Feature\Integrations\DailyReport\V1;

use App\Support\Integrations\KeysetCursor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Integrations\DailyReport\V1\Concerns\BuildsIntegrationSchema;
use Tests\TestCase;

class MouRecordIntegrationApiTest extends TestCase
{
    use BuildsIntegrationSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIntegrationEnvironment();
        $this->seedFixtures();
    }

    private function seedFixtures(): void
    {
        DB::table('clients')->insert([
            [
                'id' => 1,
                'code' => 'PT-001',
                'company_name' => 'CLIENT AKTIF',
                'status' => 'active',
                'type' => 'pt',
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-01 09:00:00',
                'deleted_at' => null,
            ],
            [
                'id' => 2,
                'code' => 'KKP-002',
                'company_name' => 'CLIENT SOFT DELETED',
                'status' => 'active',
                'type' => 'kkp',
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-02 09:00:00',
                'deleted_at' => '2026-01-02 09:00:00',
            ],
        ]);

        DB::table('category_mous')->insert([
            ['id' => 2, 'name' => 'SPT Perorangan', 'deleted_at' => null],
            ['id' => 6, 'name' => 'Pembetulan', 'deleted_at' => '2026-02-01 00:00:00'],
        ]);

        $base = [
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'description' => 'INTERNAL SENSITIVE NOTE 5000000',
            'type' => 'kkp',
            'discount_amount' => 1500000,
            'cancel_mou_amount' => 500000,
            'percentage_restitution' => 10,
            'link_mou' => 'https://example.internal/secret-mou.pdf',
            'custom_sections' => '{"html":"<p>secret</p>"}',
        ];

        DB::table('mous')->insert([
            // Included: regular approved
            array_merge($base, [
                'id' => 101,
                'client_id' => 1,
                'category_mou_id' => 2,
                'mou_number' => '001/KKP/TH/I/2026',
                'tahun_pajak' => 2025,
                'approved_date' => '2025-12-31 14:20:00',
                'status' => 'approved',
                'mou_piutang_lama' => 0,
                'created_at' => '2025-12-01 09:00:00',
                'updated_at' => '2026-01-10 10:00:00',
                'deleted_at' => null,
            ]),
            // Included: approved with mou_piutang_lama = NULL, approved_date = NULL, soft-deleted client
            array_merge($base, [
                'id' => 102,
                'client_id' => 2,
                'category_mou_id' => 6, // soft-deleted category should still resolve name
                'mou_number' => '002/KKP/PBT/I/2026',
                'tahun_pajak' => 2026,
                'approved_date' => null,
                'status' => 'approved',
                'mou_piutang_lama' => null,
                'created_at' => '2026-01-05 09:00:00',
                'updated_at' => '2026-01-10 10:00:00', // same second tie with 101
                'deleted_at' => null,
            ]),
            // Included ONLY when include_deleted=true (soft-deleted approved with null tahun_pajak)
            array_merge($base, [
                'id' => 103,
                'client_id' => 1,
                'category_mou_id' => 2,
                'mou_number' => '001/KKP/TH/I/2026', // duplicate number with active 101
                'tahun_pajak' => null,
                'approved_date' => '2025-11-11 08:00:00',
                'status' => 'approved',
                'mou_piutang_lama' => 0,
                'created_at' => '2025-11-01 09:00:00',
                'updated_at' => '2026-01-11 10:00:00',
                'deleted_at' => '2026-01-11 10:00:00',
            ]),
            // Excluded: mou_piutang_lama = 1 even though approved
            array_merge($base, [
                'id' => 201,
                'client_id' => 1,
                'category_mou_id' => 2,
                'mou_number' => 'OLD-001',
                'tahun_pajak' => 2023,
                'approved_date' => '2023-05-01 00:00:00',
                'status' => 'approved',
                'mou_piutang_lama' => 1,
                'created_at' => '2023-05-01 09:00:00',
                'updated_at' => '2026-01-12 10:00:00',
                'deleted_at' => null,
            ]),
            // Excluded: unapproved
            array_merge($base, [
                'id' => 202,
                'client_id' => 1,
                'category_mou_id' => 2,
                'mou_number' => 'UNAPP-001',
                'tahun_pajak' => 2026,
                'approved_date' => null,
                'status' => 'unapproved',
                'mou_piutang_lama' => 0,
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-13 10:00:00',
                'deleted_at' => null,
            ]),
            // Excluded: cancel (even with non-null approved_date anomaly)
            array_merge($base, [
                'id' => 203,
                'client_id' => 1,
                'category_mou_id' => 2,
                'mou_number' => 'CANCEL-001',
                'tahun_pajak' => 2026,
                'approved_date' => '2026-01-02 00:00:00',
                'status' => 'cancel',
                'mou_piutang_lama' => 0,
                'created_at' => '2026-01-01 09:00:00',
                'updated_at' => '2026-01-14 10:00:00',
                'deleted_at' => null,
            ]),
        ]);
    }

    public function test_mou_records_returns_only_approved_non_piutang_lama_with_minimum_allowlist(): void
    {
        $response = $this->get('/api/integrations/daily-report/v1/mou-records', $this->integrationHeaders());

        $response->assertOk();
        $this->assertSame([101, 102], array_column($response->json('data'), 'id'));

        $rawContent = (string) $response->getContent();
        foreach ([
            'discount_amount',
            'cancel_mou_amount',
            'percentage_restitution',
            'link_mou',
            'custom_sections',
            'mou_piutang_lama',
            'cost_lists',
            'start_date',
            'end_date',
            'description',
            'INTERNAL SENSITIVE NOTE',
            'secret-mou.pdf',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $rawContent);
        }

        $first = $response->json('data.0');
        $this->assertSame([
            'id',
            'client_id',
            'mou_number',
            'category_mou',
            'tahun_pajak',
            'approved_date',
            'status',
            'created_at',
            'updated_at',
            'deleted_at',
        ], array_keys($first));
        $this->assertSame(['id' => 2, 'name' => 'SPT Perorangan'], $first['category_mou']);
        $this->assertSame(2025, $first['tahun_pajak']);
        $this->assertSame('2025-12-31', $first['approved_date']);
        $this->assertSame('approved', $first['status']);
        $this->assertSame('2026-01-10T10:00:00+07:00', $first['updated_at']);

        // Second record verifies null approved_date & soft-deleted category name preserved
        $second = $response->json('data.1');
        $this->assertNull($second['approved_date']);
        $this->assertSame(['id' => 6, 'name' => 'Pembetulan'], $second['category_mou']);
    }

    public function test_show_returns_404_for_piutang_lama_unapproved_and_canceled_mous(): void
    {
        $this->get('/api/integrations/daily-report/v1/mou-records/101', $this->integrationHeaders())
            ->assertOk()
            ->assertJsonPath('data.id', 101);

        $this->get('/api/integrations/daily-report/v1/mou-records/201', $this->integrationHeaders())
            ->assertStatus(404);
        $this->get('/api/integrations/daily-report/v1/mou-records/202', $this->integrationHeaders())
            ->assertStatus(404);
        $this->get('/api/integrations/daily-report/v1/mou-records/203', $this->integrationHeaders())
            ->assertStatus(404);
    }

    public function test_include_deleted_client_id_filter_and_cursor_pagination(): void
    {
        $resWithDeleted = $this->get(
            '/api/integrations/daily-report/v1/mou-records?include_deleted=true&per_page=1',
            $this->integrationHeaders()
        )->assertOk();

        $ids = [($resWithDeleted->json('data.0.id'))];
        $cursor = $resWithDeleted->json('meta.next_cursor');
        $hasMore = $resWithDeleted->json('meta.has_more');

        while ($hasMore) {
            $next = $this->get(
                '/api/integrations/daily-report/v1/mou-records?include_deleted=true&per_page=1&cursor=' . urlencode((string) $cursor),
                $this->integrationHeaders()
            )->assertOk();
            $ids[] = $next->json('data.0.id');
            $cursor = $next->json('meta.next_cursor');
            $hasMore = $next->json('meta.has_more');
        }

        // Includes soft-deleted approved 103 (with duplicate mou_number and null tahun_pajak)
        $this->assertSame([101, 102, 103], $ids);

        // Filter by client_id
        $clientTwo = $this->get('/api/integrations/daily-report/v1/mou-records?client_id=2', $this->integrationHeaders())
            ->assertOk();
        $this->assertSame([102], array_column($clientTwo->json('data'), 'id'));

        // Reject cross-resource cursor
        $clientCursor = KeysetCursor::encode('clients', CarbonImmutable::parse('2026-01-10T10:00:00+07:00'), 101);
        $this->get('/api/integrations/daily-report/v1/mou-records?cursor=' . urlencode($clientCursor), $this->integrationHeaders())
            ->assertStatus(422);
    }
}
