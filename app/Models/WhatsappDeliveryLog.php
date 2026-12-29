<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WhatsappDeliveryLog extends Model
{
    public const TYPE_MOU = 'mou';
    public const TYPE_INVOICE = 'invoice';

    public const TYPES = [
        self::TYPE_MOU => 'MoU',
        self::TYPE_INVOICE => 'Invoice',
    ];

    public const STATUS_PENDING = 'pending';
    public const STATUS_SENT = 'sent';
    public const STATUS_LINK_ONLY = 'link_only';
    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu',
        self::STATUS_SENT => 'PDF terkirim',
        self::STATUS_LINK_ONLY => 'Hanya tautan',
        self::STATUS_FAILED => 'Gagal',
    ];

    protected $fillable = [
        'document_type',
        'document_id',
        'document_number',
        'client_name',
        'phone',
        'recipient_name',
        'with_signature',
        'message',
        'text_sent',
        'status',
        'error_message',
        'attempts',
        'sent_by',
        'resend_of_id',
        'delivered_at',
    ];

    protected $casts = [
        'with_signature' => 'boolean',
        'text_sent' => 'boolean',
        'delivered_at' => 'datetime',
    ];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function resendOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'resend_of_id');
    }

    public function resend(): HasOne
    {
        return $this->hasOne(self::class, 'resend_of_id');
    }

    /** Dokumen asal, atau null jika sudah dihapus. */
    public function findDocument(): MoU|Invoice|null
    {
        return $this->document_type === self::TYPE_MOU
            ? MoU::find($this->document_id)
            : Invoice::find($this->document_id);
    }

    /** Klien sudah menerima sesuatu: PDF atau setidaknya tautannya. */
    public function isDelivered(): bool
    {
        return in_array($this->status, [self::STATUS_SENT, self::STATUS_LINK_ONLY], true);
    }

    public function canBeResent(): bool
    {
        return in_array($this->status, [self::STATUS_FAILED, self::STATUS_LINK_ONLY], true)
            && ! ($this->resend_exists ?? $this->resend()->exists());
    }
}
