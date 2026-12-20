<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

/**
 * Cash drawer + shift lifecycle. One user has at most one open shift;
 * every cash sale, payout and float movement is a CashMovement row on
 * that shift, so the daily close is arithmetic, not memory.
 *
 * Cash movements are signed: sales and float-ins are positive, refunds
 * and payouts are negative. expected_cash = opening float + sum(movements).
 */
final class ShiftService
{
    public function openShift(User $user, Branch $branch, int $openingCashMinor): Shift
    {
        if ($this->currentShift($user) !== null) {
            throw new InvalidArgumentException('You already have an open shift. Close it before opening another.');
        }
        if ($openingCashMinor < 0) {
            throw new InvalidArgumentException('Opening float cannot be negative.');
        }

        return Shift::create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'opened_at' => now(),
            'opening_cash_minor' => $openingCashMinor,
        ]);
    }

    public function currentShift(User $user): ?Shift
    {
        return Shift::query()
            ->where('user_id', $user->id)
            ->open()
            ->latest('opened_at')
            ->first();
    }

    public function recordMovement(Shift $shift, string $type, int $amountMinor, ?string $reason = null, ?int $orderId = null): CashMovement
    {
        if (! in_array($type, ['sale', 'refund', 'in', 'out'], true)) {
            throw new InvalidArgumentException("Unknown cash movement type [{$type}].");
        }

        return $shift->cashMovements()->create([
            'type' => $type,
            'amount_minor' => $amountMinor,
            'reason' => $reason,
            'order_id' => $orderId,
        ]);
    }

    /** Cash the drawer should hold: opening float + signed movements. */
    public function expectedCashMinor(Shift $shift): int
    {
        return $shift->opening_cash_minor + (int) $shift->cashMovements()->sum('amount_minor');
    }

    /** Cash sales on this shift (positive movements of type "sale"). */
    public function cashSalesMinor(Shift $shift): int
    {
        return (int) $shift->cashMovements()->where('type', 'sale')->sum('amount_minor');
    }

    /**
     * Close a shift with the counted cash. The difference (counted minus
     * expected) is stored signed: negative means short, positive means over.
     * A shortfall never blocks closing — it is recorded and flagged for the
     * manager — but the note is required when the difference is not zero.
     */
    public function closeShift(Shift $shift, int $countedCashMinor, ?string $note, User $actor): Shift
    {
        if (! $shift->isOpen()) {
            throw new InvalidArgumentException('This shift is already closed.');
        }
        if ($countedCashMinor < 0) {
            throw new InvalidArgumentException('Counted cash cannot be negative.');
        }
        $expected = $this->expectedCashMinor($shift);
        $difference = $countedCashMinor - $expected;
        if ($difference !== 0 && trim((string) $note) === '') {
            throw new InvalidArgumentException('A note is required when the counted cash does not match the expected cash.');
        }

        $shift->update([
            'closed_at' => now(),
            'expected_cash_minor' => $expected,
            'counted_cash_minor' => $countedCashMinor,
            'cash_difference_minor' => $difference,
            'close_note' => $note,
        ]);

        return $shift->fresh();
    }

    /**
     * Verify a manager PIN for privileged POS actions (discount above the
     * limit, void). Checks admins at the branch whose hashed PIN matches.
     * The PIN itself is never logged and never returned.
     */
    public function verifyManagerPin(string $pin, int $branchId): bool
    {
        if ($pin === '') {
            return false;
        }

        $managers = User::query()
            ->where('branch_id', $branchId)
            ->where('role', 'admin')
            ->whereNotNull('pin_hash')
            ->get();

        foreach ($managers as $manager) {
            if (Hash::check($pin, (string) $manager->pin_hash)) {
                return true;
            }
        }

        return false;
    }

    /** Cash movements + order totals for the shift report, without cost data. */
    public function shiftSummary(Shift $shift): array
    {
        $orders = Order::query()
            ->where('salesperson_id', $shift->user_id)
            ->whereBetween('created_at', [$shift->opened_at, $shift->closed_at ?? now()])
            ->get();

        return [
            'shift' => $shift,
            'expected_cash_minor' => $this->expectedCashMinor($shift),
            'cash_sales_minor' => $this->cashSalesMinor($shift),
            'orders_count' => $orders->count(),
            'orders_total_minor' => $orders->sum('total_minor'),
            'movements' => $shift->cashMovements()->with('order')->latest()->get(),
        ];
    }
}
