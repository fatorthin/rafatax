@extends('pdf.eoffice.layout')

@section('content')
    @php
        $rawNumber = trim((string) ($letter->letter_number ?? ''));
        $displayNumber = preg_replace('/^NO\.?\s*:?\s*/i', '', $rawNumber);
    @endphp

    <div class="doc-header">
        <div class="doc-title">{{ $letter->template?->document_title ?: 'SURAT KETERANGAN' }}</div>
        <div class="doc-number">NO. {{ $displayNumber }}</div>
    </div>

    @if (filled($letter->client_name))
        <table class="client-info-table">
            <tr>
                <td class="client-info-label">NAMA</td>
                <td class="client-info-colon">:</td>
                <td>{{ $letter->client_name }}</td>
            </tr>
            @if (filled($letter->client_npwp))
                <tr>
                    <td class="client-info-label">NPWP</td>
                    <td class="client-info-colon">:</td>
                    <td>{{ $letter->client_npwp }}</td>
                </tr>
            @endif
            @if (filled($letter->client_address))
                <tr>
                    <td class="client-info-label">ALAMAT</td>
                    <td class="client-info-colon">:</td>
                    <td>{{ $letter->client_address }}</td>
                </tr>
            @endif
            @if (filled($letter->subject))
                <tr>
                    <td class="client-info-label">PERIHAL</td>
                    <td class="client-info-colon">:</td>
                    <td>{{ $letter->subject }}</td>
                </tr>
            @endif
        </table>
    @endif

    <div class="rich-body">
        {!! $letter->renderRichTextBody() !!}
    </div>

    @include('pdf.eoffice.partials.signatures', ['letter' => $letter])
@endsection
