<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderStateMachine;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * Kitchen display screen. The board itself is the KitchenDisplay
 * Livewire component (polls + Reverb); this controller only serves the
 * page and the bump action used by the component and by tests.
 */
final class KitchenController extends Controller
{
    public function __construct(private readonly OrderStateMachine $stateMachine) {}

    public function show(): View
    {
        $this->authorize('viewAnyKitchen', Order::class);

        return view('kitchen.display');
    }

    /**
     * Bump an order one step forward on the kitchen flow:
     * sent_to_kitchen -> preparing -> ready -> served (and paid if the
     * balance is already settled). Illegal bumps throw a 422.
     */
    public function bump(Order $order): JsonResponse
    {
        $this->authorize('bump', $order);

        $next = match ($order->status) {
            OrderStatus::SentToKitchen => OrderStatus::Preparing,
            OrderStatus::Preparing => OrderStatus::Ready,
            OrderStatus::Ready => OrderStatus::Served,
            default => null,
        };

        if ($next === null) {
            return response()->json(['message' => 'This order cannot be bumped from '.$order->status->value.'.'], 422);
        }

        $moved = $this->stateMachine->transition($order, $next, auth()->user());

        return response()->json(['order' => $moved->fresh()]);
    }
}
