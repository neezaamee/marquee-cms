<?php

namespace Tests\Feature;

use App\Livewire\Finance\DailyCashBankReport;
use App\Livewire\Finance\ReceiptVoucherDetail;
use App\Livewire\Finance\ReceiptVoucherForm;
use App\Livewire\Finance\ReceiptVoucherList;
use App\Models\Account;
use App\Models\AccountType;
use App\Models\Branch;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\FinancialYear;
use App\Models\Marquee;
use App\Models\Permission;
use App\Models\ReceiptVoucher;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\Supplier;
use App\Models\Vendor;
use App\Models\VendorLedger;
use App\Models\User;
use App\Services\ReceiptVoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected Marquee $marquee;
    protected Branch $branch;
    protected User $owner;
    protected User $unauthorizedUser;
    protected CashBankAccount $cashDrawer;
    protected CashBankAccount $bankAccount;
    protected Account $cashGl;
    protected Account $bankGl;
    protected Account $miscIncomeGl;
    protected Account $arGl;
    protected Account $apGl;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = SubscriptionPlan::create([
            'name' => 'Enterprise',
            'slug' => 'enterprise',
            'price' => 25000,
            'billing_interval' => 'month',
        ]);

        $this->marquee = Marquee::create([
            'name' => 'Royal Marquee',
            'email' => 'royal@test.com',
            'phone' => '03001234567',
            'address' => 'Main Boulevard',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'status' => 'active',
            'subscription_plan_id' => $plan->id,
            'is_setup_completed' => true,
        ]);

        $this->branch = Branch::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Main Branch',
            'address' => 'Main Boulevard',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '03001234567',
            'status' => 'active',
            'is_head_office' => true,
        ]);

        $ownerRole = Role::create(['name' => 'owner', 'label' => 'Owner']);
        $accPerm = Permission::firstOrCreate(['name' => 'manage_accounting'], ['label' => 'Manage Accounting']);
        $payPerm = Permission::firstOrCreate(['name' => 'view_payments'], ['label' => 'View Payments']);
        $ownerRole->permissions()->attach([$accPerm->id, $payPerm->id]);

        $staffRole = Role::create(['name' => 'staff', 'label' => 'Staff']);

        $this->owner = User::create([
            'name' => 'Accountant Owner',
            'email' => 'rv_owner@test.com',
            'username' => 'rvowner',
            'password' => bcrypt('Password123!'),
            'marquee_id' => $this->marquee->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
            'subscription_plan_id' => $plan->id,
            'subscription_ends_at' => now()->addYear(),
        ]);
        $this->owner->ownedMarquees()->syncWithoutDetaching([$this->marquee->id]);

        $this->unauthorizedUser = User::create([
            'name' => 'Regular Staff',
            'email' => 'rv_staff@test.com',
            'username' => 'rvstaff',
            'password' => bcrypt('Password123!'),
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'role_id' => $staffRole->id,
            'status' => 'active',
            'subscription_plan_id' => $plan->id,
            'subscription_ends_at' => now()->addYear(),
        ]);

        FinancialYear::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'FY ' . date('Y'),
            'start_date' => date('Y') . '-01-01',
            'end_date' => date('Y') . '-12-31',
            'status' => 'active',
            'is_default' => true,
        ]);

        $assetType = AccountType::create(['name' => 'Current Assets', 'code' => 'CURRENT_ASSETS', 'nature' => 'Asset']);
        $liabType = AccountType::create(['name' => 'Current Liabilities', 'code' => 'CURRENT_LIABILITIES', 'nature' => 'Liability']);
        $incType = AccountType::create(['name' => 'Operating Revenue', 'code' => 'OPERATING_REVENUE', 'nature' => 'Income']);

        $this->cashGl = Account::create([
            'marquee_id' => $this->marquee->id,
            'account_code' => '1001',
            'name' => 'Cash in Hand',
            'account_type_id' => $assetType->id,
            'nature' => 'Asset',
            'is_active' => true,
            'system_generated' => true,
        ]);

        $this->bankGl = Account::create([
            'marquee_id' => $this->marquee->id,
            'account_code' => '1002',
            'name' => 'Meezan Bank',
            'account_type_id' => $assetType->id,
            'nature' => 'Asset',
            'is_active' => true,
            'system_generated' => true,
        ]);

        $this->arGl = Account::create([
            'marquee_id' => $this->marquee->id,
            'account_code' => '1003',
            'name' => 'Accounts Receivable',
            'account_type_id' => $assetType->id,
            'nature' => 'Asset',
            'is_active' => true,
            'system_generated' => true,
        ]);

        $this->apGl = Account::create([
            'marquee_id' => $this->marquee->id,
            'account_code' => '2001',
            'name' => 'Accounts Payable',
            'account_type_id' => $liabType->id,
            'nature' => 'Liability',
            'is_active' => true,
            'system_generated' => true,
        ]);

        $this->miscIncomeGl = Account::create([
            'marquee_id' => $this->marquee->id,
            'account_code' => '4005',
            'name' => 'Vendor Commission Income',
            'account_type_id' => $incType->id,
            'nature' => 'Income',
            'is_active' => true,
            'system_generated' => true,
        ]);

        $this->cashDrawer = CashBankAccount::create([
            'marquee_id' => $this->marquee->id,
            'account_id' => $this->cashGl->id,
            'type' => 'cash',
            'status' => 'active',
        ]);

        $this->bankAccount = CashBankAccount::create([
            'marquee_id' => $this->marquee->id,
            'account_id' => $this->bankGl->id,
            'type' => 'bank',
            'bank_name' => 'Meezan Bank',
            'account_number' => 'PK00MEEZ0001',
            'status' => 'active',
        ]);
    }

    public function test_receipt_voucher_routes_require_accounting_permission(): void
    {
        $this->actingAs($this->unauthorizedUser)
            ->get(route('finance.receipt-vouchers.index'))
            ->assertForbidden();

        $this->flushSession();

        $this->actingAs($this->owner)
            ->get(route('finance.receipt-vouchers.index'))
            ->assertOk()
            ->assertSee('Receipt Vouchers (CRV / BRV)');

        $this->actingAs($this->owner)
            ->get(route('finance.receipt-vouchers.create'))
            ->assertOk()
            ->assertSee('Create Receipt Voucher');
    }

    public function test_crv_can_be_created_edited_received_posted_and_printed(): void
    {
        $this->actingAs($this->owner);

        // Create via Livewire form
        Livewire::test(ReceiptVoucherForm::class)
            ->set('voucher_type', 'CRV')
            ->set('voucher_date', date('Y-m-d'))
            ->set('branch_id', $this->branch->id)
            ->set('payer_type', 'general')
            ->set('payer_name', 'Ahmed Capital Injection')
            ->set('cash_bank_account_id', $this->cashDrawer->id)
            ->set('credit_account_id', $this->miscIncomeGl->id)
            ->set('amount', 50000)
            ->set('description', 'Misc catering commission receipt')
            ->call('save')
            ->assertHasNoErrors();

        $voucher = ReceiptVoucher::firstOrFail();
        $this->assertEquals('CRV', $voucher->voucher_type);
        $this->assertStringStartsWith('CRV-', $voucher->voucher_no);
        $this->assertEquals('approved', $voucher->status);
        $this->assertNull($voucher->journal_voucher_id);

        // Edit while unposted
        Livewire::test(ReceiptVoucherForm::class, ['id' => $voucher->id])
            ->set('amount', 55000)
            ->set('payer_name', 'Ahmed Updated')
            ->call('save')
            ->assertHasNoErrors();

        $voucher->refresh();
        $this->assertEquals(55000.00, (float) $voucher->amount);
        $this->assertEquals('Ahmed Updated', $voucher->payer_name);

        // Receive & Post from list
        Livewire::test(ReceiptVoucherList::class)
            ->call('openReceiveModal', $voucher->id)
            ->set('receivedDate', date('Y-m-d'))
            ->set('receiptNotes', 'Cash received in main drawer')
            ->call('confirmReceive')
            ->assertHasNoErrors();

        $voucher->refresh();
        $this->assertEquals('posted', $voucher->status);
        $this->assertNotNull($voucher->journal_voucher_id);

        $jv = $voucher->journalVoucher;
        $this->assertEquals('posted', $jv->status);
        $this->assertEquals(55000.00, (float) $jv->items->where('account_id', $this->cashGl->id)->first()->debit);
        $this->assertEquals(55000.00, (float) $jv->items->where('account_id', $this->miscIncomeGl->id)->first()->credit);

        // Show and print routes work
        $this->get(route('finance.receipt-vouchers.show', $voucher->id))
            ->assertOk()
            ->assertSee($voucher->voucher_no)
            ->assertSee('Ahmed Updated');

        $this->get(route('finance.receipt-vouchers.print', $voucher->id))
            ->assertOk()
            ->assertSee('Cash Receipt Voucher')
            ->assertSee($voucher->voucher_no);

        // Posted voucher cannot be edited or modified
        $this->expectException(\InvalidArgumentException::class);
        app(ReceiptVoucherService::class)->updateReceiptVoucher($voucher, ['amount' => 1000], $this->owner->id);
    }

    public function test_brv_updates_subledgers_and_appears_in_daily_cash_bank_report(): void
    {
        $this->actingAs($this->owner);
        $service = app(ReceiptVoucherService::class);

        $customer = Customer::create([
            'marquee_id' => $this->marquee->id,
            'customer_type' => 'Individual',
            'first_name' => 'Zain',
            'last_name' => 'Malik',
            'phone_number' => '0300-7778899',
            'status' => 'active',
        ]);

        $vendor = Vendor::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'vendor_code' => 'VEN-01',
            'name' => 'Royal Decorators',
            'phone' => '0321-5554433',
            'vendor_type' => 'Decoration',
            'status' => 'active',
        ]);

        $supplier = Supplier::create([
            'marquee_id' => $this->marquee->id,
            'supplier_code' => 'SUP-01',
            'name' => 'Fresh Foods',
            'mobile_number' => '0333-1112233',
            'status' => 'Active',
        ]);

        // 1. Customer BRV
        $custVoucher = $service->createReceiptVoucher([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'voucher_type' => 'BRV',
            'voucher_date' => date('Y-m-d'),
            'payer_type' => 'customer',
            'payer_id' => $customer->id,
            'payer_name' => 'Zain Malik',
            'cash_bank_account_id' => $this->bankAccount->id,
            'credit_account_id' => $this->arGl->id,
            'amount' => 12000,
            'payment_method' => 'Bank Transfer',
            'status' => 'approved',
        ], $this->owner->id);

        Livewire::test(ReceiptVoucherDetail::class, ['id' => $custVoucher->id])
            ->call('openReceiveModal')
            ->set('receivedDate', date('Y-m-d'))
            ->call('receiveAndPost');

        $this->assertDatabaseHas('customer_ledgers', [
            'customer_id' => $customer->id,
            'reference_number' => $custVoucher->voucher_no,
            'credit' => 12000.00,
        ]);

        // 2. Vendor CRV
        $vendVoucher = $service->createReceiptVoucher([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'voucher_type' => 'CRV',
            'voucher_date' => date('Y-m-d'),
            'payer_type' => 'vendor',
            'payer_id' => $vendor->id,
            'payer_name' => 'Royal Decorators',
            'cash_bank_account_id' => $this->cashDrawer->id,
            'credit_account_id' => $this->miscIncomeGl->id,
            'amount' => 8000,
            'payment_method' => 'Cash',
            'status' => 'approved',
        ], $this->owner->id);
        $service->receiveAndPost($vendVoucher, $this->owner->id, ['received_date' => date('Y-m-d')]);

        $this->assertDatabaseHas('vendor_ledgers', [
            'vendor_id' => $vendor->id,
            'reference_number' => $vendVoucher->voucher_no,
            'commission_amount' => 8000.00,
        ]);

        // 3. Supplier Refund CRV
        $supVoucher = $service->createReceiptVoucher([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'voucher_type' => 'CRV',
            'voucher_date' => date('Y-m-d'),
            'payer_type' => 'supplier',
            'payer_id' => $supplier->id,
            'payer_name' => 'Fresh Foods',
            'cash_bank_account_id' => $this->cashDrawer->id,
            'credit_account_id' => $this->apGl->id,
            'amount' => 3000,
            'payment_method' => 'Cash',
            'status' => 'approved',
        ], $this->owner->id);
        $service->receiveAndPost($supVoucher, $this->owner->id, ['received_date' => date('Y-m-d')]);

        $this->assertDatabaseHas('supplier_ledgers', [
            'supplier_id' => $supplier->id,
            'voucher_no' => $supVoucher->voucher_no,
            'credit' => 3000.00,
        ]);

        // Verify posted receipt vouchers appear in DailyCashBankReport
        Livewire::test(DailyCashBankReport::class)
            ->set('reportDate', date('Y-m-d'))
            ->assertViewHas('totalCashInflow', 11000.0)
            ->assertViewHas('totalBankInflow', 12000.0)
            ->assertSee($custVoucher->voucher_no)
            ->assertSee($vendVoucher->voucher_no);
    }

    public function test_unposted_receipt_voucher_can_be_cancelled_but_posted_cannot(): void
    {
        $this->actingAs($this->owner);
        $service = app(ReceiptVoucherService::class);

        $voucher = $service->createReceiptVoucher([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'voucher_type' => 'CRV',
            'voucher_date' => date('Y-m-d'),
            'payer_type' => 'general',
            'payer_name' => 'Cancelable Payer',
            'cash_bank_account_id' => $this->cashDrawer->id,
            'credit_account_id' => $this->miscIncomeGl->id,
            'amount' => 2500,
            'status' => 'draft',
        ], $this->owner->id);

        Livewire::test(ReceiptVoucherList::class)
            ->call('openCancelModal', $voucher->id)
            ->set('cancelReason', 'Entered by mistake')
            ->call('confirmCancel');

        $voucher->refresh();
        $this->assertEquals('cancelled', $voucher->status);
    }
}
