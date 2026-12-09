<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class EofficeLetterTemplate extends Model
{
    use SoftDeletes, LogsActivity;

    protected $table = 'eoffice_letter_templates';

    public const FORM_HANDOVER_RECEIPT = 'handover_receipt';
    public const FORM_RICH_TEXT = 'rich_text';

    protected $fillable = [
        'code',
        'name',
        'document_title',
        'form_type',
        'company_type',
        'number_pattern_pt',
        'number_pattern_kkp',
        'default_city',
        'body_template',
        'default_signatures',
        'description',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'default_signatures' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function letters(): HasMany
    {
        return $this->hasMany(EofficeLetter::class, 'letter_template_id');
    }

    public static function getFormTypeOptions(): array
    {
        return [
            self::FORM_HANDOVER_RECEIPT => 'Surat Serah Terima / Tanda Terima (Terstruktur)',
            self::FORM_RICH_TEXT => 'Template Fleksibel (Rich Text + Placeholder)',
        ];
    }

    public function getNumberPatternFor(string $companyType): string
    {
        if ($companyType === 'kkp') {
            return $this->number_pattern_kkp ?: '{SEQ}/KKP.AO/TIM/{ROMAN}/{YEAR}';
        }

        return $this->number_pattern_pt ?: '{SEQ}/PT.AOK/TIM/{ROMAN}/{YEAR}';
    }

    public function resolveDefaultCompanyType(?string $preferred = null): string
    {
        if (in_array($this->company_type, ['pt', 'kkp'], true)) {
            return $this->company_type;
        }

        if (in_array($preferred, ['pt', 'kkp'], true)) {
            return $preferred;
        }

        return 'pt';
    }
}
