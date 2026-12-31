<?php

namespace Tests\Feature;

use App\Livewire\TakeawayOrderManager;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Department;
use App\Models\DepartmentStockLedger;
use App\Models\FinancialYear;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryUnit;
use App\Models\Marquee;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Recipe;
use App\Models\RecipeDetail;
use App\Models\Role;
use App\Models\SubscriptionPlan;
use App\Models\TakeawayOrder;
use App\Models\User;
use App\Services\TakeawayOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TakeawayOrderTest extends TestCase
{
    use RefreshDatabase;

    protected Marquee $marquee;
    protected Branch $branch;
    protected User $user;
    protected MenuItem $qorma;
    protected MenuItem $biryani;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'SubscriptionPlanSeeder']);
        $this->artisan('db:seed', ['--class' => 'RolesAndPermissionsSeeder']);

        $plan = SubscriptionPlan::first();

        $this->marquee = Marquee::create([
            'name' => 'Test Takeaway Marquee',
            'email' => 'takeaway@marquee.com',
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

        $ownerRole = Role::where('name', 'owner')->first();
        $this->user = User::create([
            'name' => 'Owner User',
            'email' => 'takeaway_owner@test.com',
            'username' => 'takeawayowner',
            'password' => bcrypt('Password123!'),
            'marquee_id' => $this->marquee->id,
            'role_id' => $ownerRole->id,
            'status' => 'active',
        ]);
        $this->user->ownedMarquees()->syncWithoutDetaching([$this->marquee->id]);

        $this->artisan('db:seed', ['--class' => 'AccountingModuleSeeder']);

        FinancialYear::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'FY 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'active',
            'is_default' => true,
        ]);

        $menuCat = MenuCategory::create([
            'marquee_id' => $this->marquee->id,
            'category_name' => 'Main Dishes',
            'category_code' => 'CAT-MAIN',
            'status' => 'Active',
        ]);

        $this->qorma = MenuItem::create([
            'marquee_id' => $this->marquee->id,
            'category_id' => $menuCat->id,
            'item_name' => 'Chicken Qorma',
            'item_code' => 'DISH-001',
            'unit' => 'Kg',
            'selling_price' => 2200.00,
            'status' => 'Active',
        ]);

        $this->biryani = MenuItem::create([
            'marquee_id' => $this->marquee->id,
            'category_id' => $menuCat->id,
            'item_name' => 'Chicken Biryani',
            'item_code' => 'DISH-002',
            'unit' => 'Kg',
            'selling_price' => 1600.00,
            'status' => 'Active',
        ]);
    }

    public function test_takeaway_route_and_receipt_are_accessible()
    {
        $this->actingAs($this->user)
            ->get(route('takeaway.index'))
            ->assertOk()
            ->assertSee('Takeaway Sales Register');
    }

    public function test_cash_takeaway_sale_creates_order_and_balanced_journal_voucher()
    {
        $this->actingAs($this->user);

        Livewire::test(TakeawayOrderManager::class)
            ->call('openCreateForm')
            ->assertSet('isFormOpen', true)
            ->call('addMenuItem', $this->qorma->id)
            ->call('addMenuItem', $this->biryani->id)
            ->set('custom_item_name', 'Roghan Naan')
            ->set('custom_unit', 'Pcs')
            ->set('custom_qty', 10)
            ->set('custom_price', 60)
            ->call('addCustomItem')
            ->set('packaging_charges', 100)
            ->set('tax_rate', 10)
            ->set('discount_amount', 50)
            ->call('saveOrder')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false);

        // Subtotal: 2200 + 1600 + (10*60=600) = 4400
        // Packaging: 100 => Taxable: 4500 => Tax 10%: 450 => Grand Total: 4500 + 450 - 50 = 4900
        $order = TakeawayOrder::with(['items', 'journalVoucher.items.account'])->firstOrFail();

        $this->assertEquals(4400.00, $order->subtotal);
        $this->assertEquals(450.00, $order->tax_amount);
        $this->assertEquals(4900.00, $order->grand_total);
        $this->assertEquals(4900.00, $order->paid_amount);
        $this->assertEquals('Paid', $order->payment_status);
        $this->assertEquals('Completed', $order->status);
        $this->assertCount(3, $order->items);

        $jv = $order->journalVoucher;
        $this->assertNotNull($jv);
        $this->assertEquals('posted', $jv->status);
        $this->assertEquals(4900.00, round((float) $jv->items->sum('debit'), 2));
        $this->assertEquals(4900.00, round((float) $jv->items->sum('credit'), 2));

        $revItem = $jv->items->firstWhere('account.account_code', '4007');
        $taxItem = $jv->items->firstWhere('account.account_code', '2004');
        $cashItem = $jv->items->firstWhere('account.account_code', '1001');

        $this->assertEquals(4900.00, (float) $cashItem->debit);
        $this->assertEquals(4450.00, (float) $revItem->credit);
        $this->assertEquals(450.00, (float) $taxItem->credit);

        $this->get(route('takeaway.receipt', $order->id))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Chicken Qorma')
            ->assertSee('Roghan Naan');
    }

    public function test_credit_takeaway_sale_can_be_collected_later_and_cancelled_with_reversal()
    {
        $this->actingAs($this->user);

        $service = app(TakeawayOrderService::class);
        $order = $service->createAndPostOrder([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'order_date' => '2026-12-18',
            'order_type' => 'Carryout',
            'customer_name' => 'Bilal Ahmed',
            'payment_method' => 'Credit',
        ], [
            [
                'menu_item_id' => $this->qorma->id,
                'item_name' => 'Chicken Qorma',
                'unit' => 'Kg',
                'quantity' => 2,
                'unit_price' => 2200,
            ],
        ], $this->user->id);

        $this->assertEquals(4400.00, $order->grand_total);
        $this->assertEquals(0.00, $order->paid_amount);
        $this->assertEquals('Unpaid', $order->payment_status);

        // Collect partial payment via Livewire modal
        Livewire::test(TakeawayOrderManager::class)
            ->call('openPaymentModal', $order->id)
            ->set('collectAmount', 2000.00)
            ->call('collectBalancePayment')
            ->assertHasNoErrors();

        $order->refresh();
        $this->assertEquals(2000.00, $order->paid_amount);
        $this->assertEquals('Partial', $order->payment_status);

        // Cancel order and verify reversing JV balances out Cash and Revenue
        Livewire::test(TakeawayOrderManager::class)
            ->call('openCancelModal', $order->id)
            ->set('cancelReason', 'Customer cancelled')
            ->call('confirmCancel');

        $order->refresh();
        $this->assertEquals('Cancelled', $order->status);
        $this->assertEquals('Refunded', $order->payment_status);

        $revAccount = Account::where('marquee_id', $this->marquee->id)->where('account_code', '4007')->firstOrFail();
        $netRevenue = \App\Models\JournalVoucherItem::where('account_id', $revAccount->id)
            ->selectRaw('COALESCE(SUM(credit), 0) - COALESCE(SUM(debit), 0) as net')
            ->value('net');
        $this->assertEquals(0.00, round((float) $netRevenue, 2));
    }

    public function test_takeaway_sale_deducts_kitchen_ingredients_when_enabled()
    {
        $this->actingAs($this->user);

        $kitchen = Department::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_code' => 'DEPT-KIT',
            'name' => 'Pakistani Kitchen',
            'department_type' => 'Kitchen Production',
            'status' => 'Active',
        ]);

        $unit = InventoryUnit::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Kilogram',
            'short_code' => 'kg',
            'status' => 'Active',
        ]);

        $cat = InventoryCategory::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Meat',
            'status' => 'Active',
        ]);

        $chicken = InventoryItem::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Fresh Chicken',
            'item_code' => 'CHK-001',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'default_purchase_rate' => 650,
            'status' => 'Active',
        ]);

        DepartmentStockLedger::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'department_id' => $kitchen->id,
            'item_id' => $chicken->id,
            'transaction_date' => '2026-12-18',
            'transaction_type' => 'Issue',
            'qty_in' => 20.00,
            'qty_out' => 0.00,
            'running_balance' => 20.00,
            'unit_price' => 650.00,
            'total_cost' => 13000.00,
            'created_by' => $this->user->id,
        ]);

        $recipe = Recipe::create([
            'marquee_id' => $this->marquee->id,
            'menu_item_id' => $this->qorma->id,
            'description' => '1kg Qorma recipe',
        ]);

        RecipeDetail::create([
            'recipe_id' => $recipe->id,
            'inventory_item_id' => $chicken->id,
            'quantity_per_head' => 1.25,
        ]);

        $service = app(TakeawayOrderService::class);
        $order = $service->createAndPostOrder([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'order_date' => '2026-12-18',
            'payment_method' => 'Cash',
            'deduct_kitchen_stock' => true,
            'department_id' => $kitchen->id,
        ], [
            [
                'menu_item_id' => $this->qorma->id,
                'item_name' => 'Chicken Qorma',
                'unit' => 'Kg',
                'quantity' => 4,
                'unit_price' => 2200,
            ],
        ], $this->user->id);

        $this->assertTrue($order->kitchen_stock_deducted);
        $remaining = app(\App\Services\DepartmentStockService::class)->getDepartmentStockBalance($kitchen->id, $chicken->id);
        $this->assertEquals(15.00, $remaining);
    }

    public function test_standalone_save_creates_editable_unposted_bill_with_edit_tap_bill_and_final_posting_locks_editing()
    {
        $this->actingAs($this->user);

        // 1. Standalone Save creates unposted Pending bill without JV
        Livewire::test(TakeawayOrderManager::class)
            ->call('openCreateForm')
            ->assertSee('Save & Post Sale', false)
            ->assertSee('Complete & Post Sale', false)
            ->assertSee('Save')
            ->call('addMenuItem', $this->qorma->id)
            ->call('saveDraftOrder')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false)
            ->assertSee('Edit/Tap Bill');

        $order = TakeawayOrder::with('items')->firstOrFail();
        $this->assertEquals('Pending', $order->status);
        $this->assertEquals('Unpaid', $order->payment_status);
        $this->assertEquals(0.00, $order->paid_amount);
        $this->assertEquals(2200.00, $order->grand_total);
        $this->assertNull($order->journal_voucher_id);
        $this->assertTrue($order->isEditable());
        $this->assertCount(1, $order->items);

        // 2. Edit/Tap Bill to add Biryani and Save again (still unposted & editable)
        Livewire::test(TakeawayOrderManager::class)
            ->call('openEditForm', $order->id)
            ->assertSet('isFormOpen', true)
            ->assertSet('editingOrderId', $order->id)
            ->assertSee('Edit / Tap Bill')
            ->call('addMenuItem', $this->biryani->id)
            ->call('saveDraftOrder')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false);

        $order->refresh();
        $order->load('items');
        $this->assertEquals(1, TakeawayOrder::count());
        $this->assertEquals('Pending', $order->status);
        $this->assertEquals(0.00, $order->paid_amount);
        $this->assertEquals(3800.00, $order->grand_total);
        $this->assertNull($order->journal_voucher_id);
        $this->assertTrue($order->isEditable());
        $this->assertCount(2, $order->items);

        // 3. Edit/Tap Bill again, add Naan, and Complete/Post Sale -> posts JV & locks editing
        Livewire::test(TakeawayOrderManager::class)
            ->call('openEditForm', $order->id)
            ->set('custom_item_name', 'Roghan Naan')
            ->set('custom_unit', 'Pcs')
            ->set('custom_qty', 5)
            ->set('custom_price', 60)
            ->call('addCustomItem')
            ->call('saveOrder')
            ->assertHasNoErrors()
            ->assertSet('isFormOpen', false)
            ->assertDontSee('Edit/Tap Bill');

        $order->refresh();
        $order->load(['items', 'journalVoucher.items']);
        $this->assertEquals(1, TakeawayOrder::count());
        $this->assertEquals('Completed', $order->status);
        $this->assertEquals('Paid', $order->payment_status);
        $this->assertEquals(4100.00, $order->grand_total);
        $this->assertEquals(4100.00, $order->paid_amount);
        $this->assertNotNull($order->journal_voucher_id);
        $this->assertFalse($order->isEditable());
        $this->assertCount(3, $order->items);
        $this->assertEquals(4100.00, round((float) $order->journalVoucher->items->sum('debit'), 2));
        $this->assertEquals(4100.00, round((float) $order->journalVoucher->items->sum('credit'), 2));

        // 4. Attempting to open Edit/Tap Bill on posted order is rejected
        Livewire::test(TakeawayOrderManager::class)
            ->call('openEditForm', $order->id)
            ->assertSet('isFormOpen', false)
            ->assertSet('editingOrderId', null);

        $this->expectException(\InvalidArgumentException::class);
        app(TakeawayOrderService::class)->saveDraftOrder([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'order_date' => date('Y-m-d'),
        ], [[
            'item_name' => 'Chicken Qorma',
            'unit' => 'Kg',
            'quantity' => 1,
            'unit_price' => 2200,
        ]], $this->user->id, $order);
    }

    public function test_posted_credit_order_after_payment_cannot_be_edited()
    {
        $this->actingAs($this->user);

        $service = app(TakeawayOrderService::class);
        $order = $service->createAndPostOrder([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'order_date' => date('Y-m-d'),
            'payment_method' => 'Credit',
        ], [[
            'menu_item_id' => $this->qorma->id,
            'item_name' => 'Chicken Qorma',
            'unit' => 'Kg',
            'quantity' => 1,
            'unit_price' => 2200,
        ]], $this->user->id);

        $service->recordBalancePayment($order, [
            'amount' => 1000,
            'payment_method' => 'Cash',
            'payment_date' => date('Y-m-d'),
        ], $this->user->id);

        $order->refresh();
        $this->assertFalse($order->isEditable());

        Livewire::test(TakeawayOrderManager::class)
            ->assertDontSee('Edit/Tap Bill')
            ->call('openEditForm', $order->id)
            ->assertSet('isFormOpen', false);
    }
}
