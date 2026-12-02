@extends('layouts.app')

@section('kicker', 'Reports & Exports')
@section('page_title', 'Financial Statements & Multi-Format Exports (PDF, Excel, CSV)')

@section('content')
<!-- FILTER & EXPORT TOOLBAR (COLLAPSED ON MOBILE BY DEFAULT) -->
<style>
    .reports-filter-row {
        display: grid;
        grid-template-columns: minmax(140px, 1.25fr) minmax(120px, 1fr) minmax(120px, 1fr) minmax(110px, 0.95fr) minmax(120px, 1fr) auto;
        gap: 10px;
        align-items: end;
    }
    .reports-filter-row .form-group {
        min-width: 0;
        margin: 0;
    }
    .reports-filter-row .form-label {
        font-size: 11px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        margin-bottom: 4px;
    }
    .reports-filter-row .form-control {
        padding: 7px 9px;
        font-size: 12px;
        min-width: 0;
        width: 100%;
    }
    .reports-filter-row .reports-submit-btn {
        padding: 7px 14px;
        font-size: 12px;
        white-space: nowrap;
        justify-content: center;
    }
    @media (max-width: 1024px) {
        .reports-filter-row {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
    @media (max-width: 720px) {
        .reports-filter-row {
            grid-template-columns: minmax(0, 1fr);
        }
        .reports-filter-row .reports-submit-btn {
            width: 100%;
        }
    }
</style>
<section class="section-block theme-ivory mobile-collapsible-card" id="reportsFilterFormCard">
    <div class="section-header reports-card-header" onclick="toggleCollapsibleCard('reportsFilterFormCard', 'mobile')">
        <div class="reports-header-top-row" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; min-width: 0; flex: 1;">
            <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                <span class="collapsible-chevron-badge mono mobile-only-collapse-el">▸</span>
                <h2 class="section-title reports-card-title" style="min-width: 0;">Generate Custom Date-Range Financial Report</h2>
            </div>
            <button type="button"
                    class="btn btn-ivory btn-sm collapsible-toggle-btn mobile-only-collapse-el"
                    data-expand-label="Configure ▾"
                    data-hide-label="Hide ▴"
                    style="padding: 3px 9px; font-size: 10.5px; border-radius: 9999px; font-weight: 700; flex-shrink: 0;">
                Configure ▾
            </button>
        </div>
        <div class="reports-export-actions" style="display: flex; gap: 8px; flex-wrap: wrap;" onclick="event.stopPropagation()">
            <a href="{{ route('reports.export', ['format' => 'csv', 'start_date' => $startDate, 'end_date' => $endDate, 'category_id' => $categoryId]) }}"
               class="btn btn-emerald btn-sm">⬇ Export CSV</a>
            <a href="{{ route('reports.export', ['format' => 'excel', 'start_date' => $startDate, 'end_date' => $endDate, 'category_id' => $categoryId]) }}"
               class="btn btn-mustard btn-sm">⬇ Export Excel (.xls)</a>
            <a href="{{ route('reports.export', ['format' => 'pdf', 'start_date' => $startDate, 'end_date' => $endDate, 'category_id' => $categoryId]) }}"
               target="_blank" class="btn btn-coral btn-sm">🖨 Printable PDF Statement ↗</a>
        </div>
    </div>
    <div class="section-body collapsible-card-body">
        <form method="GET" action="{{ route('reports.index') }}" class="reports-filter-row reports-filter-form">
            <div class="form-group reports-field-full">
                <label class="form-label">Report Template</label>
                <select name="report_type" class="form-control">
                    <option value="monthly" {{ $reportType === 'monthly' ? 'selected' : '' }}>Monthly Financial Report</option>
                    <option value="daily" {{ $reportType === 'daily' ? 'selected' : '' }}>Daily Expense Report</option>
                    <option value="weekly" {{ $reportType === 'weekly' ? 'selected' : '' }}>Weekly Expense Report</option>
                    <option value="annual" {{ $reportType === 'annual' ? 'selected' : '' }}>Annual Financial Report</option>
                    <option value="category" {{ $reportType === 'category' ? 'selected' : '' }}>Category Expenditure Report</option>
                    <option value="income_vs_expense" {{ $reportType === 'income_vs_expense' ? 'selected' : '' }}>Income vs Expense Report</option>
                    <option value="budget" {{ $reportType === 'budget' ? 'selected' : '' }}>Budget Performance Report</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Start Date</label>
                <input type="date" name="start_date" id="reportStartDate" value="{{ $startDate }}" class="form-control mono" onchange="clearReportMonthOnCustomDate()">
            </div>
            <div class="form-group">
                <label class="form-label">End Date</label>
                <input type="date" name="end_date" id="reportEndDate" value="{{ $endDate }}" class="form-control mono" onchange="clearReportMonthOnCustomDate()">
            </div>
            <div class="form-group">
                <label class="form-label">Month &amp; Year</label>
                <select name="month_year" id="reportMonthYear" class="form-control" onchange="syncReportDatesFromMonth(this)">
                    <option value="">Custom Date Range</option>
                    @foreach($availableMonthOptions as $mOpt)
                        <option value="{{ $mOpt['value'] }}"
                                data-start="{{ $mOpt['start'] }}"
                                data-end="{{ $mOpt['end'] }}"
                                {{ $selectedMonthYear === $mOpt['value'] ? 'selected' : '' }}>
                            {{ $mOpt['label'] }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group reports-field-full">
                <label class="form-label">Category Filter</label>
                <select name="category_id" class="form-control">
                    <option value="">All Categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" {{ (string)$categoryId === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group reports-field-full">
                <button type="submit" class="btn btn-plum reports-submit-btn">Generate Report</button>
            </div>
        </form>
    </div>
</section>

<!-- REPORT SUMMARY METRICS -->
<div class="kpi-grid">
    <div class="kpi-cell bg-emerald">
        <div class="kpi-label">Report Period Total Income</div>
        <div class="kpi-amount">{{ $user->currency }}{{ number_format((float)$totalIncome, 2) }}</div>
        <div class="kpi-footer"><span>{{ $startDate }} → {{ $endDate }}</span></div>
    </div>
    <div class="kpi-cell bg-coral">
        <div class="kpi-label">Report Period Total Expenses</div>
        <div class="kpi-amount">{{ $user->currency }}{{ number_format((float)$totalExpenses, 2) }}</div>
        <div class="kpi-footer"><span>{{ $transactions->where('type', 'expense')->count() }} expense items</span></div>
    </div>
    <div class="kpi-cell bg-blue">
        <div class="kpi-label">Net Cash Flow Position</div>
        <div class="kpi-amount">{{ $user->currency }}{{ number_format((float)$netBalance, 2) }}</div>
        <div class="kpi-footer" style="flex-direction: column; align-items: flex-start; gap: 2px;">
            @if((float)($carriedForwardBalance ?? 0) != 0)
                @php $repCf = (float) $carriedForwardBalance; @endphp
                <span class="mono" style="font-size: 10.5px; color: {{ $repCf >= 0 ? 'var(--emerald-dark)' : 'var(--coral-dark)' }}; font-weight: 700;">
                    {{ $repCf >= 0 ? '+' : '-' }}{{ $user->currency }}{{ number_format(abs($repCf), 2) }} carried from {{ $carriedFromLabel }}
                </span>
            @endif
            <span>
                @if((float)($incomeFundedSavings ?? 0) > 0)
                    Gross before savings: {{ $user->currency }}{{ number_format((float)($grossBalance ?? $netBalance), 2) }}
                @else
                    Reconciled Ledger Balance
                @endif
            </span>
        </div>
    </div>
    <div class="kpi-cell bg-mustard">
        <div class="kpi-label">Explicit Savings Recorded</div>
        <div class="kpi-amount">{{ $user->currency }}{{ number_format((float)$explicitSavings, 2) }}</div>
        <div class="kpi-footer">
            <span>From Income: {{ $user->currency }}{{ number_format((float)($incomeFundedSavings ?? 0), 2) }} • Free: {{ $user->currency }}{{ number_format((float)($freeCapitalSavings ?? 0), 2) }}</span>
        </div>
    </div>
</div>

<!-- FULL-WIDTH ITEMISED TRANSACTION STATEMENT CARD -->
@php
    $reportCategoryGroups = $transactions
        ->groupBy(fn ($tx) => $tx->type . '|' . ($tx->expense_category_id ?: 'uncat'))
        ->sortByDesc(fn ($items) => (float) $items->sum('amount'));
    $defaultExpandedReportCats = $reportCategoryGroups->count() <= 1;
    $statementInflowTotal = (float) $transactions->where('type', 'income')->sum('amount');
    $statementOutflowTotal = (float) $transactions->where('type', 'expense')->sum('amount');
    $statementNetTotal = $statementInflowTotal - $statementOutflowTotal;
@endphp
<section class="section-block theme-ivory">
    <div class="section-header">
        <div>
            <h3 class="section-title">Itemised Transaction Statement ({{ $startDate }} to {{ $endDate }})</h3>
            <div style="font-size: 12px; color: var(--text-muted); margin-top: 3px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <span>{{ $transactions->count() }} reconciled {{ \Illuminate\Support\Str::plural('record', $transactions->count()) }} across {{ $reportCategoryGroups->count() }} {{ \Illuminate\Support\Str::plural('category', $reportCategoryGroups->count()) }}</span>
                <span>•</span>
                <span class="mono" style="font-weight: 700; color: var(--emerald-dark);">Inflow: +{{ $user->currency }}{{ number_format($statementInflowTotal, 2) }}</span>
                <span>•</span>
                <span class="mono" style="font-weight: 700; color: var(--coral-dark);">Outflow: -{{ $user->currency }}{{ number_format($statementOutflowTotal, 2) }}</span>
                <span>•</span>
                <span class="mono" style="font-weight: 800; color: {{ $statementNetTotal >= 0 ? 'var(--blue)' : 'var(--coral-dark)' }};">
                    Statement Net: {{ $statementNetTotal >= 0 ? '+' : '-' }}{{ $user->currency }}{{ number_format(abs($statementNetTotal), 2) }}
                </span>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            @if($reportCategoryGroups->count() > 1)
                <button type="button" class="btn btn-ivory btn-sm" onclick="toggleAllReportCategories(true)">▾ Expand All</button>
                <button type="button" class="btn btn-ivory btn-sm" onclick="toggleAllReportCategories(false)">▸ Collapse All</button>
            @endif
            <button type="button" class="btn btn-plum btn-sm" onclick="openCategorySummaryModal()">
                Category Expenditure Summary ({{ count($categorySummary) }})
            </button>
        </div>
    </div>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ref</th>
                    <th>Description</th>
                    <th>Category</th>
                    <th>Method</th>
                    <th>Type</th>
                    <th style="text-align: right;">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($reportCategoryGroups as $catGroupKey => $catTxs)
                    @php
                        $firstCatTx = $catTxs->first();
                        $catName = $firstCatTx->category?->name ?? 'General';
                        $catColor = $firstCatTx->category?->color ?? '#2D9F78';
                        $catType = $firstCatTx->type;
                        $catTotal = $catTxs->sum(fn ($t) => (float) $t->amount);
                        $catCount = $catTxs->count();
                        $rCatDomId = 'rep_cat_' . md5($catGroupKey);
                    @endphp
                    <tr class="report-cat-header-row"
                        data-report-cat-header="{{ $rCatDomId }}"
                        onclick="toggleReportCategory('{{ $rCatDomId }}')"
                        style="background-color: var(--ivory-alt); cursor: pointer; border-top: 1px solid var(--ivory-border);">
                        <td colspan="7" style="padding: 10px 14px;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; width: 100%;">
                                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <span id="repChev_{{ $rCatDomId }}" class="mono" style="font-size: 12px; font-weight: 800; color: var(--plum); width: 14px; display: inline-block;">
                                        {{ $defaultExpandedReportCats ? '▾' : '▸' }}
                                    </span>
                                    <span class="cat-badge" style="background-color: #FFFFFF; border: 1px solid var(--ivory-border);">
                                        <span class="cat-swatch" style="background-color: {{ $catColor }};"></span>
                                        <strong>{{ $catName }}</strong>
                                    </span>
                                    <span class="mono" style="font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 9999px; background-color: {{ $catType === 'income' ? 'var(--emerald-soft)' : 'var(--coral-soft)' }}; color: {{ $catType === 'income' ? 'var(--emerald-dark)' : 'var(--coral-dark)' }}; text-transform: uppercase;">
                                        {{ $catType }}
                                    </span>
                                    <span style="font-size: 11.5px; color: var(--text-muted); font-weight: 600;">
                                        {{ $catCount }} {{ \Illuminate\Support\Str::plural('record', $catCount) }}
                                    </span>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                    <span class="mono" style="font-size: 12.5px; font-weight: 800; color: {{ $catType === 'income' ? 'var(--emerald-dark)' : 'var(--coral-dark)' }};">
                                        Category Total: {{ $catType === 'income' ? '+' : '-' }}{{ $user->currency }}{{ number_format($catTotal, 2) }}
                                    </span>
                                    <button type="button"
                                            id="repToggleBtn_{{ $rCatDomId }}"
                                            class="btn btn-ivory btn-sm"
                                            style="padding: 3px 9px; font-size: 10.5px;"
                                            onclick="event.stopPropagation(); toggleReportCategory('{{ $rCatDomId }}')">
                                        {{ $defaultExpandedReportCats ? 'Hide Rows (' . $catCount . ')' : 'Show Rows (' . $catCount . ')' }}
                                    </button>
                                </div>
                            </div>
                        </td>
                    </tr>
                    @foreach($catTxs as $tx)
                        <tr class="report-cat-item-row"
                            data-report-cat="{{ $rCatDomId }}"
                            style="{{ $defaultExpandedReportCats ? '' : 'display: none;' }}">
                            <td class="mono" style="font-size: 11.5px; white-space: nowrap;">{{ $tx->transaction_date->format('Y-m-d') }}</td>
                            <td class="mono" style="font-size: 11px; color: var(--text-muted); white-space: nowrap;">{{ $tx->reference_code }}</td>
                            <td>
                                <strong>{{ $tx->title }}</strong>
                                @if($tx->subcategory)
                                    <div style="font-size: 10.5px; color: var(--text-muted);">↳ {{ $tx->subcategory->name }}</div>
                                @endif
                            </td>
                            <td style="white-space: nowrap;">
                                <span class="cat-badge" style="background-color: var(--ivory-alt);">
                                    <span class="cat-swatch" style="background-color: {{ $catColor }};"></span>
                                    {{ $catName }}
                                </span>
                            </td>
                            <td style="color: var(--text-muted); white-space: nowrap;">{{ $tx->paymentMethod?->name ?? '—' }}</td>
                            <td style="white-space: nowrap;">
                                <span class="mono" style="font-size: 10.5px; font-weight: 700; padding: 3px 8px; border-radius: 9999px; background-color: {{ $tx->type === 'income' ? 'var(--emerald-soft)' : 'var(--coral-soft)' }}; color: {{ $tx->type === 'income' ? 'var(--emerald-dark)' : 'var(--coral-dark)' }}; text-transform: uppercase;">
                                    {{ $tx->type }}
                                </span>
                            </td>
                            <td class="mono" style="text-align: right; font-weight: 700; white-space: nowrap; color: {{ $tx->type === 'income' ? 'var(--emerald-dark)' : 'var(--coral-dark)' }};">
                                {{ $tx->type === 'income' ? '+' : '-' }}{{ $user->currency }}{{ number_format((float)$tx->amount, 2) }}
                            </td>
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; padding: 24px; color: var(--text-muted);">No transactions recorded in this date range.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<!-- MODAL: CATEGORY EXPENDITURE SUMMARY -->
<div id="categorySummaryModal" class="modal-backdrop" onclick="if(event.target === this) closeCategorySummaryModal()">
    <div class="modal-box" style="max-width: 600px;">
        <div class="modal-header">
            <div>
                <div style="font-size: 10.5px; color: #E5A93C; text-transform: uppercase; font-weight: 700;">Statement Breakdown ({{ $startDate }} → {{ $endDate }})</div>
                <h3 style="font-size: 16px;">Category Expenditure Summary</h3>
            </div>
            <button type="button" class="btn btn-coral btn-sm" onclick="closeCategorySummaryModal()">✕ Close</button>
        </div>
        <div class="modal-body" style="display: flex; flex-direction: column; gap: 14px;">
            @forelse($categorySummary as $cs)
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 5px;">
                        <span>
                            <span class="cat-swatch" style="background-color: {{ $cs['color'] }}; margin-right: 6px;"></span>
                            <strong>{{ $cs['name'] }}</strong>
                            <span style="color: var(--text-muted); font-size: 12px;">({{ $cs['count'] }}x)</span>
                        </span>
                        <span class="mono" style="font-weight: 700;">
                            {{ $user->currency }}{{ number_format((float)$cs['amount'], 2) }}
                            <span style="color: var(--text-muted); font-weight: 500;">({{ $cs['share_pct'] }}%)</span>
                        </span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-fill" style="width: {{ min(100, $cs['share_pct']) }}%; background-color: {{ $cs['color'] }};"></div>
                    </div>
                </div>
            @empty
                <div style="text-align: center; padding: 20px; color: var(--text-muted);">No expense categories recorded in this report period.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function syncReportDatesFromMonth(selectEl) {
        const opt = selectEl.options[selectEl.selectedIndex];
        const startInput = document.getElementById('reportStartDate');
        const endInput = document.getElementById('reportEndDate');
        if (!opt || !startInput || !endInput) return;

        const startVal = opt.getAttribute('data-start');
        const endVal = opt.getAttribute('data-end');
        if (startVal && endVal) {
            startInput.value = startVal;
            endInput.value = endVal;
        }
    }

    function clearReportMonthOnCustomDate() {
        const monthSelect = document.getElementById('reportMonthYear');
        if (monthSelect) {
            monthSelect.value = '';
        }
    }

    function toggleReportCategory(catId, forceExpand = null) {
        const rows = Array.from(document.querySelectorAll('.report-cat-item-row[data-report-cat="' + catId + '"]'));
        if (rows.length === 0) return;

        const isCurrentlyHidden = rows[0].style.display === 'none';
        const shouldExpand = forceExpand !== null ? forceExpand : isCurrentlyHidden;

        rows.forEach(function (r) {
            r.style.display = shouldExpand ? '' : 'none';
        });

        const chev = document.getElementById('repChev_' + catId);
        if (chev) {
            chev.textContent = shouldExpand ? '▾' : '▸';
        }

        const btn = document.getElementById('repToggleBtn_' + catId);
        if (btn) {
            btn.textContent = (shouldExpand ? 'Hide Rows (' : 'Show Rows (') + rows.length + ')';
        }
    }

    function toggleAllReportCategories(expand) {
        document.querySelectorAll('[data-report-cat-header]').forEach(function (hdr) {
            const catId = hdr.getAttribute('data-report-cat-header');
            if (catId) {
                toggleReportCategory(catId, expand);
            }
        });
    }

    function openCategorySummaryModal() {
        document.getElementById('categorySummaryModal')?.classList.add('open');
    }

    function closeCategorySummaryModal() {
        document.getElementById('categorySummaryModal')?.classList.remove('open');
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeCategorySummaryModal();
        }
    });
</script>
@endpush
