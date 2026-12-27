<?php

namespace App\Http\Requests\Integrations\DailyReport\V1;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ClientSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:250'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:512'],
            'updated_since' => [
                'sometimes',
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    if (! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?(Z|z|[+\-]\d{2}:?\d{2})$/', $value)) {
                        $fail("The {$attribute} field must be a valid ISO 8601 timestamp with timezone.");

                        return;
                    }

                    try {
                        CarbonImmutable::parse($value);
                    } catch (\Throwable) {
                        $fail("The {$attribute} field must be a valid ISO 8601 timestamp with timezone.");
                    }
                },
            ],
            'include_deleted' => [
                'sometimes',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_bool($value) || in_array($value, [0, 1, '0', '1', 'true', 'false', 'TRUE', 'FALSE'], true)) {
                        return;
                    }

                    $fail("The {$attribute} field must be a boolean (true, false, 1, or 0).");
                },
            ],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 100);
    }

    public function cursorToken(): ?string
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) && $cursor !== '' ? $cursor : null;
    }

    public function updatedSince(): ?CarbonImmutable
    {
        $raw = $this->validated('updated_since');
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        return CarbonImmutable::parse($raw)->setTimezone((string) config('app.timezone', 'Asia/Jakarta'));
    }

    public function includeDeleted(): bool
    {
        $raw = $this->validated('include_deleted', false);

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Validation failed.',
            'errors' => $validator->errors(),
        ], 422));
    }
}
