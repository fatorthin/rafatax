<?php

namespace App\Services;

use App\Jobs\SendInvoiceWhatsapp;
use App\Jobs\SendMouWhatsapp;
use App\Models\Invoice;
use App\Models\MoU;
use App\Models\WhatsappDeliveryLog;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya pintu untuk mengirim MoU dan Invoice lewat WhatsApp,
 * supaya setiap pengiriman selalu tercatat.
 */
class WhatsappDeliveryService
{
    public function sendMou(MoU $mou, string $phone, bool $withSignature = true): WhatsappDeliveryLog
    {
        return $this->dispatch($this->createLog($mou, $phone, ['with_signature' => $withSignature]));
    }

    public function sendInvoice(Invoice $invoice, string $phone, ?string $recipientName = null): WhatsappDeliveryLog
    {
        return $this->dispatch($this->createLog($invoice, $phone, ['recipient_name' => $recipientName]));
    }

    /**
     * @throws DomainException jika log tidak boleh dikirim ulang
     */
    public function resend(WhatsappDeliveryLog $log, ?string $phone = null, bool $allowPaidInvoice = true): WhatsappDeliveryLog
    {
        $newLog = DB::transaction(function () use ($log, $phone, $allowPaidInvoice) {
            $original = WhatsappDeliveryLog::query()->lockForUpdate()->findOrFail($log->id);

            if (! $original->canBeResent()) {
                throw new DomainException('Pengiriman ini sudah pernah dikirim ulang atau tidak berstatus gagal.');
            }

            $document = $original->findDocument();
            if (! $document) {
                throw new DomainException('Dokumen sudah dihapus sehingga tidak bisa dikirim ulang.');
            }

            if (! $allowPaidInvoice && $document instanceof Invoice && $document->invoice_status === 'paid') {
                throw new DomainException('Invoice sudah lunas.');
            }

            $targetPhone = self::normalizePhone($phone ?? $original->phone);

            $alreadyHandled = WhatsappDeliveryLog::query()
                ->where('document_type', $original->document_type)
                ->where('document_id', $original->document_id)
                ->where('phone', $targetPhone)
                ->where('id', '>', $original->id)
                ->whereIn('status', [WhatsappDeliveryLog::STATUS_PENDING, WhatsappDeliveryLog::STATUS_SENT])
                ->exists();
            if ($alreadyHandled) {
                throw new DomainException('Dokumen ini sudah terkirim atau sedang diproses ke nomor yang sama.');
            }

            $samePhone = $targetPhone === $original->phone;

            return $this->createLog($document, $targetPhone, [
                'recipient_name' => $original->recipient_name,
                'with_signature' => $original->with_signature,
                // Dipakai job untuk tidak mengulang teks pengantar yang sama ke nomor yang sama.
                'message' => $samePhone ? $original->message : null,
                'text_sent' => $samePhone && $original->text_sent,
                'resend_of_id' => $original->id,
            ]);
        });

        return $this->dispatch($newLog);
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        return str_starts_with($digits, '62') ? $digits : '62' . $digits;
    }

    private function createLog(MoU|Invoice $document, string $phone, array $attributes): WhatsappDeliveryLog
    {
        $isMou = $document instanceof MoU;

        return WhatsappDeliveryLog::create($attributes + [
            'document_type' => $isMou ? WhatsappDeliveryLog::TYPE_MOU : WhatsappDeliveryLog::TYPE_INVOICE,
            'document_id' => $document->id,
            'document_number' => $isMou ? $document->mou_number : $document->invoice_number,
            'client_name' => $isMou
                ? $document->client?->company_name
                : ($document->client_name ?: ($attributes['recipient_name'] ?? null)),
            'phone' => self::normalizePhone($phone),
            'status' => WhatsappDeliveryLog::STATUS_PENDING,
            'sent_by' => auth()->id(),
        ]);
    }

    private function dispatch(WhatsappDeliveryLog $log): WhatsappDeliveryLog
    {
        try {
            if ($log->document_type === WhatsappDeliveryLog::TYPE_MOU) {
                SendMouWhatsapp::dispatch($log->document_id, $log->phone, $log->with_signature ?? true, $log->id);
            } else {
                SendInvoiceWhatsapp::dispatch($log->document_id, $log->phone, $log->recipient_name, $log->id);
            }
        } catch (\Throwable $e) {
            // Tanpa ini log akan berstatus "Menunggu" selamanya padahal tidak ada job.
            WhatsappDeliveryLog::query()
                ->whereKey($log->id)
                ->where('status', WhatsappDeliveryLog::STATUS_PENDING)
                ->update([
                    'status' => WhatsappDeliveryLog::STATUS_FAILED,
                    'error_message' => 'Gagal masuk antrean: ' . $e->getMessage(),
                ]);

            throw $e;
        }

        return $log;
    }
}
