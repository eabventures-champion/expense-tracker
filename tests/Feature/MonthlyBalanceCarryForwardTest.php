<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use App\Services\UnifiedFinancialEngine;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class MonthlyBalanceCarryForwardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_previous_month_net_balance_carries_forward_and_absorbs_new_month_expenses(): void
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $expenseCat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Living Expenses',
            'slug' => 'living-expenses',
            'type' => 'expense',
            'color' => '#E66D55',
        ]);

        $incomeCat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Salary',
            'slug' => 'salary',
            'type' => 'income',
            'color' => '#2D9F78',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'MTN MoMo',
            'type' => 'mobile_money',
        ]);

        // November 2026: Income GH¢10,101.00 - Expense GH¢9,888.13 = GH¢212.87 net balance
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $incomeCat->id,
            'payment_method_id' => $pm->id,
            'title' => 'November Income',
            'type' => 'income',
            'amount' => '10101.00',
            'transaction_date' => '2026-11-05',
            'transaction_time' => '09:00:00',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $expenseCat->id,
            'payment_method_id' => $pm->id,
            'title' => 'November Expenses',
            'type' => 'expense',
            'amount' => '9888.13',
            'transaction_date' => '2026-11-29',
            'transaction_time' => '15:00:00',
        ]);

        // December 2026: GH¢0.00 income, GH¢135.00 expenses -> Net should be 212.87 - 135.00 = 77.87
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $expenseCat->id,
            'payment_method_id' => $pm->id,
            'title' => 'December Groceries',
            'type' => 'expense',
            'amount' => '135.00',
            'transaction_date' => '2026-12-02',
            'transaction_time' => '11:00:00',
        ]);

        // January 2027: GH¢0.00 income, GH¢50.00 expenses -> Carry 77.87 - 50.00 = 27.87
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $expenseCat->id,
            'payment_method_id' => $pm->id,
            'title' => 'January Transport',
            'type' => 'expense',
            'amount' => '50.00',
            'transaction_date' => '2027-01-03',
            'transaction_time' => '08:30:00',
        ]);

        /** @var UnifiedFinancialEngine $engine */
        $engine = app(UnifiedFinancialEngine::class);

        // November check
        $novSummary = $engine->getExecutiveSummary($user, Carbon::parse('2026-11-29'));
        $this->assertSame('0.00', $novSummary['current_balance']['carried_forward']);
        $this->assertSame('212.87', $novSummary['current_balance']['current']);

        // December check
        $decSummary = $engine->getExecutiveSummary($user, Carbon::parse('2026-12-02'));
        $this->assertSame('212.87', $decSummary['current_balance']['carried_forward']);
        $this->assertSame('Nov', $decSummary['current_balance']['carried_from_label']);
        $this->assertSame('-135.00', $decSummary['current_balance']['this_month_net']);
        $this->assertSame('77.87', $decSummary['current_balance']['current']);
        $this->assertSame('212.87', $decSummary['current_balance']['previous']);

        // January check (multi-month carry-forward across year boundary)
        $janSummary = $engine->getExecutiveSummary($user, Carbon::parse('2027-01-03'));
        $this->assertSame('77.87', $janSummary['current_balance']['carried_forward']);
        $this->assertSame('Dec', $janSummary['current_balance']['carried_from_label']);
        $this->assertSame('27.87', $janSummary['current_balance']['current']);

        // Monthly overview check
        $decMonthly = $engine->getMonthlyOverview($user, 2026, 12);
        $this->assertSame('212.87', $decMonthly['carried_forward']);
        $this->assertSame('77.87', $decMonthly['net_cash_flow']);

        // Dashboard view renders carried forward balance and resulting surplus
        $dashboard = $this->actingAs($user)->get('/dashboard?date=2026-12-02&month=12&year=2026');
        $dashboard->assertOk();
        $dashboard->assertSee('GH¢77.87');
        $dashboard->assertSee('+GH¢212.87 carried from Nov');
        $dashboard->assertSee('Dec net: -GH¢135.00');

        // Period Explorer Monthly tab renders carried forward balance
        $tracking = $this->actingAs($user)->get('/tracking?tab=monthly&year=2026&month=12');
        $tracking->assertOk();
        $tracking->assertSee('Net Balance: GH¢77.87');
        $tracking->assertSee('+GH¢212.87 carried from Nov');

        // Expenses & Receipts for November shows real November income (not GH¢0.00) and GH¢212.87 net
        $novExpenses = $this->actingAs($user)->get('/expenses?start_date=2026-11-01&end_date=2026-11-30');
        $novExpenses->assertOk();
        $novExpenses->assertSee('GH¢9,888.13');
        $novExpenses->assertSee('GH¢10,101.00');
        $novExpenses->assertSee('GH¢212.87');

        // Income Records for November also shows real November expenses and GH¢212.87 net
        $novIncome = $this->actingAs($user)->get('/income?start_date=2026-11-01&end_date=2026-11-30');
        $novIncome->assertOk();
        $novIncome->assertSee('GH¢9,888.13');
        $novIncome->assertSee('GH¢10,101.00');
        $novIncome->assertSee('GH¢212.87');

        // Expenses & Receipts Filtered Net Cash Flow also includes carried forward balance
        $expenses = $this->actingAs($user)->get('/expenses?start_date=2026-12-01&end_date=2026-12-31');
        $expenses->assertOk();
        $expenses->assertSee('GH¢77.87');
        $expenses->assertSee('+GH¢212.87 carried from Nov');

        // Filtering by Month & Year (e.g., only Nov 2026 or only Dec 2026)
        $onlyNov = $this->actingAs($user)->get('/expenses?month_year=2026-11');
        $onlyNov->assertOk();
        $onlyNov->assertSee('Period: 2026-11-01 to 2026-11-30');
        $onlyNov->assertSee('Nov 2026');
        $onlyNov->assertSee('GH¢9,888.13');
        $onlyNov->assertViewHas('transactions', function ($paginator) {
            $titles = $paginator->getCollection()->flatten(1)->pluck('title');
            return $titles->contains('November Expenses') && !$titles->contains('December Groceries');
        });

        $onlyDec = $this->actingAs($user)->get('/expenses?month_year=2026-12');
        $onlyDec->assertOk();
        $onlyDec->assertSee('Period: 2026-12-01 to 2026-12-31');
        $onlyDec->assertSee('Dec 2026');
        $onlyDec->assertViewHas('transactions', function ($paginator) {
            $titles = $paginator->getCollection()->flatten(1)->pluck('title');
            return $titles->contains('December Groceries') && !$titles->contains('November Expenses');
        });

        // Reports page supports Month & Year filter (e.g. Nov 2026) and carries forward into Dec 2026
        $novReport = $this->actingAs($user)->get('/reports?month_year=2026-11');
        $novReport->assertOk();
        $novReport->assertSee('Itemised Transaction Statement (2026-11-01 to 2026-11-30)');
        $novReport->assertSee('Nov 2026');
        $novReport->assertSee('GH¢10,101.00');
        $novReport->assertSee('GH¢9,888.13');
        $novReport->assertSee('GH¢212.87');

        $decReport = $this->actingAs($user)->get('/reports?month_year=2026-12');
        $decReport->assertOk();
        $decReport->assertSee('GH¢77.87');
        $decReport->assertSee('+GH¢212.87 carried from Nov');

        // Dashboard From -> To date range support
        $dashNovRange = $this->actingAs($user)->get('/dashboard?start_date=2026-11-01&end_date=2026-11-30&month=11&year=2026');
        $dashNovRange->assertOk();
        $dashNovRange->assertSee('GH¢10,101.00');
        $dashNovRange->assertSee('GH¢9,888.13');
        $dashNovRange->assertSee('GH¢212.87');

        $dashCustomRange = $this->actingAs($user)->get('/dashboard?start_date=2026-11-01&end_date=2026-11-15');
        $dashCustomRange->assertOk();
        $dashCustomRange->assertSee('01 Nov 2026 → 15 Nov 2026');
        $dashCustomRange->assertSee('GH¢10,101.00');
    }
}
