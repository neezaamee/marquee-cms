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
        Schema::create('receipt_vouchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marquee_id')->constrained('marquees')->onDelete('cascade');
            $table->foreignId('branch_id')->nullable()->constrained('branches')->onDelete('cascade');
            $table->foreignId('financial_year_id')->nullable()->constrained('financial_years')->onDelete('set null');

            // Voucher Identification
            $table->string('voucher_no', 50);
            $table->string('voucher_type', 10); // 'CRV' (Cash Receipt Voucher) or 'BRV' (Bank Receipt Voucher)
            $table->date('voucher_date');

            // Payer / Remitter Details
            $table->string('payer_type', 30)->default('general'); // 'customer', 'vendor', 'supplier', 'general'
            $table->unsignedBigInteger('payer_id')->nullable();
            $table->string('payer_name');
            $table->string('payer_cnic', 50)->nullable();
            $table->string('payer_phone', 50)->nullable();

            // Banking / Destination & Credit GL Accounts
            $table->foreignId('cash_bank_account_id')->constrained('cash_bank_accounts')->onDelete('restrict');
            $table->foreignId('credit_account_id')->constrained('accounts')->onDelete('restrict');

            // Amounts
            $table->decimal('amount', 15, 2);
            $table->string('amount_in_words', 500)->nullable();

            // Receipt instrument details
            $table->string('payment_method', 30)->default('Cash'); // Cash, Cheque, Bank Transfer, Online
            $table->string('cheque_no', 50)->nullable();
            $table->date('cheque_date')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->text('description')->nullable();

            // Workflow Status: draft, approved, posted, cancelled
            $table->string('status', 20)->default('approved');

            // Posting / Sub-ledger links
            $table->foreignId('journal_voucher_id')->nullable()->constrained('journal_vouchers')->onDelete('set null');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->onDelete('set null');
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->onDelete('set null');
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->onDelete('set null');

            // Workflow Signatories & Audit
            $table->foreignId('prepared_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('checked_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('approved_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('received_by')->nullable()->constrained('users')->onDelete('set null');
            $table->dateTime('received_at')->nullable();
            $table->text('payer_signature_notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('updated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['marquee_id', 'voucher_no'], 'marquee_receipt_voucher_no_unique');
            $table->index(['marquee_id', 'voucher_type', 'status']);
            $table->index(['marquee_id', 'voucher_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('receipt_vouchers');
    }
};
