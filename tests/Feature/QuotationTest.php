<?php

namespace Tests\Feature;

use App\Livewire\QuotationDetail;
use App\Livewire\QuotationForm;
use App\Livewire\QuotationList;
use App\Models\Booking;
use App\Models\BookingHistory;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\ExtraService;
use App\Models\Hall;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Marquee;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Package;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Slot;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuotationTest extends TestCase
{
    use RefreshDatabase;

    protected Marquee $marquee;
    protected Branch $branch;
    protected User $owner;
    protected User $restrictedUser;
    protected Hall $hall;
    protected Slot $slot;
    protected EventType $eventType;
    protected Package $package;
    protected MenuItem $dish1;
    protected MenuItem $dish2;
    protected ExtraService $addon;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::create(['name' => 'owner', 'label' => 'Owner']);
        $staffRole = Role::create(['name' => 'kitchen_staff', 'label' => 'Kitchen Staff']);

        $plan = SubscriptionPlan::create([
            'name' => 'Enterprise',
            'slug' => 'enterprise',
            'price' => 5000,
            'billing_interval' => 'monthly',
            'max_branches' => 5,
            'status' => 'active',
        ]);

        $this->marquee = Marquee::create([
            'name' => 'Royal Crown Marquee',
            'slug' => 'royal-crown',
            'status' => 'active',
            'address' => '12 Main Gulberg',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '03001234567',
            'email' => 'contact@royalcrown.test',
            'subscription_plan_id' => $plan->id,
            'is_setup_completed' => true,
        ]);

        $this->branch = Branch::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Gulberg Branch',
            'code' => 'GLB-01',
            'address' => '12 Main Gulberg',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '03001234567',
            'tax_rate' => 13.00,
            'is_head_office' => true,
            'status' => 'active',
        ]);

        $this->owner = User::create([
            'name' => 'Owner User',
            'email' => 'owner@royalcrown.test',
            'password' => bcrypt('password'),
            'role_id' => $ownerRole->id,
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->restrictedUser = User::create([
            'name' => 'Restricted Kitchen User',
            'email' => 'kitchen@royalcrown.test',
            'password' => bcrypt('password'),
            'role_id' => $staffRole->id,
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->hall = Hall::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'hall_name' => 'Crystal Ballroom',
            'hall_code' => 'HAL-01',
            'hall_type' => 'Indoor',
            'default_booking_price' => 50000,
            'capacity' => 500,
            'status' => 'active',
        ]);

        $this->slot = Slot::create([
            'marquee_id' => $this->marquee->id,
            'slot_name' => 'Evening',
            'slot_code' => 'EVT-EVE',
            'start_time' => '19:00:00',
            'end_time' => '23:00:00',
            'status' => 'active',
        ]);

        $this->eventType = EventType::create([
            'marquee_id' => $this->marquee->id,
            'event_type_name' => 'Walima',
            'event_type_code' => 'ET-WAL',
            'status' => 'active',
        ]);

        $cat = MenuCategory::create([
            'marquee_id' => $this->marquee->id,
            'category_name' => 'Pakistani Main',
            'category_code' => 'CAT-PK',
            'status' => 'Active',
        ]);

        $this->dish1 = MenuItem::create([
            'marquee_id' => $this->marquee->id,
            'category_id' => $cat->id,
            'item_name' => 'Mutton Qorma',
            'item_code' => 'MQ-01',
            'selling_price' => 1200,
            'status' => 'Active',
        ]);

        $this->dish2 = MenuItem::create([
            'marquee_id' => $this->marquee->id,
            'category_id' => $cat->id,
            'item_name' => 'Chicken Biryani',
            'item_code' => 'CB-02',
            'selling_price' => 800,
            'status' => 'Active',
        ]);

        $this->package = Package::create([
            'marquee_id' => $this->marquee->id,
            'package_name' => 'Executive Walima Menu',
            'package_code' => 'PKG-WAL',
            'per_plate_price' => 2500.00,
            'minimum_guests' => 100,
            'status' => 'Active',
        ]);

        $this->addon = ExtraService::create([
            'marquee_id' => $this->marquee->id,
            'service_name' => 'Floral Stage Decor',
            'default_price' => 30000.00,
            'status' => 'Active',
        ]);
    }

    public function test_quotation_routes_enforce_permissions_and_render_for_owner()
    {
        $this->actingAs($this->restrictedUser)
            ->get(route('quotations.index'))
            ->assertStatus(403);

        $this->flushSession();

        $this->actingAs($this->owner)
            ->get(route('quotations.index'))
            ->assertStatus(200)
            ->assertSee('Booking Quotations');

        $this->actingAs($this->owner)
            ->get(route('quotations.create'))
            ->assertStatus(200)
            ->assertSee('Create Booking Quotation');

        $this->actingAs($this->owner)
            ->get(route('leads.index'))
            ->assertStatus(200);
    }

    public function test_create_quotation_from_lead_computes_pricing_and_updates_lead_crm()
    {
        $lead = Lead::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'name' => 'Tariq Mahmood',
            'phone' => '03001122334',
            'email' => 'tariq@example.com',
            'city' => 'Lahore',
            'event_type_id' => $this->eventType->id,
            'preferred_date' => now()->addDays(20)->format('Y-m-d'),
            'slot_id' => $this->slot->id,
            'hall_id' => $this->hall->id,
            'guest_count' => 300,
            'status' => 'new',
            'priority' => 'hot',
        ]);

        // 300 * 2500 = 750,000 + 50,000 hall + 30,000 addon - 10,000 discount = 820,000 subtotal
        // 13% tax = 106,600 => 926,600 grand total
        Livewire::actingAs($this->owner)
            ->withQueryParams(['lead_id' => $lead->id])
            ->test(QuotationForm::class)
            ->assertSet('clientName', 'Tariq Mahmood')
            ->assertSet('clientPhone', '03001122334')
            ->assertSet('guestCount', 300)
            ->set('perPlatePrice', 2500)
            ->set('hallCharges', 50000)
            ->set('discountAmount', 10000)
            ->set('securityDeposit', 0)
            ->set('taxRate', 13)
            ->set("selectedAddons.{$this->addon->id}.selected", true)
            ->call('selectMenuItem', $this->dish1->id)
            ->call('selectMenuItem', $this->dish2->id)
            ->call('save', 'sent')
            ->assertHasNoErrors();

        $quotation = Quotation::withoutGlobalScope('tenant')->first();
        $this->assertNotNull($quotation);
        $this->assertMatchesRegularExpression('/^QT-\d{4}-0001$/', $quotation->quotation_number);
        $this->assertEquals('sent', $quotation->status);
        $this->assertEquals(750000.00, (float) $quotation->package_amount);
        $this->assertEquals(820000.00, (float) $quotation->subtotal);
        $this->assertEquals(106600.00, (float) $quotation->tax_amount);
        $this->assertEquals(926600.00, (float) $quotation->grand_total);
        $this->assertCount(2, $quotation->menuItems);
        $this->assertCount(1, $quotation->extraServices);

        // Verify lead moved to negotiation and quotation_sent activity logged
        $lead->refresh();
        $this->assertEquals('negotiation', $lead->status);
        $this->assertTrue(
            LeadActivity::where('lead_id', $lead->id)->where('activity_type', 'quotation_sent')->exists()
        );

        // Print view renders cleanly in Reservation Sheet format (numbered list + Rate block)
        $printResponse = $this->actingAs($this->owner)
            ->get(route('quotations.print', $quotation->id));

        $printResponse->assertStatus(200)
            ->assertSee($quotation->quotation_number)
            ->assertSee('Tariq Mahmood')
            ->assertSee('menu-items-list', false)
            ->assertSee('Mutton Qorma')
            ->assertSee('Chicken Biryani')
            ->assertSee('Rate: Rs. 2,500/- + (13% Tax)');
    }

    public function test_convert_quotation_to_booking_creates_customer_booking_and_links_lead()
    {
        $lead = Lead::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'name' => 'Bilal Ahmed',
            'phone' => '03214455667',
            'city' => 'Lahore',
            'event_type_id' => $this->eventType->id,
            'preferred_date' => now()->addDays(25)->format('Y-m-d'),
            'slot_id' => $this->slot->id,
            'hall_id' => $this->hall->id,
            'guest_count' => 250,
            'status' => 'negotiation',
            'priority' => 'hot',
        ]);

        Livewire::actingAs($this->owner)
            ->withQueryParams(['lead_id' => $lead->id])
            ->test(QuotationForm::class)
            ->set('perPlatePrice', 2000)
            ->set('hallCharges', 40000)
            ->set('taxRate', 13)
            ->call('selectMenuItem', $this->dish1->id)
            ->call('save', 'accepted')
            ->assertHasNoErrors();

        $quotation = Quotation::withoutGlobalScope('tenant')->firstOrFail();

        Livewire::actingAs($this->owner)
            ->test(QuotationDetail::class, ['quotation' => $quotation])
            ->call('convertToBooking')
            ->assertHasNoErrors();

        $quotation->refresh();
        $this->assertEquals('converted', $quotation->status);
        $this->assertNotNull($quotation->converted_booking_id);
        $this->assertNotNull($quotation->customer_id);

        $booking = Booking::withoutGlobalScope('tenant')->findOrFail($quotation->converted_booking_id);
        $this->assertEquals('Reserved', $booking->booking_status);
        $this->assertEquals(250, $booking->guest_count);
        $this->assertEquals((float) $quotation->grand_total, (float) $booking->grand_total);
        $this->assertCount(1, $booking->menuItems);
        $this->assertTrue(BookingHistory::where('booking_id', $booking->id)->exists());

        $lead->refresh();
        $this->assertEquals('converted', $lead->status);
        $this->assertEquals($booking->id, $lead->converted_booking_id);
    }

    public function test_quotation_conversion_blocks_double_booking_conflict()
    {
        $eventDate = now()->addDays(30)->format('Y-m-d');
        $existingCustomer = Customer::create([
            'marquee_id' => $this->marquee->id,
            'customer_code' => 'CUST-90001',
            'first_name' => 'Existing',
            'last_name' => 'Client',
            'phone_number' => '03007778889',
            'status' => 'active',
        ]);

        // Existing conflicting booking on same hall, date, slot
        Booking::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $existingCustomer->id,
            'event_type_id' => $this->eventType->id,
            'hall_id' => $this->hall->id,
            'slot_id' => $this->slot->id,
            'booking_number' => 'BK-CONF-001',
            'booking_date' => $eventDate,
            'start_time' => $eventDate . ' 19:00:00',
            'end_time' => $eventDate . ' 23:00:00',
            'guest_count' => 200,
            'confirmed_guests' => 200,
            'grand_total' => 250000,
            'booking_status' => 'Confirmed',
        ]);

        Livewire::actingAs($this->owner)
            ->test(QuotationForm::class)
            ->set('clientName', 'Conflicting Quote Client')
            ->set('clientPhone', '03335556667')
            ->set('eventDate', $eventDate)
            ->call('toggleHall', $this->hall->id)
            ->set('selectedSlotId', (string) $this->slot->id)
            ->set('guestCount', 200)
            ->set('perPlatePrice', 1800)
            ->call('save', 'sent')
            ->assertHasNoErrors();

        $quotation = Quotation::withoutGlobalScope('tenant')->where('client_name', 'Conflicting Quote Client')->firstOrFail();

        Livewire::actingAs($this->owner)
            ->test(QuotationList::class)
            ->call('convertToBooking', $quotation->id);

        $quotation->refresh();
        $this->assertEquals('sent', $quotation->status);
        $this->assertNull($quotation->converted_booking_id);
    }
}
