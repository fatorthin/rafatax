<?php

namespace Database\Seeders;

use App\Models\EofficeLetterTemplate;
use Illuminate\Database\Seeder;

class EofficeLetterTemplateSeeder extends Seeder
{
    public function run(): void
    {
        EofficeLetterTemplate::updateOrCreate(
            ['code' => 'tanda-terima-serah-terima'],
            [
                'name' => 'Tanda Terima / Serah Terima Data Klien',
                'document_title' => 'TANDA TERIMA',
                'document_title_options' => [
                    'TANDA TERIMA',
                    'SERAH TERIMA DOKUMEN',
                ],
                'form_type' => EofficeLetterTemplate::FORM_HANDOVER_RECEIPT,
                'company_type' => 'both',
                'number_pattern_pt' => '{SEQ}/PT.AOK/TIM/{ROMAN}/{YEAR}',
                'number_pattern_kkp' => '{SEQ}/KKP.AO/TIM/{ROMAN}/{YEAR}',
                'default_city' => 'Sukoharjo',
                'body_template' => 'Disampaikan beberapa data berkaitan dengan {KEPERLUAN} dalam bentuk {BENTUK_DATA} sebagai berikut.',
                'default_signatures' => [
                    [
                        'role' => 'Penerima Data,',
                        'name' => '',
                        'position' => '',
                    ],
                    [
                        'role' => 'Pemberi Data',
                        'name' => '',
                        'position' => '',
                    ],
                ],
                'description' => 'Surat tanda terima penyerahan atau penerimaan dokumen/data klien.',
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
    }
}
