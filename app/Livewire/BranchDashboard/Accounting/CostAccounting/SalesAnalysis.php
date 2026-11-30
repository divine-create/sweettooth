<?php

namespace App\Livewire\BranchDashboard\Accounting\CostAccounting;

use App\Models\Department;
use App\Models\SaleItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('components.layouts.app.branch-dashboard')]
class SalesAnalysis extends Component
{
    public $dateFilter = 'monthly'; // daily, weekly, monthly, custom
    public $customStartDate;
    public $customEndDate;
    public $selectedDepartment = 'all';
    public $limit = 10; // Top 10, 20, 30

    public function render()
    {
        $startDate = match ($this->dateFilter) {
            'daily' => Carbon::today(),
            'weekly' => Carbon::now()->startOfWeek(),
            'monthly' => Carbon::now()->startOfMonth(),
            'custom' => $this->customStartDate ? Carbon::parse($this->customStartDate)->startOfDay() : Carbon::now()->startOfMonth(),
            default => Carbon::now()->startOfMonth(),
        };

        $endDate = match ($this->dateFilter) {
            'custom' => $this->customEndDate ? Carbon::parse($this->customEndDate)->endOfDay() : Carbon::now()->endOfDay(),
            default => Carbon::now()->endOfDay(),
        };

        // Fetch ALL Sales-category departments (including those with zero sales like Concession)
        $departments = Department::whereHas('category', fn($q) => $q->where('name', 'Sales'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // If no departments found, fallback to all
        if ($departments->isEmpty()) {
            $departments = Department::where('is_active', true)->orderBy('name')->get();
        }

        // Build the sales query — 'all' means all Sales-category departments combined
        $salesDeptIds = $departments->pluck('id');

        $salesQuery = SaleItem::with(['product', 'salesUom'])
            ->select('product_id',
                DB::raw('SUM(CASE WHEN sales_quantity IS NOT NULL AND sales_quantity > 0 THEN sales_quantity ELSE quantity END) as total_quantity'),
                DB::raw('COUNT(DISTINCT sale_id) as total_orders'),
                DB::raw('SUM(subtotal) as total_revenue'),
                DB::raw('SUM(line_cost) as total_cogs'),
                DB::raw('MIN(sales_uom_id) as sales_uom_id')
            )
            ->whereHas('sale', function($q) use ($startDate, $endDate, $salesDeptIds) {
                $q->whereBetween('created_at', [$startDate, $endDate]);
                if ($this->selectedDepartment !== 'all') {
                    // Specific department selected
                    $q->where('department_id', $this->selectedDepartment);
                } else {
                    // "All Sales Departments" — restrict to sales-category depts only
                    $q->whereIn('department_id', $salesDeptIds);
                }
            })
            ->groupBy('product_id')
            ->orderBy('total_revenue', 'desc')
            ->take($this->limit)
            ->get();

        $topItems = $salesQuery->map(function($saleItem) {
            $grossProfit = $saleItem->total_revenue - $saleItem->total_cogs;
            $margin = $saleItem->total_revenue > 0
                ? ($grossProfit / $saleItem->total_revenue) * 100
                : 0;

            // Use the sales UOM (e.g. Scoops, Pcs) if available, otherwise fall back to product base UOM
            $uom = $saleItem->salesUom?->symbol
                ?? $saleItem->salesUom?->name
                ?? optional($saleItem->product)->uomUnit?->symbol
                ?? 'units';

            return [
                'name'         => optional($saleItem->product)->name ?? 'Unknown Product',
                'quantity'     => $saleItem->total_quantity,
                'orders'       => $saleItem->total_orders,
                'uom'          => $uom,
                'revenue'      => $saleItem->total_revenue,
                'cogs'         => $saleItem->total_cogs,
                'gross_profit' => $grossProfit,
                'margin'       => round($margin, 2),
            ];
        });

        return view('livewire.branch-dashboard.accounting.cost-accounting.sales-analysis', [
            'departments' => $departments,
            'topItems' => $topItems,
        ]);
    }
}
