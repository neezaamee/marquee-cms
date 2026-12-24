<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('takeaway_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marquee_id')->constrained('marquees')->onDelete('cascade');
            $table->foreignId('branch_id')->constrained('branches')->onDelete('cascade');
            $table->string('order_number');
            $table->date('order_date');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('customer_name')->default('Walk-In Customer');
            $table->string('customer_phone')->nullable();
            $table->string('order_type')->default('Takeaway'); // Takeaway, Carryout, Counter, Delivery

            // Financials
            $table->decimal('subtotal', 12, 2)->default(0.00);
            $table->decimal('packaging_charges', 12, 2)->default(0.00);
            $table->decimal('tax_rate', 5, 2)->default(0.00);
            $table->decimal('tax_amount', 12, 2)->default(0.00);
            $table->decimal('discount_amount', 12, 2)->default(0.00);
            $table->decimal('grand_total', 12, 2)->default(0.00);

            // Payment & Accounting
            $table->decimal('paid_amount', 12, 2)->default(0.00);
            $table->string('payment_method')->default('Cash'); // Cash, Bank Transfer, Card, Online, Credit
            $table->foreignId('cash_bank_account_id')->nullable()->constrained('cash_bank_accounts')->nullOnDelete();
            $table->string('payment_reference')->nullable();
            $table->string('payment_status')->default('Paid'); // Paid, Partial, Unpaid, Refunded
            $table->string('status')->default('Completed'); // Pending, Preparing, Ready, Completed, Cancelled
            $table->foreignId('journal_voucher_id')->nullable()->constrained('journal_vouchers')->nullOnDelete();

            // Kitchen stock deduction tracking
            $table->boolean('deduct_kitchen_stock')->default(false);
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->boolean('kitchen_stock_deducted')->default(false);

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['marquee_id', 'order_number']);
            $table->index(['marquee_id', 'branch_id', 'order_date']);
            $table->index(['marquee_id', 'status', 'payment_status']);
        });

        Schema::create('takeaway_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('takeaway_order_id')->constrained('takeaway_orders')->onDelete('cascade');
            $table->foreignId('menu_item_id')->nullable()->constrained('menu_items')->nullOnDelete();
            $table->string('item_name');
            $table->string('unit')->default('Kg');
            $table->decimal('quantity', 12, 2)->default(1.00);
            $table->decimal('unit_price', 12, 2)->default(0.00);
            $table->decimal('line_total', 12, 2)->default(0.00);
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('takeaway_order_items');
        Schema::dropIfExists('takeaway_orders');
    }
};
