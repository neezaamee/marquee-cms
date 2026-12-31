<?php

namespace Tests\Feature;

use App\Livewire\BookingView;
use App\Livewire\FinalBillInvoiceV2;
use App\Livewire\Inventory\SupplierLedgerView;
use App\Livewire\QuotationDetail;
use App\Livewire\Settings\WhatsappSettings;
use App\Livewire\VendorLedgerView;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\Hall;
use App\Models\Marquee;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Quotation;
use App\Models\QuotationMenuItem;
use App\Models\Role;
use App\Models\Slot;
use App\Models\SubscriptionPlan;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorLedger;
use App\Models\WhatsappLog;
use App\Models\WhatsappSetting;
use App\Services\WhatsappService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected Marquee $marquee;
    protected Branch $branch;
    protected User $owner;
    protected User $restrictedUser;
    protected Customer $customer;
    protected Hall $hall;
    protected Slot $slot;
    protected EventType $eventType;
    protected Booking $booking;
    protected BookingPayment $payment;
    protected Quotation $quotation;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::create(['name' => 'owner', 'label' => 'Owner']);
        $staffRole = Role::create(['name' => 'kitchen_staff', 'label' => 'Kitchen Staff']);

        $plan = SubscriptionPlan::create([
            'name' => 'Enterprise',
            'slug' => 'enterprise-wa',
            'price' => 5000,
            'billing_interval' => 'monthly',
            'max_branches' => 5,
            'status' => 'active',
        ]);

        $this->marquee = Marquee::create([
            'name' => 'Pearl Banquet',
            'slug' => 'pearl-banquet',
            'status' => 'active',
            'address' => 'Main Boulevard',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '03001234567',
            'email' => 'info@pearlbanquet.test',
            'subscription_plan_id' => $plan->id,
            'is_setup_completed' => true,
        ]);

        $this->branch = Branch::create([
            'marquee_id' => $this->marquee->id,
            'name' => 'Main Branch',
            'code' => 'MB-01',
            'address' => 'Main Boulevard',
            'city' => 'Lahore',
            'province' => 'Punjab',
            'phone' => '03001234567',
            'is_head_office' => true,
            'status' => 'active',
        ]);

        $this->owner = User::create([
            'name' => 'Owner Admin',
            'email' => 'owner@pearlbanquet.test',
            'password' => bcrypt('password'),
            'role_id' => $ownerRole->id,
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->restrictedUser = User::create([
            'name' => 'Kitchen User',
            'email' => 'kitchen@pearlbanquet.test',
            'password' => bcrypt('password'),
            'role_id' => $staffRole->id,
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'is_active' => true,
        ]);

        $this->customer = Customer::create([
            'marquee_id' => $this->marquee->id,
            'customer_code' => 'CUST-WA-01',
            'first_name' => 'Kamran',
            'last_name' => 'Ali',
            'phone_number' => '0300-5551234',
            'city' => 'Lahore',
            'status' => 'active',
        ]);

        $this->hall = Hall::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'hall_name' => 'Diamond Hall',
            'hall_code' => 'DIA-01',
            'hall_type' => 'Indoor',
            'default_booking_price' => 40000,
            'capacity' => 400,
            'status' => 'active',
        ]);

        $this->slot = Slot::create([
            'marquee_id' => $this->marquee->id,
            'slot_name' => 'Evening',
            'slot_code' => 'EVE-01',
            'start_time' => '19:00:00',
            'end_time' => '23:00:00',
            'status' => 'active',
        ]);

        $this->eventType = EventType::create([
            'marquee_id' => $this->marquee->id,
            'event_type_name' => 'Baraat',
            'event_type_code' => 'ET-BAR',
            'status' => 'active',
        ]);

        $cat = MenuCategory::create([
            'marquee_id' => $this->marquee->id,
            'category_name' => 'Main',
            'category_code' => 'CAT-MAIN',
            'status' => 'Active',
        ]);
        $dish = MenuItem::create([
            'marquee_id' => $this->marquee->id,
            'category_id' => $cat->id,
            'item_name' => 'Chicken Badami Qorma',
            'item_code' => 'CBQ-01',
            'selling_price' => 1100,
            'status' => 'Active',
        ]);

        $eventDate = now()->addDays(15)->format('Y-m-d');
        $this->booking = Booking::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'customer_id' => $this->customer->id,
            'event_type_id' => $this->eventType->id,
            'hall_id' => $this->hall->id,
            'slot_id' => $this->slot->id,
            'booking_number' => 'BK-WA-001',
            'booking_date' => $eventDate,
            'start_time' => $eventDate . ' 19:00:00',
            'end_time' => $eventDate . ' 23:00:00',
            'guest_count' => 250,
            'confirmed_guests' => 250,
            'per_plate_price' => 2000,
            'package_amount' => 500000,
            'subtotal' => 500000,
            'grand_total' => 500000,
            'advance_received' => 100000,
            'balance_due' => 400000,
            'booking_status' => 'Confirmed',
            'payment_status' => 'Partially Paid',
        ]);

        $this->payment = BookingPayment::create([
            'payment_number' => 'PAY-WA-001',
            'booking_id' => $this->booking->id,
            'amount' => 100000,
            'status' => 'posted',
            'payment_date' => now()->format('Y-m-d'),
            'payment_method' => 'Bank Transfer',
            'payment_type' => 'advance',
            'recorded_by' => $this->owner->id,
        ]);

        $this->quotation = Quotation::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'quotation_number' => 'QT-2026-0001',
            'client_name' => 'Kamran Ali',
            'client_phone' => '03005551234',
            'event_type_id' => $this->eventType->id,
            'hall_id' => $this->hall->id,
            'slot_id' => $this->slot->id,
            'event_date' => $eventDate,
            'guest_count' => 250,
            'per_plate_price' => 2000,
            'package_amount' => 500000,
            'subtotal' => 500000,
            'grand_total' => 500000,
            'quotation_date' => now()->format('Y-m-d'),
            'valid_until' => now()->addDays(7)->format('Y-m-d'),
            'status' => 'draft',
            'created_by' => $this->owner->id,
        ]);
        QuotationMenuItem::create([
            'quotation_id' => $this->quotation->id,
            'menu_item_id' => $dish->id,
            'sort_order' => 0,
        ]);
    }

    public function test_whatsapp_settings_permissions_and_encrypted_credential_saving()
    {
        $this->actingAs($this->restrictedUser)
            ->get(route('settings.whatsapp'))
            ->assertStatus(403);

        $this->flushSession();

        Livewire::actingAs($this->owner)
            ->test(WhatsappSettings::class)
            ->set('provider', 'cloud_api')
            ->set('isEnabled', true)
            ->set('phoneNumberId', '109876543210123')
            ->set('accessToken', 'EAAG-TEST-SECRET-TOKEN-12345')
            ->set('defaultCountryCode', '92')
            ->call('saveSettings')
            ->assertHasNoErrors();

        $saved = WhatsappSetting::withoutGlobalScope('tenant')->where('marquee_id', $this->marquee->id)->firstOrFail();
        $this->assertTrue($saved->isCloudApiReady());
        $this->assertEquals('EAAG-TEST-SECRET-TOKEN-12345', $saved->access_token);
    }

    public function test_wa_link_fallback_shares_quotation_invoice_balance_and_receipt_with_signed_pdf_urls()
    {
        // Quotation send in wa_link mode
        Livewire::actingAs($this->owner)
            ->test(QuotationDetail::class, ['quotation' => $this->quotation])
            ->call('sendWhatsapp')
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains($params['url'], 'https://wa.me/923005551234')
                    && str_contains(urldecode($params['url']), 'QT-2026-0001')
                    && str_contains(urldecode($params['url']), 'signature=');
            });

        // Booking invoice, balance reminder, and payment receipt in wa_link mode
        Livewire::actingAs($this->owner)
            ->test(BookingView::class, ['booking' => $this->booking])
            ->call('sendInvoiceOnWhatsapp')
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains($params['url'], 'https://wa.me/923005551234')
                    && str_contains(urldecode($params['url']), 'BK-WA-001');
            })
            ->call('sendBalanceReminderOnWhatsapp')
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains(urldecode($params['url']), 'Outstanding Balance Due');
            })
            ->call('sendPaymentReceiptOnWhatsapp', $this->payment->id)
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains(urldecode($params['url']), 'PAY-WA-001');
            });

        $this->assertEquals(4, WhatsappLog::withoutGlobalScope('tenant')->where('marquee_id', $this->marquee->id)->count());
    }

    public function test_cloud_api_uploads_pdf_and_dispatches_document_message()
    {
        WhatsappSetting::create([
            'marquee_id' => $this->marquee->id,
            'is_enabled' => true,
            'provider' => 'cloud_api',
            'phone_number_id' => '9988776655',
            'access_token' => 'EAAG-VALID-TOKEN-999',
            'api_version' => 'v21.0',
            'default_country_code' => '92',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/9988776655/media' => Http::response(['id' => 'media-id-123'], 200),
            'https://graph.facebook.com/v21.0/9988776655/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.HBgM923005551234']],
            ], 200),
        ]);

        Livewire::actingAs($this->owner)
            ->test(QuotationDetail::class, ['quotation' => $this->quotation])
            ->call('sendWhatsapp')
            ->assertHasNoErrors();

        $this->quotation->refresh();
        $this->assertEquals('sent', $this->quotation->status);

        $log = WhatsappLog::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $this->assertEquals('cloud_api', $log->delivery_mode);
        $this->assertEquals('sent', $log->status);
        $this->assertEquals('wamid.HBgM923005551234', $log->provider_message_id);
        $this->assertEquals('Quotation_QT-2026-0001.pdf', $log->attachment_name);
    }

    public function test_signed_pdf_routes_enforce_signature_and_stream_pdfs()
    {
        // Unsigned URL rejected
        $this->get(route('quotations.signed-pdf', ['quotation' => $this->quotation->id]))
            ->assertStatus(403);

        /** @var WhatsappService $service */
        $service = app(WhatsappService::class);

        $qRes = $this->get($service->signedQuotationPdfUrl($this->quotation));
        $qRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $qRes->headers->get('Content-Type'));

        $bRes = $this->get($service->signedBookingPdfUrl($this->booking));
        $bRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $bRes->headers->get('Content-Type'));

        $pRes = $this->get($service->signedPaymentReceiptPdfUrl($this->payment));
        $pRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $pRes->headers->get('Content-Type'));
    }

    public function test_vendor_ledger_pdf_and_whatsapp_sharing_work_in_both_modes()
    {
        $vendor = Vendor::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'vendor_code' => 'VND-WA-01',
            'name' => 'Royal Florists',
            'vendor_type' => 'Florist',
            'phone' => '03007778899',
            'status' => 'active',
            'opening_balance' => 0,
        ]);

        VendorLedger::create([
            'marquee_id' => $this->marquee->id,
            'branch_id' => $this->branch->id,
            'vendor_id' => $vendor->id,
            'booking_id' => $this->booking->id,
            'transaction_date' => now()->toDateString(),
            'reference_number' => 'VS-WA-01',
            'transaction_type' => 'sale_credit',
            'description' => 'Stage floral decor',
            'sale_amount' => 50000,
            'commission_amount' => 5000,
            'payment_amount' => 0,
            'running_balance' => 45000,
            'created_by' => $this->owner->id,
        ]);

        // Unsigned route rejected, signed & authenticated routes stream PDF
        $this->get(route('vendors.ledger.signed-pdf', ['vendor' => $vendor->id]))
            ->assertStatus(403);

        /** @var WhatsappService $service */
        $service = app(WhatsappService::class);
        $signedRes = $this->get($service->signedVendorLedgerPdfUrl($vendor));
        $signedRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $signedRes->headers->get('Content-Type'));

        $authPdfRes = $this->actingAs($this->owner)->get(route('vendors.ledger.pdf', ['vendor' => $vendor->id]));
        $authPdfRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $authPdfRes->headers->get('Content-Type'));

        // Livewire wa_link fallback
        Livewire::actingAs($this->owner)
            ->test(VendorLedgerView::class, ['vendor' => $vendor])
            ->assertSee('Send WhatsApp')
            ->assertSee('Download PDF')
            ->call('sendWhatsapp')
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains($params['url'], 'https://wa.me/923007778899')
                    && str_contains(urldecode($params['url']), 'VND-WA-01')
                    && str_contains(urldecode($params['url']), 'signature=');
            });

        // Livewire Cloud API PDF upload
        WhatsappSetting::create([
            'marquee_id' => $this->marquee->id,
            'is_enabled' => true,
            'provider' => 'cloud_api',
            'phone_number_id' => '9988776655',
            'access_token' => 'EAAG-VALID-TOKEN-999',
            'api_version' => 'v21.0',
            'default_country_code' => '92',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/9988776655/media' => Http::response(['id' => 'media-vendor-1'], 200),
            'https://graph.facebook.com/v21.0/9988776655/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.vendor.1']],
            ], 200),
        ]);

        Livewire::actingAs($this->owner)
            ->test(VendorLedgerView::class, ['vendor' => $vendor])
            ->call('sendWhatsapp')
            ->assertHasNoErrors();

        $log = WhatsappLog::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $this->assertEquals('vendor_ledger', $log->document_type);
        $this->assertEquals('cloud_api', $log->delivery_mode);
        $this->assertEquals('sent', $log->status);
        $this->assertEquals('Vendor_Ledger_VND-WA-01.pdf', $log->attachment_name);
    }

    public function test_supplier_ledger_pdf_and_whatsapp_sharing_work_in_both_modes()
    {
        $supplier = Supplier::create([
            'marquee_id' => $this->marquee->id,
            'supplier_code' => 'SUP-WA-01',
            'name' => 'Al-Madina Meat Traders',
            'mobile_number' => '03001112233',
            'whatsapp_number' => '03006665544',
            'opening_balance' => 15000,
            'status' => 'active',
        ]);

        SupplierLedger::create([
            'marquee_id' => $this->marquee->id,
            'supplier_id' => $supplier->id,
            'transaction_date' => now()->toDateString(),
            'reference_type' => 'PurchaseInvoice',
            'voucher_no' => 'PI-001',
            'debit' => 0,
            'credit' => 25000,
            'running_balance' => 40000,
            'description' => 'Fresh Mutton Supply',
            'created_by' => $this->owner->id,
        ]);

        $this->get(route('suppliers.ledger.signed-pdf', ['supplier' => $supplier->id]))
            ->assertStatus(403);

        /** @var WhatsappService $service */
        $service = app(WhatsappService::class);
        $signedRes = $this->get($service->signedSupplierLedgerPdfUrl($supplier));
        $signedRes->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $signedRes->headers->get('Content-Type'));

        Livewire::actingAs($this->owner)
            ->test(SupplierLedgerView::class, ['supplier' => $supplier])
            ->assertSee('Send PDF via WhatsApp')
            ->call('sendWhatsapp')
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains($params['url'], 'https://wa.me/923006665544')
                    && str_contains(urldecode($params['url']), 'SUP-WA-01')
                    && str_contains(urldecode($params['url']), 'signature=');
            });

        WhatsappSetting::create([
            'marquee_id' => $this->marquee->id,
            'is_enabled' => true,
            'provider' => 'cloud_api',
            'phone_number_id' => '9988776655',
            'access_token' => 'EAAG-VALID-TOKEN-999',
            'api_version' => 'v21.0',
            'default_country_code' => '92',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/9988776655/media' => Http::response(['id' => 'media-sup-1'], 200),
            'https://graph.facebook.com/v21.0/9988776655/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.supplier.1']],
            ], 200),
        ]);

        Livewire::actingAs($this->owner)
            ->test(SupplierLedgerView::class, ['supplier' => $supplier])
            ->call('sendWhatsapp')
            ->assertHasNoErrors();

        $log = WhatsappLog::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $this->assertEquals('supplier_ledger', $log->document_type);
        $this->assertEquals('cloud_api', $log->delivery_mode);
        $this->assertEquals('sent', $log->status);
        $this->assertEquals('Supplier_Ledger_SUP-WA-01.pdf', $log->attachment_name);
    }

    public function test_final_bill_invoice_v2_can_send_pdf_on_whatsapp()
    {
        Livewire::actingAs($this->owner)
            ->test(FinalBillInvoiceV2::class, ['booking' => $this->booking])
            ->assertSee('Send WhatsApp')
            ->call('sendWhatsapp')
            ->assertDispatched('open-whatsapp-window', function ($event, $params) {
                return str_contains($params['url'], 'https://wa.me/923005551234')
                    && str_contains(urldecode($params['url']), 'BK-WA-001')
                    && str_contains(urldecode($params['url']), 'signature=');
            });

        WhatsappSetting::create([
            'marquee_id' => $this->marquee->id,
            'is_enabled' => true,
            'provider' => 'cloud_api',
            'phone_number_id' => '9988776655',
            'access_token' => 'EAAG-VALID-TOKEN-999',
            'api_version' => 'v21.0',
            'default_country_code' => '92',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/9988776655/media' => Http::response(['id' => 'media-inv-v2'], 200),
            'https://graph.facebook.com/v21.0/9988776655/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.invv2.1']],
            ], 200),
        ]);

        Livewire::actingAs($this->owner)
            ->test(FinalBillInvoiceV2::class, ['booking' => $this->booking])
            ->call('sendWhatsapp')
            ->assertHasNoErrors();

        $log = WhatsappLog::withoutGlobalScope('tenant')->latest('id')->firstOrFail();
        $this->assertEquals('booking_invoice', $log->document_type);
        $this->assertEquals('cloud_api', $log->delivery_mode);
        $this->assertEquals('sent', $log->status);
    }
}
