<?php

namespace Tests\Unit;

use App\Filament\Pages\ChecklistBuktiPotong;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChecklistBuktiPotongStatsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('cost_list_invoices');
        Schema::dropIfExists('invoices');

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number');
            $table->date('invoice_date');
            $table->string('invoice_type')->default('pt');
            $table->boolean('is_include_pph23')->default(false);
            $table->boolean('is_pph23_checked')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('cost_list_invoices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->double('amount')->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    public function test_get_stats_excludes_invoices_where_is_include_pph23_is_false_while_base_query_keeps_them(): void
    {
        $year = (int) date('Y');
        $invoiceDate = "{$year}-06-15";

        $checkedIncludedId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-001',
            'invoice_date' => $invoiceDate,
            'invoice_type' => 'pt',
            'is_include_pph23' => true,
            'is_pph23_checked' => true,
        ]);

        $uncheckedIncludedId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-002',
            'invoice_date' => $invoiceDate,
            'invoice_type' => 'pt',
            'is_include_pph23' => true,
            'is_pph23_checked' => false,
        ]);

        $checkedExcludedId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-003',
            'invoice_date' => $invoiceDate,
            'invoice_type' => 'pt',
            'is_include_pph23' => false,
            'is_pph23_checked' => true,
        ]);

        $uncheckedExcludedId = DB::table('invoices')->insertGetId([
            'invoice_number' => 'INV-004',
            'invoice_date' => $invoiceDate,
            'invoice_type' => 'pt',
            'is_include_pph23' => false,
            'is_pph23_checked' => false,
        ]);

        DB::table('cost_list_invoices')->insert([
            ['invoice_id' => $checkedIncludedId, 'amount' => 980000],
            ['invoice_id' => $uncheckedIncludedId, 'amount' => 1960000],
            ['invoice_id' => $checkedExcludedId, 'amount' => 4900000],
            ['invoice_id' => $uncheckedExcludedId, 'amount' => 9800000],
        ]);

        $page = new ChecklistBuktiPotong();
        $page->tableFilters = ['year' => ['value' => (string) $year]];

        $stats = $page->getStats();

        $this->assertEquals(20000, $stats['checked']);
        $this->assertEquals(40000, $stats['unchecked']);
        $this->assertSame(4, ChecklistBuktiPotong::getBaseQuery()->count());
    }
}
