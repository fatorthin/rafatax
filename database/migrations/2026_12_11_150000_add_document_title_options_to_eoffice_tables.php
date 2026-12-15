<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eoffice_letter_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('eoffice_letter_templates', 'document_title_options')) {
                $table->json('document_title_options')->nullable()->after('document_title');
            }
        });

        Schema::table('eoffice_letters', function (Blueprint $table) {
            if (! Schema::hasColumn('eoffice_letters', 'document_title')) {
                $table->string('document_title')->nullable()->after('letter_template_id');
            }
        });

        // Set default title options for existing handover receipt template
        DB::table('eoffice_letter_templates')
            ->where('code', 'tanda-terima-serah-terima')
            ->whereNull('document_title_options')
            ->update([
                'document_title_options' => json_encode([
                    'TANDA TERIMA',
                    'SERAH TERIMA DOKUMEN',
                ]),
            ]);

        // Backfill document_title for existing letters from their template
        $templates = DB::table('eoffice_letter_templates')
            ->pluck('document_title', 'id');

        foreach ($templates as $templateId => $defaultTitle) {
            if (filled($defaultTitle)) {
                DB::table('eoffice_letters')
                    ->where('letter_template_id', $templateId)
                    ->whereNull('document_title')
                    ->update(['document_title' => $defaultTitle]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('eoffice_letters', function (Blueprint $table) {
            if (Schema::hasColumn('eoffice_letters', 'document_title')) {
                $table->dropColumn('document_title');
            }
        });

        Schema::table('eoffice_letter_templates', function (Blueprint $table) {
            if (Schema::hasColumn('eoffice_letter_templates', 'document_title_options')) {
                $table->dropColumn('document_title_options');
            }
        });
    }
};
