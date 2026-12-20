<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Sales\TableOrderRequest;
use App\Models\Table;
use App\Services\PosService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * QR table ordering. The token is a 48-char random string (see the
 * tables migration) — it is the only credential, so it is never listed
 * anywhere public and a table's token can be rotated from admin.
 * Guests order without an account; payment happens at the counter or
 * online, so no payment is taken here.
 */
final class TableQrController extends Controller
{
    public function __construct(private readonly PosService $pos) {}

    public function show(string $qrToken): View
    {
        $table = Table::query()->active()->where('qr_token', $qrToken)->with('branch')->firstOrFail();

        return view('pos.table', ['table' => $table]);
    }

    public function store(string $qrToken, TableOrderRequest $request): JsonResponse
    {
        $table = Table::query()->active()->where('qr_token', $qrToken)->firstOrFail();
        $data = $request->validated();

        // The QR token is the credential for this table; no login and no
        // policy check applies to guests. If the table already has an open
        // tab, the new order is a second ticket for the same table and the
        // kitchen groups by table number.
        $order = $this->pos->createOrder([
            'branch_id' => $table->branch_id,
            'channel' => 'dine_in',
            'fulfillment' => 'dine_in',
            'table_id' => $table->id,
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'] ?? null,
            'special_note' => $data['special_note'] ?? null,
            'idempotency_key' => $data['idempotency_key'] ?? null,
            'lines' => $request->orderLines(),
        ], $request->user());

        return response()->json(['order' => $order, 'table' => $table->number], 201);
    }
}
