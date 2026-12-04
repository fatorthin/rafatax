<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Memo extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_id',
        'description',
        'nama_klien',
        'instansi_klien',
        'alamat_klien',
        'type_work',
        'tanggal_ttd',
        'tipe_klien',
        'total_fee',
        'no_memo',
        'is_memo_talangan',
    ];

    protected $casts = ['type_work' => 'array'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }
}
