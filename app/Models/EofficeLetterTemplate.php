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
        'document_title_options',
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
        'document_title_options' => 'array',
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

    /**
     * Return normalized print title options configured on this template.
     *
     * @return array<string, string>
     */
    public function getTitleOptions(): array
    {
        $rawOptions = is_array($this->document_title_options) ? $this->document_title_options : [];

        $titles = collect($rawOptions)
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values();

        $defaultTitle = trim((string) ($this->document_title ?? ''));
        if ($defaultTitle !== '' && ! $titles->contains(fn (string $item) => strcasecmp($item, $defaultTitle) === 0)) {
            $titles->prepend($defaultTitle);
        }

        if ($titles->isEmpty()) {
            return [];
        }

        return $titles
            ->unique(fn (string $item) => mb_strtoupper($item))
            ->mapWithKeys(fn (string $item) => [$item => $item])
            ->all();
    }
}
