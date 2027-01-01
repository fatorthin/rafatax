<?php

namespace App\Http\Resources\Integrations\DailyReport\V1;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Explicit allowlist resource for Daily Report client sync.
 *
 * SECURITY: Never add `npwp` or internal financial/HR relations to this resource.
 */
class ClientIntegrationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'code' => $this->code,
            'company_name' => $this->company_name,
            'address' => $this->address,
            'email' => $this->email,
            'phone' => $this->phone,
            'owner_name' => $this->owner_name,
            'owner_role' => $this->owner_role,
            'contact_person' => $this->contact_person,
            'jenis_wp' => $this->jenis_wp,
            'grade' => $this->grade,
            'pph_25_reporting' => (bool) $this->pph_25_reporting,
            'pph_23_reporting' => (bool) $this->pph_23_reporting,
            'pph_21_reporting' => (bool) $this->pph_21_reporting,
            'pph_4_reporting' => (bool) $this->pph_4_reporting,
            'pph_final_omset_reporting' => (bool) $this->pph_final_omset_reporting,
            'pph_final_lainnya_reporting' => (bool) $this->pph_final_lainnya_reporting,
            'pph_22_reporting' => (bool) $this->pph_22_reporting,
            'ppn_reporting' => (bool) $this->ppn_reporting,
            'spt_reporting' => (bool) $this->spt_reporting,
            'case_reporting' => (bool) $this->case_reporting,
            'status' => $this->status,
            'type' => $this->type,
            'deleted_at' => $this->formatTimestamp($this->deleted_at),
            'created_at' => $this->formatTimestamp($this->created_at),
            'updated_at' => $this->formatTimestamp($this->updated_at),
        ];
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
