<?php

declare(strict_types=1);

namespace App\Livewire\Sales;

use App\Models\Branch;
use App\Models\Shift;
use App\Services\ShiftService;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Daily close: expected cash (opening float + signed movements) vs
 * counted cash, difference noted. A non-zero difference requires a note
 * (enforced in ShiftService). Also opens the shift when none is open.
 */
final class DailyClose extends Component
{
    public ?int $countedCashMinor = null;

    public ?string $closeNote = null;

    public ?int $openingCashMinor = null;

    public ?string $notice = null;

    public ?string $error = null;

    public function render(): View
    {
        $shift = app(ShiftService::class)->currentShift(auth()->user());

        return view('livewire.sales.daily-close', [
            'shift' => $shift,
            'expectedCashMinor' => $shift !== null ? app(ShiftService::class)->expectedCashMinor($shift) : 0,
            'summary' => $shift !== null ? app(ShiftService::class)->shiftSummary($shift) : null,
        ]);
    }

    public function openShift(ShiftService $shifts): void
    {
        $this->error = null;
        $this->validate(['openingCashMinor' => ['required', 'integer', 'min:0']]);

        try {
            $branch = Branch::query()->findOrFail((int) (auth()->user()->branch_id ?? config('predictchain.default_branch_id', 1)));
            $shifts->openShift(auth()->user(), $branch, (int) $this->openingCashMinor);
            $this->notice = 'Shift opened.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function closeShift(ShiftService $shifts): void
    {
        $this->error = null;
        $this->validate([
            'countedCashMinor' => ['required', 'integer', 'min:0'],
            'closeNote' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $shift = $shifts->currentShift(auth()->user());
            if ($shift === null) {
                $this->error = 'No open shift to close.';

                return;
            }
            $this->authorize('close', $shift);
            $closed = $shifts->closeShift($shift, (int) $this->countedCashMinor, $this->closeNote, auth()->user());
            $this->notice = 'Shift closed. Difference: '.$closed->cash_difference_minor.' minor units.';
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }
}
