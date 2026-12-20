<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Sales\DailyCloseRequest;
use App\Models\Branch;
use App\Models\Item;
use App\Models\Order;
use App\Models\Shift;
use App\Services\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Salesperson panel pages that are not Livewire screens: the menu
 * reference page, a single order view, and shift open/close.
 * The dashboard, phone orders, customer lookup and daily close form are
 * Livewire components (see app/Livewire/Sales/).
 */
final class SalesController extends Controller
{
    public function __construct(private readonly ShiftService $shifts) {}

    public function menu(Request $request): View
    {
        $branchId = (int) ($request->user()->branch_id ?? config('predictchain.default_branch_id', 1));

        return view('sales.menu', [
            'items' => Item::query()->available()
                ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
                ->with('category')
                ->orderBy('category_id')->orderBy('sort_order')->get(),
        ]);
    }

    public function showOrder(Order $order): View
    {
        $this->authorize('view', $order);

        return view('sales.order-show', ['order' => $order->load(['items.addons', 'payments', 'table', 'customer'])]);
    }

    public function storeShift(Request $request): RedirectResponse
    {
        $validated = $request->validate(['opening_cash_minor' => ['required', 'integer', 'min:0']]);
        $branchId = (int) ($request->user()->branch_id ?? config('predictchain.default_branch_id', 1));
        $branch = Branch::query()->findOrFail($branchId);
        $this->shifts->openShift($request->user(), $branch, (int) $validated['opening_cash_minor']);

        return redirect()->route('sales.dashboard')->with('status', 'Shift opened. Cash drawer ready.');
    }

    public function closeShift(Shift $shift, DailyCloseRequest $request): RedirectResponse
    {
        $this->authorize('close', $shift);
        $closed = $this->shifts->closeShift(
            $shift,
            (int) $request->validated()['counted_cash_minor'],
            $request->validated()['close_note'] ?? null,
            $request->user(),
        );

        return redirect()->route('sales.dashboard')->with(
            'status',
            'Shift closed. Expected '.$closed->expected_cash_minor.' / counted '.$closed->counted_cash_minor
            .' (difference '.$closed->cash_difference_minor.').',
        );
    }
}
