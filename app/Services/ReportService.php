<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\Shift;
use Barryvdh\DomPDF\PDF;

/**
 * All reporting queries live here — controllers and Livewire components
 * never hand-roll aggregates. Money is integer minor units everywhere;
 * this service returns minor units and lets the view format them.
 */
final class ReportService
{
    /** @return array<int, array{date: string, orders: int, revenue_minor: int, aov_minor: int}> */
    public function salesByDay(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null): array
    {
        $rows = Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('DATE(created_at) as date, COUNT(*) as orders, SUM(total_minor) as revenue_minor')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('date')
            ->get();

        return $rows->map(fn ($r) => [
            'date' => (string) $r->date,
            'orders' => (int) $r->orders,
            'revenue_minor' => (int) $r->revenue_minor,
            'aov_minor' => $r->orders > 0 ? (int) round($r->revenue_minor / $r->orders) : 0,
        ])->all();
    }

    /** @return array<int, array{item: string, quantity: int, revenue_minor: int}> */
    public function salesByItem(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null, int $limit = 20): array
    {
        return Order::query()
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->join('items', 'order_items.item_id', '=', 'items.id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->whereNotIn('orders.status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->selectRaw('items.name as item, SUM(order_items.quantity) as quantity, SUM(order_items.line_total_minor) as revenue_minor')
            ->groupBy('items.id', 'items.name')
            ->orderByDesc('revenue_minor')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['item' => $r->item, 'quantity' => (int) $r->quantity, 'revenue_minor' => (int) $r->revenue_minor])
            ->all();
    }

    /** @return array<int, array{category: string, orders: int, revenue_minor: int}> */
    public function salesByCategory(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null): array
    {
        return Order::query()
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->join('items', 'order_items.item_id', '=', 'items.id')
            ->join('categories', 'items.category_id', '=', 'categories.id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->whereNotIn('orders.status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->selectRaw('categories.name as category, COUNT(DISTINCT orders.id) as orders, SUM(order_items.line_total_minor) as revenue_minor')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue_minor')
            ->get()
            ->map(fn ($r) => ['category' => $r->category, 'orders' => (int) $r->orders, 'revenue_minor' => (int) $r->revenue_minor])
            ->all();
    }

    /** @return array<int, array{channel: string, orders: int, revenue_minor: int, aov_minor: int}> */
    public function salesByChannel(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null): array
    {
        return Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('channel, COUNT(*) as orders, SUM(total_minor) as revenue_minor')
            ->groupBy('channel')
            ->orderByDesc('revenue_minor')
            ->get()
            ->map(fn ($r) => [
                'channel' => $r->channel instanceof \BackedEnum ? $r->channel->value : (string) $r->channel,
                'orders' => (int) $r->orders,
                'revenue_minor' => (int) $r->revenue_minor,
                'aov_minor' => $r->orders > 0 ? (int) round($r->revenue_minor / $r->orders) : 0,
            ])->all();
    }

    /** @return array<int, array{salesperson: string, orders: int, revenue_minor: int, commission_minor: int}> */
    public function salesBySalesperson(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null): array
    {
        return Order::query()
            ->join('users', 'orders.salesperson_id', '=', 'users.id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->whereNotIn('orders.status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->selectRaw('users.name as salesperson, users.commission_rate as rate, COUNT(*) as orders, SUM(orders.total_minor) as revenue_minor')
            ->groupBy('users.id', 'users.name', 'users.commission_rate')
            ->orderByDesc('revenue_minor')
            ->get()
            ->map(fn ($r) => [
                'salesperson' => $r->salesperson,
                'orders' => (int) $r->orders,
                'revenue_minor' => (int) $r->revenue_minor,
                'commission_minor' => (int) round($r->revenue_minor * ((float) $r->rate / 100)),
            ])->all();
    }

    /** @return array<int, array{branch: string, orders: int, revenue_minor: int, aov_minor: int}> */
    public function salesByBranch(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return Order::query()
            ->join('branches', 'orders.branch_id', '=', 'branches.id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->whereNotIn('orders.status', ['cancelled', 'voided', 'refunded'])
            ->selectRaw('branches.name as branch, COUNT(*) as orders, SUM(orders.total_minor) as revenue_minor')
            ->groupBy('branches.id', 'branches.name')
            ->orderByDesc('revenue_minor')
            ->get()
            ->map(fn ($r) => [
                'branch' => $r->branch,
                'orders' => (int) $r->orders,
                'revenue_minor' => (int) $r->revenue_minor,
                'aov_minor' => $r->orders > 0 ? (int) round($r->revenue_minor / $r->orders) : 0,
            ])->all();
    }

    /** @return array{tax_collected_minor: int, taxable_sales_minor: int, orders: int, by_rate: array} */
    public function taxReport(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null): array
    {
        $orders = Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('COUNT(*) as orders, SUM(subtotal_minor) as taxable, SUM(tax_minor) as tax')
            ->first();

        $byRate = Order::query()
            ->join('branches', 'orders.branch_id', '=', 'branches.id')
            ->whereBetween('orders.created_at', [$from, $to])
            ->whereNotIn('orders.status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('orders.branch_id', $branchId))
            ->selectRaw('branches.tax_percent as rate, SUM(orders.tax_minor) as tax_minor, SUM(orders.subtotal_minor) as taxable_minor')
            ->groupBy('branches.tax_percent')
            ->orderBy('rate')
            ->get()
            ->map(fn ($r) => ['rate_percent' => (int) $r->rate, 'tax_minor' => (int) $r->tax_minor, 'taxable_minor' => (int) $r->taxable_minor])
            ->all();

        return [
            'tax_collected_minor' => (int) ($orders->tax ?? 0),
            'taxable_sales_minor' => (int) ($orders->taxable ?? 0),
            'orders' => (int) ($orders->orders ?? 0),
            'by_rate' => $byRate,
        ];
    }

    /** Shift reconciliation: expected cash vs counted cash, per shift. */
    public function shiftReport(int $shiftId): array
    {
        $shift = Shift::with(['user', 'branch'])->findOrFail($shiftId);

        // Orders have no shift_id column: a shift's sales are the orders its
        // salesperson took at its branch between open and close.
        $window = Order::query()
            ->where('branch_id', $shift->branch_id)
            ->where('salesperson_id', $shift->user_id)
            ->whereBetween('created_at', [$shift->opened_at, $shift->closed_at ?? now()])
            ->whereNotIn('status', ['cancelled', 'voided', 'refunded']);

        $cashOrders = (clone $window)
            ->whereHas('payments', fn ($q) => $q->where('method', 'cash')->where('status', 'paid'))
            ->sum('total_minor');

        $cardOrders = (clone $window)
            ->whereHas('payments', fn ($q) => $q->where('method', 'card')->where('status', 'paid'))
            ->sum('total_minor');

        $movements = $shift->cashMovements()->get();
        $paidOut = (int) $movements->where('type', 'paid_out')->sum('amount_minor');
        $paidIn = (int) $movements->where('type', 'paid_in')->sum('amount_minor');

        $expectedCash = (int) $shift->opening_cash_minor + (int) $cashOrders + $paidIn - $paidOut;

        return [
            'shift' => $shift,
            'cash_sales_minor' => (int) $cashOrders,
            'card_sales_minor' => (int) $cardOrders,
            'paid_in_minor' => $paidIn,
            'paid_out_minor' => $paidOut,
            'expected_cash_minor' => $expectedCash,
            'counted_cash_minor' => (int) $shift->counted_cash_minor,
            'difference_minor' => (int) $shift->counted_cash_minor - $expectedCash,
            'movements' => $movements,
        ];
    }

    /** Peak hours: orders + revenue per hour of day, for the dashboard chart. */
    public function peakHours(\DateTimeInterface $from, \DateTimeInterface $to, ?int $branchId = null): array
    {
        // Aggregated in PHP, not with HOUR()/strftime SQL: MySQL has
        // HOUR() and SQLite does not, and the test suite runs on SQLite
        // while production runs on MySQL. created_at is a Carbon in the
        // app timezone, so ->hour is the branch-local hour either way.
        $rows = Order::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereNotIn('status', ['cancelled', 'voided', 'refunded'])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->get(['created_at', 'total_minor']);

        $grouped = [];
        foreach ($rows as $row) {
            $hour = (int) $row->created_at->format('H');
            $grouped[$hour] ??= ['hour' => $hour, 'orders' => 0, 'revenue_minor' => 0];
            $grouped[$hour]['orders']++;
            $grouped[$hour]['revenue_minor'] += (int) $row->total_minor;
        }

        ksort($grouped);

        return array_values($grouped);
    }

    /** CSV export of a rectangular report array. */
    public function toCsv(array $rows, array $headers): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, array_values($row));
        }
        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    /** PDF export via dompdf. $view is a Blade view name, $data its data. */
    public function toPdf(string $view, array $data, string $paper = 'a4'): PDF
    {
        return \Barryvdh\DomPDF\Facade\Pdf::loadView($view, $data)->setPaper($paper);
    }
}
