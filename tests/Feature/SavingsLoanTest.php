<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\FinancialGoal;
use App\Models\PaymentMethod;
use App\Models\SavingsLoan;
use App\Models\SavingsRecord;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SavingsLoanTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithGoals(): array
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $category = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Emergency & Repairs',
            'slug' => 'emergency-repairs',
            'type' => 'expense',
            'color' => '#E66D55',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'MTN MoMo',
            'type' => 'mobile_money',
        ]);

        $goal1 = FinancialGoal::create([
            'user_id' => $user->id,
            'title' => '6-Month Treasury Bill Emergency Reserve',
            'category' => 'Emergency Fund',
            'target_amount' => '45000.00',
            'current_amount' => '28500.00',
            'color' => '#2D9F78',
            'status' => 'active',
        ]);

        SavingsRecord::create([
            'user_id' => $user->id,
            'financial_goal_id' => $goal1->id,
            'payment_method_id' => $pm->id,
            'title' => 'Initial Reserve Deposit',
            'action_type' => 'deposit',
            'funding_source' => 'free_capital',
            'amount' => '28500.00',
            'record_date' => '2026-10-01',
            'vault_or_account' => $goal1->title,
        ]);

        $goal2 = FinancialGoal::create([
            'user_id' => $user->id,
            'title' => 'Aburi Ridge Land & Building Deposit',
            'category' => 'Real Estate',
            'target_amount' => '80000.00',
            'current_amount' => '34000.00',
            'color' => '#E5A93C',
            'status' => 'active',
        ]);

        SavingsRecord::create([
            'user_id' => $user->id,
            'financial_goal_id' => $goal2->id,
            'payment_method_id' => $pm->id,
            'title' => 'Initial Land Deposit',
            'action_type' => 'deposit',
            'funding_source' => 'free_capital',
            'amount' => '34000.00',
            'record_date' => '2026-10-01',
            'vault_or_account' => $goal2->title,
        ]);

        return [$user, $category, $pm, $goal1, $goal2];
    }

    public function test_full_savings_loan_lifecycle_borrow_expense_overdue_reschedule_and_repay(): void
    {
        [$user, $category, $pm, $goal1, $goal2] = $this->createUserWithGoals();

        // 1. Borrow GH¢6,000 split across 2 goals (4000 + 2000), due in the past to test overdue & reschedule
        $res = $this->actingAs($user)->post(route('savings.loans.store'), [
            'title' => 'Vehicle Engine Overhaul',
            'purpose' => 'Urgent repair covered from savings vaults',
            'borrowed_date' => now()->subDays(15)->toDateString(),
            'due_date' => now()->subDays(3)->toDateString(),
            'payment_method_id' => $pm->id,
            'record_as_expense' => '1',
            'expense_category_id' => $category->id,
            'allocations' => [
                ['financial_goal_id' => $goal1->id, 'amount' => '4000.00'],
                ['financial_goal_id' => $goal2->id, 'amount' => '2000.00'],
            ],
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $loan = SavingsLoan::with(['sources', 'events', 'expenseTransaction'])
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($loan);
        $this->assertSame('6000.00', (string) $loan->principal_amount);
        $this->assertSame('6000.00', (string) $loan->remaining_amount);
        $this->assertSame('active', $loan->status);
        $this->assertTrue($loan->is_overdue);
        $this->assertCount(2, $loan->sources);
        $this->assertCount(2, $loan->events); // disbursed + expensed

        // Goal balances deducted accurately
        $goal1->refresh();
        $goal2->refresh();
        $this->assertSame('24500.00', (string) $goal1->current_amount);
        $this->assertSame('32000.00', (string) $goal2->current_amount);

        // Linked Expense Transaction of 6000.00 created
        $this->assertNotNull($loan->expenseTransaction);
        $this->assertSame('6000.00', (string) $loan->expenseTransaction->amount);
        $this->assertSame('expense', $loan->expenseTransaction->type);

        // 2. Reschedule overdue due date to +14 days from today
        $newDueDate = now()->addDays(14)->toDateString();
        $resched = $this->actingAs($user)->post(route('savings.loans.reschedule', $loan), [
            'new_due_date' => $newDueDate,
            'reason' => 'Waiting on client invoice settlement',
        ]);
        $resched->assertRedirect();

        $loan->refresh();
        $this->assertSame($newDueDate, $loan->due_date->toDateString());
        $this->assertSame(1, $loan->reschedule_count);
        $this->assertFalse($loan->is_overdue);

        // 3. Partial repayment of GH¢2,500.00
        $repay1 = $this->actingAs($user)->post(route('savings.loans.repay', $loan), [
            'amount' => '2500.00',
            'repayment_date' => now()->toDateString(),
            'payment_method_id' => $pm->id,
            'funding_source' => 'monthly_income',
            'notes' => 'First installment',
        ]);
        $repay1->assertRedirect();

        $loan->refresh();
        $this->assertSame('2500.00', (string) $loan->repaid_amount);
        $this->assertSame('3500.00', (string) $loan->remaining_amount);
        $this->assertSame('partial', $loan->status);

        // 4. Final repayment of GH¢3,500.00
        $repay2 = $this->actingAs($user)->post(route('savings.loans.repay', $loan), [
            'amount' => '3500.00',
            'repayment_date' => now()->toDateString(),
            'payment_method_id' => $pm->id,
            'funding_source' => 'monthly_income',
            'notes' => 'Final settlement',
        ]);
        $repay2->assertRedirect();

        $loan->refresh();
        $goal1->refresh();
        $goal2->refresh();

        $this->assertSame('6000.00', (string) $loan->repaid_amount);
        $this->assertSame('0.00', (string) $loan->remaining_amount);
        $this->assertSame('repaid', $loan->status);
        // Both goals 100% restored to original balances!
        $this->assertSame('28500.00', (string) $goal1->current_amount);
        $this->assertSame('34000.00', (string) $goal2->current_amount);
        // Audit trail has 6 events: disbursed, expensed, rescheduled, repayment 1, repayment 2, settled
        $this->assertCount(6, $loan->events()->get());

        // Savings page renders the loan and process history cleanly
        $page = $this->actingAs($user)->get(route('savings.index'));
        $page->assertOk();
        $page->assertSee('Vehicle Engine Overhaul');
        $page->assertSee('100% RESTORED');
    }

    public function test_cannot_borrow_more_than_goal_available_balance(): void
    {
        [$user, $category, $pm, $goal1] = $this->createUserWithGoals();

        $res = $this->actingAs($user)->post(route('savings.loans.store'), [
            'title' => 'Over-limit Borrow',
            'borrowed_date' => now()->toDateString(),
            'due_date' => now()->addDays(15)->toDateString(),
            'payment_method_id' => $pm->id,
            'record_as_expense' => '1',
            'expense_category_id' => $category->id,
            'allocations' => [
                ['financial_goal_id' => $goal1->id, 'amount' => '50000.00'],
            ],
        ]);

        $res->assertSessionHasErrors('allocations');
        $this->assertSame(0, SavingsLoan::where('user_id', $user->id)->count());
        $this->assertSame(0, Transaction::where('user_id', $user->id)->count());
    }

    public function test_partial_immediate_expense_adds_remaining_loan_to_monthly_net_balance(): void
    {
        [$user, $category, $pm, $goal1] = $this->createUserWithGoals();

        // Give the user GH¢490.00 starting Monthly Net Balance (1000 income - 510 expense = 490)
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Monthly Income',
            'type' => 'income',
            'amount' => '1000.00',
            'currency' => 'GH¢',
            'transaction_date' => now()->toDateString(),
        ]);
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Earlier Spend',
            'type' => 'expense',
            'amount' => '510.00',
            'currency' => 'GH¢',
            'transaction_date' => now()->toDateString(),
        ]);

        // Borrow GH¢1,000 from Emergency Reserve: expense GH¢400 now, keep GH¢600 in Monthly Net Balance
        $res = $this->actingAs($user)->post(route('savings.loans.store'), [
            'title' => 'Short Term Bridge',
            'borrowed_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'payment_method_id' => $pm->id,
            'record_as_expense' => '1',
            'immediate_expense_amount' => '400.00',
            'expense_category_id' => $category->id,
            'allocations' => [
                ['financial_goal_id' => $goal1->id, 'amount' => '1000.00'],
            ],
        ]);

        $res->assertRedirect();

        $loan = SavingsLoan::where('user_id', $user->id)->first();
        $this->assertNotNull($loan);
        $this->assertSame('1000.00', (string) $loan->principal_amount);
        $this->assertSame('400.00', (string) $loan->immediate_expense_amount);
        $this->assertSame('600.00', (string) $loan->added_to_monthly_balance);

        // Expense transaction is only GH¢400.00
        $this->assertSame('400.00', (string) $loan->expenseTransaction->amount);

        // Monthly Net Balance is now 490 + 600 = 1090.00!
        $summary = app(\App\Services\UnifiedFinancialEngine::class)->getExecutiveSummary($user, now());
        $this->assertSame('1090.00', (string) $summary['current_balance']['current']);
        $this->assertSame('600.00', (string) $summary['current_balance']['savings_loan_added_to_balance']);

        // Edit the loan: rename title and adjust immediate expense from 400 -> 250 (750 added to balance)
        $editRes = $this->actingAs($user)->put(route('savings.loans.update', $loan), [
            'title' => 'Updated Bridge Loan',
            'purpose' => 'Adjusted split',
            'borrowed_date' => now()->toDateString(),
            'due_date' => now()->addDays(45)->toDateString(),
            'payment_method_id' => $pm->id,
            'immediate_expense_amount' => '250.00',
            'expense_category_id' => $category->id,
        ]);
        $editRes->assertRedirect();

        $loan->refresh();
        $this->assertSame('Updated Bridge Loan', $loan->title);
        $this->assertSame('250.00', (string) $loan->immediate_expense_amount);
        $this->assertSame('750.00', (string) $loan->added_to_monthly_balance);
        $this->assertSame('250.00', (string) $loan->expenseTransaction->amount);

        // Delete the loan and verify goal balance is fully restored and linked expense removed
        $delRes = $this->actingAs($user)->delete(route('savings.loans.destroy', $loan));
        $delRes->assertRedirect();

        $goal1->refresh();
        $this->assertSame('28500.00', (string) $goal1->current_amount);
        $this->assertSame(0, SavingsLoan::where('user_id', $user->id)->count());
    }
}
