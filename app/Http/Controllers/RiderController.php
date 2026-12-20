<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderStateMachine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rider deliveries: the only orders a rider ever sees are the ones
 * assigned to them (Order::forRider). The list and the detail page
 * show delivery-needs information only — address, customer phone,
 * items, total — never cost prices or other riders' orders.
 */
final class RiderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::query()
            ->forRider((int) $request->user()->id)
            ->with(['branch', 'items'])
            ->orderByRaw("CASE WHEN status IN ('ready', 'out_for_delivery') THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('rider.index', ['orders' => $orders]);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        return view('rider.show', ['order' => $order->load(['items.addons', 'branch'])]);
    }

    /** The rider hands the food over: out_for_delivery (or ready) → delivered. */
    public function markDelivered(Order $order, OrderStateMachine $machine, Request $request): RedirectResponse
    {
        $this->authorize('view', $order);

        if (! OrderStateMachine::canTransition($order, OrderStatus::Delivered)) {
            return redirect()->route('deliveries.show', $order)
                ->with('error', 'This order cannot be marked delivered from its current status ('.str_replace('_', ' ', $order->status->value).').');
        }

        $machine->transition($order, OrderStatus::Delivered, $request->user(), 'Delivered by rider.');

        return redirect()->route('deliveries.index')
            ->with('status', 'Order '.$order->order_number.' marked delivered.');
    }
}
