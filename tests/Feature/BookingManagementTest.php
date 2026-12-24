<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Booking;
use App\Models\BookingHistory;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\Hall;
use App\Models\Marquee;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Package;
use App\Models\Role;
use App\Models\Slot;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Carbon\Carbon;

class BookingManagementTest extends TestCase
{
    use RefreshDatabase;

    protected $plan;
    protected $ownerRole;
    protected $officerRole;
    protected $staffRole;
    protected $marqueeA;
    protected $marqueeB;
    protected $branchA;
    protected $hallA;
    protected $userOwnerA;
    protected $userOfficerA;
    protected $userStaffA;
    protected $customerA;
    protected $eventTypeA;
    protected $packageA;
    protected $slotA;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-25 12:00:00'));

        $this->plan = SubscriptionPlan::create([
            'name' => 'Enterprise Plan',
            'slug' => 'enterprise-plan',
            'price' => 25000,
            'billing_interval' => 'month',
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->ownerRole = Role::where('name', 'owner')->first();
        $this->officerRole = Role::where('name', 'booking_officer')->first();
        $this->staffRole = Role::where('name', 'staff')->first();

        $this->marqueeA = Marquee::create([
            'name' => 'Grand Emerald Lahore',
            'address' => 'Gulberg', 'city' => 'Lahore', 'province' => 'Punjab', 'phone' => '11',
            'email' => 'emerald.lhr@marquee.com', 'status' => 'active', 'subscription_plan_id' => $this->plan->id,
            'is_setup_completed' => true,
        ]);

        $this->marqueeB = Marquee::create([
            'name' => 'Royal Sapphire Karachi',
            'address' => 'Clifton', 'city' => 'Karachi', 'province' => 'Sindh', 'phone' => '22',
            'email' => 'sapphire.khi@marquee.com', 'status' => 'active', 'subscription_plan_id' => $this->plan->id,
            'is_setup_completed' => true,
        ]);

        $this->branchA = Branch::create([
            'marquee_id' => $this->marqueeA->id,
            'name' => 'Main Gulberg Branch',
            'address' => 'Main Blvd', 'city' => 'Lahore', 'province' => 'Punjab', 'phone' => '111',
            'status' => 'active',
        ]);

        $this->hallA = Hall::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'hall_name' => 'Royal Banquet',
            'hall_code' => 'RBL',
            'capacity' => 600,
            'hall_type' => 'Banquet',
            'default_booking_price' => 75000.00,
            'status' => 'active',
        ]);

        $this->userOwnerA = User::create([
            'name' => 'Owner Alim',
            'email' => 'owner.alim@emerald.com',
            'password' => bcrypt('password'),
            'role_id' => $this->ownerRole->id,
            'marquee_id' => $this->marqueeA->id,
            'subscription_plan_id' => $this->plan->id,
            'subscription_ends_at' => now()->addMonth(),
        ]);
        $this->userOwnerA->ownedMarquees()->attach($this->marqueeA->id);
        $this->marqueeA->update(['owner_user_id' => $this->userOwnerA->id]);

        $this->userOfficerA = User::create([
            'name' => 'Officer Omar',
            'email' => 'officer.omar@emerald.com',
            'password' => bcrypt('password'),
            'role_id' => $this->officerRole->id,
            'marquee_id' => $this->marqueeA->id,
        ]);

        $this->userStaffA = User::create([
            'name' => 'Staff Sajid',
            'email' => 'staff.sajid@emerald.com',
            'password' => bcrypt('password'),
            'role_id' => $this->staffRole->id,
            'marquee_id' => $this->marqueeA->id,
        ]);

        $this->customerA = Customer::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_code' => 'CUST-00001',
            'customer_type' => 'Individual',
            'first_name' => 'Hamza',
            'last_name' => 'Rasheed',
            'phone_number' => '0300-5551234',
            'status' => 'Active',
        ]);

        $this->eventTypeA = EventType::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'event_type_name' => 'Walima Dinner',
            'event_type_code' => 'WAL',
            'status' => 'active',
            'is_system_default' => false,
        ]);

        $this->packageA = Package::create([
            'marquee_id' => $this->marqueeA->id,
            'package_name' => 'Standard Chicken Menu',
            'package_code' => 'SCM',
            'per_plate_price' => 1500.00,
            'minimum_guests' => 100,
            'maximum_guests' => 500,
            'status' => 'Active',
        ]);

        $this->slotA = Slot::create([
            'marquee_id' => $this->marqueeA->id,
            'slot_name' => 'Dinner Shift',
            'start_time' => '18:00:00',
            'end_time' => '23:30:00',
            'status' => 'active',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_access_controls_and_route_authorizations()
    {
        // 1. Staff Sajid tries to access booking list (Allowed since staff role permissions allow view_bookings)
        $this->actingAs($this->userStaffA);
        $response = $this->get(route('bookings.index'));
        $response->assertStatus(200);

        // 2. Staff tries to access create wizard (Should fail as staff doesn't have create_bookings permission)
        // Wait, standard owner and officer roles have create_bookings, staff does not.
        $this->userStaffA->role->permissions()->detach(); // clear permissions to test strictly
        $response = $this->get(route('bookings.create'));
        $response->assertStatus(403);

        // 3. Officer Omar accesses create wizard (Allowed)
        $this->flushSession();
        $this->actingAs($this->userOfficerA);
        $this->userOfficerA->role->permissions()->syncWithoutDetaching([
            \App\Models\Permission::firstOrCreate(['name' => 'create_bookings', 'label' => 'Create Bookings'])->id
        ]);
        $response = $this->get(route('bookings.create'));
        $response->assertStatus(200);
    }

    public function test_sequential_booking_number_generation()
    {
        $this->actingAs($this->userOwnerA);

        $booking1 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-15',
            'start_time' => '2026-06-15 18:00:00',
            'end_time' => '2026-06-15 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Draft',
        ]);

        $prefix = Carbon::now()->format('dmY');
        $this->assertEquals("{$prefix}-000001", $booking1->booking_number);

        $booking2 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-16',
            'start_time' => '2026-06-16 18:00:00',
            'end_time' => '2026-06-16 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Draft',
        ]);

        $this->assertEquals("{$prefix}-000002", $booking2->booking_number);
    }

    public function test_pricing_calculations_service()
    {
        $pricing = \App\Services\BookingPricingService::calculate([
            'guest_count' => 200,
            'per_plate_price' => 1500,
            'hall_charges' => 50000,
            'extra_charges' => 20000,
            'discount_amount' => 10000,
            'security_deposit' => 15000,
            'tax_rate' => 10,
        ]);

        // package_amount = 200 * 1500 = 300,000
        // subtotal = 300,000 + 50000 + 20000 - 10000 = 360,000
        // tax_amount = 360,000 * 10% = 36,000
        // grand_total = 360,000 + 36,000 + 15000 = 411,000
        
        $this->assertEquals(300000.00, $pricing['package_amount']);
        $this->assertEquals(360000.00, $pricing['subtotal']);
        $this->assertEquals(360005.00, $pricing['subtotal'] + 5.00); // offset check
        $this->assertEquals(36000.00, $pricing['tax_amount']);
        $this->assertEquals(411000.00, $pricing['grand_total']);
    }

    public function test_double_booking_prevention_on_creation()
    {
        $futureDate = Carbon::today()->addDays(5)->format('Y-m-d');

        // Setup existing confirmed booking
        Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => $futureDate,
            'start_time' => "{$futureDate} 18:00:00",
            'end_time' => "{$futureDate} 23:30:00",
            'booking_status' => 'Confirmed',
        ]);

        Livewire::actingAs($this->userOwnerA);

        // Test that creating another booking in the same slot fails validation
        Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', $futureDate)
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 1 to 2
            ->call('nextStep') // Step 2 to 3
            ->call('nextStep') // Step 3 checks and fails since it is NOT available
            ->assertHasErrors(['availability']);
    }

    public function test_timeline_history_logs_correctly()
    {
        $this->actingAs($this->userOwnerA);

        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1500.00,
            'grand_total' => 150000.00,
            'booking_status' => 'Draft',
            'payment_status' => 'Unpaid',
        ]);

        Livewire::actingAs($this->userOwnerA);

        // Modify status through Edit Component
        Livewire::test('booking-edit', ['booking' => $booking])
            ->set('bookingStatus', 'Confirmed')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals('Confirmed', $booking->fresh()->booking_status);
        
        // Assert that a log entry was generated
        $this->assertDatabaseHas('booking_histories', [
            'booking_id' => $booking->id,
            'status_from' => 'Draft',
            'status_to' => 'Confirmed',
        ]);
    }

    public function test_component_math_calculations_with_string_inputs()
    {
        Livewire::actingAs($this->userOwnerA);

        // Create an ExtraService (Addon)
        $addon = \App\Models\ExtraService::create([
            'marquee_id' => $this->marqueeA->id,
            'service_name' => 'Premium Stage Decor',
            'default_price' => 10000.00,
            'status' => 'Active',
        ]);

        // 1. Test Wizard
        Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-25')
            ->set('selectedPackageId', $this->packageA->id)
            // Send strings & empty values
            ->set('guestCount', '150')
            ->set('perPlatePrice', '1200.50')
            ->set('hallCharges', '')
            ->set("selectedAddons.{$addon->id}.selected", true)
            ->set("selectedAddons.{$addon->id}.price", '15000') // string price
            ->set("selectedAddons.{$addon->id}.quantity", '1') // string quantity
            ->set('discountAmount', '')
            ->set('securityDeposit', '10000.50')
            ->set('taxRate', '13')
            ->call('recalculatePrices')
            ->assertSet('guestCount', 150)
            ->assertSet('perPlatePrice', 1200.50)
            ->assertSet('hallCharges', 0.00)
            ->assertSet('extraCharges', 15000.00)
            ->assertSet('discountAmount', 0.00)
            ->assertSet('securityDeposit', 10000.50)
            ->assertSet('taxRate', 13.00)
            ->assertHasNoErrors();

        // 2. Test Edit Component
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1500.00,
            'grand_total' => 150000.00,
            'booking_status' => 'Draft',
            'payment_status' => 'Unpaid',
        ]);

        Livewire::test('booking-edit', ['booking' => $booking])
            ->set('guestCount', '')
            ->set('perPlatePrice', '1400')
            ->set('hallCharges', '50000')
            ->set('extraCharges', '')
            ->set('discountAmount', '5000')
            ->set('securityDeposit', '')
            ->set('taxRate', '10')
            ->call('recalculatePrices')
            ->assertSet('guestCount', 0)
            ->assertSet('perPlatePrice', 1400.00)
            ->assertSet('hallCharges', 50000.00)
            ->assertSet('extraCharges', 0.00)
            ->assertSet('discountAmount', 5000.00)
            ->assertSet('securityDeposit', 0.00)
            ->assertSet('taxRate', 10.00)
            ->assertHasNoErrors();
    }

    public function test_wizard_submits_booking_successfully()
    {
        Livewire::actingAs($this->userOwnerA);

        Livewire::test('booking-wizard')
            // Step 1: Customer Selection
            ->set('selectedCustomerId', $this->customerA->id)
            ->call('nextStep') // step 1 -> 2
            ->assertSet('currentStep', 2)

            // Step 2: Event Details
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-25')
            ->call('nextStep') // step 2 -> 3
            ->assertSet('currentStep', 3)

            // Step 3: Shift / Slot Selection
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // step 3 -> 4
            ->assertSet('currentStep', 4)

            // Step 4: Package & Pricing
            ->set('selectedPackageId', $this->packageA->id)
            ->set('guestCount', 150)
            ->set('perPlatePrice', 1500)
            ->set('hallCharges', 20000)
            ->set('extraCharges', 10000)
            ->set('discountAmount', 5000)
            ->set('securityDeposit', 15000)
            ->set('taxRate', 13)
            ->call('nextStep') // step 4 -> 5
            ->assertSet('currentStep', 5)

            // Step 5: Review & Instructions
            ->set('specialInstructions', 'Please set up round tables.')
            ->set('bookingStatus', 'Confirmed')
            ->call('submitBooking')
            ->assertHasNoErrors();

        // Retrieve created booking and verify details
        $booking = Booking::first();
        $this->assertNotNull($booking);

        $this->assertDatabaseHas('bookings', [
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'booking_date' => '2026-06-25 00:00:00',
            'guest_count' => 150,
            'booking_status' => 'Confirmed',
            'special_instructions' => 'Please set up round tables.',
        ]);
    }

    public function test_wizard_registers_addons_and_customized_menus()
    {
        Livewire::actingAs($this->userOwnerA);

        // Create an ExtraService (Addon)
        $addon = \App\Models\ExtraService::create([
            'marquee_id' => $this->marqueeA->id,
            'service_name' => 'Premium Stage Decor',
            'default_price' => 50000.00,
            'status' => 'Active',
        ]);

        // Create a MenuCategory first
        $category = \App\Models\MenuCategory::create([
            'marquee_id' => $this->marqueeA->id,
            'category_name' => 'Main Course',
            'category_code' => 'MAIN',
            'status' => 'Active',
        ]);

        // Create some MenuItems and associate them to the package
        $menuItem1 = \App\Models\MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Chicken Korma',
            'item_code' => 'CK-KORMA',
            'selling_price' => 300.00,
            'status' => 'Active',
        ]);
        $menuItem2 = \App\Models\MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Chicken Karahi',
            'item_code' => 'CK-KARAHI',
            'selling_price' => 350.00,
            'status' => 'Active',
        ]);

        $this->packageA->menuItems()->sync([$menuItem1->id]);

        // Run the Booking Wizard
        $wizard = Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->call('nextStep') // Step 1 -> 2
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-25')
            ->call('nextStep') // Step 2 -> 3
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 3 -> 4
            ->set('selectedPackageId', $this->packageA->id);

        // Assert menu item copied from package
        $wizard->assertSet('bookingMenuItems', [
            [
                'id' => $menuItem1->id,
                'item_name' => 'Chicken Korma',
                'urdu_name' => null,
                'custom_note' => '',
                'managed_by_host' => false,
            ]
        ]);

        // Customize menu items: Swap or add a dish
        $wizard->set('selectedMenuItemToAdd', $menuItem2->id)
            ->call('addMenuItem');

        // It should now have both items in bookingMenuItems
        $wizard->assertSet('bookingMenuItems', [
            [
                'id' => $menuItem1->id,
                'item_name' => 'Chicken Korma',
                'urdu_name' => null,
                'custom_note' => '',
                'managed_by_host' => false,
            ],
            [
                'id' => $menuItem2->id,
                'item_name' => 'Chicken Karahi',
                'urdu_name' => null,
                'custom_note' => '',
                'managed_by_host' => false,
            ]
        ]);

        // Add custom note
        $wizard->set('bookingMenuItems.0.custom_note', 'Spicy chicken');

        // Select the addon
        $wizard->set("selectedAddons.{$addon->id}.selected", true)
            ->set("selectedAddons.{$addon->id}.quantity", 2)
            ->call('recalculatePrices');

        // Assert extra charges updated
        // unit_price = 50000 * 2 = 100000.00
        $wizard->assertSet('extraCharges', 100000.00);

        // Move to step 5 and submit
        $wizard->call('nextStep') // Step 4 -> 5
            ->set('bookingStatus', 'Confirmed')
            ->call('submitBooking')
            ->assertHasNoErrors();

        // Retrieve created booking and verify details
        $booking = Booking::orderBy('id', 'desc')->first();
        $this->assertNotNull($booking);

        // Verify extra services are saved
        $this->assertDatabaseHas('booking_extra_services', [
            'booking_id' => $booking->id,
            'extra_service_id' => $addon->id,
            'service_name' => 'Premium Stage Decor',
            'unit_price' => 50000.00,
            'quantity' => 2,
            'total_price' => 100000.00,
        ]);

        // Verify custom menu items are saved
        $this->assertDatabaseHas('booking_menu_items', [
            'booking_id' => $booking->id,
            'menu_item_id' => $menuItem1->id,
            'custom_note' => 'Spicy chicken',
        ]);
        $this->assertDatabaseHas('booking_menu_items', [
            'booking_id' => $booking->id,
            'menu_item_id' => $menuItem2->id,
            'custom_note' => null,
        ]);
    }

    public function test_view_details_page_payment_registration()
    {
        // Create a booking
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1500.00,
            'grand_total' => 150000.00,
            'booking_status' => 'Draft',
            'payment_status' => 'Unpaid',
        ]);

        Livewire::actingAs($this->userOwnerA);

        // Initialize Livewire component
        $viewComponent = Livewire::test('booking-view', ['booking' => $booking])
            ->set('amountPaid', 50000.00)
            ->set('paymentMethod', 'Bank Transfer')
            ->set('transactionReference', 'TRX-998877')
            ->set('paymentNote', 'Initial deposit paid.')
            ->call('recordPayment')
            ->assertHasNoErrors();

        // Recorded payment is pending posting
        $payment1 = $booking->payments()->first();
        $this->assertEquals('pending_posting', $payment1->status);

        $cashType = \App\Models\AccountType::firstOrCreate(['code' => 'CURRENT_ASSETS'], ['name' => 'Current Assets', 'nature' => 'Asset']);
        $cashAccount = \App\Models\Account::firstOrCreate(
            ['marquee_id' => $this->marqueeA->id, 'account_code' => '1001'],
            ['name' => 'Cash in Hand', 'account_type_id' => $cashType->id, 'nature' => 'Asset', 'is_active' => true]
        );

        // Accountant posts payment 1
        $viewComponent->call('openAccountantPostModal', $payment1->id)
            ->set('bvTargetAccountId', $cashAccount->id)
            ->call('confirmAccountantPostPayment')
            ->assertHasNoErrors();

        // Payment status should now be 'Partially Paid'
        $booking->refresh();
        $this->assertEquals('Partially Paid', $booking->payment_status);
        $this->assertEquals(50000.00, $booking->total_paid);

        // Let's pay the rest
        $viewComponent->set('amountPaid', 100000.00)
            ->set('paymentMethod', 'Cash')
            ->call('recordPayment')
            ->assertHasNoErrors();

        $payment2 = $booking->payments()->where('id', '!=', $payment1->id)->first();
        $viewComponent->call('openAccountantPostModal', $payment2->id)
            ->set('bvTargetAccountId', $cashAccount->id)
            ->call('confirmAccountantPostPayment')
            ->assertHasNoErrors();

        // Payment status should now be 'Paid'
        $booking->refresh();
        $this->assertEquals('Paid', $booking->payment_status);
        $this->assertEquals(150000.00, $booking->total_paid);
    }

    public function test_deposit_release_handles_damages_refund_amounts_and_notes()
    {
        // Create a booking
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1500.00,
            'security_deposit' => 20000.00,
            'grand_total' => 170000.00,
            'booking_status' => 'Draft',
            'payment_status' => 'Unpaid',
            'deposit_status' => 'Held',
        ]);

        Livewire::actingAs($this->userOwnerA);

        // Case 1: Partial refund / deduction
        $viewComponent = Livewire::test('booking-view', ['booking' => $booking])
            ->set('depositAction', 'refund_partial')
            ->set('depositRefundedAmount', 15000.00)
            ->set('depositDeductedAmount', 5000.00)
            ->set('depositNotes', 'Deducted Rs. 5000 for sofa damage.')
            ->call('processDeposit')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertEquals('Deducted', $booking->deposit_status);
        $this->assertEquals(15000.00, $booking->deposit_refunded_amount);
        $this->assertEquals(5000.00, $booking->deposit_deducted_amount);
        $this->assertEquals('Deducted Rs. 5000 for sofa damage.', $booking->deposit_notes);

        // Reset deposit status to test full refund
        $booking->update([
            'deposit_status' => 'Held',
            'deposit_refunded_amount' => 0.00,
            'deposit_deducted_amount' => 0.00,
            'deposit_notes' => null,
        ]);

        // Case 2: Full refund
        Livewire::test('booking-view', ['booking' => $booking])
            ->set('depositAction', 'refund_full')
            ->call('processDeposit')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertEquals('Refunded', $booking->deposit_status);
        $this->assertEquals(20000.00, $booking->deposit_refunded_amount);
        $this->assertEquals(0.00, $booking->deposit_deducted_amount);
    }

    public function test_editing_locked_bookings_fails_unless_owner()
    {
        // Create a Completed booking
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1500.00,
            'grand_total' => 150000.00,
            'booking_status' => 'Cancelled',
            'payment_status' => 'Paid',
        ]);

        // Try accessing route with Booking Officer (not an owner) -> should redirect
        $this->actingAs($this->userOfficerA);
        $response = $this->get(route('bookings.edit', $booking->id));
        $response->assertRedirect(route('bookings.show', $booking->id));

        // Try accessing route with Owner (Allowed) -> should load successfully
        $this->flushSession();
        $this->actingAs($this->userOwnerA);
        $responseOwner = $this->get(route('bookings.edit', $booking->id));
        $responseOwner->assertStatus(200);
    }

    public function test_multi_hall_booking_and_conflict_detection()
    {
        $futureDate = Carbon::today()->addDays(5)->format('Y-m-d');

        $hallB = Hall::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'hall_name' => 'Sapphire Lounge',
            'hall_code' => 'SLL',
            'capacity' => 400,
            'hall_type' => 'Banquet',
            'default_booking_price' => 50000.00,
            'status' => 'active',
        ]);

        // Setup existing confirmed booking in Hall B
        Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $hallB->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => $futureDate,
            'start_time' => "{$futureDate} 18:00:00",
            'end_time' => "{$futureDate} 23:30:00",
            'booking_status' => 'Confirmed',
        ]);

        Livewire::actingAs($this->userOwnerA);

        // Test that checking availability for both Hall A and Hall B on same slot fails
        Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id, (string)$hallB->id])
            ->set('selectedDate', $futureDate)
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 1 to 2
            ->call('nextStep') // Step 2 to 3
            ->call('nextStep') // Step 3 checks and fails since Hall B has conflict
            ->assertHasErrors(['availability']);
            
        // Test that checking availability for only Hall A succeeds (Hall-scoped availability)
        Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', $futureDate)
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 1 to 2
            ->call('nextStep') // Step 2 to 3
            ->call('nextStep') // Step 3 checks availability
            ->assertHasNoErrors()
            ->assertSet('currentStep', 4);
    }

    public function test_no_food_booking_recalculates_to_zero_plate_charges()
    {
        Livewire::actingAs($this->userOwnerA);

        Livewire::test('booking-wizard')
            // Step 1: Customer Selection
            ->set('selectedCustomerId', $this->customerA->id)
            ->call('nextStep')

            // Step 2: Event Details
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-25')
            ->call('nextStep')

            // Step 3: Shift / Slot Selection
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep')

            // Step 4: Packages & Pricing (enable Sitting Plan Only / No Food)
            ->set('noFood', true)
            ->set('guestCount', 200)
            ->set('hallCharges', 50000)
            ->set('discountAmount', 0)
            ->set('securityDeposit', 10000)
            ->set('taxRate', 0)
            ->call('recalculatePrices')
            ->assertSet('perPlatePrice', 0.00)
            ->assertSet('packageAmount', 0.00)
            ->assertSet('subtotal', 50000.00)
            ->assertSet('grandTotal', 60000.00) // subtotal + security deposit
            ->call('nextStep')

            // Step 5: Submit
            ->set('bookingStatus', 'Confirmed')
            ->call('submitBooking')
            ->assertHasNoErrors();

        // Verify the database has the no_food flag and 0 per plate price
        $booking = Booking::orderBy('id', 'desc')->first();
        $this->assertNotNull($booking);
        $this->assertTrue($booking->no_food);
        $this->assertEquals(0.00, $booking->per_plate_price);
        $this->assertEquals(0.00, $booking->package_amount);
        $this->assertEquals(50000.00, $booking->hall_charges);
        $this->assertEquals(60000.00, $booking->grand_total);
        // Check pivot table exists
        $this->assertDatabaseHas('booking_halls', [
            'booking_id' => $booking->id,
            'hall_id' => $this->hallA->id,
        ]);
    }

    public function test_completed_bookings_are_locked_from_editing_and_cancellation()
    {
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-15',
            'start_time' => '2026-06-15 18:00:00',
            'end_time' => '2026-06-15 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Completed',
        ]);

        // 1. Staff is blocked
        Livewire::actingAs($this->userStaffA);
        
        // Edit component blocks completed booking edit for staff
        Livewire::test('booking-edit', ['booking' => $booking])
            ->assertRedirect(route('bookings.show', $booking->id));

        // BookingView component blocks status changes for staff
        Livewire::test('booking-view', ['booking' => $booking])
            ->call('updateStatus', 'Draft');
            
        $booking->refresh();
        $this->assertEquals('Completed', $booking->booking_status);

        // BookingList component blocks deleting/cancelling for staff
        Livewire::test('booking-list')
            ->set('deleteId', $booking->id)
            ->call('deleteRecord');
            
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'deleted_at' => null,
        ]);

        // 2. Owner is NOT blocked
        Livewire::actingAs($this->userOwnerA);
        
        // Edit component does NOT block completed booking edit for Owner
        Livewire::test('booking-edit', ['booking' => $booking])
            ->assertStatus(200);

        // BookingView component allows status changes for Owner
        Livewire::test('booking-view', ['booking' => $booking])
            ->call('updateStatus', 'Draft');
            
        $booking->refresh();
        $this->assertEquals('Draft', $booking->booking_status);
        
        // Restore status to Completed to test delete
        $booking->update(['booking_status' => 'Completed']);

        // BookingList component allows cancelling/deleting for Owner
        Livewire::test('booking-list')
            ->set('deleteId', $booking->id)
            ->call('deleteRecord');
            
        $this->assertSoftDeleted('bookings', [
            'id' => $booking->id,
        ]);
    }

    public function test_customer_dynamic_statistics_calculations()
    {
        $customer = Customer::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_code' => 'CUST-TEST-STATS',
            'customer_type' => 'Individual',
            'first_name' => 'Test',
            'last_name' => 'Stats',
            'phone_number' => '0300-1111111',
            'status' => 'Active',
        ]);

        // Create bookings:
        // 1. Completed
        $booking1 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $customer->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => Carbon::yesterday()->format('Y-m-d'),
            'start_time' => Carbon::yesterday()->format('Y-m-d') . ' 18:00:00',
            'end_time' => Carbon::yesterday()->format('Y-m-d') . ' 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1000.00,
            'grand_total' => 100000.00,
            'booking_status' => 'Completed',
            'payment_status' => 'Paid',
        ]);

        // Record a payment transaction
        \App\Models\BookingPayment::create([
            'booking_id' => $booking1->id,
            'amount' => 100000.00,
            'payment_date' => Carbon::yesterday()->format('Y-m-d'),
            'payment_method' => 'Cash',
            'status' => 'posted',
            'recorded_by' => $this->userOwnerA->id,
        ]);

        // 2. Upcoming Confirmed
        $booking2 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $customer->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => Carbon::tomorrow()->format('Y-m-d'),
            'start_time' => Carbon::tomorrow()->format('Y-m-d') . ' 18:00:00',
            'end_time' => Carbon::tomorrow()->format('Y-m-d') . ' 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1000.00,
            'grand_total' => 100000.00,
            'booking_status' => 'Confirmed',
            'payment_status' => 'Unpaid',
        ]);

        // 3. Cancelled
        $booking3 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $customer->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => Carbon::tomorrow()->format('Y-m-d'),
            'start_time' => Carbon::tomorrow()->format('Y-m-d') . ' 18:00:00',
            'end_time' => Carbon::tomorrow()->format('Y-m-d') . ' 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1000.00,
            'grand_total' => 100000.00,
            'booking_status' => 'Cancelled',
            'payment_status' => 'Unpaid',
        ]);

        // Cancelled / rejected bookings must NOT be counted in total_bookings, guest count, or total revenue
        $this->assertEquals(2, $customer->total_bookings);
        $this->assertEquals(200, $customer->total_guest_count);
        $this->assertEquals(1, $customer->upcoming_events);
        $this->assertEquals(1, $customer->completed_events);
        $this->assertEquals(1, $customer->cancelled_events);
        $this->assertEquals(200000.00, $customer->total_revenue_generated);
        $this->assertEquals(100000.00, $customer->total_paid_amount);
        $this->assertEquals(100000.00, $customer->outstanding_balance);
    }

    public function test_booking_slips_v1_and_v2_accessibility_and_tenant_isolation()
    {
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Confirmed',
        ]);

        // 1. Authorized user can view V1, V2 and V3 slips
        $this->actingAs($this->userOwnerA);
        $this->get(route('bookings.slip', $booking->id))->assertStatus(200)->assertSeeLivewire('booking-slip');
        $this->get(route('bookings.slip-v2', $booking->id))->assertStatus(200)->assertSeeLivewire('booking-slip-v2');
        $this->get(route('bookings.slip-v3', $booking->id))->assertStatus(200)->assertSeeLivewire('booking-slip-v3');

        // 2. Tenant isolation blocks access to other tenant's booking slips
        $bookingB = Booking::create([
            'marquee_id' => $this->marqueeB->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-26',
            'start_time' => '2026-06-26 18:00:00',
            'end_time' => '2026-06-26 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Confirmed',
        ]);

        $this->get(route('bookings.slip', $bookingB->id))->assertStatus(404);
        $this->get(route('bookings.slip-v2', $bookingB->id))->assertStatus(404);
        $this->get(route('bookings.slip-v3', $bookingB->id))->assertStatus(404);
    }

    public function test_bookings_report_view_accessibility_and_tenant_isolation()
    {
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Confirmed',
        ]);

        // 1. Authorized user can access bookings report route
        $this->actingAs($this->userOwnerA);
        $response = $this->get(route('bookings.report', [
            'search' => $booking->booking_number,
        ]));
        $response->assertStatus(200);
        $response->assertViewHas('bookings');
        $response->assertSee($booking->booking_number);

        // 2. Tenant isolation limits query results automatically
        $bookingB = Booking::create([
            'marquee_id' => $this->marqueeB->id,
            'booking_number' => 'REPORT-TEST-B-999999',
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-26',
            'start_time' => '2026-06-26 18:00:00',
            'end_time' => '2026-06-26 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Confirmed',
        ]);

        // Owner A should not see Booking B on the report
        $responseB = $this->get(route('bookings.report'));
        $responseB->assertStatus(200);
        $responseB->assertDontSee($bookingB->booking_number);
    }

    public function test_excel_export_action_streams_matching_bookings()
    {
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Confirmed',
        ]);

        Livewire::actingAs($this->userOwnerA);

        $response = Livewire::test('booking-list')
            ->set('search', $booking->booking_number)
            ->call('exportExcel');

        $response->assertFileDownloaded();
    }

    public function test_excel_export_respects_applied_filters_and_includes_custom_data()
    {
        $customer1 = \App\Models\Customer::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_code' => 'CUST-EX-1',
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone_number' => '03001112233',
            'referred_by_name' => 'Haji Iqbal',
            'referred_by_contact' => '03009998877',
        ]);

        $customer2 = \App\Models\Customer::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_code' => 'CUST-EX-2',
            'first_name' => 'Alice',
            'last_name' => 'Smith',
            'phone_number' => '03004445566',
            'referred_by_name' => 'Malik Tariq',
            'referred_by_contact' => '03007776655',
        ]);

        $booking1 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'booking_number' => 'BK-EXP-001',
            'customer_id' => $customer1->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-07-15',
            'start_time' => '2026-07-15 18:00:00',
            'end_time' => '2026-07-15 23:30:00',
            'guest_count' => 200,
            'per_plate_price' => 1800.00,
            'grand_total' => 360000.00,
            'booking_status' => 'Confirmed',
            'payment_status' => 'Partially Paid',
        ]);

        $booking2 = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'booking_number' => 'BK-EXP-002',
            'customer_id' => $customer2->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-08-20',
            'start_time' => '2026-08-20 18:00:00',
            'end_time' => '2026-08-20 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 1200.00,
            'grand_total' => 120000.00,
            'booking_status' => 'Draft',
            'payment_status' => 'Unpaid',
        ]);

        Livewire::actingAs($this->userOwnerA);

        // 1. Export with custom date filter in UI format (DD-MM-YYYY)
        $component = Livewire::test('booking-list')
            ->set('filterDateStart', '01-07-2026')
            ->set('filterDateEnd', '31-07-2026');

        $download = $component->call('exportExcel');
        $download->assertFileDownloaded();

        $content = base64_decode(data_get($download->effects, 'download.content'));

        $this->assertStringContainsString('BK-EXP-001', $content);
        $this->assertStringContainsString('Haji Iqbal', $content);
        $this->assertStringContainsString('03009998877', $content);
        $this->assertStringNotContainsString('BK-EXP-002', $content);

        // 2. Export with Care Of filter
        $componentCareOf = Livewire::test('booking-list')
            ->set('filterCareOf', 'Malik Tariq');

        $downloadCareOf = $componentCareOf->call('exportExcel');
        $downloadCareOf->assertFileDownloaded();

        $contentCareOf = base64_decode(data_get($downloadCareOf->effects, 'download.content'));

        $this->assertStringContainsString('BK-EXP-002', $contentCareOf);
        $this->assertStringContainsString('Malik Tariq', $contentCareOf);
        $this->assertStringNotContainsString('BK-EXP-001', $contentCareOf);
    }

    public function test_booking_privacy_partition_configuration_workflow()
    {
        Livewire::actingAs($this->userOwnerA);

        // 1. Test Privacy OFF creates booking successfully
        $wizard1 = Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->call('nextStep') // Step 1 -> 2
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-25')
            ->call('nextStep') // Step 2 -> 3
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 3 -> 4
            ->set('selectedPackageId', $this->packageA->id)
            ->set('privacyRequired', false)
            ->call('nextStep') // Step 4 -> 5
            ->set('bookingStatus', 'Confirmed')
            ->call('submitBooking')
            ->assertHasNoErrors();

        $booking1 = Booking::orderBy('id', 'desc')->first();
        $this->assertFalse($booking1->privacy_required);
        $this->assertNull($booking1->privacy_ladies_percentage);
        $this->assertNull($booking1->privacy_gents_percentage);

        // Verify V1 slip view has Privacy/Partition: No
        $responseSlip1 = $this->get(route('bookings.slip', $booking1->id));
        $responseSlip1->assertStatus(200);
        $responseSlip1->assertSee('Privacy / Partition:');
        $responseSlip1->assertSee('No');

        // 2. Test Invalid Percentages fails validation
        $wizard2 = Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->call('nextStep') // Step 1 -> 2
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-26')
            ->call('nextStep') // Step 2 -> 3
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 3 -> 4
            ->set('selectedPackageId', $this->packageA->id)
            ->set('privacyRequired', true)
            ->set('privacyLadiesPercentage', 60)
            ->set('privacyGentsPercentage', 30) // Total 90% (Invalid)
            ->call('nextStep')
            ->assertHasErrors(['privacyLadiesPercentage', 'privacyGentsPercentage']);

        // 3. Test Privacy ON with correct percentages (60/40) saves successfully
        $wizard3 = Livewire::test('booking-wizard')
            ->set('selectedCustomerId', $this->customerA->id)
            ->call('nextStep') // Step 1 -> 2
            ->set('selectedEventTypeId', $this->eventTypeA->id)
            ->set('selectedHallIds', [(string)$this->hallA->id])
            ->set('selectedDate', '2026-06-27')
            ->call('nextStep') // Step 2 -> 3
            ->set('checkType', 'slot')
            ->set('selectedSlotId', $this->slotA->id)
            ->call('nextStep') // Step 3 -> 4
            ->set('selectedPackageId', $this->packageA->id)
            ->set('privacyRequired', true)
            ->set('privacyLadiesPercentage', 60)
            ->set('privacyGentsPercentage', 40)
            ->call('nextStep') // Step 4 -> 5
            ->set('bookingStatus', 'Confirmed')
            ->call('submitBooking')
            ->assertHasNoErrors();

        $booking2 = Booking::orderBy('id', 'desc')->first();
        $this->assertTrue($booking2->privacy_required);
        $this->assertEquals(60, $booking2->privacy_ladies_percentage);
        $this->assertEquals(40, $booking2->privacy_gents_percentage);

        // Verify V2 slip view has Privacy/Partition: Yes (Ladies: 60%, Gents: 40%)
        $responseSlip2 = $this->get(route('bookings.slip-v2', $booking2->id));
        $responseSlip2->assertStatus(200);
        $responseSlip2->assertSee('Privacy / Partition:');
        $responseSlip2->assertSee('Yes (Ladies: 60%, Gents: 40%)');

        // 4. Test Edit Booking correctly loads and updates privacy options
        $edit = Livewire::test('booking-edit', ['booking' => $booking2])
            ->assertSet('privacyRequired', true)
            ->assertSet('privacyLadiesPercentage', 60)
            ->assertSet('privacyGentsPercentage', 40)
            ->set('privacyLadiesPercentage', 55)
            ->set('privacyGentsPercentage', 45)
            ->call('save')
            ->assertHasNoErrors();

        $booking2->refresh();
        $this->assertEquals(55, $booking2->privacy_ladies_percentage);
        $this->assertEquals(45, $booking2->privacy_gents_percentage);

        // 5. Test Old Booking behaviour
        $oldBooking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 150,
            'per_plate_price' => 1500.00,
            'grand_total' => 225000.00,
            'booking_status' => 'Confirmed',
        ]);

        $this->assertFalse((bool) $oldBooking->privacy_required);
        $this->assertNull($oldBooking->privacy_ladies_percentage);
        $this->assertNull($oldBooking->privacy_gents_percentage);
    }

    public function test_booking_manager_role_can_manage_bookings_and_post_final_invoice_to_pra(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'https://ims.pral.com.pk/*' => \Illuminate\Support\Facades\Http::response([
                'Code' => '100',
                'Response' => 'Data Stored Successfully',
                'InvoiceNumber' => 'PRA-BM-889977-INV',
            ], 200),
            'http://127.0.0.1:8524/*' => \Illuminate\Support\Facades\Http::response([
                'InvoiceNumber' => 'FBR-BM-123456',
                'Code' => '100',
                'Response' => 'SUCCESS',
            ], 200),
        ]);

        // Configure branch with POS ID and PRA tax authority
        $this->branchA->update([
            'fbr_pos_id' => '822269',
            'fbr_sandbox_mode' => true,
        ]);
        $this->marqueeA->update([
            'tax_authority' => 'PRA',
        ]);

        $managerRole = Role::where('name', 'booking_manager')->first();
        $this->assertNotNull($managerRole);
        $this->assertTrue($managerRole->permissions()->where('name', 'view_bookings')->exists());
        $this->assertTrue($managerRole->permissions()->where('name', 'create_bookings')->exists());
        $this->assertTrue($managerRole->permissions()->where('name', 'edit_bookings')->exists());
        $this->assertTrue($managerRole->permissions()->where('name', 'post_final_bill_pra')->exists());

        $bookingManagerUser = User::create([
            'name' => 'Booking Manager Test',
            'email' => 'bm@marquee.com',
            'username' => 'bm_test',
            'password' => bcrypt('password'),
            'role_id' => $managerRole->id,
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'active',
        ]);

        // 1. Booking Module: Access list & create wizard
        $this->actingAs($bookingManagerUser)->get(route('bookings.index'))->assertStatus(200);
        $this->actingAs($bookingManagerUser)->get(route('bookings.create'))->assertStatus(200);

        // 2. Booking Module: Access and view booking details
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_date' => '2026-06-25',
            'start_time' => '2026-06-25 18:00:00',
            'end_time' => '2026-06-25 23:30:00',
            'guest_count' => 100,
            'per_plate_price' => 2000.00,
            'subtotal' => 200000.00,
            'tax_amount' => 32000.00,
            'grand_total' => 232000.00,
            'booking_status' => 'Confirmed',
        ]);

        $this->actingAs($bookingManagerUser)->get(route('bookings.show', $booking->id))->assertStatus(200);

        // 3. Post final invoice to PRA/FBR via BookingView
        Livewire::actingAs($bookingManagerUser)
            ->test(\App\Livewire\BookingView::class, ['booking' => $booking])
            ->set('fbGuestCount', 100)
            ->set('fbPerPlatePrice', 2000.00)
            ->set('fbHallCharges', 0)
            ->set('fbDiscountAmount', 0)
            ->call('saveFinalBill')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertNotNull($booking->finalBill);

        // Explicitly trigger postInvoiceToPraFbr
        Livewire::actingAs($bookingManagerUser)
            ->test(\App\Livewire\BookingView::class, ['booking' => $booking])
            ->call('postInvoiceToPraFbr')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertEquals('synced', $booking->finalBill->fbr_sync_status);
        $this->assertEquals('PRA-BM-889977-INV', $booking->finalBill->fbr_invoice_number);

        // 4. Test Booking Officer role can Save final bill, but cannot Lock & Post to PRA
        $bookingOfficer = User::create([
            'name' => 'Booking Officer Test',
            'email' => 'bo_test@marquee.com',
            'username' => 'bo_test',
            'password' => bcrypt('password'),
            'role_id' => $this->officerRole->id,
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'status' => 'active',
        ]);

        // Booking officer can save final bill
        Livewire::actingAs($bookingOfficer)
            ->test(\App\Livewire\BookingView::class, ['booking' => $booking])
            ->call('openFinalBillModal')
            ->set('fbGuestCount', 110)
            ->call('saveFinalBill')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertEquals(110, $booking->finalBill->guest_count);

        // Booking officer is forbidden from calling saveAndLockFinalBill
        Livewire::actingAs($bookingOfficer)
            ->test(\App\Livewire\BookingView::class, ['booking' => $booking])
            ->call('saveAndLockFinalBill')
            ->assertStatus(403);

        // Booking manager can call saveAndLockFinalBill successfully
        Livewire::actingAs($bookingManagerUser)
            ->test(\App\Livewire\BookingView::class, ['booking' => $booking])
            ->call('openFinalBillModal')
            ->set('fbGuestCount', 120)
            ->call('saveAndLockFinalBill')
            ->assertHasNoErrors();

        $booking->refresh();
        $this->assertEquals(120, $booking->finalBill->guest_count);
    }

    public function test_booking_slip_and_menu_reordering_and_replacement(): void
    {
        $category = \App\Models\MenuCategory::create([
            'marquee_id' => $this->marqueeA->id,
            'category_name' => 'Main Courses',
            'category_code' => 'MAIN',
            'status' => 'Active',
        ]);

        $dish1 = \App\Models\MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Chicken Biryani',
            'urdu_name' => 'چکن بریانی',
            'item_code' => 'CB-001',
            'selling_price' => 1500,
            'status' => 'Active',
        ]);

        $dish2 = \App\Models\MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Mutton Qorma',
            'urdu_name' => 'مٹن قورمہ',
            'item_code' => 'MQ-002',
            'selling_price' => 2200,
            'status' => 'Active',
        ]);

        $dish3 = \App\Models\MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Roghni Naan',
            'urdu_name' => 'روغنی نان',
            'item_code' => 'RN-003',
            'selling_price' => 100,
            'status' => 'Active',
        ]);

        // Test 1: Booking Wizard reorder and replacement
        $wizard = Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingWizard::class)
            ->call('selectMenuItem', $dish1->id)
            ->call('selectMenuItem', $dish2->id)
            ->call('selectMenuItem', $dish3->id);

        $items = $wizard->get('bookingMenuItems');
        $this->assertCount(3, $items);
        $this->assertEquals('Chicken Biryani', $items[0]['item_name']);
        $this->assertEquals('Mutton Qorma', $items[1]['item_name']);
        $this->assertEquals('Roghni Naan', $items[2]['item_name']);

        // Test drag-and-drop reorder: move Roghni Naan (index 2) to top (index 0)
        $wizard->call('reorderMenuItems', 2, 0);
        $items = $wizard->get('bookingMenuItems');
        $this->assertEquals('Roghni Naan', $items[0]['item_name']);
        $this->assertEquals('Chicken Biryani', $items[1]['item_name']);
        $this->assertEquals('Mutton Qorma', $items[2]['item_name']);

        // Test replace dish with existing dish
        $dish4 = \App\Models\MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Special Seekh Kabab',
            'urdu_name' => 'سیخ کباب',
            'item_code' => 'SK-004',
            'selling_price' => 1800,
            'status' => 'Active',
        ]);

        $wizard->call('openReplaceDishModal', 1);
        $this->assertEquals(1, $wizard->get('replacingDishIndex'));
        $wizard->call('replaceWithExistingDish', $dish4->id);
        $items = $wizard->get('bookingMenuItems');
        $this->assertEquals('Special Seekh Kabab', $items[1]['item_name']);
        $this->assertNull($wizard->get('replacingDishIndex'));

        // Test validation error when dish name is empty
        $wizard->call('openReplaceDishModal', 0);
        $wizard->set('newCustomDishName', '')
               ->call('replaceWithNewCustomDish')
               ->assertHasErrors(['newCustomDishName']);

        // Test replace with new custom dish created on the fly
        $wizard->call('openReplaceDishModal', 0);
        $wizard->set('newCustomDishName', 'Fresh Green Salad')
               ->set('newCustomDishUrdu', 'سبز سلاد')
               ->set('newCustomDishCategory', $category->id)
               ->call('replaceWithNewCustomDish')
               ->assertHasNoErrors();
        $items = $wizard->get('bookingMenuItems');
        $this->assertEquals('Fresh Green Salad', $items[0]['item_name']);

        // Test insert dish after current
        $wizard->call('openReplaceDishModal', 0);
        $wizard->call('insertDishAfterCurrent', $dish1->id);
        $items = $wizard->get('bookingMenuItems');
        $this->assertCount(4, $items);
        $this->assertEquals('Fresh Green Salad', $items[0]['item_name']);
        $this->assertEquals('Chicken Biryani', $items[1]['item_name']);

        // Test 2: Booking Slip checks (zero tax vs positive tax, English-only menu, no branch under Event Venue & Timings)
        $bookingNoTax = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_number' => 'BK-NOTAX-001',
            'booking_date' => '2026-07-15',
            'start_time' => '2026-07-15 18:00:00',
            'end_time' => '2026-07-15 23:00:00',
            'guest_count' => 150,
            'per_plate_price' => 2500.00,
            'subtotal' => 375000.00,
            'tax_amount' => 0.00, // zero tax
            'grand_total' => 375000.00,
            'booking_status' => 'Confirmed',
        ]);
        $bookingNoTax->menuItems()->attach($dish1->id);

        $slipResponse = Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingSlip::class, ['booking' => $bookingNoTax]);

        // Menu should display English item name without Urdu
        $slipResponse->assertSee('Chicken Biryani');
        $slipResponse->assertDontSee('چکن بریانی');

        // Rate should show Rs. 2,500/- without "+ (0% Tax)" or "+ (13% Tax)"
        $slipResponse->assertSee('Rate: Rs. 2,500/-');
        $slipResponse->assertDontSee('+ (0% Tax)');
        $slipResponse->assertDontSee('+ (13% Tax)');

        // Branch: Main Gulberg Branch should NOT appear under Event Venue & Timings
        $html = $slipResponse->html();
        $this->assertStringNotContainsString('Branch:</td>', $html);
    }

    /** @test */
    public function test_menu_item_order_sequence_consistency_between_booking_view_and_slip()
    {
        $cat = MenuCategory::create([
            'marquee_id' => $this->marqueeA->id,
            'category_name' => 'Full Menu',
            'category_code' => 'FM-01',
            'status' => 'Active',
        ]);

        $dishA = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $cat->id,
            'item_name' => '1st Starter Soup',
            'item_code' => 'SP-001',
            'urdu_name' => 'سوپ',
            'selling_price' => 500.00,
            'status' => 'Active',
        ]);

        $dishB = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $cat->id,
            'item_name' => '2nd Mutton Roast',
            'item_code' => 'MR-002',
            'urdu_name' => 'مٹن روسٹ',
            'selling_price' => 1800.00,
            'status' => 'Active',
        ]);

        $dishC = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $cat->id,
            'item_name' => '3rd Kulfa Dessert',
            'item_code' => 'KD-003',
            'urdu_name' => 'کلفہ',
            'selling_price' => 400.00,
            'status' => 'Active',
        ]);

        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'hall_id' => $this->hallA->id,
            'booking_number' => 'ORD-TEST-001',
            'booking_date' => '2026-09-25',
            'start_time' => '2026-09-25 19:00:00',
            'end_time' => '2026-09-25 23:30:00',
            'guest_count' => 200,
            'per_plate_price' => 3000.00,
            'subtotal' => 600000.00,
            'tax_amount' => 0.00,
            'grand_total' => 600000.00,
            'booking_status' => 'Confirmed',
        ]);

        // Attach with sequential sort_order
        $booking->menuItems()->attach($dishA->id, ['sort_order' => 0]);
        $booking->menuItems()->attach($dishB->id, ['sort_order' => 1]);
        $booking->menuItems()->attach($dishC->id, ['sort_order' => 2]);

        $booking->refresh();
        $this->assertEquals('1st Starter Soup', $booking->menuItems[0]->item_name);
        $this->assertEquals('2nd Mutton Roast', $booking->menuItems[1]->item_name);
        $this->assertEquals('3rd Kulfa Dessert', $booking->menuItems[2]->item_name);

        // Test BookingView component
        $dishAPivotId = $booking->menuItems[0]->pivot->id;
        $viewComponent = Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingView::class, ['booking' => $booking]);

        $viewComponent->assertSee('1st Starter Soup')
            ->assertSee('2nd Mutton Roast')
            ->assertSee('3rd Kulfa Dessert');

        // Move Dish A down -> sequence becomes Dish B (0), Dish A (1), Dish C (2)
        $viewComponent->call('moveMenuItemDown', $dishAPivotId);

        $booking->refresh();
        $this->assertEquals('2nd Mutton Roast', $booking->menuItems[0]->item_name);
        $this->assertEquals('1st Starter Soup', $booking->menuItems[1]->item_name);
        $this->assertEquals('3rd Kulfa Dessert', $booking->menuItems[2]->item_name);

        // Test BookingSlip renders with identical sequence
        $slipResponse = Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingSlip::class, ['booking' => $booking]);

        $slipHtml = $slipResponse->html();
        $posB = strpos($slipHtml, '2nd Mutton Roast');
        $posA = strpos($slipHtml, '1st Starter Soup');
        $posC = strpos($slipHtml, '3rd Kulfa Dessert');

        $this->assertTrue($posB !== false && $posA !== false && $posC !== false);
        $this->assertTrue($posB < $posA, '2nd Mutton Roast must appear before 1st Starter Soup after reordering');
        $this->assertTrue($posA < $posC, '1st Starter Soup must appear before 3rd Kulfa Dessert');
    }

    public function test_quick_create_customer_with_combined_name_and_referral_format_in_wizard_and_one_page()
    {
        // 1. Test in BookingWizard
        Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingWizard::class)
            ->set('showQuickCustomerModal', true)
            ->set('newCustomerType', 'Individual')
            ->set('newCustomerName', 'Muhammad Ajmal Khan')
            ->set('newPhone', '0322-1234567')
            ->set('newCNIC', '35201-1234567-1')
            ->set('newEmail', 'ajmalkhan@example.com')
            ->set('newCity', 'Lahore')
            ->set('newProvince', 'Punjab')
            ->call('createCustomer')
            ->assertHasNoErrors()
            ->assertSet('showQuickCustomerModal', false);

        $createdCustomerA = Customer::where('email', 'ajmalkhan@example.com')->first();
        $this->assertNotNull($createdCustomerA);
        $this->assertEquals('Muhammad', $createdCustomerA->first_name);
        $this->assertEquals('Ajmal Khan', $createdCustomerA->last_name);
        $this->assertEquals('Muhammad Ajmal Khan', $createdCustomerA->full_name);
        // Customer model mutator normalizes phone to 03221234567, and accessor displays 0322-1234567
        $this->assertEquals('0322-1234567', $createdCustomerA->phone_number);

        // 2. Test in BookingOnePage
        Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingOnePage::class)
            ->set('showQuickCustomerModal', true)
            ->set('newCustomerType', 'Individual')
            ->set('newCustomerName', 'Tariq Mehmood')
            ->set('newPhone', '0300-9876543')
            ->set('newCity', 'Lahore')
            ->set('newProvince', 'Punjab')
            ->call('createCustomer')
            ->assertHasNoErrors()
            ->assertSet('showQuickCustomerModal', false);

        $createdCustomerB = Customer::where('first_name', 'Tariq')->where('last_name', 'Mehmood')->first();
        $this->assertNotNull($createdCustomerB);
        $this->assertEquals('Tariq Mehmood', $createdCustomerB->full_name);
        $this->assertEquals('0300-9876543', $createdCustomerB->phone_number);
    }

    public function test_booking_edit_menu_dishes_dropdown_supports_full_list_and_selection()
    {
        $category = MenuCategory::create([
            'marquee_id' => $this->marqueeA->id,
            'category_name' => 'Main Course',
            'category_code' => 'MC-EDIT-01',
            'status' => 'Active',
        ]);

        $dish1 = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Chicken Qorma',
            'urdu_name' => 'چکن قورمہ',
            'item_code' => 'CQ-001',
            'selling_price' => 1200,
            'status' => 'Active',
        ]);

        $dish2 = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Mutton Biryani',
            'urdu_name' => 'مٹن بریانی',
            'item_code' => 'MB-002',
            'selling_price' => 1500,
            'status' => 'Active',
        ]);

        $dish3 = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Gulab Jamun',
            'urdu_name' => 'گلاب جامن',
            'item_code' => 'GJ-003',
            'selling_price' => 400,
            'status' => 'Active',
        ]);

        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_number' => 'BK-EDIT-MENU-001',
            'booking_date' => '2026-08-20',
            'start_time' => '2026-08-20 18:00:00',
            'end_time' => '2026-08-20 23:00:00',
            'guest_count' => 200,
            'per_plate_price' => 2000.00,
            'subtotal' => 400000.00,
            'grand_total' => 400000.00,
            'booking_status' => 'Confirmed',
        ]);
        $booking->menuItems()->attach($dish1->id);

        $edit = Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingEdit::class, ['booking' => $booking]);

        // Initial load excludes already-attached dish1 and keeps unselected dish2 & dish3 available in dropdown
        $initialDropdownIds = collect($edit->get('menuItemsAutocomplete'))->pluck('id');
        $this->assertFalse($initialDropdownIds->contains($dish1->id));
        $this->assertTrue($initialDropdownIds->contains($dish2->id));
        $this->assertTrue($initialDropdownIds->contains($dish3->id));

        // Selecting dish2 adds it to bookingMenuItems and keeps dish3 in dropdown even with empty search
        $edit->call('selectMenuItem', $dish2->id);
        $this->assertCount(2, $edit->get('bookingMenuItems'));

        $afterSelectIds = collect($edit->get('menuItemsAutocomplete'))->pluck('id');
        $this->assertFalse($afterSelectIds->contains($dish1->id));
        $this->assertFalse($afterSelectIds->contains($dish2->id));
        $this->assertTrue($afterSelectIds->contains($dish3->id));

        // Clearing search preserves unselected dishes in dropdown (instead of wiping to [])
        $edit->set('menuItemSearch', 'Gulab')
             ->assertCount('menuItemsAutocomplete', 1)
             ->set('menuItemSearch', '');
        $afterClearIds = collect($edit->get('menuItemsAutocomplete'))->pluck('id');
        $this->assertTrue($afterClearIds->contains($dish3->id));

        // Render includes searchable dropdown input + toggle button + Select action
        $edit->assertSee('Toggle menu dishes dropdown')
             ->assertSee('Select');
    }

    public function test_booking_edit_records_audit_logs_when_menu_is_changed()
    {
        $category = MenuCategory::create([
            'marquee_id' => $this->marqueeA->id,
            'category_name' => 'BBQ & Karahi',
            'category_code' => 'BK-AUD-01',
            'status' => 'Active',
        ]);

        $dish1 = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Chicken Tikka',
            'item_code' => 'CT-AUD-01',
            'selling_price' => 500,
            'status' => 'Active',
        ]);

        $dish2 = MenuItem::create([
            'marquee_id' => $this->marqueeA->id,
            'category_id' => $category->id,
            'item_name' => 'Beef Bihari',
            'item_code' => 'BB-AUD-02',
            'selling_price' => 900,
            'status' => 'Active',
        ]);

        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_number' => 'BK-MENU-AUDIT-001',
            'booking_date' => now()->addDays(10)->format('Y-m-d'),
            'start_time' => now()->addDays(10)->format('Y-m-d') . ' 18:00:00',
            'end_time' => now()->addDays(10)->format('Y-m-d') . ' 23:00:00',
            'tentative_guests' => 200,
            'confirmed_guests' => 200,
            'guest_status' => 'Confirmed',
            'guest_count' => 200,
            'per_plate_price' => 2000.00,
            'package_amount' => 400000.00,
            'subtotal' => 400000.00,
            'tax_rate' => 0.00,
            'tax_amount' => 0.00,
            'grand_total' => 400000.00,
            'booking_status' => 'Confirmed',
            'payment_status' => 'Pending',
        ]);
        $booking->menuItems()->attach($dish1->id, ['custom_note' => 'Original note', 'managed_by_host' => false]);

        $initialHistoryCount = \App\Models\BookingHistory::where('booking_id', $booking->id)->count();
        $initialActivityCount = \App\Models\ActivityLog::where('model_type', Booking::class)
            ->where('model_id', $booking->id)
            ->count();

        // Update only menu (remove dish1, add dish2) while keeping status & payment status identical
        $edit = Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingEdit::class, ['booking' => $booking])
            ->call('removeMenuItem', 0)
            ->call('selectMenuItem', $dish2->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(
            $initialHistoryCount + 1,
            \App\Models\BookingHistory::where('booking_id', $booking->id)->count()
        );

        $latestHistory = \App\Models\BookingHistory::where('booking_id', $booking->id)->latest('id')->first();
        $this->assertStringContainsString('Menu updated:', $latestHistory->notes);
        $this->assertStringContainsString('Added: Beef Bihari', $latestHistory->notes);
        $this->assertStringContainsString('Removed: Chicken Tikka', $latestHistory->notes);

        $menuActivityLogs = \App\Models\ActivityLog::where('model_type', Booking::class)
            ->where('model_id', $booking->id)
            ->where('description', 'like', '%menu updated%')
            ->get();

        $this->assertCount(1, $menuActivityLogs);
        $menuLog = $menuActivityLogs->first();
        $this->assertEquals('1. Chicken Tikka (Original note)', $menuLog->old_values['menu_items']);
        $this->assertEquals('1. Beef Bihari', $menuLog->new_values['menu_items']);

        // Re-saving without modifying the menu should NOT create another menu audit log
        Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingEdit::class, ['booking' => $booking->fresh()])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(
            $initialHistoryCount + 1,
            \App\Models\BookingHistory::where('booking_id', $booking->id)->count()
        );
        $this->assertCount(
            1,
            \App\Models\ActivityLog::where('model_type', Booking::class)
                ->where('model_id', $booking->id)
                ->where('description', 'like', '%menu updated%')
                ->get()
        );
    }

    public function test_booking_edit_records_audit_logs_when_rate_is_changed()
    {
        $booking = Booking::create([
            'marquee_id' => $this->marqueeA->id,
            'branch_id' => $this->branchA->id,
            'customer_id' => $this->customerA->id,
            'event_type_id' => $this->eventTypeA->id,
            'hall_id' => $this->hallA->id,
            'slot_id' => $this->slotA->id,
            'package_id' => $this->packageA->id,
            'booking_number' => 'BK-RATE-AUDIT-001',
            'booking_date' => now()->addDays(12)->format('Y-m-d'),
            'start_time' => now()->addDays(12)->format('Y-m-d') . ' 18:00:00',
            'end_time' => now()->addDays(12)->format('Y-m-d') . ' 23:00:00',
            'tentative_guests' => 200,
            'confirmed_guests' => 200,
            'guest_status' => 'Confirmed',
            'guest_count' => 200,
            'per_plate_price' => 2000.00,
            'package_amount' => 400000.00,
            'hall_charges' => 50000.00,
            'extra_charges' => 0.00,
            'discount_amount' => 0.00,
            'security_deposit' => 0.00,
            'subtotal' => 450000.00,
            'tax_rate' => 0.00,
            'tax_amount' => 0.00,
            'grand_total' => 450000.00,
            'booking_status' => 'Confirmed',
            'payment_status' => 'Pending',
        ]);

        $initialHistoryCount = \App\Models\BookingHistory::where('booking_id', $booking->id)->count();

        Livewire::actingAs($this->userOwnerA)
            ->test(\App\Livewire\BookingEdit::class, ['booking' => $booking])
            ->set('perPlatePrice', 2500.00)
            ->set('hallCharges', 60000.00)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(
            $initialHistoryCount + 1,
            \App\Models\BookingHistory::where('booking_id', $booking->id)->count()
        );

        $latestHistory = \App\Models\BookingHistory::where('booking_id', $booking->id)->latest('id')->first();
        $this->assertStringContainsString('Rates updated:', $latestHistory->notes);
        $this->assertStringContainsString('Per-Plate Rate: Rs. 2,000.00 → Rs. 2,500.00', $latestHistory->notes);
        $this->assertStringContainsString('Hall Charges: Rs. 50,000.00 → Rs. 60,000.00', $latestHistory->notes);
        $this->assertStringContainsString('Grand Total: Rs. 450,000.00 → Rs. 560,000.00', $latestHistory->notes);

        $activityLog = \App\Models\ActivityLog::where('model_type', Booking::class)
            ->where('model_id', $booking->id)
            ->where('action', 'updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($activityLog);
        $this->assertEquals(2500.00, (float) ($activityLog->new_values['per_plate_price'] ?? 0));
    }
}


