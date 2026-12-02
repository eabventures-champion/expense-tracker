<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TransactionBulkDeleteTest extends TestCase
{
    use DatabaseTransactions;

    public function test_user_can_bulk_delete_selected_compounded_transactions_without_affecting_other_users(): void
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $otherUser = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $cat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Church',
            'slug' => 'church',
            'type' => 'expense',
            'color' => '#4E73DF',
        ]);

        $otherCat = ExpenseCategory::create([
            'user_id' => $otherUser->id,
            'name' => 'Church',
            'slug' => 'church-other',
            'type' => 'expense',
            'color' => '#4E73DF',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'Momo',
            'type' => 'mobile_money',
        ]);

        $tx1 = Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'payment_method_id' => $pm->id,
            'title' => 'Offering',
            'type' => 'expense',
            'amount' => '50.00',
            'transaction_date' => '2026-12-06',
            'transaction_time' => '18:36:00',
        ]);

        $tx2 = Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'payment_method_id' => $pm->id,
            'title' => 'Offering',
            'type' => 'expense',
            'amount' => '50.00',
            'transaction_date' => '2026-12-13',
            'transaction_time' => '18:36:00',
        ]);

        $txKeep = Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'payment_method_id' => $pm->id,
            'title' => 'Waakye',
            'type' => 'expense',
            'amount' => '35.00',
            'transaction_date' => '2026-12-02',
            'transaction_time' => '10:22:00',
        ]);

        $otherUserTx = Transaction::create([
            'user_id' => $otherUser->id,
            'expense_category_id' => $otherCat->id,
            'title' => 'Other User Offering',
            'type' => 'expense',
            'amount' => '50.00',
            'transaction_date' => '2026-12-06',
        ]);

        // Expenses page renders compounded modal with bulk delete controls
        $page = $this->actingAs($user)->get(route('expenses.index'));
        $page->assertOk();
        $page->assertSee('Delete Selected (0)');
        $page->assertSee('Select all (2)');

        // Bulk delete tx1, tx2, and attempt to pass another user's tx ID
        $res = $this->actingAs($user)->delete(route('transactions.bulk-destroy'), [
            'transaction_ids' => [$tx1->id, $tx2->id, $otherUserTx->id],
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success', '2 transactions removed from ledger.');

        $this->assertDatabaseMissing('transactions', ['id' => $tx1->id]);
        $this->assertDatabaseMissing('transactions', ['id' => $tx2->id]);
        $this->assertDatabaseHas('transactions', ['id' => $txKeep->id]);
        $this->assertDatabaseHas('transactions', ['id' => $otherUserTx->id]);
    }

    public function test_dashboard_manage_link_passes_full_date_span_for_cross_month_compounded_items(): void
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $cat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'Food & Groceries',
            'slug' => 'food-groceries-span',
            'type' => 'expense',
            'color' => '#2D9F78',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'title' => 'Waakye',
            'type' => 'expense',
            'amount' => '40.00',
            'transaction_date' => '2026-11-10',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'title' => 'Waakye',
            'type' => 'expense',
            'amount' => '35.00',
            'transaction_date' => '2026-12-02',
        ]);

        $dash = $this->actingAs($user)->get(route('dashboard'));
        $dash->assertOk();
        $dash->assertSee('Manage (2)');
        $dash->assertSee('start_date=2026-11-10', false);
        $dash->assertSee('end_date=2026-12-02', false);

        $ledger = $this->actingAs($user)->get(route('transactions.index', [
            'q' => 'Waakye',
            'type' => 'expense',
            'start_date' => '2026-11-10',
            'end_date' => '2026-12-02',
        ]));
        $ledger->assertOk();
        $ledger->assertSee('COMPOUNDED (2x)');
        $ledger->assertSee('GH¢75.00');
    }

    public function test_categories_page_renders_clickable_recorded_spend_modal_with_category_expenses(): void
    {
        $user = User::factory()->create([
            'approval_status' => 'approved',
            'currency' => 'GH¢',
        ]);

        $cat = ExpenseCategory::create([
            'user_id' => $user->id,
            'name' => 'IPPC 2026',
            'slug' => 'ippc-2026',
            'type' => 'expense',
            'color' => '#2D9F78',
        ]);

        $pm = PaymentMethod::create([
            'user_id' => $user->id,
            'name' => 'MTN MoMo',
            'type' => 'mobile_money',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'payment_method_id' => $pm->id,
            'title' => 'IPPC Registration',
            'type' => 'expense',
            'amount' => '1140.00',
            'transaction_date' => '2026-11-12',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'expense_category_id' => $cat->id,
            'payment_method_id' => $pm->id,
            'title' => 'IPPC Flight & Bus',
            'type' => 'expense',
            'amount' => '1910.00',
            'transaction_date' => '2026-11-15',
        ]);

        $res = $this->actingAs($user)->get(route('categories.index'));
        $res->assertOk();
        $res->assertSee('openCategorySpendModal(' . $cat->id . ')', false);
        $res->assertSee('categorySpendModal_' . $cat->id, false);
        $res->assertSee('IPPC Registration');
        $res->assertSee('IPPC Flight &amp; Bus', false);
        $res->assertSee('GH¢3,050.00');
    }
}
