<?php

namespace App\Jobs\Concerns;

use App\Models\WhatsappDeliveryLog;
use App\Services\WhatsAppGatewayService;

trait TracksWhatsappDelivery
{
    // Sengaja bukan promoted property: job lama yang sudah ada di antrean tidak memuat nilai ini.
    public ?int $deliveryLogId = null;

    protected function deliveryLog(): ?WhatsappDeliveryLog
    {
        return $this->deliveryLogId ? WhatsappDeliveryLog::find($this->deliveryLogId) : null;
    }

    /** Kirim teks pengantar, kecuali teks yang sama persis sudah diterima nomor ini. */
    protected function sendCaption(WhatsAppGatewayService $gateway, ?WhatsappDeliveryLog $log, string $phone, string $caption): void
    {
        if ($log?->text_sent && $log->message === $caption) {
            return;
        }

        $result = $gateway->sendMessage($phone, $caption);

        $log?->update([
            'message' => $caption,
            'text_sent' => ($result['success'] ?? false) === true,
        ]);
    }

    /**
     * Kirim PDF, atau tautannya jika PDF gagal.
     *
     * @return bool true jika klien menerima PDF atau tautan
     */
    protected function sendPdfOrLink(
        WhatsAppGatewayService $gateway,
        ?WhatsappDeliveryLog $log,
        string $phone,
        string $url,
        string $filename,
        string $fallbackMessage
    ): bool {
        $document = $gateway->sendDocumentUrl($phone, $url, $filename);

        if (($document['success'] ?? false) === true) {
            $linkOnly = ($document['delivery'] ?? 'document') === 'link';

            $log?->update([
                'status' => $linkOnly ? WhatsappDeliveryLog::STATUS_LINK_ONLY : WhatsappDeliveryLog::STATUS_SENT,
                'error_message' => match (true) {
                    $linkOnly => 'PDF gagal dilampirkan, klien hanya menerima tautan unduhan.',
                    ! $log->text_sent => 'PDF terkirim, tetapi teks pengantar gagal terkirim.',
                    default => null,
                },
                'delivered_at' => now(),
            ]);

            return true;
        }

        $error = $document['message'] ?? 'Gagal mengirim dokumen';
        $link = $gateway->sendMessage($phone, $fallbackMessage);
        $linkSent = ($link['success'] ?? false) === true;

        $log?->update([
            'status' => $linkSent ? WhatsappDeliveryLog::STATUS_LINK_ONLY : WhatsappDeliveryLog::STATUS_FAILED,
            'error_message' => $error,
            'delivered_at' => $linkSent ? now() : null,
        ]);

        return $linkSent;
    }

    /** Dipanggil Laravel setelah semua percobaan habis. */
    public function failed(?\Throwable $e): void
    {
        $log = $this->deliveryLog();

        if ($log?->status === WhatsappDeliveryLog::STATUS_PENDING) {
            $log->update([
                'status' => WhatsappDeliveryLog::STATUS_FAILED,
                'error_message' => $e?->getMessage() ?? 'Proses pengiriman terhenti.',
            ]);
        }
    }
}
