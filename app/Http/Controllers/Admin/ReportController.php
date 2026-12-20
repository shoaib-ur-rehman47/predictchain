<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Shift;
use App\Services\ReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    private function range(Request $request): array
    {
        $to = $request->date('to') ?? now();
        $from = $request->date('from') ?? now()->subDays(29);

        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    private function branchId(Request $request): ?int
    {
        $id = $request->integer('branch_id');

        return $id > 0 ? $id : null;
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
        [$from, $to] = $this->range($request);
        $branchId = $this->branchId($request);

        return view('admin.reports.index', [
            'from' => $from, 'to' => $to, 'branchId' => $branchId,
            'byDay' => $this->reports->salesByDay($from, $to, $branchId),
            'byChannel' => $this->reports->salesByChannel($from, $to, $branchId),
            'byCategory' => $this->reports->salesByCategory($from, $to, $branchId),
            'byBranch' => $this->reports->salesByBranch($from, $to),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function sales(Request $request)
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
        [$from, $to] = $this->range($request);
        $branchId = $this->branchId($request);

        return view('admin.reports.sales', [
            'from' => $from, 'to' => $to, 'branchId' => $branchId,
            'byDay' => $this->reports->salesByDay($from, $to, $branchId),
            'byItem' => $this->reports->salesByItem($from, $to, $branchId),
            'byCategory' => $this->reports->salesByCategory($from, $to, $branchId),
            'byChannel' => $this->reports->salesByChannel($from, $to, $branchId),
            'bySalesperson' => $this->reports->salesBySalesperson($from, $to, $branchId),
            'byBranch' => $this->reports->salesByBranch($from, $to),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function tax(Request $request)
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
        [$from, $to] = $this->range($request);
        $branchId = $this->branchId($request);

        return view('admin.reports.tax', [
            'from' => $from, 'to' => $to, 'branchId' => $branchId,
            'tax' => $this->reports->taxReport($from, $to, $branchId),
            'branches' => Branch::orderBy('name')->get(),
        ]);
    }

    public function shifts(Request $request)
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);

        return view('admin.reports.shifts', [
            'shifts' => Shift::with(['user', 'branch'])->orderByDesc('opened_at')->paginate(20),
        ]);
    }

    public function shift(Shift $shift)
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);

        return view('admin.reports.shift', ['report' => $this->reports->shiftReport($shift->id)]);
    }

    public function exportCsv(Request $request, string $type): StreamedResponse
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
        [$from, $to] = $this->range($request);
        $branchId = $this->branchId($request);

        [$rows, $headers] = match ($type) {
            'by-day' => [$this->reports->salesByDay($from, $to, $branchId), ['Date', 'Orders', 'Revenue (minor)', 'AOV (minor)']],
            'by-item' => [$this->reports->salesByItem($from, $to, $branchId), ['Item', 'Quantity', 'Revenue (minor)']],
            'by-category' => [$this->reports->salesByCategory($from, $to, $branchId), ['Category', 'Orders', 'Revenue (minor)']],
            'by-channel' => [$this->reports->salesByChannel($from, $to, $branchId), ['Channel', 'Orders', 'Revenue (minor)', 'AOV (minor)']],
            'by-salesperson' => [$this->reports->salesBySalesperson($from, $to, $branchId), ['Salesperson', 'Orders', 'Revenue (minor)', 'Commission (minor)']],
            'by-branch' => [$this->reports->salesByBranch($from, $to), ['Branch', 'Orders', 'Revenue (minor)', 'AOV (minor)']],
            default => abort(404),
        };

        $csv = $this->reports->toCsv($rows, $headers);
        $filename = "predictchain-{$type}-{$from->format('Y-m-d')}-{$to->format('Y-m-d')}.csv";

        return response()->streamDownload(fn () => print $csv, $filename, ['Content-Type' => 'text/csv']);
    }

    public function exportPdf(Request $request, string $type)
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
        [$from, $to] = $this->range($request);
        $branchId = $this->branchId($request);

        $data = match ($type) {
            'sales' => [
                'title' => 'Sales report',
                'from' => $from, 'to' => $to,
                'byDay' => $this->reports->salesByDay($from, $to, $branchId),
                'byItem' => $this->reports->salesByItem($from, $to, $branchId),
                'byChannel' => $this->reports->salesByChannel($from, $to, $branchId),
            ],
            'tax' => [
                'title' => 'Tax report',
                'from' => $from, 'to' => $to,
                'tax' => $this->reports->taxReport($from, $to, $branchId),
            ],
            default => abort(404),
        };

        return $this->reports->toPdf('admin.reports.pdf', $data)->download("predictchain-{$type}-{$from->format('Y-m-d')}.pdf");
    }
}
