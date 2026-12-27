<?php

namespace App\Http\Controllers\API\Integrations\DailyReport\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\DailyReport\V1\MouRecordSyncRequest;
use App\Http\Resources\Integrations\DailyReport\V1\MouRecordIntegrationResource;
use App\Models\MoU;
use App\Support\Integrations\KeysetCursor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MouRecordIntegrationController extends Controller
{
    private const CURSOR_RESOURCE = 'mou-records';

    /**
     * Explicit minimum SELECT allowlist.
     * SECURITY: Financial amounts, billing schedules, contract HTML, document links,
     * and piutang lama records are strictly excluded.
     *
     * @var array<int, string>
     */
    private const ALLOWED_COLUMNS = [
        'id',
        'client_id',
        'mou_number',
        'category_mou_id',
        'tahun_pajak',
        'approved_date',
        'status',
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function index(MouRecordSyncRequest $request): JsonResponse
    {
        $perPage = $request->perPage();
        $includeDeleted = $request->includeDeleted();
        $updatedSince = $request->updatedSince();
        $clientId = $request->clientId();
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

        $query = $this->baseQuery($includeDeleted);

        if ($clientId !== null) {
            $query->where('client_id', $clientId);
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
            'data' => MouRecordIntegrationResource::collection($items)->resolve($request),
            'meta' => [
                'per_page' => $perPage,
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'server_time' => $this->serverTime(),
            ],
        ], 200);
    }

    public function show(Request $request, string $recordId): JsonResponse
    {
        if (! ctype_digit($recordId) || (int) $recordId < 1) {
            return response()->json([
                'message' => 'MoU record not found.',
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

        $record = $this->baseQuery($includeDeleted)->find((int) $recordId);
        if ($record === null) {
            return response()->json([
                'message' => 'MoU record not found.',
            ], 404);
        }

        $request->attributes->set('integration_row_count', 1);

        return response()->json([
            'data' => (new MouRecordIntegrationResource($record))->resolve($request),
            'meta' => [
                'server_time' => $this->serverTime(),
            ],
        ], 200);
    }

    private function baseQuery(bool $includeDeleted): Builder
    {
        $query = MoU::query()
            ->select(self::ALLOWED_COLUMNS)
            ->with([
                'categoryMou' => fn ($relation) => $relation->withTrashed()->select(['id', 'name']),
            ])
            ->where('status', 'approved')
            ->where(function (Builder $q): void {
                $q->where('mou_piutang_lama', 0)
                    ->orWhereNull('mou_piutang_lama');
            });

        if ($includeDeleted) {
            $query->withTrashed();
        }

        return $query;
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
