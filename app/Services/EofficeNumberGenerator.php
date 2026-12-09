<?php

namespace App\Services;

use App\Models\EofficeLetter;
use App\Models\EofficeLetterTemplate;
use Carbon\Carbon;

class EofficeNumberGenerator
{
    public static function getRomanMonth(int $month): string
    {
        $map = [
            1 => 'I',
            2 => 'II',
            3 => 'III',
            4 => 'IV',
            5 => 'V',
            6 => 'VI',
            7 => 'VII',
            8 => 'VIII',
            9 => 'IX',
            10 => 'X',
            11 => 'XI',
            12 => 'XII',
        ];

        return $map[$month] ?? '';
    }

    public static function generate(
        EofficeLetterTemplate $template,
        string $companyType,
        Carbon|string|null $date = null,
        ?int $ignoreLetterId = null,
        ?string $currentNumber = null,
        bool $forceNew = false
    ): string {
        $carbonDate = $date ? Carbon::parse($date) : now();
        $year = $carbonDate->year;
        $month = $carbonDate->month;
        $romanMonth = self::getRomanMonth($month);
        $monthPadded = str_pad((string) $month, 2, '0', STR_PAD_LEFT);

        $pattern = $template->getNumberPatternFor($companyType);
        $regex = self::buildSequenceRegex($pattern);

        $sequence = null;

        if (! $forceNew && filled($currentNumber)) {
            $sequence = self::extractSequenceFromNumber($currentNumber, $regex, $year);
        }

        if ($sequence === null) {
            $lastNumber = 0;

            $existingNumbers = EofficeLetter::query()
                ->where('letter_template_id', $template->id)
                ->where('company_type', $companyType)
                ->whereYear('letter_date', $year)
                ->when($ignoreLetterId, fn ($q) => $q->where('id', '!=', $ignoreLetterId))
                ->pluck('letter_number');

            foreach ($existingNumbers as $num) {
                $extracted = self::extractSequenceFromNumber((string) $num, $regex);
                if ($extracted !== null && $extracted > $lastNumber) {
                    $lastNumber = $extracted;
                }
            }

            $sequence = $lastNumber + 1;
        }

        $seqFormatted = str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);

        return strtr($pattern, [
            '{SEQ}' => $seqFormatted,
            '{ROMAN}' => $romanMonth,
            '{MONTH}' => $monthPadded,
            '{YEAR}' => (string) $year,
        ]);
    }

    protected static function buildSequenceRegex(string $pattern): string
    {
        $quoted = preg_quote($pattern, '/');

        $regex = strtr($quoted, [
            preg_quote('{SEQ}', '/') => '(?P<seq>\d+)',
            preg_quote('{ROMAN}', '/') => '[IVXLCDM]+',
            preg_quote('{MONTH}', '/') => '\d{1,2}',
            preg_quote('{YEAR}', '/') => '(?P<year>\d{4})',
        ]);

        return '/^' . $regex . '$/i';
    }

    protected static function extractSequenceFromNumber(string $number, string $regex, ?int $expectedYear = null): ?int
    {
        $number = trim($number);
        if ($number === '') {
            return null;
        }

        if (preg_match($regex, $number, $matches)) {
            if ($expectedYear !== null && isset($matches['year']) && (int) $matches['year'] !== $expectedYear) {
                return null;
            }

            if (isset($matches['seq'])) {
                return (int) $matches['seq'];
            }
        }

        if ($expectedYear === null && preg_match('/^(\d+)\//', $number, $fallbackMatches)) {
            return (int) $fallbackMatches[1];
        }

        return null;
    }
}
