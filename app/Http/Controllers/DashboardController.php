<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Budget;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\RecurringInstallment;
use App\Models\RecurringTransaction;
use App\Models\SavingsLoan;
use App\Models\Transaction;
use App\Services\SpendingInsightsService;
use App\Services\UnifiedFinancialEngine;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(
        private readonly UnifiedFinancialEngine $engine,
        private readonly SpendingInsightsService $insightsService
    ) {}

    public function index(Request $request)
    {
        $user = $this->currentUser();

        $now = now();
        $startDateParam = $request->query('start_date');
        $endDateParam = $request->query('end_date');

        if ($startDateParam && $endDateParam) {
            $startCarbon = Carbon::parse($startDateParam);
            $endCarbon = Carbon::parse($endDateParam);
            if ($startCarbon->gt($endCarbon)) {
                [$startCarbon, $endCarbon] = [$endCarbon, $startCarbon];
            }
            $horizonStartDate = $startCarbon->toDateString();
            $horizonEndDate = $endCarbon->toDateString();
            // If viewing the current calendar month (1st to last day), anchor "Today" to today; otherwise anchor to the end of the chosen range
            $isCurrentFullMonth = $horizonStartDate === $now->copy()->startOfMonth()->toDateString()
                && $horizonEndDate === $now->copy()->endOfMonth()->toDateString();
            $referenceCarbon = $isCurrentFullMonth ? $now->copy() : $endCarbon->copy();
            $selectedDate = $referenceCarbon->toDateString();
            $selectedYear = (int) $request->query('year', $endCarbon->year);
            $selectedMonth = (int) $request->query('month', $endCarbon->month);
        } else {
            $selectedDate = $request->query('date', $now->toDateString());
            $referenceCarbon = Carbon::parse($selectedDate);
            $selectedYear = (int) $request->query('year', $referenceCarbon->year);
            $selectedMonth = (int) $request->query('month', $referenceCarbon->month);
            $horizonStartDate = $referenceCarbon->copy()->startOfMonth()->toDateString();
            $horizonEndDate = $referenceCarbon->copy()->endOfMonth()->toDateString();
        }
        $activePeriod = $request->query('period', 'monthly'); // daily, weekly, monthly, quarterly, yearly

        $summary = $this->engine->getExecutiveSummary($user, $referenceCarbon, $horizonStartDate, $horizonEndDate);
        $explorer = $this->engine->getSpendingBreakdownExplorer($user, $selectedYear, $selectedMonth);
        $monthlyOverview = $this->engine->getMonthlyOverview($user, $selectedYear, $selectedMonth);
        $weeklyOverview = $this->engine->getWeeklyOverview($user, $selectedDate);
        $yearlyOverview = $this->engine->getYearlyOverview($user, $selectedYear);
        $insights = $this->insightsService->generateInsights($user, $referenceCarbon);

        $allUserRecentTransactions = Transaction::with(['category', 'subcategory', 'paymentMethod', 'receipts'])
            ->where('user_id', $user->id)
            ->orderByDesc('transaction_date')
            ->orderByDesc('transaction_time')
            ->orderByDesc('id')
            ->get();

        $recentTransactions = $allUserRecentTransactions
            ->groupBy(fn (Transaction $t) => preg_replace('/\s+/', ' ', strtolower(trim((string) $t->title))) . '|' . $t->type)
            ->take(10)
            ->flatten(1)
            ->values();

        // Period-specific transaction lists for the clickable KPI card modals (Today, Yesterday, This Week, This Month/Range, This Year, Period Income)
        $todayDateStr = $referenceCarbon->toDateString();
        $yesterdayDateStr = $referenceCarbon->copy()->subDay()->toDateString();
        $weekStartStr = $referenceCarbon->copy()->startOfWeek(Carbon::SUNDAY)->toDateString();
        $weekEndStr = $referenceCarbon->copy()->endOfWeek(Carbon::SATURDAY)->toDateString();
        $monthStartStr = $horizonStartDate;
        $monthEndStr = $horizonEndDate;
        $yearStartStr = $referenceCarbon->copy()->startOfYear()->toDateString();
        $yearEndStr = $referenceCarbon->copy()->endOfYear()->toDateString();

        $kpiExpensesYear = Transaction::with(['category', 'subcategory', 'paymentMethod'])
            ->where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$yearStartStr, $yearEndStr])
            ->orderByDesc('transaction_date')
            ->orderByDesc('transaction_time')
            ->orderByDesc('id')
            ->get();

        if ($monthStartStr < $yearStartStr || $monthEndStr > $yearEndStr) {
            $kpiExpensesMonth = Transaction::with(['category', 'subcategory', 'paymentMethod'])
                ->where('user_id', $user->id)
                ->where('type', 'expense')
                ->whereBetween('transaction_date', [$monthStartStr, $monthEndStr])
                ->orderByDesc('transaction_date')
                ->orderByDesc('transaction_time')
                ->orderByDesc('id')
                ->get();
        } else {
            $kpiExpensesMonth = $kpiExpensesYear->filter(function (Transaction $tx) use ($monthStartStr, $monthEndStr) {
                $d = $tx->transaction_date->toDateString();
                return $d >= $monthStartStr && $d <= $monthEndStr;
            })->values();
        }

        if ($weekStartStr < $yearStartStr || $weekEndStr > $yearEndStr) {
            $kpiExpensesWeek = Transaction::with(['category', 'subcategory', 'paymentMethod'])
                ->where('user_id', $user->id)
                ->where('type', 'expense')
                ->whereBetween('transaction_date', [$weekStartStr, $weekEndStr])
                ->orderByDesc('transaction_date')
                ->orderByDesc('transaction_time')
                ->orderByDesc('id')
                ->get();
        } else {
            $kpiExpensesWeek = $kpiExpensesYear->filter(function (Transaction $tx) use ($weekStartStr, $weekEndStr) {
                $d = $tx->transaction_date->toDateString();
                return $d >= $weekStartStr && $d <= $weekEndStr;
            })->values();
        }

        $kpiExpensesToday = $kpiExpensesYear->filter(function (Transaction $tx) use ($todayDateStr) {
            return $tx->transaction_date->toDateString() === $todayDateStr;
        })->values();

        if ($yesterdayDateStr < $yearStartStr || $yesterdayDateStr > $yearEndStr) {
            $kpiExpensesYesterday = Transaction::with(['category', 'subcategory', 'paymentMethod'])
                ->where('user_id', $user->id)
                ->where('type', 'expense')
                ->whereBetween('transaction_date', [$yesterdayDateStr, $yesterdayDateStr])
                ->orderByDesc('transaction_date')
                ->orderByDesc('transaction_time')
                ->orderByDesc('id')
                ->get();
        } else {
            $kpiExpensesYesterday = $kpiExpensesYear->filter(function (Transaction $tx) use ($yesterdayDateStr) {
                return $tx->transaction_date->toDateString() === $yesterdayDateStr;
            })->values();
        }

        $kpiIncomeMonth = Transaction::with(['category', 'subcategory', 'paymentMethod'])
            ->where('user_id', $user->id)
            ->where('type', 'income')
            ->whereBetween('transaction_date', [$monthStartStr, $monthEndStr])
            ->orderByDesc('transaction_date')
            ->orderByDesc('transaction_time')
            ->orderByDesc('id')
            ->get();

        $activeBudget = Budget::with('categoryAllocations.category')
            ->where('user_id', $user->id)
            ->where('period_type', 'monthly')
            ->where('year', $selectedYear)
            ->where('month', $selectedMonth)
            ->first();

        $upcomingRecurring = RecurringTransaction::with(['category', 'paymentMethod'])
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->orderBy('next_due_date')
            ->limit(5)
            ->get();

        $partialInstallments = RecurringInstallment::with(['recurringTransaction.category', 'recurringTransaction.paymentMethod'])
            ->where('user_id', $user->id)
            ->where('status', 'partial')
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date')
            ->get();

        $activeSavingsLoans = SavingsLoan::where('user_id', $user->id)
            ->where('status', '!=', 'repaid')
            ->where('remaining_amount', '>', 0)
            ->orderBy('due_date')
            ->get();

        $categories = ExpenseCategory::with('subcategories')
            ->where('user_id', $user->id)
            ->orderBy('sort_order')
            ->get();

        $paymentMethods = PaymentMethod::where('user_id', $user->id)->get();
        $notifications = AppNotification::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        return view('dashboard', compact(
            'user',
            'selectedYear',
            'selectedMonth',
            'selectedDate',
            'horizonStartDate',
            'horizonEndDate',
            'activePeriod',
            'summary',
            'explorer',
            'monthlyOverview',
            'weeklyOverview',
            'yearlyOverview',
            'insights',
            'recentTransactions',
            'kpiExpensesToday',
            'kpiExpensesYesterday',
            'kpiExpensesWeek',
            'kpiExpensesMonth',
            'kpiExpensesYear',
            'kpiIncomeMonth',
            'activeBudget',
            'upcomingRecurring',
            'partialInstallments',
            'activeSavingsLoans',
            'categories',
            'paymentMethods',
            'notifications'
        ));
    }
}
