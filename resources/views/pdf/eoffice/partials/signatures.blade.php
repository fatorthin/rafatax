@php
    $signatures = collect($letter->signatures ?? [])
        ->filter(fn ($sig) => is_array($sig) && filled($sig['role'] ?? null))
        ->values();

    if ($signatures->isEmpty()) {
        $signatures = collect([
            ['role' => 'Penerima Data,', 'name' => '', 'position' => ''],
            ['role' => 'Pemberi Data', 'name' => '', 'position' => ''],
        ]);
    }

    $count = $signatures->count();
    $perRow = match (true) {
        $count === 1 => 1,
        $count === 2 || $count === 4 => 2,
        default => 3,
    };

    $rows = $signatures->chunk($perRow);
    $cityDate = trim(($letter->letter_city ?: 'Sukoharjo') . ', ' . $letter->formatted_date);
@endphp

<div class="signature-wrapper">
    @foreach ($rows as $rowIndex => $row)
        @php
            $rowItems = $row->values();
            $colCount = $rowItems->count();
            $colWidth = $colCount > 0 ? round(100 / $colCount, 2) : 100;
        @endphp

        @if ($rowIndex === 0 && $colCount === 1)
            <div style="text-align: right; margin-bottom: 10px;">
                {{ $cityDate }}
            </div>
        @endif

        <table class="signature-table">
            <tr>
                @foreach ($rowItems as $colIndex => $sig)
                    @php
                        $isDateColumn = $rowIndex === 0 && $colCount > 1 && $colIndex === ($colCount - 1);
                        $sigName = trim((string) ($sig['name'] ?? ''));
                        $sigPosition = trim((string) ($sig['position'] ?? ''));
                    @endphp
                    <td style="width: {{ $colWidth }}%;">
                        @if ($rowIndex === 0 && $colCount > 1)
                            <div class="signature-date-line">
                                @if ($isDateColumn)
                                    {{ $cityDate }}
                                @else
                                    &nbsp;
                                @endif
                            </div>
                        @endif
                        <div class="signature-role">{{ $sig['role'] }}</div>
                        <div class="signature-space"></div>
                        <div class="signature-name">
                            @if ($sigName !== '')
                                ( {{ $sigName }} )
                            @else
                                (&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)
                            @endif
                        </div>
                        @if ($sigPosition !== '')
                            <div class="signature-position">{{ $sigPosition }}</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
    @endforeach
</div>
