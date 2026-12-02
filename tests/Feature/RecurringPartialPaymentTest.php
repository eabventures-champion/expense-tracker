<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\RecurringInstallment;
use App\Models\RecurringTransaction;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class RecurringPartialPaymentTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithWeeklyOffering(): array
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $category = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Giving',
            'slug' => 'giving',
            'type' => 'expense',
            'color' => '#4E73DF',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'MTN MoMo',
            'type' => 'mobile_money',
        ]);

        $recurring = RecurringTransaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $category->id,
            'payment_method_id' => $pm->id,
            'title' => 'Offering',
            'type' => 'expense',
            'amount' => '50.00',
            'frequency' => 'weekly',
            'start_date' => '2026-11-29',
            'next_due_date' => '2026-12-06',
            'reminder_days_before' => 3,
            'status' => 'active',
        ]);

        return [$user, $recurring];
    }

    public function test_partial_payment_posts_transaction_tracks_remaining_and_schedules_next_week(): void
    {
        [$user, $recurring] = $this->createUserWithWeeklyOffering();

        // 1. User partly pays GH¢20.00 out of GH¢50.00 for 06 Dec 2026
        $response = $this->actingAs($user)->post(route('recurring.process', $recurring), [
            'paid_amount' => '20.00',
            'post_mode' => 'today',
            'expected_due_date' => '2026-12-06',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // Next week's payment (13 Dec 2026) is scheduled even though 06 Dec was partly paid
        $recurring->refresh();
        $this->assertSame('2026-12-13', $recurring->next_due_date->toDateString());

        // Partial installment is created showing paid 20.00 and remaining 30.00
        $installment = RecurringInstallment::where('recurring_transaction_id', $recurring->id)->first();
        $this->assertNotNull($installment);
        $this->assertSame('2026-12-06', $installment->due_date->toDateString());
        $this->assertSame('50.00', (string) $installment->scheduled_amount);
        $this->assertSame('20.00', (string) $installment->paid_amount);
        $this->assertSame('30.00', (string) $installment->remaining_amount);
        $this->assertSame('partial', $installment->status);

        // Ledger transaction for 20.00 was posted
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'recurring_transaction_id' => $recurring->id,
            'recurring_installment_id' => $installment->id,
            'title' => 'Offering',
            'amount' => '20.00',
        ]);

        // Dashboard shows both the partial balance (paid 20, remaining 30) AND next week's bill (13 Dec 2026)
        $dash = $this->actingAs($user)->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('PARTIAL BALANCE');
        $dash->assertSee('Paid: GH¢20.00');
        $dash->assertSee('Remaining: GH¢30.00');
        $dash->assertSee('13 Dec 2026');

        // 2. User makes another partial payment of GH¢10.00 toward the 06 Dec balance
        $pay2 = $this->actingAs($user)->post(route('recurring.installments.pay', $installment), [
            'paid_amount' => '10.00',
            'post_mode' => 'today',
        ]);
        $pay2->assertRedirect();

        $installment->refresh();
        $recurring->refresh();
        $this->assertSame('30.00', (string) $installment->paid_amount);
        $this->assertSame('20.00', (string) $installment->remaining_amount);
        $this->assertSame('partial', $installment->status);
        // Next week's due date must NOT advance again when paying an existing partial balance
        $this->assertSame('2026-12-13', $recurring->next_due_date->toDateString());

        // 3. User settles the remaining balance (GH¢20.00) with one-click Pay Balance
        $pay3 = $this->actingAs($user)->post(route('recurring.installments.pay', $installment), [
            'post_mode' => 'today',
        ]);
        $pay3->assertRedirect();

        $installment->refresh();
        $this->assertSame('50.00', (string) $installment->paid_amount);
        $this->assertSame('0.00', (string) $installment->remaining_amount);
        $this->assertSame('paid', $installment->status);

        // Total posted transactions for this recurring bill equal 20 + 10 + 20 = 50
        $totalPosted = Transaction::where('recurring_transaction_id', $recurring->id)->sum('amount');
        $this->assertEquals(50.00, (float) $totalPosted);
    }

    public function test_partial_payment_rejects_amount_exceeding_bill_or_remaining(): void
    {
        [$user, $recurring] = $this->createUserWithWeeklyOffering();

        $res = $this->actingAs($user)->post(route('recurring.process', $recurring), [
            'paid_amount' => '60.00',
            'post_mode' => 'today',
        ]);

        $res->assertSessionHasErrors('paid_amount');
        $this->assertSame(0, Transaction::where('recurring_transaction_id', $recurring->id)->count());
    }

    public function test_future_recurring_bills_are_not_counted_until_paid_and_cannot_post_to_future_due_date(): void
    {
        [$user, $recurring] = $this->createUserWithWeeklyOffering();
        $recurring->update(['next_due_date' => now()->addDays(4)->toDateString()]);

        // Unpaid recurring bill does NOT appear in Expenses This Month
        $engine = app(\App\Services\UnifiedFinancialEngine::class);
        $summary = $engine->getExecutiveSummary($user, now());
        $this->assertSame('0.00', $summary['expenses_month']['current']);

        // Attempting to post onto a future due date is rejected
        $blocked = $this->actingAs($user)->post(route('recurring.process', $recurring), [
            'post_mode' => 'due_date',
            'expected_due_date' => $recurring->next_due_date->toDateString(),
        ]);
        $blocked->assertRedirect();
        $blocked->assertSessionHas('error');
        $this->assertSame(0, Transaction::where('recurring_transaction_id', $recurring->id)->count());

        // Marking paid (default post_mode) records on today's date, never a future date
        $paid = $this->actingAs($user)->post(route('recurring.process', $recurring), [
            'expected_due_date' => $recurring->next_due_date->toDateString(),
        ]);
        $paid->assertRedirect();
        $paid->assertSessionHas('success');
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'recurring_transaction_id' => $recurring->id,
            'transaction_date' => now()->toDateString(),
            'amount' => '50.00',
        ]);
    }
}
