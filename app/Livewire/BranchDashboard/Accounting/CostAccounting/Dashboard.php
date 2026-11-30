<?php

namespace App\Livewire\BranchDashboard\Accounting\CostAccounting;

use App\Models\Branch;
use App\Models\Department;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\ProductionRecord;
use App\Support\CombinedSalesPoints;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('components.layouts.app.branch-dashboard')]
class Dashboard extends Component
{
    public $dateFilter = 'monthly'; // daily, weekly, monthly
    public $selectedBranch = 'all';
    public $selectedDepartment = 'all';

    public function render()
    {
        $startDate = match ($this->dateFilter) {
            'daily' => Carbon::today(),
            'weekly' => Carbon::now()->startOfWeek(),
            'monthly' => Carbon::now()->startOfMonth(),
            default => Carbon::now()->startOfMonth(),
        };

        $branches = Branch::all();

        $departments = Department::whereHas('category', fn ($q) => $q->where('name', 'Sales'))
            ->where('is_active', true)
            ->when($this->selectedBranch !== 'all', function ($q) {
                $q->where(function ($sub) {
                    $sub->where('branch_id', $this->selectedBranch)
                        ->orWhereNull('branch_id');
                });
            })
            ->orderBy('name')
            ->get();

        $selectedDept = $this->selectedDepartment !== 'all'
            ? $departments->firstWhere('id', (int) $this->selectedDepartment)
            : null;
        $isCombinedMember = $selectedDept && $selectedDept->slug
            ? CombinedSalesPoints::isMember((string) $selectedDept->slug)
            : false;

        // High Level Summaries
        $salesQuery = SaleItem::whereHas('sale', function($q) use ($startDate, $selectedDept, $isCombinedMember) {
                $q->where('created_at', '>=', $startDate)
                  ->where('status', '!=', 'cancelled');
                if ($this->selectedBranch !== 'all') {
                    $q->where('branch_id', $this->selectedBranch);
                }
                if ($selectedDept && ! $isCombinedMember) {
                    $q->where('department_id', $selectedDept->id);
                }
            })
            ->when($selectedDept && $isCombinedMember, function ($q) use ($selectedDept) {
                $q->whereHas('product', fn ($p) => $p->where('sales_department_id', $selectedDept->id));
            })
            ->select(
                DB::raw('SUM(subtotal) as total_revenue'), 
                DB::raw('SUM(line_cost) as total_cogs')
            )->first();
            
        $totalRevenue = $salesQuery->total_revenue ?? 0;
        $totalCogs = $salesQuery->total_cogs ?? 0;
        $grossProfit = $totalRevenue - $totalCogs;

        $productionWastageTotal = ProductionRecord::where('created_at', '>=', $startDate)
            ->where('quantity_rejected', '>', 0)
            ->when($this->selectedBranch !== 'all' && \Illuminate\Support\Facades\Schema::hasColumn('production_records', 'branch_id'), function ($q) {
                $q->where('branch_id', $this->selectedBranch);
            })
            ->get()
            ->sum(function($record) {
                return $record->quantity_rejected * $record->unit_cost;
            });

        $inventoryDamagesTotal = StockMovement::where('movement_date', '>=', $startDate)
            ->where('type', 'damaged')
            ->when($this->selectedBranch !== 'all' && \Illuminate\Support\Facades\Schema::hasColumn('stock_movements', 'branch_id'), function ($q) {
                $q->where('branch_id', $this->selectedBranch);
            })
            ->sum('cost_impact');

        $inventoryAdjustmentsTotal = StockMovement::where('movement_date', '>=', $startDate)
            ->where(function($q) {
                $q->where('type', 'adjustment')
                  ->orWhereNotNull('adjustment_reason');
            })
            ->where('type', '!=', 'damaged')
            ->when($this->selectedBranch !== 'all' && \Illuminate\Support\Facades\Schema::hasColumn('stock_movements', 'branch_id'), function ($q) {
                $q->where('branch_id', $this->selectedBranch);
            })
            ->sum('cost_impact');

        return view('livewire.branch-dashboard.accounting.cost-accounting.dashboard', [
            'branches' => $branches,
            'departments' => $departments,
            'totalRevenue' => $totalRevenue,
            'totalCogs' => $totalCogs,
            'grossProfit' => $grossProfit,
            'productionWastageTotal' => $productionWastageTotal,
            'inventoryDamagesTotal' => abs($inventoryDamagesTotal),
            'inventoryAdjustmentsTotal' => abs($inventoryAdjustmentsTotal),
        ]);
    }
}
