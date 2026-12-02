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

class SundayWeekBoundaryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_week_starts_on_sunday_and_ends_on_saturday_across_engine_and_views(): void
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $category = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Food & Groceries',
            'slug' => 'food-groceries',
            'type' => 'expense',
            'color' => '#2D9F78',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'MTN MoMo',
            'type' => 'mobile_money',
        ]);

        // Previous week (Sun 22 Nov – Sat 28 Nov 2026)
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Prev Week Saturday',
            'type' => 'expense',
            'amount' => '120.00',
            'transaction_date' => '2026-11-28',
            'transaction_time' => '14:00:00',
        ]);

        // Current week (Sun 29 Nov – Sat 05 Dec 2026)
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Sunday Start Expense',
            'type' => 'expense',
            'amount' => '100.00',
            'transaction_date' => '2026-11-29',
            'transaction_time' => '09:00:00',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Midweek Waakye',
            'type' => 'expense',
            'amount' => '35.00',
            'transaction_date' => '2026-12-02',
            'transaction_time' => '10:22:00',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Saturday End Expense',
            'type' => 'expense',
            'amount' => '65.00',
            'transaction_date' => '2026-12-05',
            'transaction_time' => '16:00:00',
        ]);

        // Next week (Sun 06 Dec – Sat 12 Dec 2026) — must NOT be included in 29 Nov – 05 Dec
        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Next Sunday Offering',
            'type' => 'expense',
            'amount' => '50.00',
            'transaction_date' => '2026-12-06',
            'transaction_time' => '18:36:00',
        ]);

        /** @var UnifiedFinancialEngine $engine */
        $engine = app(UnifiedFinancialEngine::class);

        $weekly = $engine->getWeeklyOverview($user, '2026-12-02');
        $this->assertSame('2026-11-29', $weekly['week_start']);
        $this->assertSame('2026-12-05', $weekly['week_end']);
        $this->assertSame('29 Nov – 05 Dec 2026', $weekly['week_label']);
        $this->assertSame('2026-11-22', $weekly['prev_week_date']);
        $this->assertSame('2026-12-06', $weekly['next_week_date']);
        $this->assertSame('200.00', $weekly['total_expenditure']);
        $this->assertSame('Sunday', $weekly['days'][0]['day_name']);
        $this->assertSame('2026-11-29', $weekly['days'][0]['date']);
        $this->assertSame('Saturday', $weekly['days'][6]['day_name']);
        $this->assertSame('2026-12-05', $weekly['days'][6]['date']);

        $summary = $engine->getExecutiveSummary($user, Carbon::parse('2026-12-02'));
        $this->assertSame('200.00', $summary['expenses_week']['current']);
        $this->assertSame('120.00', $summary['expenses_week']['previous']);

        // Dashboard renders the Sunday–Saturday label and includes only the 3 transactions in 29 Nov – 05 Dec
        $dashboard = $this->actingAs($user)->get('/dashboard?date=2026-12-02');
        $dashboard->assertOk();
        $dashboard->assertSee(json_encode('Expenses This Week — 29 Nov – 05 Dec 2026'), false);
        $dashboard->assertSee('Expenses This Week (3)');
        $dashboard->assertViewHas('kpiExpensesWeek', function ($items) {
            return $items->count() === 3
                && $items->pluck('title')->contains('Sunday Start Expense')
                && $items->pluck('title')->contains('Saturday End Expense')
                && !$items->pluck('title')->contains('Next Sunday Offering');
        });

        // Tracking Weekly tab renders Sunday to Saturday breakdown
        $tracking = $this->actingAs($user)->get('/tracking?tab=weekly&date=2026-12-02');
        $tracking->assertOk();
        $tracking->assertSee('Sunday to Saturday Breakdown (29 Nov – 05 Dec 2026)');
    }
}
