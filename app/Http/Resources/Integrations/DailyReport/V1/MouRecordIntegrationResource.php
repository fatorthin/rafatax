<?php

namespace App\Http\Resources\Integrations\DailyReport\V1;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Explicit minimum allowlist resource for Daily Report MoU sync.
 *
 * SECURITY: Never expose financial amounts, billing schedules, contract HTML,
 * document links, or piutang lama records.
 */
class MouRecordIntegrationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $category = $this->relationLoaded('categoryMou') ? $this->categoryMou : null;

        return [
            'id' => (int) $this->id,
            'client_id' => (int) $this->client_id,
            'mou_number' => $this->mou_number,
            'category_mou' => $category ? [
                'id' => (int) $category->id,
                'name' => $category->name,
            ] : null,
            'tahun_pajak' => $this->tahun_pajak !== null ? (int) $this->tahun_pajak : null,
            'approved_date' => $this->formatDate($this->approved_date),
            'status' => $this->status,
            'created_at' => $this->formatTimestamp($this->created_at),
            'updated_at' => $this->formatTimestamp($this->updated_at),
            'deleted_at' => $this->formatTimestamp($this->deleted_at),
        ];
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        return CarbonImmutable::parse((string) $value)->format('Y-m-d');
    }

    private function formatTimestamp(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->setTimezone($timezone)->toIso8601String();
        }

        return CarbonImmutable::parse((string) $value)->setTimezone($timezone)->toIso8601String();
    }
}
