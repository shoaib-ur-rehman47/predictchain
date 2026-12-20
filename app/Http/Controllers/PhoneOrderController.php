<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Sales\PhoneOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\PosService;
use Illuminate\Http\JsonResponse;

/**
 * HTTP entry point for phone orders — the same code path as the
 * PhoneOrderEntry Livewire component, so a phone order taken over the
 * phone, from a script, or from the panel prices and behaves the same
 * way. Prices are recomputed server-side by PosService; the request
 * only describes choices. Channel is always "phone".
 */
final class PhoneOrderController extends Controller
{
    public function store(PhoneOrderRequest $request, PosService $pos): JsonResponse
    {
        $data = $request->orderData();

        $customer = $pos->findOrCreateCustomerByPhone(
            (string) $data['customer_phone'],
            (string) $data['customer_name'],
        );
        $data['customer_id'] = $customer->id;

        $order = $pos->createOrder($data, $request->user());

        return response()->json(
            ['order' => new OrderResource($order->load(['items.addons', 'statusHistory']))],
            201,
        );
    }
}
