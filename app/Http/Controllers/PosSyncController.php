<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Pos\PosSyncRequest;
use App\Services\PosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * POST /pos/sync — offline tolerance endpoint (see
 * resources/js/pos-offline.js and docs/slice-3-pos-sales-kitchen.md).
 *
 * The POS queues orders locally while offline and replays them here on
 * reconnect. Each entry is created through PosService with the browser's
 * client_uuid as the idempotency key, so a replayed or retried batch can
 * never double-create an order. Results are per-entry: one bad line
 * (e.g. an item that went unavailable while offline) fails only that
 * entry, with a human-readable reason for the cashier.
 */
final class PosSyncController extends Controller
{
    public function __construct(private readonly PosService $pos) {}

    public function store(PosSyncRequest $request): JsonResponse
    {
        $results = [];
        $branchId = (int) ($request->user()->branch_id ?? config('predictchain.default_branch_id', 1));

        foreach ($request->validated()['queued'] as $entry) {
            try {
                $order = $this->pos->createOrder([
                    'branch_id' => $branchId,
                    'channel' => $entry['channel'],
                    'fulfillment' => $entry['fulfillment'],
                    'table_id' => $entry['table_id'] ?? null,
                    'customer_name' => $entry['customer_name'] ?? null,
                    'customer_phone' => $entry['customer_phone'] ?? null,
                    'special_note' => $entry['special_note'] ?? null,
                    'idempotency_key' => $entry['client_uuid'],
                    'lines' => $entry['lines'],
                ], $request->user());

                $results[] = [
                    'client_uuid' => $entry['client_uuid'],
                    'status' => 'created',
                    'order_number' => $order->order_number,
                    'order_id' => $order->id,
                ];
            } catch (\Throwable $e) {
                Log::warning('POS offline sync entry failed', ['client_uuid' => $entry['client_uuid'], 'error' => $e->getMessage()]);
                $results[] = [
                    'client_uuid' => $entry['client_uuid'],
                    'status' => 'failed',
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return response()->json(['results' => $results]);
    }
}
