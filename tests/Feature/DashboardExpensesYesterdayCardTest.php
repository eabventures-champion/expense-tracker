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

class DashboardExpensesYesterdayCardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_displays_five_expense_cards_on_one_row_including_yesterday(): void
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $category = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Food & Dining',
            'slug' => 'food-dining',
            'type' => 'expense',
            'color' => '#2D9F78',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'MTN MoMo',
            'type' => 'mobile_money',
        ]);

        // Day before yesterday (02 Dec 2026)
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Two Days Ago Lunch',
            'type' => 'expense',
            'amount' => '50.00',
            'transaction_date' => '2026-12-02',
            'transaction_time' => '12:00:00',
        ]);

        // Yesterday (03 Dec 2026)
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Yesterday Groceries',
            'type' => 'expense',
            'amount' => '75.00',
            'transaction_date' => '2026-12-03',
            'transaction_time' => '15:30:00',
        ]);

        // Today (04 Dec 2026)
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Today Coffee',
            'type' => 'expense',
            'amount' => '25.00',
            'transaction_date' => '2026-12-04',
            'transaction_time' => '08:15:00',
        ]);

        /** @var UnifiedFinancialEngine $engine */
        $engine = app(UnifiedFinancialEngine::class);
        $summary = $engine->getExecutiveSummary($user, Carbon::parse('2026-12-04'));

        $this->assertSame('75.00', $summary['expenses_yesterday']['current']);
        $this->assertSame('50.00', $summary['expenses_yesterday']['previous']);
        $this->assertSame(50.0, $summary['expenses_yesterday']['percentage']);
        $this->assertSame('up', $summary['expenses_yesterday']['direction']);
        $this->assertSame('vs 02 Dec', $summary['expenses_yesterday']['comparison_label']);

        $response = $this->actingAs($user)->get('/dashboard?date=2026-12-04');
        $response->assertOk();

        $response->assertViewHas('kpiExpensesYesterday', function ($items) {
            return $items->count() === 1
                && $items->first()->title === 'Yesterday Groceries';
        });

        $response->assertSee('kpi-grid kpi-grid-5 kpi-grid-dashboard', false);
        $response->assertSeeInOrder([
            'Expenses Today',
            'Expenses Yesterday',
            'Expenses This Week',
            'Expenses This Month',
            'Expenses This Year (2026)',
        ]);
        $response->assertSee('GH¢75.00');
        $response->assertSee('vs 02 Dec');
        $response->assertSee('Expenses Yesterday (1)');
        $response->assertSee("openKpiBreakdownModal('yesterday')", false);
    }
}
