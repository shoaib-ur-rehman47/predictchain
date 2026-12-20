<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Receipts. Two formats, one data source (receiptData()):
 *  - Thermal HTML for the browser print dialog (80mm, ESC/POS-ready
 *    layout: plain tables, no flex/grid, monospace-ish, cut-friendly).
 *  - PDF via DomPDF on 80mm-wide custom paper for download / reprint.
 * The kitchen ticket is a separate, larger-type view with no prices —
 * the kitchen never sees money.
 */
final class ReceiptService
{
    /** @return array<string, mixed> */
    public function receiptData(Order $order): array
    {
        $order->loadMissing(['branch', 'items.addons', 'payments', 'table', 'salesperson', 'customer']);

        return [
            'order' => $order,
            'branch' => $order->branch,
            'items' => $order->items,
            'payments' => $order->payments,
            'paid_minor' => (int) $order->payments->where('status', 'paid')->sum('amount_minor'),
            'balance_minor' => max(0, $order->total_minor - (int) $order->payments->where('status', 'paid')->sum('amount_minor')),
            'printed_at' => now(config('predictchain.timezone')),
        ];
    }

    public function thermalHtml(Order $order): string
    {
        return view('orders.receipt-thermal', $this->receiptData($order))->render();
    }

    public function kitchenTicketHtml(Order $order): string
    {
        return view('orders.kitchen-ticket', $this->receiptData($order))->render();
    }

    /** 80mm receipt PDF (226.77pt wide). Height grows with the content. */
    public function pdfReceipt(Order $order): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('orders.receipt-thermal', $this->receiptData($order))
            ->setPaper([0, 0, 226.77, 841.89], 'portrait')
            ->setOption('isHtml5ParserEnabled', true);
    }

    public function downloadPdf(Order $order): Response
    {
        return $this->pdfReceipt($order)->download('receipt-'.$order->order_number.'.pdf');
    }
}
