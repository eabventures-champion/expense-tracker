<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\FinancialGoal;
use App\Models\SavingsLoan;
use App\Models\SavingsLoanEvent;
use App\Models\SavingsLoanSource;
use App\Models\SavingsRecord;
use App\Models\Transaction;
use App\Services\UnifiedFinancialEngine;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SavingsLoanController extends Controller
{
    /**
     * Take a self-loan from one or more Active Financial Goals,
     * withdraw from those goals, optionally expense into the transaction ledger,
     * and record the complete process audit trail.
     */
    public function store(Request $request)
    {
        $user = $this->currentUser();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'purpose' => ['nullable', 'string', 'max:600'],
            'borrowed_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:borrowed_date'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'record_as_expense' => ['nullable', 'boolean'],
            'immediate_expense_amount' => ['nullable', 'numeric', 'min:0'],
            'expense_category_id' => ['nullable', 'exists:expense_categories,id'],
            'expense_subcategory_id' => ['nullable', 'exists:expense_subcategories,id'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.financial_goal_id' => ['required', 'integer'],
            'allocations.*.amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Filter non-zero goal allocations and merge duplicate goal rows if any
        $rawAllocations = [];
        foreach ($validated['allocations'] as $row) {
            $amt = round((float) ($row['amount'] ?? 0), 2);
            if ($amt <= 0) {
                continue;
            }
            $gid = (int) $row['financial_goal_id'];
            $rawAllocations[$gid] = isset($rawAllocations[$gid])
                ? round($rawAllocations[$gid] + $amt, 2)
                : $amt;
        }

        if (empty($rawAllocations)) {
            throw ValidationException::withMessages([
                'allocations' => 'Enter a borrow amount for at least one Financial Goal.',
            ]);
        }

        $goalsById = FinancialGoal::where('user_id', $user->id)
            ->whereIn('id', array_keys($rawAllocations))
            ->get()
            ->keyBy('id');

        foreach ($rawAllocations as $gid => $amt) {
            $goal = $goalsById->get($gid);
            if (!$goal) {
                throw ValidationException::withMessages([
                    'allocations' => 'One of the selected financial goals could not be found.',
                ]);
            }
            if ($amt > (float) $goal->current_amount + 0.0001) {
                throw ValidationException::withMessages([
                    'allocations' => "Cannot borrow {$user->currency}" . number_format($amt, 2)
                        . " from '{$goal->title}' (available balance: {$user->currency}"
                        . number_format((float) $goal->current_amount, 2) . ").",
                ]);
            }
        }

        $refCode = 'SL-' . strtoupper(Str::random(6));
        $principalTotal = '0.00';
        foreach ($rawAllocations as $amt) {
            $principalTotal = UnifiedFinancialEngine::add($principalTotal, $amt);
        }

        $recordAsExpense = (bool) ($validated['record_as_expense'] ?? true);
        $immediateExpenseStr = '0.00';
        if ($recordAsExpense) {
            $immediateFloat = array_key_exists('immediate_expense_amount', $validated) && $validated['immediate_expense_amount'] !== null && $validated['immediate_expense_amount'] !== ''
                ? round((float) $validated['immediate_expense_amount'], 2)
                : (float) $principalTotal;

            if ($immediateFloat > (float) $principalTotal + 0.0001) {
                throw ValidationException::withMessages([
                    'immediate_expense_amount' => "Immediate expense amount cannot exceed total loan principal ({$user->currency}" . number_format((float) $principalTotal, 2) . ").",
                ]);
            }
            $immediateExpenseStr = number_format($immediateFloat, 2, '.', '');
        }

        if ((float) $immediateExpenseStr > 0 && empty($validated['expense_category_id'])) {
            throw ValidationException::withMessages([
                'expense_category_id' => 'Please select an expense category for the portion being expensed immediately.',
            ]);
        }

        $addedToBalanceStr = UnifiedFinancialEngine::sub($principalTotal, $immediateExpenseStr);
        if ((float) $addedToBalanceStr < 0) {
            $addedToBalanceStr = '0.00';
        }

        $borrowedDate = Carbon::parse($validated['borrowed_date']);
        $dueDate = Carbon::parse($validated['due_date']);

        DB::transaction(function () use (
            $user,
            $validated,
            $rawAllocations,
            $goalsById,
            $refCode,
            $principalTotal,
            $immediateExpenseStr,
            $addedToBalanceStr,
            $borrowedDate,
            $dueDate
        ) {
            $loan = SavingsLoan::create([
                'user_id' => $user->id,
                'reference_code' => $refCode,
                'title' => $validated['title'],
                'purpose' => $validated['purpose'] ?? null,
                'principal_amount' => $principalTotal,
                'immediate_expense_amount' => $immediateExpenseStr,
                'added_to_monthly_balance' => $addedToBalanceStr,
                'repaid_amount' => '0.00',
                'remaining_amount' => $principalTotal,
                'borrowed_date' => $borrowedDate->toDateString(),
                'original_due_date' => $dueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'status' => 'active',
                'reschedule_count' => 0,
                'payment_method_id' => $validated['payment_method_id'] ?? null,
                'notes' => $validated['purpose'] ?? null,
            ]);

            $sourceSummaries = [];
            $sourceMeta = [];

            foreach ($rawAllocations as $gid => $amt) {
                $goal = $goalsById->get($gid);
                $amtStr = number_format($amt, 2, '.', '');

                $withdrawalRecord = SavingsRecord::create([
                    'user_id' => $user->id,
                    'financial_goal_id' => $goal->id,
                    'payment_method_id' => $validated['payment_method_id'] ?? null,
                    'title' => "Savings Loan ({$refCode}): {$validated['title']}",
                    'action_type' => 'withdrawal',
                    'funding_source' => 'free_capital',
                    'amount' => $amtStr,
                    'record_date' => $borrowedDate->toDateString(),
                    'vault_or_account' => $goal->title,
                    'notes' => "Self-loan {$refCode} withdrawn from '{$goal->title}' • Repayment due {$dueDate->format('d M Y')}",
                ]);

                SavingsLoanSource::create([
                    'savings_loan_id' => $loan->id,
                    'financial_goal_id' => $goal->id,
                    'goal_title_snapshot' => $goal->title,
                    'goal_color_snapshot' => $goal->color ?: '#2D9F78',
                    'principal_taken' => $amtStr,
                    'repaid_amount' => '0.00',
                    'remaining_amount' => $amtStr,
                    'withdrawal_record_id' => $withdrawalRecord->id,
                ]);

                $this->recalculateGoalBalance($user->id, $goal->id);

                $sourceSummaries[] = "{$goal->title} ({$user->currency}" . number_format($amt, 2) . ")";
                $sourceMeta[] = [
                    'goal_id' => $goal->id,
                    'goal_title' => $goal->title,
                    'amount' => $amtStr,
                ];
            }

            $sourcesLine = implode(' + ', $sourceSummaries);

            SavingsLoanEvent::create([
                'savings_loan_id' => $loan->id,
                'user_id' => $user->id,
                'event_type' => 'disbursed',
                'title' => 'Loan Withdrawn from ' . count($rawAllocations) . ' Financial Goal(s)',
                'details' => "Withdrew {$user->currency}" . number_format((float) $principalTotal, 2)
                    . " from: {$sourcesLine}. Planned repayment due date: {$dueDate->format('d M Y')}.",
                'amount' => $principalTotal,
                'event_date' => $borrowedDate->toDateString(),
                'meta' => [
                    'reference_code' => $refCode,
                    'sources' => $sourceMeta,
                    'due_date' => $dueDate->toDateString(),
                ],
            ]);

            if ((float) $immediateExpenseStr > 0) {
                $cat = ExpenseCategory::find($validated['expense_category_id']);
                $tx = Transaction::create([
                    'user_id' => $user->id,
                    'expense_category_id' => $validated['expense_category_id'],
                    'expense_subcategory_id' => $validated['expense_subcategory_id'] ?? null,
                    'payment_method_id' => $validated['payment_method_id'] ?? null,
                    'title' => $validated['title'] . " (Savings Loan {$refCode})",
                    'type' => 'expense',
                    'amount' => $immediateExpenseStr,
                    'currency' => $user->currency,
                    'transaction_date' => $borrowedDate->toDateString(),
                    'transaction_time' => now()->format('H:i:s'),
                    'merchant_or_source' => 'Savings Vault Loan',
                    'reference_code' => $refCode,
                    'is_recurring' => false,
                    'notes' => "Expensed from Savings Vault Loan {$refCode} • Drawn from: {$sourcesLine} • Repayment Due: {$dueDate->format('d M Y')}"
                        . (!empty($validated['purpose']) ? " • Purpose: {$validated['purpose']}" : ''),
                ]);

                $loan->update(['expense_transaction_id' => $tx->id]);

                SavingsLoanEvent::create([
                    'savings_loan_id' => $loan->id,
                    'user_id' => $user->id,
                    'event_type' => 'expensed',
                    'title' => "Immediate Expense Posted to Ledger ({$refCode})",
                    'details' => "Posted {$user->currency}" . number_format((float) $immediateExpenseStr, 2)
                        . " expense under '" . ($cat?->name ?? 'Expense') . "' on {$borrowedDate->format('d M Y')}.",
                    'amount' => $immediateExpenseStr,
                    'event_date' => $borrowedDate->toDateString(),
                    'meta' => [
                        'transaction_id' => $tx->id,
                        'category_name' => $cat?->name,
                    ],
                ]);
            }

            if ((float) $addedToBalanceStr > 0) {
                SavingsLoanEvent::create([
                    'savings_loan_id' => $loan->id,
                    'user_id' => $user->id,
                    'event_type' => 'balance_funded',
                    'title' => 'Unused Loan Balance Added to Monthly Net Balance',
                    'details' => "Added {$user->currency}" . number_format((float) $addedToBalanceStr, 2)
                        . " directly to Monthly Net Balance for {$borrowedDate->format('F Y')} so it can be expended later as needed.",
                    'amount' => $addedToBalanceStr,
                    'event_date' => $borrowedDate->toDateString(),
                    'meta' => [
                        'month' => $borrowedDate->format('Y-m'),
                    ],
                ]);
            }
        });

        $parts = [];
        if ((float) $immediateExpenseStr > 0) {
            $parts[] = "{$user->currency}" . number_format((float) $immediateExpenseStr, 2) . ' expensed now';
        }
        if ((float) $addedToBalanceStr > 0) {
            $parts[] = "{$user->currency}" . number_format((float) $addedToBalanceStr, 2) . ' added to Monthly Net Balance';
        }

        return back()->with(
            'success',
            "Savings Vault Loan {$refCode} of {$user->currency}" . number_format((float) $principalTotal, 2)
            . " recorded (" . implode(' • ', $parts) . "). Planned repayment due {$dueDate->format('d M Y')}."
        );
    }

    /**
     * Repay part or all of a Savings Vault Loan and automatically restore the source goal vault(s).
     */
    public function repay(Request $request, SavingsLoan $loan)
    {
        $user = $this->currentUser();
        abort_if($loan->user_id !== $user->id, 403);

        if ($loan->status === 'repaid' || (float) $loan->remaining_amount <= 0) {
            return back()->with('success', "Loan {$loan->reference_code} is already fully repaid.");
        }

        $maxRemaining = round((float) $loan->remaining_amount, 2);
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . number_format($maxRemaining, 2, '.', '')],
            'repayment_date' => ['required', 'date'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'funding_source' => ['nullable', 'in:monthly_income,free_capital'],
            'target_source_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payAmountStr = number_format((float) $validated['amount'], 2, '.', '');
        $repaymentDate = Carbon::parse($validated['repayment_date']);
        $fundingSource = $validated['funding_source'] ?? 'monthly_income';
        $isSettled = false;
        $newRemainingStr = '0.00';

        DB::transaction(function () use (
            $loan,
            $user,
            $validated,
            $payAmountStr,
            $repaymentDate,
            $fundingSource,
            &$isSettled,
            &$newRemainingStr
        ) {
            $lockedLoan = SavingsLoan::with('sources.financialGoal')
                ->where('id', $loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedLoan->status === 'repaid' || (float) $lockedLoan->remaining_amount <= 0) {
                $isSettled = true;
                return;
            }

            $unpaidSources = $lockedLoan->sources
                ->filter(fn (SavingsLoanSource $s) => (float) $s->remaining_amount > 0)
                ->values();

            // Order sources: if target_source_id is chosen, prioritize it first
            $targetSourceId = !empty($validated['target_source_id']) ? (int) $validated['target_source_id'] : null;
            if ($targetSourceId) {
                $unpaidSources = $unpaidSources
                    ->sortByDesc(fn (SavingsLoanSource $s) => $s->id === $targetSourceId ? 1 : 0)
                    ->values();
            }

            $amountLeftToDistribute = (float) $payAmountStr;
            $restoredDescriptions = [];
            $restoredMeta = [];

            foreach ($unpaidSources as $source) {
                if ($amountLeftToDistribute <= 0.0001) {
                    break;
                }

                $sourceRem = (float) $source->remaining_amount;
                $portion = round(min($amountLeftToDistribute, $sourceRem), 2);
                if ($portion <= 0) {
                    continue;
                }

                $portionStr = number_format($portion, 2, '.', '');
                $amountLeftToDistribute = round($amountLeftToDistribute - $portion, 2);
                $sourceGoalTitle = $source->financialGoal?->title ?? $source->goal_title_snapshot;

                SavingsRecord::create([
                    'user_id' => $user->id,
                    'financial_goal_id' => $source->financial_goal_id,
                    'payment_method_id' => $validated['payment_method_id'] ?? $lockedLoan->payment_method_id,
                    'title' => "Loan Repayment ({$lockedLoan->reference_code}): {$lockedLoan->title}",
                    'action_type' => 'deposit',
                    'funding_source' => $fundingSource,
                    'amount' => $portionStr,
                    'record_date' => $repaymentDate->toDateString(),
                    'vault_or_account' => $sourceGoalTitle,
                    'notes' => "Restored to '{$sourceGoalTitle}' from Savings Loan {$lockedLoan->reference_code}"
                        . (!empty($validated['notes']) ? " • {$validated['notes']}" : ''),
                ]);

                $newSourceRepaid = UnifiedFinancialEngine::add($source->repaid_amount, $portionStr);
                $newSourceRem = UnifiedFinancialEngine::sub($source->principal_taken, $newSourceRepaid);
                if ((float) $newSourceRem < 0) {
                    $newSourceRem = '0.00';
                }

                $source->update([
                    'repaid_amount' => $newSourceRepaid,
                    'remaining_amount' => $newSourceRem,
                ]);

                if ($source->financial_goal_id) {
                    $this->recalculateGoalBalance($user->id, (int) $source->financial_goal_id);
                }

                $restoredDescriptions[] = "{$sourceGoalTitle} (+{$user->currency}" . number_format($portion, 2) . ")";
                $restoredMeta[] = [
                    'goal_id' => $source->financial_goal_id,
                    'goal_title' => $sourceGoalTitle,
                    'amount' => $portionStr,
                ];
            }

            $newRepaidStr = UnifiedFinancialEngine::add($lockedLoan->repaid_amount, $payAmountStr);
            $newRemainingStr = UnifiedFinancialEngine::sub($lockedLoan->principal_amount, $newRepaidStr);
            if ((float) $newRemainingStr <= 0.00) {
                $newRemainingStr = '0.00';
                $isSettled = true;
            }

            $lockedLoan->update([
                'repaid_amount' => $newRepaidStr,
                'remaining_amount' => $newRemainingStr,
                'status' => $isSettled ? 'repaid' : 'partial',
                'repaid_at' => $isSettled ? $repaymentDate->toDateString() : null,
            ]);

            $fundingLabel = $fundingSource === 'free_capital' ? 'Free / External Capital' : 'Monthly Income';
            SavingsLoanEvent::create([
                'savings_loan_id' => $lockedLoan->id,
                'user_id' => $user->id,
                'event_type' => 'repayment',
                'title' => $isSettled ? 'Final Loan Repayment Posted' : 'Partial Loan Repayment Posted',
                'details' => "Repaid {$user->currency}" . number_format((float) $payAmountStr, 2)
                    . " ({$fundingLabel}) → Restored to: " . implode(', ', $restoredDescriptions)
                    . ($isSettled ? '.' : " • Remaining balance: {$user->currency}" . number_format((float) $newRemainingStr, 2) . '.')
                    . (!empty($validated['notes']) ? " • Note: {$validated['notes']}" : ''),
                'amount' => $payAmountStr,
                'event_date' => $repaymentDate->toDateString(),
                'meta' => [
                    'funding_source' => $fundingSource,
                    'restored_sources' => $restoredMeta,
                    'remaining_after' => $newRemainingStr,
                ],
            ]);

            if ($isSettled) {
                SavingsLoanEvent::create([
                    'savings_loan_id' => $lockedLoan->id,
                    'user_id' => $user->id,
                    'event_type' => 'settled',
                    'title' => 'Loan 100% Repaid & Savings Vaults Restored',
                    'details' => "All {$user->currency}" . number_format((float) $lockedLoan->principal_amount, 2)
                        . " borrowed on {$lockedLoan->borrowed_date->format('d M Y')} has been completely returned to your savings goals.",
                    'amount' => $lockedLoan->principal_amount,
                    'event_date' => $repaymentDate->toDateString(),
                    'meta' => ['completed' => true],
                ]);
            }
        });

        if ($isSettled) {
            return back()->with(
                'success',
                "Loan {$loan->reference_code} is now 100% repaid! {$user->currency}" . number_format((float) $payAmountStr, 2)
                . " has been restored back into your savings goal vault(s)."
            );
        }

        return back()->with(
            'success',
            "Repayment of {$user->currency}" . number_format((float) $payAmountStr, 2)
            . " restored to your savings goal(s). Remaining loan balance: {$user->currency}"
            . number_format((float) $newRemainingStr, 2) . "."
        );
    }

    /**
     * Reschedule the repayment due date (especially when a loan is overdue or needs an extension).
     */
    public function reschedule(Request $request, SavingsLoan $loan)
    {
        $user = $this->currentUser();
        abort_if($loan->user_id !== $user->id, 403);

        if ($loan->status === 'repaid') {
            return back()->with('success', "Loan {$loan->reference_code} is already fully repaid.");
        }

        $validated = $request->validate([
            'new_due_date' => ['required', 'date', 'after_or_equal:' . $loan->borrowed_date->toDateString()],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $oldDueLabel = $loan->due_date->format('d M Y');
        $newDueCarbon = Carbon::parse($validated['new_due_date']);
        $wasOverdue = $loan->is_overdue;

        DB::transaction(function () use ($loan, $user, $validated, $oldDueLabel, $newDueCarbon, $wasOverdue) {
            $loan->update([
                'due_date' => $newDueCarbon->toDateString(),
                'reschedule_count' => ((int) $loan->reschedule_count) + 1,
            ]);

            SavingsLoanEvent::create([
                'savings_loan_id' => $loan->id,
                'user_id' => $user->id,
                'event_type' => 'rescheduled',
                'title' => $wasOverdue ? 'Overdue Repayment Date Rescheduled' : 'Repayment Due Date Rescheduled',
                'details' => "Changed repayment due date from {$oldDueLabel} → {$newDueCarbon->format('d M Y')}."
                    . (!empty($validated['reason']) ? " Reason: {$validated['reason']}" : ''),
                'amount' => $loan->remaining_amount,
                'event_date' => now()->toDateString(),
                'meta' => [
                    'old_due_date' => $oldDueLabel,
                    'new_due_date' => $newDueCarbon->toDateString(),
                    'was_overdue' => $wasOverdue,
                    'reason' => $validated['reason'] ?? null,
                ],
            ]);
        });

        return back()->with(
            'success',
            "Loan {$loan->reference_code} repayment due date rescheduled from {$oldDueLabel} to {$newDueCarbon->format('d M Y')}."
        );
    }

    /**
     * Edit an existing Savings Vault Loan's metadata, dates, payment method,
     * and immediate-expense vs monthly-balance split, keeping linked records in sync.
     */
    public function update(Request $request, SavingsLoan $loan)
    {
        $user = $this->currentUser();
        abort_if($loan->user_id !== $user->id, 403);

        $principalFloat = round((float) $loan->principal_amount, 2);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'purpose' => ['nullable', 'string', 'max:600'],
            'borrowed_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:borrowed_date'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'immediate_expense_amount' => ['nullable', 'numeric', 'min:0', 'max:' . number_format($principalFloat, 2, '.', '')],
            'expense_category_id' => ['nullable', 'exists:expense_categories,id'],
            'expense_subcategory_id' => ['nullable', 'exists:expense_subcategories,id'],
        ]);

        $immediateFloat = array_key_exists('immediate_expense_amount', $validated) && $validated['immediate_expense_amount'] !== null && $validated['immediate_expense_amount'] !== ''
            ? round((float) $validated['immediate_expense_amount'], 2)
            : 0.00;

        if ($immediateFloat > 0 && empty($validated['expense_category_id'])) {
            throw ValidationException::withMessages([
                'expense_category_id' => 'Please select an expense category for the portion expensed immediately.',
            ]);
        }

        $immediateStr = number_format($immediateFloat, 2, '.', '');
        $addedToBalanceStr = UnifiedFinancialEngine::sub($loan->principal_amount, $immediateStr);
        if ((float) $addedToBalanceStr < 0) {
            $addedToBalanceStr = '0.00';
        }

        $borrowedDate = Carbon::parse($validated['borrowed_date']);
        $dueDate = Carbon::parse($validated['due_date']);

        DB::transaction(function () use (
            $loan,
            $user,
            $validated,
            $immediateStr,
            $addedToBalanceStr,
            $borrowedDate,
            $dueDate
        ) {
            $lockedLoan = SavingsLoan::with(['sources.financialGoal', 'expenseTransaction'])
                ->where('id', $loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $dueChanged = $lockedLoan->due_date->toDateString() !== $dueDate->toDateString();

            $lockedLoan->update([
                'title' => $validated['title'],
                'purpose' => $validated['purpose'] ?? null,
                'notes' => $validated['purpose'] ?? null,
                'borrowed_date' => $borrowedDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'reschedule_count' => $dueChanged ? ((int) $lockedLoan->reschedule_count) + 1 : $lockedLoan->reschedule_count,
                'payment_method_id' => $validated['payment_method_id'] ?? null,
                'immediate_expense_amount' => $immediateStr,
                'added_to_monthly_balance' => $addedToBalanceStr,
            ]);

            // Keep linked withdrawal SavingsRecords synced with title, date & payment method
            foreach ($lockedLoan->sources as $source) {
                if ($source->withdrawal_record_id) {
                    $goalTitle = $source->financialGoal?->title ?? $source->goal_title_snapshot;
                    SavingsRecord::where('id', $source->withdrawal_record_id)
                        ->where('user_id', $user->id)
                        ->update([
                            'title' => "Savings Loan ({$lockedLoan->reference_code}): {$validated['title']}",
                            'payment_method_id' => $validated['payment_method_id'] ?? null,
                            'record_date' => $borrowedDate->toDateString(),
                            'vault_or_account' => $goalTitle,
                            'notes' => "Self-loan {$lockedLoan->reference_code} withdrawn from '{$goalTitle}' • Repayment due {$dueDate->format('d M Y')}",
                        ]);
                }
            }

            // Sync linked immediate expense Transaction (update, create, or remove if set to 0)
            $sourcesLine = $lockedLoan->sources->map(function (SavingsLoanSource $s) use ($user) {
                $gTitle = $s->financialGoal?->title ?? $s->goal_title_snapshot;
                return "{$gTitle} ({$user->currency}" . number_format((float) $s->principal_taken, 2) . ")";
            })->implode(' + ');

            if ((float) $immediateStr > 0) {
                $txPayload = [
                    'expense_category_id' => $validated['expense_category_id'],
                    'expense_subcategory_id' => $validated['expense_subcategory_id'] ?? null,
                    'payment_method_id' => $validated['payment_method_id'] ?? null,
                    'title' => $validated['title'] . " (Savings Loan {$lockedLoan->reference_code})",
                    'amount' => $immediateStr,
                    'transaction_date' => $borrowedDate->toDateString(),
                    'notes' => "Expensed from Savings Vault Loan {$lockedLoan->reference_code} • Drawn from: {$sourcesLine} • Repayment Due: {$dueDate->format('d M Y')}"
                        . (!empty($validated['purpose']) ? " • Purpose: {$validated['purpose']}" : ''),
                ];

                if ($lockedLoan->expenseTransaction) {
                    $lockedLoan->expenseTransaction->update($txPayload);
                } else {
                    $tx = Transaction::create(array_merge($txPayload, [
                        'user_id' => $user->id,
                        'type' => 'expense',
                        'currency' => $user->currency,
                        'transaction_time' => now()->format('H:i:s'),
                        'merchant_or_source' => 'Savings Vault Loan',
                        'reference_code' => $lockedLoan->reference_code,
                        'is_recurring' => false,
                    ]));
                    $lockedLoan->update(['expense_transaction_id' => $tx->id]);
                }
            } elseif ($lockedLoan->expenseTransaction) {
                $oldTx = $lockedLoan->expenseTransaction;
                $lockedLoan->update(['expense_transaction_id' => null]);
                $oldTx->delete();
            }

            SavingsLoanEvent::create([
                'savings_loan_id' => $lockedLoan->id,
                'user_id' => $user->id,
                'event_type' => 'edited',
                'title' => 'Loan Details Updated',
                'details' => "Updated '{$validated['title']}' • Expensed Now: {$user->currency}"
                    . number_format((float) $immediateStr, 2)
                    . " • Added to Monthly Balance: {$user->currency}"
                    . number_format((float) $addedToBalanceStr, 2)
                    . " • Due {$dueDate->format('d M Y')}.",
                'amount' => $lockedLoan->principal_amount,
                'event_date' => now()->toDateString(),
                'meta' => [
                    'immediate_expense_amount' => $immediateStr,
                    'added_to_monthly_balance' => $addedToBalanceStr,
                    'due_date' => $dueDate->toDateString(),
                ],
            ]);
        });

        return back()->with('success', "Savings Vault Loan {$loan->reference_code} updated.");
    }

    /**
     * Delete a Savings Vault Loan and reverse its linked withdrawal/expense entries,
     * restoring affected Financial Goal balances.
     */
    public function destroy(SavingsLoan $loan)
    {
        $user = $this->currentUser();
        abort_if($loan->user_id !== $user->id, 403);

        $refCode = $loan->reference_code;

        DB::transaction(function () use ($loan, $user) {
            $lockedLoan = SavingsLoan::with(['sources', 'expenseTransaction'])
                ->where('id', $loan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $affectedGoalIds = [];

            foreach ($lockedLoan->sources as $source) {
                if ($source->financial_goal_id) {
                    $affectedGoalIds[] = (int) $source->financial_goal_id;
                }
                if ($source->withdrawal_record_id) {
                    SavingsRecord::where('id', $source->withdrawal_record_id)
                        ->where('user_id', $user->id)
                        ->delete();
                }
            }

            // Also remove any repayment deposits recorded specifically for this loan reference
            SavingsRecord::where('user_id', $user->id)
                ->where('title', 'like', "Loan Repayment ({$lockedLoan->reference_code}):%")
                ->delete();

            if ($lockedLoan->expenseTransaction) {
                $oldTx = $lockedLoan->expenseTransaction;
                $lockedLoan->update(['expense_transaction_id' => null]);
                $oldTx->delete();
            }

            $lockedLoan->delete();

            foreach (array_unique($affectedGoalIds) as $gid) {
                $this->recalculateGoalBalance($user->id, $gid);
            }
        });

        return back()->with('success', "Savings Vault Loan {$refCode} deleted and linked goal balances restored.");
    }

    private function recalculateGoalBalance(int $userId, int $goalId): void
    {
        $goal = FinancialGoal::where('user_id', $userId)->find($goalId);
        if (!$goal) {
            return;
        }

        $records = SavingsRecord::where('user_id', $userId)
            ->where('financial_goal_id', $goal->id)
            ->get();

        $deposits = $records->where('action_type', 'deposit')->sum(fn ($r) => (float) $r->amount);
        $withdrawals = $records->where('action_type', 'withdrawal')->sum(fn ($r) => (float) $r->amount);
        $netCurrent = max(0, $deposits - $withdrawals);
        $targetAmt = (float) $goal->target_amount;

        $goal->update([
            'current_amount' => number_format($netCurrent, 2, '.', ''),
            'status' => $goal->status === 'archived'
                ? 'archived'
                : ($netCurrent >= $targetAmt ? 'achieved' : 'active'),
        ]);
    }
}
