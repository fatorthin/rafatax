<?php

namespace App\Http\Controllers\API\Integrations\DailyReport\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\DailyReport\V1\ClientSyncRequest;
use App\Http\Resources\Integrations\DailyReport\V1\ClientIntegrationResource;
use App\Models\Client;
use App\Support\Integrations\KeysetCursor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientIntegrationController extends Controller
{
    private const CURSOR_RESOURCE = 'clients';

    /**
     * Explicit SELECT allowlist.
     * SECURITY: `npwp` is strictly excluded at query level.
     *
     * @var array<int, string>
     */
    private const ALLOWED_COLUMNS = [
        'id',
        'code',
        'company_name',
        'address',
        'email',
        'phone',
        'owner_name',
        'owner_role',
        'contact_person',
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
        'type',
        'deleted_at',
        'created_at',
        'updated_at',
    ];

    public function index(ClientSyncRequest $request): JsonResponse
    {
        $perPage = $request->perPage();
        $includeDeleted = $request->includeDeleted();
        $updatedSince = $request->updatedSince();
        $cursorToken = $request->cursorToken();

        $cursorData = null;
        if ($cursorToken !== null) {
            $cursorData = KeysetCursor::decode($cursorToken, self::CURSOR_RESOURCE);
            if ($cursorData === null) {
                return response()->json([
                    'message' => 'Validation failed.',
                    'errors' => [
                        'cursor' => ['The cursor is invalid.'],
                    ],
                ], 422);
            }
        }

        $query = Client::query()->select(self::ALLOWED_COLUMNS);

        if ($includeDeleted) {
            $query->withTrashed();
        }

        if ($updatedSince !== null) {
            $query->where('updated_at', '>=', $updatedSince->format('Y-m-d H:i:s'));
        }

        if ($cursorData !== null) {
            $cursorTime = $cursorData['updated_at']->format('Y-m-d H:i:s');
            $cursorId = $cursorData['id'];

            $query->where(function (Builder $q) use ($cursorTime, $cursorId): void {
                $q->where('updated_at', '>', $cursorTime)
                    ->orWhere(function (Builder $tie) use ($cursorTime, $cursorId): void {
                        $tie->where('updated_at', '=', $cursorTime)
                            ->where('id', '>', $cursorId);
                    });
            });
        }

        $rows = $query
            ->orderBy('updated_at', 'asc')
            ->orderBy('id', 'asc')
            ->limit($perPage + 1)
            ->get();

        $hasMore = $rows->count() > $perPage;
        $items = $hasMore ? $rows->slice(0, $perPage)->values() : $rows->values();

        $nextCursor = null;
        if ($hasMore && $items->isNotEmpty()) {
            $last = $items->last();
            if ($last !== null && $last->updated_at !== null) {
                $nextCursor = KeysetCursor::encode(
                    self::CURSOR_RESOURCE,
                    CarbonImmutable::instance($last->updated_at),
                    (int) $last->id
                );
            }
        }

        $request->attributes->set('integration_row_count', $items->count());

        return response()->json([
            'data' => ClientIntegrationResource::collection($items)->resolve($request),
            'meta' => [
                'per_page' => $perPage,
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'server_time' => $this->serverTime(),
            ],
        ], 200);
    }

    public function show(Request $request, string $clientId): JsonResponse
    {
        if (! ctype_digit($clientId) || (int) $clientId < 1) {
            return response()->json([
                'message' => 'Client not found.',
            ], 404);
        }

        $includeDeleted = $this->parseIncludeDeleted($request);
        if ($includeDeleted === null) {
            return response()->json([
                'message' => 'Validation failed.',
                'errors' => [
                    'include_deleted' => ['The include_deleted field must be a boolean (true, false, 1, or 0).'],
                ],
            ], 422);
        }

        $query = Client::query()->select(self::ALLOWED_COLUMNS);
        if ($includeDeleted) {
            $query->withTrashed();
        }

        $client = $query->find((int) $clientId);
        if ($client === null) {
            return response()->json([
                'message' => 'Client not found.',
            ], 404);
        }

        $request->attributes->set('integration_row_count', 1);

        return response()->json([
            'data' => (new ClientIntegrationResource($client))->resolve($request),
            'meta' => [
                'server_time' => $this->serverTime(),
            ],
        ], 200);
    }

    private function parseIncludeDeleted(Request $request): ?bool
    {
        if (! $request->query->has('include_deleted')) {
            return false;
        }

        $value = $request->query('include_deleted');
        if (is_bool($value)) {
            return $value;
        }

        if (in_array($value, [0, 1, '0', '1', 'true', 'false', 'TRUE', 'FALSE'], true)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return null;
    }

    private function serverTime(): string
    {
        return now()->setTimezone((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String();
    }
}
