<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    use SoftDeletes, HasFactory, LogsActivity;
    protected $table = 'clients';
    protected $fillable = [
        'code',
        'company_name',
        'phone',
        'address',
        'owner_name',
        'owner_role',
        'contact_person',
        'npwp',
        'jenis_wp',
        'grade',
        'pph_25_reporting',
        'pph_23_reporting',
        'pph_21_reporting',
        'pph_4_reporting',
        'pph_final_omset_reporting',
        'pph_final_lainnya_reporting',
        'pph_22_reporting',
        'ppn_reporting',
        'spt_reporting',
        'case_reporting',
        'status',
        'inactive_date',
        'type',
    ];

    protected $casts = [
        'inactive_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $client): void {
            if ($client->status !== 'inactive') {
                $client->inactive_date = null;
            }
        });
    }

    public const GRADES = [
        'E1' => 'E1',
        'E2' => 'E2',
        'E3' => 'E3',
        'D' => 'D',
        'C' => 'C',
        'B1' => 'B1',
        'B2' => 'B2',
        'A1' => 'A1',
        'A2' => 'A2',
        'A3' => 'A3',
        'A4' => 'A4',
    ];

    public static function getGradeOptions(?string $currentGrade = null): array
    {
        $grades = self::GRADES;

        if ($currentGrade && !isset($grades[$currentGrade])) {
            $grades[$currentGrade] = $currentGrade;
        }

        return $grades;
    }

    public static function getFilterGradeOptions(): array
    {
        $grades = self::GRADES;

        try {
            $existingGrades = self::query()
                ->whereNotNull('grade')
                ->where('grade', '!=', '')
                ->distinct()
                ->pluck('grade', 'grade')
                ->toArray();

            return array_merge($grades, $existingGrades);
        } catch (\Throwable $e) {
            return $grades;
        }
    }

    public function mous()
    {
        return $this->hasMany(MoU::class);
    }

    public function caseProjects(): HasMany
    {
        return $this->hasMany(CaseProject::class);
    }

    public function getMouServiceTypesAttribute(): array
    {
        $types = [];
        $year = (int) now()->format('Y');

        foreach ($this->mous as $mou) {
            if ($mou->status !== 'approved') {
                continue;
            }

            $mouYear = $mou->approved_date
                ? (int) date('Y', strtotime($mou->approved_date))
                : ($mou->start_date
                    ? (int) date('Y', strtotime($mou->start_date))
                    : ($mou->tahun_pajak ? (int) $mou->tahun_pajak : null));

            if ($mouYear !== $year) {
                continue;
            }

            $categoryName = mb_strtolower(trim((string) ($mou->categoryMou?->name ?? '')));

            if (str_contains($categoryName, 'bulanan')) {
                $types['Bulanan'] = 'Bulanan';
            } elseif (str_contains($categoryName, 'spt') || str_contains($categoryName, 'tahunan')) {
                $types['Tahunan'] = 'Tahunan';
            } elseif ($this->isCaseCategory($categoryName)) {
                $types['Kasus'] = 'Kasus';
            }
        }

        if ($this->caseProjects->contains(fn (CaseProject $caseProject) => $this->isCaseProjectInCurrentYear($caseProject))) {
            $types['Kasus'] = 'Kasus';
        }

        return array_values($types);
    }

    private function isCaseProjectInCurrentYear(CaseProject $caseProject): bool
    {
        $year = (int) now()->format('Y');
        $dateFields = [
            $caseProject->created_at,
            $caseProject->case_date,
            $caseProject->filling_drive,
            $caseProject->report_date,
            $caseProject->share_client_date,
        ];

        foreach ($dateFields as $date) {
            if ($date && (int) date('Y', strtotime((string) $date)) === $year) {
                return true;
            }
        }

        if ($caseProject->mou_id) {
            $mou = $this->mous->firstWhere('id', $caseProject->mou_id);

            if ($mou && $mou->status === 'approved') {
                $mouYear = $mou->approved_date
                    ? (int) date('Y', strtotime($mou->approved_date))
                    : ($mou->start_date ? (int) date('Y', strtotime($mou->start_date)) : null);

                return $mouYear === $year;
            }
        }

        return false;
    }

    private function isCaseCategory(string $categoryName): bool
    {
        return str_contains($categoryName, 'sp2dk')
            || str_contains($categoryName, 'pembetulan')
            || str_contains($categoryName, 'pemeriksaan')
            || str_contains($categoryName, 'pemerikasaan')
            || str_contains($categoryName, 'restitusi')
            || str_contains($categoryName, 'keberatan')
            || str_contains($categoryName, 'konsultasi');
    }

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class);
    }
}
