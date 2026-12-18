<?php

namespace Tests\Unit;

use App\Models\CategoryMou;
use App\Models\Client;
use App\Models\MoU;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class ClientMouServiceTypesTest extends TestCase
{
    public function test_it_returns_bulanan_for_current_year_approved_mou(): void
    {
        $client = new Client();
        $client->setRelation('mous', new Collection([
            $this->mou('approved', 'Bulanan Perusahaan'),
        ]));
        $client->setRelation('caseProjects', new Collection());

        $this->assertSame(['Bulanan'], $client->mou_service_types);
    }

    public function test_it_returns_tahunan_and_kasus_for_multiple_services(): void
    {
        $client = new Client();
        $client->setRelation('mous', new Collection([
            $this->mou('approved', 'SPT Perusahaan'),
            $this->mou('approved', 'SP2DK'),
        ]));
        $client->setRelation('caseProjects', new Collection());

        $this->assertSame(['Tahunan', 'Kasus'], $client->mou_service_types);
    }

    public function test_it_ignores_old_or_unapproved_mous(): void
    {
        $client = new Client();
        $client->setRelation('mous', new Collection([
            $this->mou('approved', 'Bulanan Perusahaan', now()->year - 1),
            $this->mou('unapproved', 'SPT Perusahaan'),
        ]));
        $client->setRelation('caseProjects', new Collection());

        $this->assertSame([], $client->mou_service_types);
    }

    public function test_it_uses_approval_year_when_tax_year_is_older(): void
    {
        $client = new Client();
        $mou = $this->mou('approved', 'Pembetulan', 2022);
        $mou->approved_date = now()->startOfYear()->toDateString();
        $mou->start_date = now()->startOfYear()->toDateString();
        $client->setRelation('mous', new Collection([$mou]));
        $client->setRelation('caseProjects', new Collection());

        $this->assertSame(['Kasus'], $client->mou_service_types);
    }

    private function mou(string $status, string $categoryName, ?int $year = null): MoU
    {
        $category = new CategoryMou();
        $category->name = $categoryName;

        $mou = new MoU();
        $mou->status = $status;
        $mou->tahun_pajak = $year ?? now()->year;
        $mou->setRelation('categoryMou', $category);

        return $mou;
    }
}
