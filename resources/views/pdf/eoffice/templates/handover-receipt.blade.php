@extends('pdf.eoffice.layout')

@section('content')
    @php
        $rawNumber = trim((string) ($letter->letter_number ?? ''));
        $displayNumber = preg_replace('/^NO\.?\s*:?\s*/i', '', $rawNumber);
        $purpose = trim((string) data_get($letter->payload, 'purpose', 'administrasi perpajakan'));
        $deliveryType = trim((string) data_get($letter->payload, 'delivery_type', 'hardfile'));
        $items = collect(data_get($letter->payload, 'items', []))
            ->filter(fn ($item) => is_array($item) && filled($item['title'] ?? null))
            ->values();
    @endphp

    <div class="doc-header">
        <div class="doc-title">{{ $letter->template?->document_title ?: 'TANDA TERIMA' }}</div>
        <div class="doc-number">NO. {{ $displayNumber }}</div>
    </div>

    <table class="client-info-table">
        <tr>
            <td class="client-info-label">NAMA</td>
            <td class="client-info-colon">:</td>
            <td>{{ $letter->client_name }}</td>
        </tr>
        <tr>
            <td class="client-info-label">NPWP</td>
            <td class="client-info-colon">:</td>
            <td>{{ $letter->client_npwp ?: '-' }}</td>
        </tr>
    </table>

    <p class="intro-paragraph">
        Disampaikan beberapa data berkaitan dengan {{ $purpose }} dalam bentuk {{ $deliveryType }} sebagai berikut.
    </p>

    @if ($items->isNotEmpty())
        <ol class="handover-items">
            @foreach ($items as $item)
                @php
                    $subItems = collect($item['sub_items'] ?? [])
                        ->filter(fn ($sub) => is_array($sub) && filled($sub['text'] ?? null))
                        ->values();
                @endphp
                <li>
                    {{ $item['title'] }}
                    @if ($subItems->isNotEmpty())
                        <ol class="handover-subitems" type="a">
                            @foreach ($subItems as $sub)
                                <li>{{ $sub['text'] }}</li>
                            @endforeach
                        </ol>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif

    @include('pdf.eoffice.partials.signatures', ['letter' => $letter])
@endsection
