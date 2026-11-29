<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('savings_loans', function (Blueprint $table) {
            $table->decimal('immediate_expense_amount', 15, 2)->default(0.00)->after('principal_amount');
            $table->decimal('added_to_monthly_balance', 15, 2)->default(0.00)->after('immediate_expense_amount');
        });
    }

    public function down(): void
    {
        Schema::table('savings_loans', function (Blueprint $table) {
            $table->dropColumn(['immediate_expense_amount', 'added_to_monthly_balance']);
        });
    }
};
