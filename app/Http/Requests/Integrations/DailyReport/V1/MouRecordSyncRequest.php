<?php

namespace App\Http\Requests\Integrations\DailyReport\V1;

class MouRecordSyncRequest extends ClientSyncRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'client_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
    }

    public function clientId(): ?int
    {
        $value = $this->validated('client_id');

        return $value !== null && $value !== '' ? (int) $value : null;
    }
}
