<?php

namespace App\Models;

use App\Traits\LogsActivity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class EofficeLetter extends Model
{
    use SoftDeletes, LogsActivity;

    protected $table = 'eoffice_letters';

    protected $fillable = [
        'letter_template_id',
        'document_title',
        'letter_number',
        'company_type',
        'client_input_type',
        'client_id',
        'client_name',
        'client_npwp',
        'client_address',
        'letter_city',
        'letter_date',
        'subject',
        'payload',
        'signatures',
        'created_by',
    ];

    protected $casts = [
        'letter_date' => 'date',
        'payload' => 'array',
        'signatures' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (EofficeLetter $letter) {
            if (empty($letter->created_by) && auth()->check()) {
                $letter->created_by = auth()->id();
            }

            if (blank($letter->document_title) && $letter->letter_template_id) {
                $templateTitle = $letter->template?->document_title
                    ?? EofficeLetterTemplate::whereKey($letter->letter_template_id)->value('document_title');

                if (filled($templateTitle)) {
                    $letter->document_title = $templateTitle;
                }
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EofficeLetterTemplate::class, 'letter_template_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getFormattedDateAttribute(): string
    {
        $date = $this->letter_date ? Carbon::parse($this->letter_date) : now();

        return $date->locale('id')->translatedFormat('d F Y');
    }

    public function getResolvedDocumentTitleAttribute(): string
    {
        $title = trim((string) ($this->document_title ?? ''));
        if ($title !== '') {
            return $title;
        }

        $templateTitle = trim((string) ($this->template?->document_title ?? ''));
        if ($templateTitle !== '') {
            return $templateTitle;
        }

        return $this->template?->form_type === EofficeLetterTemplate::FORM_RICH_TEXT
            ? 'SURAT KETERANGAN'
            : 'TANDA TERIMA';
    }

    /**
     * Resolve placeholders inside rich text templates.
     */
    public function renderRichTextBody(): string
    {
        $raw = $this->payload['body_html'] ?? $this->template?->body_template ?? '';
        $date = $this->letter_date ? Carbon::parse($this->letter_date) : now();

        $replacements = [
            '{JUDUL_SURAT}' => e($this->resolved_document_title),
            '{NOMOR_SURAT}' => e($this->letter_number ?? ''),
            '{NAMA_KLIEN}' => e($this->client_name ?? ''),
            '{NPWP_KLIEN}' => e($this->client_npwp ?: '-'),
            '{ALAMAT_KLIEN}' => e($this->client_address ?: '-'),
            '{KOTA}' => e($this->letter_city ?: 'Sukoharjo'),
            '{TANGGAL}' => e($date->locale('id')->translatedFormat('d F Y')),
            '{TAHUN}' => e((string) $date->year),
            '{PERIHAL}' => e($this->subject ?: '-'),
            '{PERUSAHAAN_PENGIRIM}' => $this->company_type === 'kkp'
                ? 'KKP Antin Okfitasari'
                : 'PT Aghnia Oasis Konsultindo',
        ];

        return strtr($raw, $replacements);
    }
}
