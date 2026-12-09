<?php

namespace App\Http\Controllers;

use App\Models\EofficeLetter;
use App\Models\EofficeLetterTemplate;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class EofficeLetterPdfController extends Controller
{
    public function preview(EofficeLetter $letter): Response
    {
        $this->authorizeAccess();

        [$pdf, $filename] = $this->buildPdf($letter);

        return $pdf->stream($filename);
    }

    public function download(EofficeLetter $letter): Response
    {
        $this->authorizeAccess();

        [$pdf, $filename] = $this->buildPdf($letter);

        return $pdf->download($filename);
    }

    protected function authorizeAccess(): void
    {
        /** @var \App\Models\User|null $user */
        $user = auth()->user();

        if (
            ! $user
            || (
                ! $user->hasRole('admin')
                && ! $user->hasRole('hrd-manager')
                && ! $user->hasPermission('eoffice-letter.view')
            )
        ) {
            abort(403, 'Anda tidak memiliki izin untuk mengakses dokumen E-Office ini.');
        }
    }

    /**
     * @return array{0: \Barryvdh\DomPDF\PDF, 1: string}
     */
    protected function buildPdf(EofficeLetter $letter): array
    {
        $letter->loadMissing(['template', 'client', 'creator']);

        $formType = $letter->template?->form_type ?? EofficeLetterTemplate::FORM_HANDOVER_RECEIPT;

        $view = match ($formType) {
            EofficeLetterTemplate::FORM_HANDOVER_RECEIPT => 'pdf.eoffice.templates.handover-receipt',
            default => 'pdf.eoffice.templates.rich-text',
        };

        $pdf = Pdf::loadView($view, [
            'letter' => $letter,
            'title' => $letter->template?->document_title ?? 'Surat E-Office',
        ])
            ->setPaper('a4', 'portrait')
            ->setOption([
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => true,
                'isPhpEnabled' => true,
                'compress' => 1,
            ]);

        $cleanNumber = preg_replace('/[^A-Za-z0-9_\-]/', '-', $letter->letter_number ?: (string) $letter->id);
        $cleanClient = preg_replace('/[^A-Za-z0-9_\-]/', '-', $letter->client_name ?: 'Client');
        $cleanPrefix = preg_replace('/[^A-Za-z0-9_\-]/', '-', $letter->template?->document_title ?: 'Surat');

        $filename = "{$cleanPrefix}-{$cleanNumber}-{$cleanClient}.pdf";

        return [$pdf, $filename];
    }
}
