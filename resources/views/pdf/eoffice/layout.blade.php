<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? ($letter->template?->document_title ?? 'Surat E-Office') }} - {{ $letter->letter_number }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 188px 0px 95px 0px;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11.5pt;
            line-height: 1.45;
            color: #111111;
            margin: 0;
            padding: 0 55px;
        }

        header {
            position: fixed;
            top: -188px;
            left: 0;
            right: 0;
            height: 150px;
            text-align: center;
        }

        header img {
            width: 100%;
            height: auto;
            display: block;
        }

        .watermark {
            position: fixed;
            top: 46%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: -1000;
            width: 58%;
            opacity: 0.16;
        }

        .container {
            width: 100%;
        }

        .doc-header {
            text-align: center;
            margin-bottom: 22px;
        }

        .doc-title {
            font-size: 12.5pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            margin: 0 0 2px 0;
        }

        .doc-number {
            font-size: 11.5pt;
            margin: 0;
        }

        .client-info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .client-info-table td {
            padding: 2px 0;
            vertical-align: top;
        }

        .client-info-label {
            width: 90px;
            text-transform: uppercase;
        }

        .client-info-colon {
            width: 16px;
        }

        .intro-paragraph {
            margin: 0 0 12px 0;
            text-align: justify;
        }

        .handover-items {
            margin: 0 0 20px 0;
            padding-left: 20px;
        }

        .handover-items > li {
            margin-bottom: 8px;
        }

        .handover-subitems {
            list-style-type: lower-alpha;
            margin: 4px 0 4px 0;
            padding-left: 22px;
        }

        .handover-subitems > li {
            margin-bottom: 3px;
        }

        .rich-body {
            text-align: justify;
            margin-bottom: 18px;
        }

        .rich-body p {
            margin: 0 0 8px 0;
        }

        .rich-body ul,
        .rich-body ol {
            margin: 0 0 10px 0;
            padding-left: 22px;
        }

        .rich-body li {
            margin-bottom: 4px;
        }

        .signature-wrapper {
            margin-top: 52px;
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }

        .signature-table td {
            vertical-align: top;
            padding-right: 14px;
        }

        .signature-date-line {
            margin-bottom: 2px;
        }

        .signature-role {
            margin: 0;
        }

        .signature-space {
            height: 68px;
        }

        .signature-name {
            margin: 0;
        }

        .signature-position {
            margin: 2px 0 0 0;
            font-size: 10.5pt;
        }

        @if (($letter->company_type ?? 'pt') === 'kkp')
            @include('format-mous.preview.partials.header-kkp-style')

            header.header-kkp {
                top: -160px;
                left: 55px;
                right: 55px;
            }
        @endif
    </style>
</head>

<body>
    <header @if (($letter->company_type ?? 'pt') === 'kkp') class="header-kkp" @endif>
        @if (($letter->company_type ?? 'pt') === 'kkp')
            @include('format-mous.preview.partials.header-kkp')
        @else
            <img src="{{ public_path('images/header.png') }}" alt="Header PT Aghnia Oasis Konsultindo">
        @endif
    </header>

    @if (file_exists(public_path('images/background.png')))
        <img src="{{ public_path('images/background.png') }}" class="watermark" alt="Watermark">
    @endif

    <div class="container">
        @yield('content')
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_script('
                $w = $pdf->get_width();
                $h = $pdf->get_height();
                $img_h = 85;
                $companyType = "{{ $letter->company_type ?? 'pt' }}";

                if ($companyType === "kkp") {
                    $y_pos = $h - $img_h;
                    if ($PAGE_NUM < $PAGE_COUNT && file_exists(public_path("images/footer-kkp-v1.png"))) {
                        $img_path = public_path("images/footer-kkp-v1.png");
                    } else {
                        $img_path = public_path("images/footer-kkp.png");
                    }
                } else {
                    $y_pos = $h - $img_h + 6;
                    if ($PAGE_NUM < $PAGE_COUNT && file_exists(public_path("images/footer-v1.png"))) {
                        $img_path = public_path("images/footer-v1.png");
                    } else {
                        $img_path = public_path("images/footer-v3.png");
                    }
                }

                if (file_exists($img_path)) {
                    $pdf->image($img_path, 0, $y_pos, $w, $img_h);
                }
            ');
        }
    </script>
</body>

</html>
