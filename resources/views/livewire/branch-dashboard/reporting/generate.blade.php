<div class="p-6 space-y-6">
    {{-- Full-Screen Loading Overlay --}}
    <div wire:loading.flex
         wire:target="generatePreview,generateReport,loadSavedReport"
         x-data="{
             seconds: 0,
             timer: null,
             startTimer() {
                 this.seconds = 0;
                 clearInterval(this.timer);
                 this.timer = setInterval(() => { this.seconds++; }, 1000);
             },
             stopTimer() {
                 clearInterval(this.timer);
                 this.timer = null;
             }
         }"
         x-init="
             const observer = new MutationObserver(() => {
                 if ($el.style.display !== 'none') {
                     if (!timer) startTimer();
                 } else {
                     stopTimer();
                 }
             });
             observer.observe($el, { attributes: true, attributeFilter: ['style'] });
         "
         style="display: none;"
         class="fixed inset-0 z-50 items-center justify-center bg-zinc-900/60 backdrop-blur-sm p-4 print:hidden">
        <div class="w-full max-w-md rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-700 shadow-2xl p-6 text-center space-y-4">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-blue-50 dark:bg-blue-900/30">
                <svg class="h-8 w-8 animate-spin text-blue-600 dark:text-blue-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </div>

            <div class="space-y-1">
                <h3 wire:loading wire:target="generatePreview" class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                    Generating Report Preview...
                </h3>
                <h3 wire:loading wire:target="generateReport" class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                    Saving Report...
                </h3>
                <h3 wire:loading wire:target="loadSavedReport" class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                    Loading Saved Report...
                </h3>

                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    {{ $selectedReport['meta']['name'] ?? 'Report' }}
                    @if($customDateFrom && $customDateTo)
                        &bull; {{ $customDateFrom }} to {{ $customDateTo }}
                    @endif
                </p>
            </div>

            <div class="inline-flex items-center gap-2 rounded-full bg-zinc-100 dark:bg-zinc-800 px-3 py-1 text-xs font-medium text-zinc-600 dark:text-zinc-300">
                <span class="h-2 w-2 rounded-full bg-blue-500 animate-pulse"></span>
                <span>Processing... <span x-text="seconds"></span>s elapsed</span>
            </div>

            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                Large date ranges can take a few seconds. Please do not refresh or close this tab.
            </p>
        </div>
    </div>

    <x-breadcrumb title="Report Generator" :items="[
        ['label' => 'Dashboard', 'url' => branch_route('branch-dashboard.index')],
        ['label' => 'Reporting'],
        ['label' => 'Generate'],
    ]" :compact="false" :with-icons="true" />

    @php
        $formatValue = function ($value) {
            if (is_null($value) || $value === '') {
                return '—';
            }
            if (is_numeric($value)) {
                return number_format($value, 2);
            }
            if (is_array($value)) {
                if (empty($value)) {
                    return '—';
                }
                $isAssoc = \Illuminate\Support\Arr::isAssoc($value);
                if (!$isAssoc && collect($value)->every(fn($item) => is_scalar($item))) {
                    return implode(', ', $value);
                }
                return 'Items: '.count($value);
            }
            if (is_object($value)) {
                return method_exists($value, '__toString') ? (string) $value : '—';
            }
            return (string) $value;
        };

        $selectedReport = null;
        foreach ($reportsByCategory as $category => $reports) {
            foreach ($reports as $report) {
                if (($report['key'] ?? null) === $reportKey) {
                    $selectedReport = $report;
                    break 2;
                }
            }
        }
        $requiresDepartment = $selectedReport['meta']['requires_department'] ?? false;
        $departmentLabel = match ($reportCategory ?? '') {
            'sales' => 'Sales Department',
            'production' => 'Production Department',
            'inventory' => 'Inventory Department',
            'accounting' => 'Accounting Department',
            'hr' => 'HR Department',
            default => 'Department',
        };
    @endphp

    {{-- Filters --}}
    <div class="bg-white dark:bg-zinc-800 rounded-lg shadow p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <x-select.native label="Report Category" wire:model.live="reportCategory">
                    @forelse($reportsByCategory as $category => $reports)
                        <option value="{{ $category }}">{{ ucfirst($category) }}</option>
                    @empty
                        <option value="">No reports available</option>
                    @endforelse
                </x-select.native>
            </div>

            <div>
                <x-select.native label="Report Type" wire:model.live="reportKey">
                    @if(!empty($reportsByCategory[$reportCategory] ?? []))
                        @foreach($reportsByCategory[$reportCategory] as $report)
                            <option value="{{ $report['key'] }}">{{ $report['meta']['name'] ?? $report['key'] }}</option>
                        @endforeach
                    @else
                        <option value="">Select a category first</option>
                    @endif
                </x-select.native>
            </div>

            <div>
                <x-select.native label="Period Filter" wire:model.live="periodFilter">
                    <option value="today">Today</option>
                    <option value="yesterday">Yesterday</option>
                    <option value="week">This Week</option>
                    <option value="month">This Month</option>
                    <option value="last_month">Last Month</option>
                    <option value="custom">Custom Range</option>
                </x-select.native>
            </div>

            @if($periodFilter === 'custom')
                <div>
                    <x-input label="From Date" type="date" wire:model="customDateFrom" />
                </div>
                <div>
                    <x-input label="To Date" type="date" wire:model="customDateTo" />
                </div>
            @endif

            @if($requiresDepartment || count($availableDepartments ?? []) > 0)
                <div>
                    <x-select.native :label="$departmentLabel" wire:model.live="departmentId">
                        <option value="">{{ $requiresDepartment ? 'Select Department' : ($reportCategory === 'sales' ? 'All Sales Departments' : 'All Departments / Store') }}</option>
                        @foreach($availableDepartments as $dept)
                            <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                        @endforeach
                    </x-select.native>
                </div>
            @endif

            @if($reportCategory === 'sales')
                <div>
                    <x-select.native label="Shift Type" wire:model.live="shiftType">
                        <option value="">All Shifts</option>
                        <option value="morning">Morning Shift</option>
                        <option value="afternoon">Afternoon Shift</option>
                        <option value="night">Evening Shift</option>
                    </x-select.native>
                </div>
            @endif

            <div class="col-span-full flex flex-wrap gap-2 pt-2">
            <x-button color="primary" wire:click="generatePreview" wire:loading.attr="disabled" wire:target="generatePreview,generateReport,loadSavedReport">
                <x-icon name="arrow-path" class="w-4 h-4 mr-2" />
                Generate Preview
            </x-button>

            @if($reportData)
                <x-button color="secondary" wire:click="generateReport" wire:loading.attr="disabled" wire:target="generatePreview,generateReport,loadSavedReport">
                    <x-icon name="document-check" class="w-4 h-4 mr-2" />
                    Save Report
                </x-button>

                <x-button color="zinc" type="button" onclick="window.print()">
                    <x-icon name="printer" class="w-4 h-4 mr-2" />
                    Print Report
                </x-button>

                @if($generatedReport)
                    <x-button color="zinc" variant="outline" type="button"
                        onclick="window.open('{{ branch_route('branch-dashboard.prints.department-report', ['reportId' => $generatedReport->id]) }}', '_blank')">
                        <x-icon name="arrow-top-right-on-square" class="w-4 h-4 mr-2" />
                        Print Layout
                    </x-button>
                @endif
            @endif
        </div>
    </div>

    @if($reportData)
        {{-- Printable Header (Visible only when printing) --}}
        <div class="print-header hidden print:block mb-6 pb-3 border-b-2 border-zinc-800">
            <div class="flex justify-between items-start">
                <div>
                    <h1 class="text-2xl font-bold text-zinc-900">{{ $selectedReport['meta']['name'] ?? 'Department Report' }}</h1>
                    <p class="text-xs text-zinc-600 mt-1">
                        Category: {{ ucfirst($reportCategory ?? '') }} &bull;
                        Period: {{ $customDateFrom }} to {{ $customDateTo }}
                        @if($shiftType) &bull; Shift: {{ ucfirst($shiftType) }} @endif
                    </p>
                </div>
                <div class="text-right text-xs text-zinc-500">
                    <p>Generated: {{ now()->format('M d, Y h:i A') }}</p>
                    <p>{{ auth()->user()->name ?? 'System' }}</p>
                </div>
            </div>
        </div>

        {{-- Summary Metrics --}}
        @if(!empty($summaryMetrics))
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach($summaryMetrics as $label => $value)
                    <div class="bg-white dark:bg-zinc-800 rounded-lg shadow p-5">
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">
                            {{ \Illuminate\Support\Str::of($label)->replace('_', ' ')->title() }}
                        </p>
                        <p class="text-2xl font-semibold text-zinc-900 dark:text-zinc-100 mt-2">
                            {{ $formatValue($value) }}
                        </p>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Narrative --}}
        @if(!empty($narrative))
            <div class="bg-white dark:bg-zinc-800 rounded-lg shadow p-6">
                <h3 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100 mb-3">Insights</h3>
                @if(!empty($narrative['overview']))
                    <p class="text-sm text-zinc-700 dark:text-zinc-300">{{ $narrative['overview'] }}</p>
                @endif
                @foreach(['highlights' => 'Highlights', 'concerns' => 'Concerns', 'recommendations' => 'Recommendations'] as $key => $title)
                    @if(!empty($narrative[$key]))
                        <div class="mt-3">
                            <p class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $title }}</p>
                            <ul class="list-disc pl-5 text-sm text-zinc-700 dark:text-zinc-300">
                                @foreach($narrative[$key] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif

        {{-- Tables --}}
        @if(!empty($tablesData))
            @foreach($tablesData as $tableName => $table)
                <div class="bg-white dark:bg-zinc-800 rounded-lg shadow">
                    <div class="p-4 border-b border-zinc-200 dark:border-zinc-700">
                        <h3 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ \Illuminate\Support\Str::of($tableName)->replace('_', ' ')->title() }}
                        </h3>
                    </div>
                    <div class="p-4">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                                @if(!empty($table['headers']))
                                    <thead>
                                        <tr>
                                            @foreach($table['headers'] as $header)
                                                <th class="px-4 py-3 text-left text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase tracking-wider">
                                                    {{ $header }}
                                                </th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                @endif
                                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                                    @forelse(($table['rows'] ?? []) as $row)
                                        <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                                            @foreach($row as $cell)
                                                <td class="px-4 py-3 text-sm text-zinc-700 dark:text-zinc-300">
                                                    {{ $formatValue($cell) }}
                                                </td>
                                            @endforeach
                                        </tr>
                                    @empty
                                        <tr>
                                            <td class="px-4 py-4 text-sm text-zinc-500" colspan="{{ count($table['headers'] ?? []) }}">
                                                No rows available.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach
        @endif
    @endif

    {{-- Saved Reports --}}
    <div class="bg-white dark:bg-zinc-800 rounded-lg shadow">
        <div class="p-4 border-b border-zinc-200 dark:border-zinc-700">
            <h3 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Recent Reports</h3>
        </div>
        <div class="p-4">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-zinc-200 dark:divide-zinc-700">
                    <thead>
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">Date</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">Name</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">Status</th>
                            <th class="px-4 py-2 text-left text-xs font-medium text-zinc-500 dark:text-zinc-400 uppercase">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse($savedReports as $report)
                            <tr>
                                <td class="px-4 py-2 text-sm text-zinc-700 dark:text-zinc-300">
                                    {{ optional($report->report_date)->format('Y-m-d') }}
                                </td>
                                <td class="px-4 py-2 text-sm text-zinc-700 dark:text-zinc-300">
                                    {{ $report->report_name }}
                                </td>
                                <td class="px-4 py-2 text-sm text-zinc-700 dark:text-zinc-300">
                                    {{ ucfirst(str_replace('_', ' ', $report->status)) }}
                                </td>
                                <td class="px-4 py-2 text-sm text-zinc-700 dark:text-zinc-300">
                                    <div class="flex flex-wrap gap-2">
                                        <x-button size="sm" wire:click="loadSavedReport('{{ $report->id }}')">
                                            View
                                        </x-button>
                                        @if($report->status === 'draft')
                                            <x-button size="sm" color="secondary" wire:click="submitForReview('{{ $report->id }}')">
                                                Submit
                                            </x-button>
                                        @endif
                                        <x-button size="sm" color="zinc" target="_blank" :href="branch_route('branch-dashboard.prints.department-report', ['reportId' => $report->id])">
                                            <x-icon name="printer" class="w-3.5 h-3.5 mr-1" />
                                            Print / PDF
                                        </x-button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td class="px-4 py-4 text-sm text-zinc-500" colspan="4">
                                    No saved reports yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <style>
    @media print {
        header, nav, aside, [role="navigation"],
        flux-sidebar, .flux-header,
        button, input, select, form,
        .no-print, .breadcrumb-container {
            display: none !important;
        }

        body, main {
            background: #ffffff !important;
            color: #000000 !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        .bg-white, .dark\:bg-zinc-800 {
            box-shadow: none !important;
            border: 1px solid #d1d5db !important;
            background: #ffffff !important;
            color: #000000 !important;
            page-break-inside: avoid;
            margin-bottom: 1rem;
        }

        table {
            width: 100% !important;
            border-collapse: collapse !important;
        }

        th, td {
            border: 1px solid #d1d5db !important;
            padding: 6px 8px !important;
            color: #000000 !important;
            background: #ffffff !important;
        }

        th {
            background: #f3f4f6 !important;
            font-weight: bold !important;
        }
    }
    </style>
</div>
