<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\ExtraService;
use App\Models\Hall;
use App\Models\Lead;
use App\Models\MenuItem;
use App\Models\Package;
use App\Models\Quotation;
use App\Models\Slot;
use App\Services\AvailabilityService;
use App\Services\BookingPricingService;
use App\Services\QuotationService;
use Carbon\Carbon;
use Livewire\Component;

class QuotationForm extends Component
{
    public ?Quotation $quotation = null;
    public $marquee_id = null;

    // Relations & Client Snapshot
    public $leadId = '';
    public $customerId = '';
    public $customerSearch = '';
    public $customersAutocomplete = [];

    public $clientName = '';
    public $clientPhone = '';
    public $clientEmail = '';
    public $clientCity = 'Lahore';

    // Venue & Event Details
    public $selectedBranchId = '';
    public $selectedEventTypeId = '';
    public $selectedHallIds = [];
    public $selectedSlotId = '';
    public $eventDate = '';
    public $startTime = '';
    public $endTime = '';
    public $guestCount = 200;
    public $noFood = false;

    // Commercial & Tax Settings
    public $selectedPackageId = '';
    public $perPlatePrice = 0.00;
    public $hallCharges = 0.00;
    public $extraCharges = 0.00;
    public $discountAmount = 0.00;
    public $securityDeposit = 0.00;
    public $taxRate = 13.00;

    public $packageAmount = 0.00;
    public $subtotal = 0.00;
    public $taxAmount = 0.00;
    public $grandTotal = 0.00;

    // Validity & Notes
    public $quotationDate = '';
    public $validUntil = '';
    public $notes = '';
    public $termsAndConditions = '';

    // Menu & Extra Services
    public $quotationMenuItems = [];
    public $menuItemSearch = '';
    public $menuItemsAutocomplete = [];
    public $selectedAddons = [];

    // Dropdown Collections
    public $branchesList = [];
    public $eventTypesList = [];
    public $hallsList = [];
    public $slotsList = [];
    public $packagesList = [];
    public $addonsList = [];
    public $leadsList = [];

    // Availability warning (advisory on quotation)
    public $availabilityWarning = null;

    public function mount(?Quotation $quotation = null)
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('create_bookings') || $user->hasPermission('edit_bookings')),
            403
        );

        if ($quotation && $quotation->exists) {
            abort_unless($quotation->can_edit, 403, 'Converted quotations cannot be edited.');
            if (! $user->isSuperAdmin()) {
                abort_unless(
                    $user->hasAccessToMarquee($quotation->marquee_id)
                    && $user->hasAccessToBranch($quotation->branch_id, $quotation->marquee_id),
                    403
                );
            }
            $this->quotation = $quotation->load(['halls', 'menuItems', 'extraServices']);
            $this->marquee_id = $quotation->marquee_id;
        } else {
            $this->marquee_id = $user->getActiveMarqueeId();
        }

        $accessibleBranches = $user->isSuperAdmin()
            ? Branch::withoutGlobalScope('tenant')->where('marquee_id', $this->marquee_id)->whereIn('status', ['active', 'Active'])->orderBy('name')->get()
            : $user->getAccessibleBranches($this->marquee_id);
        $this->branchesList = $accessibleBranches;

        $this->quotationDate = Carbon::today()->format('Y-m-d');
        $this->validUntil = Carbon::today()->addDays(7)->format('Y-m-d');
        $this->eventDate = Carbon::today()->addDays(14)->format('Y-m-d');
        $this->termsAndConditions = "1. This quotation is valid only until the Valid Until date stated above.\n2. Hall availability is confirmed only upon booking confirmation and advance payment.\n3. Final billing is based on confirmed/actual headcount or guaranteed minimum guests.";

        if ($this->quotation) {
            $this->fillFromQuotation($this->quotation);
        } else {
            $defaultBranch = $accessibleBranches->firstWhere('id', $user->branch_id)
                ?? $accessibleBranches->firstWhere('is_head_office', true)
                ?? $accessibleBranches->first();
            if ($defaultBranch) {
                $this->selectedBranchId = (string) $defaultBranch->id;
                $this->taxRate = $defaultBranch->tax_rate !== null ? (float) $defaultBranch->tax_rate : 13.00;
                $this->securityDeposit = $defaultBranch->default_security_deposit !== null ? (float) $defaultBranch->default_security_deposit : 0.00;
            }
        }

        $this->loadReferenceData();

        if (! $this->quotation) {
            if (request()->filled('lead_id')) {
                $this->applyLead((int) request()->query('lead_id'));
            } elseif (request()->filled('customer_id')) {
                $this->selectCustomer((int) request()->query('customer_id'));
            }
        }

        $this->updatedMenuItemSearch();
        $this->recalculatePrices();
        $this->checkSlotAvailability();
    }

    private function fillFromQuotation(Quotation $q): void
    {
        $this->leadId = $q->lead_id ? (string) $q->lead_id : '';
        $this->customerId = $q->customer_id ? (string) $q->customer_id : '';
        $this->clientName = $q->client_name;
        $this->clientPhone = $q->client_phone;
        $this->clientEmail = $q->client_email ?? '';
        $this->clientCity = $q->client_city ?? 'Lahore';
        $this->selectedBranchId = (string) $q->branch_id;
        $this->selectedEventTypeId = $q->event_type_id ? (string) $q->event_type_id : '';
        $this->selectedHallIds = $q->halls->pluck('id')->map(fn ($id) => (string) $id)->all();
        if (empty($this->selectedHallIds) && $q->hall_id) {
            $this->selectedHallIds = [(string) $q->hall_id];
        }
        $this->selectedSlotId = $q->slot_id ? (string) $q->slot_id : '';
        $this->eventDate = $q->event_date->format('Y-m-d');
        $this->startTime = $q->start_time ?? '';
        $this->endTime = $q->end_time ?? '';
        $this->guestCount = (int) $q->guest_count;
        $this->noFood = (bool) $q->no_food;
        $this->selectedPackageId = $q->package_id ? (string) $q->package_id : '';
        $this->perPlatePrice = (float) $q->per_plate_price;
        $this->hallCharges = (float) $q->hall_charges;
        $this->extraCharges = (float) $q->extra_charges;
        $this->discountAmount = (float) $q->discount_amount;
        $this->securityDeposit = (float) $q->security_deposit;
        $this->taxRate = (float) $q->tax_rate;
        $this->quotationDate = $q->quotation_date->format('Y-m-d');
        $this->validUntil = $q->valid_until->format('Y-m-d');
        $this->notes = $q->notes ?? '';
        $this->termsAndConditions = $q->terms_and_conditions ?? $this->termsAndConditions;

        $this->quotationMenuItems = [];
        foreach ($q->menuItems as $item) {
            $this->quotationMenuItems[] = [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'urdu_name' => $item->urdu_name,
                'custom_note' => $item->pivot->custom_note ?? '',
                'managed_by_host' => (bool) ($item->pivot->managed_by_host ?? false),
            ];
        }
    }

    private function loadReferenceData(): void
    {
        $marqueeId = $this->marquee_id;

        $this->eventTypesList = EventType::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('sort_order')
            ->get();

        $this->loadBranchHalls();

        $this->slotsList = Slot::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('start_time')
            ->get();

        $this->packagesList = Package::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('package_name')
            ->get();

        $this->leadsList = Lead::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->whereNotIn('status', ['converted', 'lost'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $this->addonsList = ExtraService::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('service_name')
            ->get();

        $this->selectedAddons = [];
        foreach ($this->addonsList as $addon) {
            $this->selectedAddons[$addon->id] = [
                'selected' => false,
                'price' => (float) $addon->default_price,
                'quantity' => 1,
                'name' => $addon->service_name,
            ];
        }

        if ($this->quotation) {
            foreach ($this->quotation->extraServices as $saved) {
                $key = $saved->extra_service_id ?: ('custom_' . $saved->id);
                $this->selectedAddons[$key] = [
                    'selected' => true,
                    'price' => (float) $saved->unit_price,
                    'quantity' => (int) $saved->quantity,
                    'name' => $saved->service_name,
                ];
            }
        }
    }

    private function loadBranchHalls(): void
    {
        if (empty($this->selectedBranchId)) {
            $this->hallsList = collect();
            return;
        }

        $this->hallsList = Hall::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marquee_id)
            ->where('branch_id', $this->selectedBranchId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('hall_name')
            ->get();
    }

    public function updatedLeadId($value)
    {
        if (! empty($value)) {
            $this->applyLead((int) $value);
        }
    }

    private function applyLead(int $leadId): void
    {
        $lead = Lead::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marquee_id)
            ->find($leadId);

        if (! $lead) {
            return;
        }

        $this->leadId = (string) $lead->id;
        $this->customerId = $lead->customer_id ? (string) $lead->customer_id : '';
        $this->clientName = $lead->name;
        $this->clientPhone = $lead->phone;
        $this->clientEmail = $lead->email ?? '';
        $this->clientCity = $lead->city ?? 'Lahore';

        if ($lead->branch_id) {
            $this->selectedBranchId = (string) $lead->branch_id;
            $this->updatedSelectedBranchId($this->selectedBranchId);
        }
        if ($lead->event_type_id) {
            $this->selectedEventTypeId = (string) $lead->event_type_id;
        }
        if ($lead->preferred_date) {
            $this->eventDate = $lead->preferred_date->format('Y-m-d');
        }
        if ($lead->hall_id) {
            $this->selectedHallIds = [(string) $lead->hall_id];
            $hall = Hall::withoutGlobalScope('tenant')->find($lead->hall_id);
            if ($hall && (float) $this->hallCharges <= 0) {
                $this->hallCharges = (float) $hall->default_booking_price;
            }
        }
        if ($lead->slot_id) {
            $this->selectedSlotId = (string) $lead->slot_id;
            $this->updatedSelectedSlotId($this->selectedSlotId);
        }
        if ($lead->guest_count) {
            $this->guestCount = (int) $lead->guest_count;
        }
        if ($lead->notes) {
            $this->notes = $lead->notes;
        }

        $this->recalculatePrices();
        $this->checkSlotAvailability();
    }

    public function updatedCustomerSearch()
    {
        if (empty(trim((string) $this->customerSearch))) {
            $this->customersAutocomplete = [];
            return;
        }

        $term = '%' . trim($this->customerSearch) . '%';
        $this->customersAutocomplete = Customer::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marquee_id)
            ->where(function ($q) use ($term) {
                $q->where('first_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('phone_number', 'like', $term)
                    ->orWhere('customer_code', 'like', $term);
            })
            ->orderBy('first_name')
            ->limit(15)
            ->get();
    }

    public function selectCustomer(int $customerId)
    {
        $customer = Customer::withoutGlobalScope('tenant')
            ->where('marquee_id', $this->marquee_id)
            ->find($customerId);

        if ($customer) {
            $this->customerId = (string) $customer->id;
            $this->clientName = $customer->full_name;
            $this->clientPhone = $customer->phone_number;
            $this->clientEmail = $customer->email ?? '';
            $this->clientCity = $customer->city ?? 'Lahore';
        }

        $this->customerSearch = '';
        $this->customersAutocomplete = [];
    }

    public function updatedSelectedBranchId($value)
    {
        $this->selectedHallIds = [];
        $this->loadBranchHalls();

        if (! empty($value)) {
            $branch = Branch::withoutGlobalScope('tenant')->find($value);
            if ($branch && $branch->tax_rate !== null) {
                $this->taxRate = (float) $branch->tax_rate;
            }
            if ($this->hallsList->isNotEmpty()) {
                $firstHall = $this->hallsList->first();
                $this->selectedHallIds = [(string) $firstHall->id];
                $this->hallCharges = (float) $firstHall->default_booking_price;
            }
        }

        $this->recalculatePrices();
        $this->checkSlotAvailability();
    }

    public function toggleHall($hallId)
    {
        $id = (string) $hallId;
        if (in_array($id, $this->selectedHallIds, true)) {
            $this->selectedHallIds = array_values(array_diff($this->selectedHallIds, [$id]));
        } else {
            $this->selectedHallIds[] = $id;
        }

        if (! empty($this->selectedHallIds)) {
            $hallSum = Hall::withoutGlobalScope('tenant')
                ->whereIn('id', $this->selectedHallIds)
                ->sum('default_booking_price');
            $this->hallCharges = (float) $hallSum;
        } else {
            $this->hallCharges = 0.00;
        }

        $this->recalculatePrices();
        $this->checkSlotAvailability();
    }

    public function updatedSelectedSlotId($value)
    {
        if (! empty($value)) {
            $slot = Slot::withoutGlobalScope('tenant')->find($value);
            if ($slot) {
                $this->startTime = Carbon::parse($slot->start_time)->format('H:i');
                $this->endTime = Carbon::parse($slot->end_time)->format('H:i');
            }
        }
        $this->checkSlotAvailability();
    }

    public function updatedEventDate() { $this->checkSlotAvailability(); }

    public function updatedSelectedPackageId($value)
    {
        if (empty($value)) {
            $this->perPlatePrice = 0.00;
            $this->quotationMenuItems = [];
            $this->updatedMenuItemSearch();
            $this->recalculatePrices();
            return;
        }

        $package = Package::with('menuItems')->find($value);
        if ($package) {
            $this->perPlatePrice = (float) $package->per_plate_price;
            if ((int) $this->guestCount <= 0) {
                $this->guestCount = $package->minimum_guests ?: 100;
            }
            $this->quotationMenuItems = [];
            foreach ($package->menuItems as $item) {
                $this->quotationMenuItems[] = [
                    'id' => $item->id,
                    'item_name' => $item->item_name,
                    'urdu_name' => $item->urdu_name,
                    'custom_note' => '',
                    'managed_by_host' => (bool) $this->noFood,
                ];
            }
        }

        $this->updatedMenuItemSearch();
        $this->recalculatePrices();
    }

    public function updatedMenuItemSearch()
    {
        $selectedIds = collect($this->quotationMenuItems)->pluck('id')->filter()->all();
        $query = MenuItem::withoutGlobalScope('tenant')
            ->with('category')
            ->where('marquee_id', $this->marquee_id);

        if (! empty($selectedIds)) {
            $query->whereNotIn('id', $selectedIds);
        }

        $term = trim((string) $this->menuItemSearch);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $query->where(function ($q) use ($like) {
                $q->where('item_name', 'like', $like)
                    ->orWhere('urdu_name', 'like', $like);
            });
        }

        $this->menuItemsAutocomplete = $query->orderBy('item_name')->get();
    }

    public function selectMenuItem(int $id)
    {
        $item = MenuItem::withoutGlobalScope('tenant')->find($id);
        if ($item) {
            $exists = collect($this->quotationMenuItems)->contains('id', $item->id);
            if (! $exists) {
                $this->quotationMenuItems[] = [
                    'id' => $item->id,
                    'item_name' => $item->item_name,
                    'urdu_name' => $item->urdu_name,
                    'custom_note' => '',
                    'managed_by_host' => (bool) $this->noFood,
                ];
            }
        }

        $this->menuItemSearch = '';
        $this->updatedMenuItemSearch();
    }

    public function removeMenuItem(int $index)
    {
        if (isset($this->quotationMenuItems[$index])) {
            unset($this->quotationMenuItems[$index]);
            $this->quotationMenuItems = array_values($this->quotationMenuItems);
            $this->updatedMenuItemSearch();
        }
    }

    public function moveMenuItemUp(int $index)
    {
        if ($index > 0 && isset($this->quotationMenuItems[$index])) {
            $tmp = $this->quotationMenuItems[$index - 1];
            $this->quotationMenuItems[$index - 1] = $this->quotationMenuItems[$index];
            $this->quotationMenuItems[$index] = $tmp;
        }
    }

    public function moveMenuItemDown(int $index)
    {
        if ($index < count($this->quotationMenuItems) - 1 && isset($this->quotationMenuItems[$index])) {
            $tmp = $this->quotationMenuItems[$index + 1];
            $this->quotationMenuItems[$index + 1] = $this->quotationMenuItems[$index];
            $this->quotationMenuItems[$index] = $tmp;
        }
    }

    public function updatedNoFood() { $this->recalculatePrices(); }
    public function updatedGuestCount() { $this->recalculatePrices(); }
    public function updatedPerPlatePrice() { $this->recalculatePrices(); }
    public function updatedHallCharges() { $this->recalculatePrices(); }
    public function updatedDiscountAmount() { $this->recalculatePrices(); }
    public function updatedSecurityDeposit() { $this->recalculatePrices(); }
    public function updatedTaxRate() { $this->recalculatePrices(); }
    public function updatedSelectedAddons() { $this->recalculatePrices(); }

    public function recalculatePrices()
    {
        if ($this->noFood) {
            $this->perPlatePrice = 0.00;
            $this->selectedPackageId = '';
        }

        $addonsSum = 0.00;
        foreach ($this->selectedAddons as $addon) {
            if (! empty($addon['selected'])) {
                $price = is_numeric($addon['price']) ? (float) $addon['price'] : 0.00;
                $qty = is_numeric($addon['quantity']) ? max(1, (int) $addon['quantity']) : 1;
                $addonsSum += $price * $qty;
            }
        }
        $this->extraCharges = round($addonsSum, 2);

        $pricing = BookingPricingService::calculate([
            'guest_count' => is_numeric($this->guestCount) ? (int) $this->guestCount : 0,
            'per_plate_price' => is_numeric($this->perPlatePrice) ? (float) $this->perPlatePrice : 0.00,
            'hall_charges' => is_numeric($this->hallCharges) ? (float) $this->hallCharges : 0.00,
            'extra_charges' => $this->extraCharges,
            'discount_amount' => is_numeric($this->discountAmount) ? (float) $this->discountAmount : 0.00,
            'security_deposit' => is_numeric($this->securityDeposit) ? (float) $this->securityDeposit : 0.00,
            'tax_rate' => is_numeric($this->taxRate) ? (float) $this->taxRate : 0.00,
        ]);

        $this->packageAmount = $pricing['package_amount'];
        $this->subtotal = $pricing['subtotal'];
        $this->taxAmount = $pricing['tax_amount'];
        $this->grandTotal = $pricing['grand_total'];
    }

    private function checkSlotAvailability(): void
    {
        $this->availabilityWarning = null;
        if (empty($this->selectedHallIds) || empty($this->eventDate) || empty($this->startTime) || empty($this->endTime)) {
            return;
        }

        $service = new AvailabilityService();
        $startStr = Carbon::parse($this->startTime)->format('H:i:s');
        $endStr = Carbon::parse($this->endTime)->format('H:i:s');

        foreach ($this->selectedHallIds as $hId) {
            if (! $service->checkAvailability($hId, $this->eventDate, $startStr, $endStr)) {
                $hallName = Hall::find($hId)?->hall_name ?? 'Selected hall';
                $this->availabilityWarning = "Heads up: {$hallName} currently has another booking on " . Carbon::parse($this->eventDate)->format('d-M-Y') . ' for that slot. You can still issue this quote as an estimate.';
                break;
            }
        }
    }

    public function save(string $targetStatus = Quotation::STATUS_DRAFT)
    {
        $rules = [
            'selectedBranchId' => 'required|exists:branches,id',
            'clientName' => 'required|string|max:255',
            'clientPhone' => 'required|string|max:50',
            'clientEmail' => 'nullable|email|max:255',
            'eventDate' => 'required|date',
            'selectedHallIds' => 'required|array|min:1',
            'guestCount' => 'required|integer|min:1',
            'perPlatePrice' => 'required|numeric|min:0',
            'hallCharges' => 'required|numeric|min:0',
            'discountAmount' => 'required|numeric|min:0',
            'securityDeposit' => 'required|numeric|min:0',
            'taxRate' => 'required|numeric|min:0|max:100',
            'quotationDate' => 'required|date',
            'validUntil' => 'required|date|after_or_equal:quotationDate',
        ];

        $this->validate($rules, [
            'selectedBranchId.required' => 'Please select a branch.',
            'selectedHallIds.required' => 'Please select at least one hall.',
            'validUntil.after_or_equal' => 'Valid Until date must be on or after the quotation date.',
        ]);

        $this->recalculatePrices();

        $extraServicesPayload = [];
        foreach ($this->selectedAddons as $key => $addon) {
            if (! empty($addon['selected'])) {
                $extraServicesPayload[] = [
                    'extra_service_id' => is_numeric($key) ? (int) $key : null,
                    'service_name' => $addon['name'],
                    'unit_price' => (float) $addon['price'],
                    'quantity' => max(1, (int) $addon['quantity']),
                ];
            }
        }

        $payload = [
            'marquee_id' => $this->marquee_id,
            'branch_id' => $this->selectedBranchId,
            'lead_id' => $this->leadId ?: null,
            'customer_id' => $this->customerId ?: null,
            'client_name' => $this->clientName,
            'client_phone' => $this->clientPhone,
            'client_email' => $this->clientEmail ?: null,
            'client_city' => $this->clientCity ?: 'Lahore',
            'event_type_id' => $this->selectedEventTypeId ?: null,
            'slot_id' => $this->selectedSlotId ?: null,
            'package_id' => $this->noFood ? null : ($this->selectedPackageId ?: null),
            'event_date' => $this->eventDate,
            'start_time' => $this->startTime ?: null,
            'end_time' => $this->endTime ?: null,
            'guest_count' => (int) $this->guestCount,
            'no_food' => (bool) $this->noFood,
            'per_plate_price' => (float) $this->perPlatePrice,
            'hall_charges' => (float) $this->hallCharges,
            'extra_charges' => (float) $this->extraCharges,
            'discount_amount' => (float) $this->discountAmount,
            'security_deposit' => (float) $this->securityDeposit,
            'tax_rate' => (float) $this->taxRate,
            'quotation_date' => $this->quotationDate,
            'valid_until' => $this->validUntil,
            'status' => $this->quotation && $targetStatus === Quotation::STATUS_DRAFT && $this->quotation->status !== Quotation::STATUS_DRAFT
                ? $this->quotation->status
                : $targetStatus,
            'notes' => $this->notes ?: null,
            'terms_and_conditions' => $this->termsAndConditions ?: null,
        ];

        /** @var QuotationService $service */
        $service = app(QuotationService::class);

        if ($this->quotation) {
            $saved = $service->updateQuotation(
                $this->quotation,
                $payload,
                $this->selectedHallIds,
                $this->quotationMenuItems,
                $extraServicesPayload
            );
            session()->flash('success', "Quotation #{$saved->quotation_number} updated successfully.");
        } else {
            $saved = $service->createQuotation(
                $payload,
                $this->selectedHallIds,
                $this->quotationMenuItems,
                $extraServicesPayload
            );
            session()->flash('success', "Quotation #{$saved->quotation_number} created successfully.");
        }

        return redirect()->route('quotations.show', $saved->id);
    }

    public function render()
    {
        return view('livewire.quotation-form')->layout('layouts.admin');
    }
}
