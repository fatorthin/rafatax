<?php

namespace App\Jobs;

use App\Http\Controllers\InvoicePrintController;
use App\Models\Invoice;
use App\Models\WhatsappDeliveryLog;
use App\Services\WhatsAppGatewayService;
use App\Jobs\Concerns\TracksWhatsappDelivery;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendInvoiceWhatsapp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Batchable;
    use TracksWhatsappDelivery;

    public int $tries = 3;

    /**
     * Backoff seconds between retries
     * @return array<int,int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    /** @var int */
    public $timeout = 60; // seconds

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $invoiceId,
        public string $phone,
        public ?string $recipientName = null,
        ?int $deliveryLogId = null
    ) {
        $this->deliveryLogId = $deliveryLogId;
        $this->onQueue('whatsapp');
    }

    /**
     * Execute the job.
     */
    public function handle(WhatsAppGatewayService $whatsAppService): void
    {
        $log = $this->deliveryLog();
        $log?->update(['attempts' => $this->attempts()]);

        $invoice = Invoice::with(['mou.client', 'memo', 'client'])->find($this->invoiceId);

        if (!$invoice) {
            Log::warning('SendInvoiceWhatsapp: Invoice not found', [
                'invoice_id' => $this->invoiceId,
            ]);
            $log?->update([
                'status' => WhatsappDeliveryLog::STATUS_FAILED,
                'error_message' => 'Invoice tidak ditemukan atau sudah dihapus.',
            ]);
            return;
        }

        // Percobaan sebelumnya sudah sampai ke klien, jangan kirim dua kali.
        if ($log?->isDelivered()) {
            $this->markAsSent($invoice);
            return;
        }

        try {
            Log::info('SendInvoiceWhatsapp: start processing via fast URL delivery', [
                'invoice_id' => $invoice->id,
                'phone' => $this->phone,
            ]);

            // Clean phone number
            $phone = preg_replace('/[^0-9]/', '', $this->phone);
            if (substr($phone, 0, 1) === '0') {
                $phone = '62' . substr($phone, 1);
            } elseif (substr($phone, 0, 2) !== '62') {
                $phone = '62' . $phone;
            }

            // Resolve client name
            $clientName = $this->resolveClientName($invoice) ?: 'Client';

            // Calculate total amount
            $totalAmount = \App\Models\CostListInvoice::where('invoice_id', $invoice->id)->sum('amount');
            $formattedAmount = number_format($totalAmount, 0, ',', '.');

            // Determine Type for Signature and Bank Details
            $type = $invoice->invoice_type
                ?? optional($invoice->mou)->type
                ?? optional($invoice->memo)->tipe_klien;
            $typeNormalized = is_string($type) ? strtolower(trim($type)) : '';
            $isKkp = $typeNormalized === 'kkp';

            $bankDetails = $isKkp
                ? "Bank: BCA\nNo. Rekening: 785-1135-425\nAtas nama: Antin Okfitasari"
                : "Bank: BCA\nNo. Rekening: 785-1260-513\nAtas nama: Aghnia Oasis Konsultindo PT";

            $dueDate = $invoice->due_date
                ? \Carbon\Carbon::parse($invoice->due_date)->translatedFormat('d F Y')
                : '-';

            // Build intro caption message
            $invoiceNumber = $invoice->invoice_number ?? $invoice->id;
            $caption = "Yth. Bapak/Ibu {$clientName}\n";
            $caption .= "Kami dari Tim Admin RAFATAX Consulting bersama ini mengirimkan Invoice Tagihan.\n\n";
            $caption .= "No Invoice    : {$invoiceNumber}\n";
            $caption .= "Jumlah          : Rp {$formattedAmount}\n";
            $caption .= "Jatuh Tempo: {$dueDate}\n\n";
            $caption .= "Transfer ke: {$bankDetails}\n\n";
            $caption .= "Note:\n";
            $caption .= "1. Cantumkan nomor invoice di kolom \"catatan\" saat proses transfer.\n";
            $caption .= "2. Konfirmasi pembayaran dengan mengirim bukti transfer ke Nomor Admin (+62 813 5997 6015)\n";
            $caption .= "3. Bayar tepat waktu untuk menghindari penghentian layanan kami.\n\n";
            $caption .= "Mohon dapat menjadi periksa & dijadwalkan pembayarannya\n";
            $caption .= "Terima kasih\n";
            $caption .= "Admin Rafatax Consulting";

            // Clean filename for public URL (no parentheses or special characters)
            $invoiceNumberClean = preg_replace('/[^A-Za-z0-9_\-]/', '-', $invoice->invoice_number ?? (string)$invoice->id);
            $clientClean = preg_replace('/[^A-Za-z0-9_\-]/', '-', $clientName ?: 'Client');
            $filename = 'Invoice-' . $invoiceNumberClean . '-' . $clientClean . '.pdf';

            // Determine public base URL
            $baseUrl = rtrim(config('app.url', 'https://keu.rafatax.id'), '/');
            if (str_contains($baseUrl, 'localhost') || str_contains($baseUrl, '.test') || str_contains($baseUrl, '127.0.0.1')) {
                $baseUrl = 'https://keu.rafatax.id';
            }

            $documentUrl = "{$baseUrl}/invoices/{$invoice->id}/document/{$filename}?v=" . time();
            if ($this->recipientName) {
                $documentUrl .= '&recipient=' . urlencode($this->recipientName);
            }

            // 1. Send greeting/intro caption text
            $this->sendCaption($whatsAppService, $log, $phone, $caption);

            // 2. Pre-generate and cache PDF so public route serves instantly
            try {
                $controller = app(InvoicePrintController::class);
                list($pdf, $actualFilename) = $controller->preparePdf($invoice->id, $this->recipientName);

                $cacheDir = storage_path('app/public/invoices');
                if (!file_exists($cacheDir)) {
                    @mkdir($cacheDir, 0755, true);
                }
                $pdf->save($cacheDir . '/' . $filename);
                Log::info('SendInvoiceWhatsapp: PDF pre-rendered and cached', ['filename' => $filename]);
            } catch (\Throwable $e) {
                // Jangan sampai PDF lama di cache terkirim dengan data yang sudah berubah.
                @unlink(storage_path('app/public/invoices') . '/' . $filename);
                Log::warning('SendInvoiceWhatsapp: Pre-render PDF notice (will stream dynamically): ' . $e->getMessage());
            }

            // 3. Send PDF Document via Wablas URL endpoint (/v2/send-document)
            // Dipakai jika PDF gagal terkirim
            $fallbackMessage = "📄 *INVOICE TAGIHAN*\n\n";
            $fallbackMessage .= "Invoice No: {$invoiceNumber} dapat diunduh melalui tautan berikut:\n\n";
            $fallbackMessage .= "🔗 {$documentUrl}\n\n";
            $fallbackMessage .= "Terima kasih.\nAdmin Rafatax Consulting";

            $delivered = $this->sendPdfOrLink($whatsAppService, $log, $phone, $documentUrl, $filename, $fallbackMessage);

            if ($delivered) {
                $this->markAsSent($invoice);
            }

            Log::info('SendInvoiceWhatsapp: finished', [
                'invoice_id' => $invoice->id,
                'phone' => $phone,
                'delivered' => $delivered,
            ]);
        } catch (\Throwable $e) {
            Log::error('SendInvoiceWhatsapp: Exception during job processing', [
                'invoice_id' => $invoice->id,
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }

    private function resolveClientName(Invoice $invoice): string
    {
        if (!empty($this->recipientName)) {
            if ($invoice->memo) {
                if ($this->recipientName === 'instansi_klien' || $this->recipientName === 'instansi') {
                    return $invoice->memo->instansi_klien ?: ($invoice->memo->nama_klien ?? '');
                }
                if ($this->recipientName === 'nama_klien' || $this->recipientName === 'nama') {
                    return $invoice->memo->nama_klien ?: ($invoice->memo->instansi_klien ?? '');
                }
            }
            return $this->recipientName;
        }

        if ($invoice->memo_id && !$invoice->client_id) {
            return $invoice->memo?->nama_klien ?? '';
        }

        if ($invoice->memo_id && $invoice->client_id) {
            return $invoice->client?->company_name ?? '';
        }

        if ($invoice->mou_id && !$invoice->memo_id && !$invoice->client_id) {
            return $invoice->mou?->client?->company_name ?? '';
        }

        return '';
    }

    private function markAsSent(Invoice $invoice): void
    {
        $invoice->update([
            'is_send_invoice' => true,
            'send_invoice_date' => now()->toDateString(),
        ]);
    }
}
