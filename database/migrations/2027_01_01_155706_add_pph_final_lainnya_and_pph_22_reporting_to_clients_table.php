<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->boolean('pph_final_lainnya_reporting')
                ->default(false)
                ->after('pph_final_omset_reporting');
            $table->boolean('pph_22_reporting')
                ->default(false)
                ->after('pph_final_lainnya_reporting');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'pph_final_lainnya_reporting',
                'pph_22_reporting',
            ]);
        });
    }
};
