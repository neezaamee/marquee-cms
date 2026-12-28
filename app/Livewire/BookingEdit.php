<?php
 
namespace App\Livewire;
 
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingHistory;
use App\Models\Customer;
use App\Models\EventType;
use App\Models\Hall;
use App\Models\Package;
use App\Models\Slot;
use App\Models\ExtraService;
use App\Models\MenuItem;
use App\Models\MenuCategory;
use App\Services\AvailabilityService;
use App\Services\BookingPricingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class BookingEdit extends Component
{
    public Booking $booking;
    public $marquee_id = null;

    // Branch scoping properties
    public $selectedBranchId = '';
    public $branchesList = [];
    public $isMultiBranchUser = false;
    public $canChangeBranch = false;

    // Form inputs
    public $selectedCustomerId = '';
    public $selectedEventTypeId = '';
    public $selectedHallId = '';
    public $selectedDate = '';

    public $checkType = 'slot'; // slot, custom
    public $selectedSlotId = '';
    public $customStart = '';
    public $customEnd = '';
    public $startTime = '';
    public $endTime = '';

    public $selectedPackageId = '';
    public $guestCount = 0;
    public $perPlatePrice = 0.00;
    public $hallCharges = 0.00;
    public $extraCharges = 0.00;
    public $discountAmount = 0.00;
    public $securityDeposit = 0.00;
    public $taxRate = 13.00;

    public $packageAmount = 0.00;
    public $hostDeductionAmount = 0.00;
    public $subtotal = 0.00;
    public $taxAmount = 0.00;
    public $grandTotal = 0.00;

    // Add-ons properties
    public $addonsList = [];
    public $selectedAddons = []; // extra_service_id => ['selected' => bool, 'price' => float, 'quantity' => int, 'name' => string]

    // Menu Customization selection
    public $bookingMenuItems = []; // array of ['id' => int, 'item_name' => string, 'custom_note' => string, 'managed_by_host' => bool]
    public $selectedMenuItemToAdd = ''; // dropdown selection to add menu item
    public $menuItemsAutocomplete = []; // list of all menu items for the dropdown
    public $menuItemSearch = '';

    // Dish Replacement & In-Place Adding
    public $replacingDishIndex = null;
    public $replaceDishSearch = '';
    public $replaceDishAutocomplete = [];
    public $newCustomDishName = '';
    public $newCustomDishCategory = '';
    public $newCustomDishUrdu = '';
    public $availableCategories = [];

    // Search and Multi-select states
    public $eventTypeSearch = '';
    public $hallSearch = '';
    public $selectedHallIds = [];
    public $filteredEventTypes = [];
    public $filteredHalls = [];

    // Rent / Sitting Plan only state
    public $noFood = false;

    // Privacy / Partition properties
    public $privacyRequired = false;
    public $privacyLadiesPercentage = '';
    public $privacyGentsPercentage = '';

    public function updatedPrivacyRequired($value)
    {
        if (!$value) {
            $this->privacyLadiesPercentage = '';
            $this->privacyGentsPercentage = '';
        }
    }

    // Guest confirmation fields
    public $tentativeGuests = null;
    public $confirmedGuests = null;
    public $guestStatus = 'Confirmed';

    public $specialInstructions = '';
    public $bookingStatus = '';
    public $paymentStatus = '';

    // Cache dropdown lists
    public $customersList = [];
    public $eventTypesList = [];
    public $hallsList = [];
    public $packagesList = [];
    public $availableSlotsList = [];

    // Availability Checks
    public $isAvailable = true;
    public $availabilityChecked = false;
    public $conflictDetails = null;

    public function getNormalizedDate(): string
    {
        if (empty($this->selectedDate)) {
            return '';
        }
        try {
            if (preg_match('/^\d{2}[-\/]\d{2}[-\/]\d{4}$/', trim($this->selectedDate))) {
                $parts = preg_split('/[-\/]/', trim($this->selectedDate));
                return sprintf('%04d-%02d-%02d', $parts[2], $parts[1], $parts[0]);
            }
            return Carbon::parse($this->selectedDate)->format('Y-m-d');
        } catch (\Exception $e) {
            return $this->selectedDate;
        }
    }

    public function mount(Booking $booking)
    {
        $this->booking = $booking;

        // Owner/Superadmin lock validation
        $user = auth()->user();
        $isOwner = $user && ($user->isSuperAdmin() || $user->isBusinessOwner());
        $isLocked = in_array($booking->booking_status, ['Completed', 'Cancelled']);

        if ($isLocked && !$isOwner) {
            session()->flash('error', 'Only owners or super admins can edit Completed or Cancelled bookings.');
            return redirect()->route('bookings.show', $booking->id);
        }

        abort_unless($user && $user->can('update', $booking), 403, 'Unauthorized access to edit this booking.');

        $this->selectedCustomerId = $booking->customer_id;
        $this->selectedEventTypeId = $booking->event_type_id;
        
        $this->selectedBranchId = (string) ($booking->branch_id ?: ($booking->hall?->branch_id ?: ''));
        
        $marqueeId = $booking->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null);
        $this->marquee_id = $marqueeId;
        $accessibleBranches = $user ? $user->getAccessibleBranches($marqueeId) : collect();
        $this->branchesList = $accessibleBranches;

        $this->isMultiBranchUser = $accessibleBranches->count() > 1;
        $this->canChangeBranch = in_array($booking->booking_status, ['Draft', 'Reserved']) && ($isOwner || $this->isMultiBranchUser);

        $this->selectedHallIds = $booking->halls->pluck('id')->map(fn($id) => (string)$id)->toArray();
        if (empty($this->selectedHallIds) && $booking->hall_id) {
            $this->selectedHallIds = [(string)$booking->hall_id];
        }
        $this->selectedHallId = reset($this->selectedHallIds) ?: '';
        
        $this->selectedDate = $booking->booking_date->format('d-m-Y');
        
        $this->selectedSlotId = $booking->slot_id ?: '';
        $this->checkType = $booking->slot_id ? 'slot' : 'custom';
        
        $this->startTime = $booking->start_time->format('Y-m-d H:i:s');
        $this->endTime = $booking->end_time->format('Y-m-d H:i:s');

        $this->customStart = $booking->start_time->format('H:i');
        $this->customEnd = $booking->end_time->format('H:i');

        $this->selectedPackageId = $booking->package_id;
        $this->tentativeGuests = $booking->tentative_guests;
        $this->confirmedGuests = $booking->confirmed_guests ?? $booking->guest_count;
        $this->guestStatus = $booking->guest_status ?? ($this->confirmedGuests ? 'Confirmed' : 'Tentative');
        $this->guestCount = $this->confirmedGuests ?? $booking->tentative_guests ?? $booking->guest_count;
        $this->perPlatePrice = $booking->per_plate_price ?? 0.00;
        $this->hallCharges = $booking->hall_charges ?? 0.00;
        $this->extraCharges = $booking->extra_charges ?? 0.00;
        $this->discountAmount = $booking->discount_amount ?? 0.00;
        $this->securityDeposit = $booking->security_deposit ?? 0.00;

        $this->privacyRequired = (bool) $booking->privacy_required;
        $this->privacyLadiesPercentage = $booking->privacy_required ? $booking->privacy_ladies_percentage : '';
        $this->privacyGentsPercentage = $booking->privacy_required ? $booking->privacy_gents_percentage : '';
        $this->noFood = (bool)$booking->no_food;
        
        // Calculate original tax rate
        $this->packageAmount = $booking->package_amount ?? 0.00;
        $this->subtotal = $booking->subtotal ?? 0.00;
        $this->taxAmount = $booking->tax_amount ?? 0.00;
        $this->grandTotal = $booking->grand_total ?? 0.00;
        
        if ($booking->tax_rate !== null) {
            $this->taxRate = (float) $booking->tax_rate;
        } elseif ($booking->tax_amount !== null && (float) $booking->tax_amount == 0.0) {
            $this->taxRate = 0.00;
        } elseif ($this->subtotal > 0) {
            $this->taxRate = round(($this->taxAmount * 100) / $this->subtotal, 2);
        } else {
            $this->taxRate = 13.00;
            if ($this->selectedBranchId) {
                $branch = \App\Models\Branch::find($this->selectedBranchId);
                if ($branch && $branch->tax_rate !== null) {
                    $this->taxRate = (float) $branch->tax_rate;
                }
            }
        }

        $this->specialInstructions = $booking->special_instructions ?? '';
        $this->bookingStatus = $booking->booking_status ?? 'Draft';
        $this->paymentStatus = $booking->payment_status ?? 'Unpaid';

        $this->loadDropdowns();
        $this->loadExistingMenuItems();
        $this->updatedMenuItemSearch();
        $this->loadExistingAddons();
        $this->loadSlotsAndCheck();
    }

    public function loadExistingAddons()
    {
        $marqueeId = $this->booking->marquee_id ?? auth()->user()->getActiveMarqueeId();
        $this->addonsList = ExtraService::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->orderBy('service_name')
            ->get();

        // Initialize selectedAddons map
        $this->selectedAddons = [];
        foreach ($this->addonsList as $addon) {
            $this->selectedAddons[$addon->id] = [
                'selected' => false,
                'price' => $addon->default_price,
                'quantity' => 1,
                'name' => $addon->service_name,
            ];
        }

        // Map already saved addons
        foreach ($this->booking->extraServices as $saved) {
            $addonId = $saved->extra_service_id;
            if ($addonId && isset($this->selectedAddons[$addonId])) {
                $this->selectedAddons[$addonId]['selected'] = true;
                $this->selectedAddons[$addonId]['price'] = $saved->unit_price;
                $this->selectedAddons[$addonId]['quantity'] = $saved->quantity;
            } else {
                $this->selectedAddons['custom_' . $saved->id] = [
                    'selected' => true,
                    'price' => $saved->unit_price,
                    'quantity' => $saved->quantity,
                    'name' => $saved->service_name,
                ];
            }
        }
    }

    public function loadExistingMenuItems()
    {
        $this->bookingMenuItems = [];
        foreach ($this->booking->menuItems as $item) {
            $this->bookingMenuItems[] = [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'urdu_name' => $item->urdu_name,
                'custom_note' => $item->pivot->custom_note ?? '',
                'managed_by_host' => (bool)($item->pivot->managed_by_host ?? false),
                'host_deduction_type' => $item->pivot->host_deduction_type ?? 'flat',
                'host_deduction_value' => (float) ($item->pivot->host_deduction_value ?? 0.00),
            ];
        }
    }

    public function updatedSelectedBranchId($value)
    {
        if (!$this->canChangeBranch && (int)$value !== (int)$this->booking->branch_id) {
            session()->flash('error', 'Branch cannot be modified for confirmed or completed bookings.');
            $this->selectedBranchId = (string) $this->booking->branch_id;
            return;
        }

        $marqueeId = $this->booking->marquee_id ?: auth()->user()->getActiveMarqueeId();
        $this->selectedHallIds = [];
        $this->selectedHallId = '';

        if (!empty($value)) {
            $branch = \App\Models\Branch::find($value);
            if ($branch && $branch->tax_rate !== null) {
                $this->taxRate = (float) $branch->tax_rate;
            }

            $this->hallsList = Hall::where('marquee_id', $marqueeId)
                ->where('branch_id', $value)
                ->whereIn('status', ['active', 'Active'])
                ->orderBy('hall_name')
                ->get();

            $this->filteredHalls = $this->hallsList->toArray();

            if ($this->hallsList->isNotEmpty()) {
                $this->selectedHallIds = [(string) $this->hallsList->first()->id];
                $this->selectedHallId = $this->selectedHallIds[0];
                $this->hallCharges = (float) $this->hallsList->first()->default_booking_price;
            } else {
                $this->hallCharges = 0.00;
            }
        } else {
            $this->hallsList = collect();
            $this->filteredHalls = [];
            $this->hallCharges = 0.00;
        }

        $this->loadSlotsAndCheck();
        $this->recalculatePrices();
    }

    public function loadDropdowns()
    {
        $marqueeId = $this->booking->marquee_id ?? auth()->user()->getActiveMarqueeId();

        $this->customersList = Customer::where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('first_name')
            ->get();

        $this->eventTypesList = EventType::where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('sort_order')
            ->get();

        $this->hallsList = Hall::where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('hall_name')
            ->get();

        $this->packagesList = Package::where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('package_name')
            ->get();

        $this->menuItemsAutocomplete = MenuItem::where('marquee_id', $marqueeId)
            ->orderBy('item_name')
            ->get();

        $this->filteredEventTypes = $this->eventTypesList->toArray();
        $this->filteredHalls = $this->hallsList->toArray();

        // Initialize search values
        $selectedEvent = EventType::find($this->selectedEventTypeId);
        if ($selectedEvent) {
            $this->eventTypeSearch = $selectedEvent->event_type_name;
        }
    }

    public function updatedSelectedDate()
    {
        $this->resetSlotState();
        $this->loadSlotsAndCheck();
    }

    public function updatedCheckType()
    {
        $this->resetSlotState();
        $this->loadSlotsAndCheck();
    }

    public function updatedEventTypeSearch()
    {
        $user = auth()->user();
        $marqueeId = $this->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null);

        if (empty($this->eventTypeSearch)) {
            $this->filteredEventTypes = $this->eventTypesList->toArray();
        } else {
            $term = '%' . $this->eventTypeSearch . '%';
            $this->filteredEventTypes = EventType::where('marquee_id', $marqueeId)
                ->whereIn('status', ['active', 'Active'])
                ->where('event_type_name', 'like', $term)
                ->orderBy('sort_order')
                ->get()
                ->toArray();
        }
    }

    public function selectEventType($id, $name)
    {
        $this->selectedEventTypeId = $id;
        $this->eventTypeSearch = $name;
    }

    public function updatedHallSearch()
    {
        $user = auth()->user();
        $marqueeId = $this->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null);

        if (empty($this->hallSearch)) {
            $this->filteredHalls = $this->hallsList->toArray();
        } else {
            $term = '%' . $this->hallSearch . '%';
            $this->filteredHalls = Hall::where('marquee_id', $marqueeId)
                ->whereIn('status', ['active', 'Active'])
                ->where('hall_name', 'like', $term)
                ->orderBy('hall_name')
                ->get()
                ->toArray();
        }
    }

    public function toggleHall($id)
    {
        $id = (string)$id;
        if (in_array($id, $this->selectedHallIds)) {
            $this->selectedHallIds = array_diff($this->selectedHallIds, [$id]);
        } else {
            $this->selectedHallIds[] = $id;
        }
        $this->selectedHallIds = array_values($this->selectedHallIds);
        $this->selectedHallId = reset($this->selectedHallIds) ?: '';
        
        $this->resetSlotState();
        $this->loadSlotsAndCheck();
    }

    private function resetSlotState()
    {
        $this->selectedSlotId = '';
        $this->customStart = '';
        $this->customEnd = '';
        $this->startTime = '';
        $this->endTime = '';
        $this->isAvailable = true;
        $this->availabilityChecked = false;
        $this->conflictDetails = null;
    }

    public function loadSlotsAndCheck()
    {
        if (empty($this->selectedHallIds) || empty($this->selectedDate)) {
            $this->availableSlotsList = [];
            return;
        }

        $service = new AvailabilityService();
        $user = auth()->user();

        $selectedHalls = Hall::with(['slots' => function ($q) {
            $q->whereIn('slots.status', ['active', 'Active']);
        }])->whereIn('id', $this->selectedHallIds)->get();

        $marqueeId = $selectedHalls->first()?->marquee_id ?: ($this->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null));

        // Check if selected halls have specific assigned slots configured
        $assignedSlotIds = collect();
        $hasSpecificAssignments = false;

        foreach ($selectedHalls as $hall) {
            $hallSlotIds = $hall->slots->pluck('id');
            if ($hallSlotIds->isNotEmpty()) {
                $hasSpecificAssignments = true;
                if ($assignedSlotIds->isEmpty()) {
                    $assignedSlotIds = $hallSlotIds;
                } else {
                    $assignedSlotIds = $assignedSlotIds->intersect($hallSlotIds);
                }
            }
        }

        if ($hasSpecificAssignments && $assignedSlotIds->isNotEmpty()) {
            $slots = Slot::whereIn('id', $assignedSlotIds)
                ->whereIn('status', ['active', 'Active'])
                ->orderBy('start_time')
                ->get();
        } else {
            $slots = Slot::where('marquee_id', $marqueeId)
                ->whereIn('status', ['active', 'Active'])
                ->orderBy('start_time')
                ->get();
        }

        $this->availableSlotsList = [];
        $date = $this->getNormalizedDate();

        foreach ($slots as $slot) {
            $isSlotAvailable = true;
            foreach ($this->selectedHallIds as $hallId) {
                if (!$service->checkAvailability(
                    $hallId,
                    $date,
                    $slot->start_time,
                    $slot->end_time,
                    $this->booking->id
                )) {
                    $isSlotAvailable = false;
                    break;
                }
            }

            $this->availableSlotsList[] = [
                'id' => $slot->id,
                'name' => $slot->slot_name,
                'start' => Carbon::parse($slot->start_time)->format('h:i A'),
                'end' => Carbon::parse($slot->end_time)->format('h:i A'),
                'is_available' => $isSlotAvailable,
            ];
        }
    }

    public function updatedSelectedSlotId()
    {
        if (empty($this->selectedSlotId)) {
            $this->resetSlotState();
            return;
        }

        $slot = Slot::findOrFail($this->selectedSlotId);
        $this->customStart = Carbon::parse($slot->start_time)->format('H:i');
        $this->customEnd = Carbon::parse($slot->end_time)->format('H:i');
        
        $this->calculateTimes();
        $this->runAvailabilityCheck();
    }

    public function updatedCustomStart()
    {
        $this->calculateTimes();
        $this->runAvailabilityCheck();
    }

    public function updatedCustomEnd()
    {
        $this->calculateTimes();
        $this->runAvailabilityCheck();
    }

    private function calculateTimes()
    {
        if (empty($this->selectedDate) || empty($this->customStart) || empty($this->customEnd)) {
            return;
        }

        $date = $this->getNormalizedDate();
        $startStr = $date . ' ' . $this->customStart . ':00';
        $endStr = $date . ' ' . $this->customEnd . ':00';

        $start = Carbon::parse($startStr);
        $end = Carbon::parse($endStr);

        if ($end->lt($start)) {
            $end = $end->addDay();
        }

        $this->startTime = $start->format('Y-m-d H:i:s');
        $this->endTime = $end->format('Y-m-d H:i:s');
    }

    private function runAvailabilityCheck()
    {
        if (empty($this->selectedHallIds) || empty($this->selectedDate) || empty($this->startTime) || empty($this->endTime)) {
            $this->availabilityChecked = false;
            return;
        }

        $service = new AvailabilityService();
        $this->isAvailable = true;
        $this->conflictDetails = null;
        $date = $this->getNormalizedDate();

        foreach ($this->selectedHallIds as $hallId) {
            $conflicting = $service->getConflictingBooking(
                $hallId,
                $date,
                Carbon::parse($this->startTime)->format('H:i:s'),
                Carbon::parse($this->endTime)->format('H:i:s'),
                $this->booking->id
            );

            if ($conflicting) {
                $this->isAvailable = false;
                $this->conflictDetails = $conflicting;
                break;
            }
        }

        $this->availabilityChecked = true;
    }

    public function updatedSelectedPackageId()
    {
        if (empty($this->selectedPackageId)) {
            $this->perPlatePrice = 0.00;
            $this->bookingMenuItems = [];
            $this->recalculatePrices();
            return;
        }

        $package = Package::with('menuItems')->findOrFail($this->selectedPackageId);
        $this->perPlatePrice = $package->per_plate_price;
        $this->guestCount = $package->minimum_guests ?: 100;

        // Copy package menu items to booking level
        $this->bookingMenuItems = [];
        foreach ($package->menuItems as $item) {
            $this->bookingMenuItems[] = [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'urdu_name' => $item->urdu_name,
                'custom_note' => '',
            ];
        }

        $this->updatedMenuItemSearch();
        $this->recalculatePrices();
    }
    public function updatedHallCharges() { $this->recalculatePrices(); }
    public function updatedExtraCharges() { $this->recalculatePrices(); }
    public function updatedDiscountAmount() { $this->recalculatePrices(); }
    public function updatedSecurityDeposit() { $this->recalculatePrices(); }
    public function updatedTaxRate() { $this->recalculatePrices(); }

    public function updatedTentativeGuests() { $this->syncGuestCounts(); $this->recalculatePrices(); }
    public function updatedConfirmedGuests() { $this->syncGuestCounts(); $this->recalculatePrices(); }

    public function syncGuestCounts()
    {
        $tentative = (is_numeric($this->tentativeGuests) && intval($this->tentativeGuests) > 0)
            ? intval($this->tentativeGuests)
            : null;

        $confirmed = (is_numeric($this->confirmedGuests) && intval($this->confirmedGuests) > 0)
            ? intval($this->confirmedGuests)
            : null;

        $this->tentativeGuests = $tentative;
        $this->confirmedGuests = $confirmed;

        if (!is_null($confirmed)) {
            $this->guestCount = $confirmed;
            $this->guestStatus = 'Confirmed';

            if (!is_null($tentative) && $confirmed > $tentative) {
                session()->flash('warning', "Notice: Confirmed guests ({$confirmed}) exceed tentative guest estimate ({$tentative}).");
            }
        } elseif (!is_null($tentative)) {
            $this->guestCount = $tentative;
            $this->guestStatus = 'Tentative';
        } else {
            $this->guestCount = 0;
            $this->guestStatus = 'Confirmed';
        }
    }

    public function updatedGuestCount()
    {
        $this->tentativeGuests = is_numeric($this->guestCount) ? intval($this->guestCount) : 0;
        $this->syncGuestCounts();
        $this->recalculatePrices();
    }

    public function updatedSelectedAddons()
    {
        $this->recalculatePrices();
    }

    public function updatedMenuItemSearch()
    {
        $user = auth()->user();
        $marqueeId = $this->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null);

        $selectedDishIds = collect($this->bookingMenuItems)->pluck('id')->filter()->toArray();

        $query = MenuItem::with('category')->where('marquee_id', $marqueeId);
        if (!empty($selectedDishIds)) {
            $query->whereNotIn('id', $selectedDishIds);
        }

        $searchTerm = trim((string) $this->menuItemSearch);
        if ($searchTerm === '') {
            $this->menuItemsAutocomplete = $query->orderBy('item_name')->get();
        } else {
            $term = '%' . $searchTerm . '%';
            $this->menuItemsAutocomplete = $query
                ->where(function ($q) use ($term) {
                    $q->where('item_name', 'like', $term)
                      ->orWhere('urdu_name', 'like', $term);
                })
                ->orderBy('item_name')
                ->get();
        }
    }

    public function selectMenuItem($id)
    {
        $item = MenuItem::find($id);
        if ($item) {
            // Check for duplicates
            $exists = false;
            foreach ($this->bookingMenuItems as $existing) {
                if ($existing['id'] == $item->id) {
                    $exists = true;
                    break;
                }
            }

            if (!$exists) {
                $this->bookingMenuItems[] = [
                    'id' => $item->id,
                    'item_name' => $item->item_name,
                    'urdu_name' => $item->urdu_name,
                    'custom_note' => '',
                    'managed_by_host' => $this->noFood ? true : false,
                ];
            }
        }
        $this->menuItemSearch = '';
        $this->updatedMenuItemSearch();
    }

    public function addMenuItem()
    {
        if (empty($this->selectedMenuItemToAdd)) {
            return;
        }

        $this->selectMenuItem($this->selectedMenuItemToAdd);
        $this->selectedMenuItemToAdd = '';
    }

    public function removeMenuItem($index)
    {
        if (isset($this->bookingMenuItems[$index])) {
            unset($this->bookingMenuItems[$index]);
            $this->bookingMenuItems = array_values($this->bookingMenuItems); // Reset keys
            $this->updatedMenuItemSearch();
        }
    }

    public function moveMenuItemUp($index)
    {
        if ($index > 0 && isset($this->bookingMenuItems[$index])) {
            $temp = $this->bookingMenuItems[$index - 1];
            $this->bookingMenuItems[$index - 1] = $this->bookingMenuItems[$index];
            $this->bookingMenuItems[$index] = $temp;
        }
    }

    public function moveMenuItemDown($index)
    {
        if ($index < count($this->bookingMenuItems) - 1 && isset($this->bookingMenuItems[$index])) {
            $temp = $this->bookingMenuItems[$index + 1];
            $this->bookingMenuItems[$index + 1] = $this->bookingMenuItems[$index];
            $this->bookingMenuItems[$index] = $temp;
        }
    }

    public function reorderMenuItems($oldIndex, $newIndex)
    {
        if ($oldIndex === $newIndex || !isset($this->bookingMenuItems[$oldIndex])) {
            return;
        }
        $item = array_splice($this->bookingMenuItems, $oldIndex, 1);
        array_splice($this->bookingMenuItems, $newIndex, 0, $item);
        $this->bookingMenuItems = array_values($this->bookingMenuItems);
    }

    public function openReplaceDishModal($index)
    {
        $this->resetErrorBag();
        $this->replacingDishIndex = (int) $index;
        $this->replaceDishSearch = '';
        $this->newCustomDishName = '';
        $this->newCustomDishCategory = '';
        $this->newCustomDishUrdu = '';
        $marqueeId = auth()->user()->getActiveMarqueeId();
        $this->availableCategories = MenuCategory::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->orderBy('sort_order')
            ->orderBy('category_name')
            ->get();
        $this->updatedReplaceDishSearch();
    }

    public function closeReplaceDishModal()
    {
        $this->resetErrorBag();
        $this->replacingDishIndex = null;
        $this->replaceDishSearch = '';
        $this->replaceDishAutocomplete = [];
        $this->newCustomDishName = '';
        $this->newCustomDishCategory = '';
        $this->newCustomDishUrdu = '';
        $this->updatedMenuItemSearch();
    }

    public function updatedReplaceDishSearch()
    {
        $marqueeId = auth()->user()->getActiveMarqueeId();
        $term = '%' . trim($this->replaceDishSearch) . '%';

        $query = MenuItem::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->with('category');

        if (!empty(trim($this->replaceDishSearch))) {
            $query->where(function ($q) use ($term) {
                $q->where('item_name', 'like', $term)
                  ->orWhere('urdu_name', 'like', $term);
            });
        }

        $this->replaceDishAutocomplete = $query->orderBy('item_name')->limit(25)->get();
    }

    public function replaceWithExistingDish($newDishId)
    {
        if ($this->replacingDishIndex === null || !isset($this->bookingMenuItems[$this->replacingDishIndex])) {
            return;
        }

        $item = MenuItem::find($newDishId);
        if ($item) {
            $this->bookingMenuItems[$this->replacingDishIndex]['id'] = $item->id;
            $this->bookingMenuItems[$this->replacingDishIndex]['item_name'] = $item->item_name;
            $this->bookingMenuItems[$this->replacingDishIndex]['urdu_name'] = $item->urdu_name;
        }

        $this->closeReplaceDishModal();
    }

    public function insertDishAfterCurrent($newDishId)
    {
        if ($this->replacingDishIndex === null || !isset($this->bookingMenuItems[$this->replacingDishIndex])) {
            return;
        }

        $item = MenuItem::find($newDishId);
        if ($item) {
            $newItemData = [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'urdu_name' => $item->urdu_name,
                'custom_note' => '',
                'managed_by_host' => $this->noFood ? true : false,
            ];
            array_splice($this->bookingMenuItems, $this->replacingDishIndex + 1, 0, [$newItemData]);
            $this->bookingMenuItems = array_values($this->bookingMenuItems);
        }

        $this->closeReplaceDishModal();
    }

    public function replaceWithNewCustomDish()
    {
        if ($this->replacingDishIndex === null || !isset($this->bookingMenuItems[$this->replacingDishIndex])) {
            return;
        }

        $name = trim($this->newCustomDishName);
        if (empty($name)) {
            $this->addError('newCustomDishName', 'Please enter a dish name.');
            return;
        }

        $user = auth()->user();
        $marqueeId = $user->getActiveMarqueeId();

        $categoryId = $this->newCustomDishCategory;
        if (empty($categoryId)) {
            $firstCategory = MenuCategory::where('marquee_id', $marqueeId)->where('status', 'Active')->first();
            $categoryId = $firstCategory ? $firstCategory->id : null;
        }

        if (!$categoryId) {
            $cat = MenuCategory::firstOrCreate(
                ['marquee_id' => $marqueeId, 'category_name' => 'General'],
                ['created_by' => $user->id, 'status' => 'Active']
            );
            $categoryId = $cat->id;
        }

        $baseCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 4));
        if (empty($baseCode)) {
            $baseCode = 'DISH';
        }
        $itemCode = $baseCode . '-' . rand(100, 999);
        while (MenuItem::where('marquee_id', $marqueeId)->where('item_code', $itemCode)->exists()) {
            $itemCode = $baseCode . '-' . rand(100, 999);
        }

        $newItem = MenuItem::create([
            'marquee_id' => $marqueeId,
            'category_id' => $categoryId,
            'item_name' => $name,
            'urdu_name' => trim($this->newCustomDishUrdu) ?: null,
            'item_code' => $itemCode,
            'selling_price' => 0.00,
            'status' => 'Active',
            'created_by' => $user->id,
        ]);

        $this->bookingMenuItems[$this->replacingDishIndex]['id'] = $newItem->id;
        $this->bookingMenuItems[$this->replacingDishIndex]['item_name'] = $newItem->item_name;
        $this->bookingMenuItems[$this->replacingDishIndex]['urdu_name'] = $newItem->urdu_name;

        $this->closeReplaceDishModal();
    }

    public function insertNewCustomDishAfter()
    {
        if ($this->replacingDishIndex === null || !isset($this->bookingMenuItems[$this->replacingDishIndex])) {
            return;
        }

        $name = trim($this->newCustomDishName);
        if (empty($name)) {
            $this->addError('newCustomDishName', 'Please enter a dish name.');
            return;
        }

        $user = auth()->user();
        $marqueeId = $user->getActiveMarqueeId();

        $categoryId = $this->newCustomDishCategory;
        if (empty($categoryId)) {
            $firstCategory = MenuCategory::where('marquee_id', $marqueeId)->where('status', 'Active')->first();
            $categoryId = $firstCategory ? $firstCategory->id : null;
        }

        if (!$categoryId) {
            $cat = MenuCategory::firstOrCreate(
                ['marquee_id' => $marqueeId, 'category_name' => 'General'],
                ['created_by' => $user->id, 'status' => 'Active']
            );
            $categoryId = $cat->id;
        }

        $baseCode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 4));
        if (empty($baseCode)) {
            $baseCode = 'DISH';
        }
        $itemCode = $baseCode . '-' . rand(100, 999);
        while (MenuItem::where('marquee_id', $marqueeId)->where('item_code', $itemCode)->exists()) {
            $itemCode = $baseCode . '-' . rand(100, 999);
        }

        $newItem = MenuItem::create([
            'marquee_id' => $marqueeId,
            'category_id' => $categoryId,
            'item_name' => $name,
            'urdu_name' => trim($this->newCustomDishUrdu) ?: null,
            'item_code' => $itemCode,
            'selling_price' => 0.00,
            'status' => 'Active',
            'created_by' => $user->id,
        ]);

        $newItemData = [
            'id' => $newItem->id,
            'item_name' => $newItem->item_name,
            'urdu_name' => $newItem->urdu_name,
            'custom_note' => '',
            'managed_by_host' => $this->noFood ? true : false,
        ];
        array_splice($this->bookingMenuItems, $this->replacingDishIndex + 1, 0, [$newItemData]);
        $this->bookingMenuItems = array_values($this->bookingMenuItems);

        $this->closeReplaceDishModal();
    }

    public function recalculatePrices()
    {
        if ($this->noFood) {
            $this->perPlatePrice = 0.00;
            $this->selectedPackageId = '';
            $this->bookingMenuItems = array_map(function($item) {
                $item['managed_by_host'] = true;
                return $item;
            }, $this->bookingMenuItems);
        }

        // Calculate the sum of selected extra services (add-ons)
        $addonsSum = 0.00;
        foreach ($this->selectedAddons as $addonId => $addon) {
            if (!empty($addon['selected'])) {
                $price = is_numeric($addon['price']) ? floatval($addon['price']) : 0.00;
                $quantity = is_numeric($addon['quantity']) ? intval($addon['quantity']) : 1;
                $addonsSum += $price * $quantity;
            }
        }
        $this->syncGuestCounts();

        // Typecast/sanitize inputs to numeric types to prevent TypeError in number_format()
        $this->guestCount = is_numeric($this->guestCount) ? intval($this->guestCount) : 0;
        $this->perPlatePrice = is_numeric($this->perPlatePrice) ? floatval($this->perPlatePrice) : 0.00;
        $this->hallCharges = is_numeric($this->hallCharges) ? floatval($this->hallCharges) : 0.00;
        $this->extraCharges = is_numeric($this->extraCharges) ? floatval($this->extraCharges) : 0.00;
        $this->discountAmount = is_numeric($this->discountAmount) ? floatval($this->discountAmount) : 0.00;
        $this->securityDeposit = is_numeric($this->securityDeposit) ? floatval($this->securityDeposit) : 0.00;
        $this->taxRate = is_numeric($this->taxRate) ? floatval($this->taxRate) : 0.00;

        $this->hostDeductionAmount = $this->noFood
            ? 0.00
            : BookingPricingService::sumHostDeductions($this->bookingMenuItems, $this->guestCount);

        $pricing = BookingPricingService::calculate([
            'guest_count' => $this->guestCount,
            'per_plate_price' => $this->perPlatePrice,
            'hall_charges' => $this->hallCharges,
            'extra_charges' => $this->extraCharges,
            'host_deduction_amount' => $this->hostDeductionAmount,
            'discount_amount' => $this->discountAmount,
            'security_deposit' => $this->securityDeposit,
            'tax_rate' => $this->taxRate,
        ]);

        $this->packageAmount = $pricing['package_amount'];
        $this->subtotal = $pricing['subtotal'];
        $this->taxAmount = $pricing['tax_amount'];
        $this->grandTotal = $pricing['grand_total'];
    }

    public function updatedBookingMenuItems()
    {
        $this->recalculatePrices();
    }

    /**
     * Save updates to the Booking model.
     */
    public function save()
    {
        // Owner/Superadmin lock validation on save
        $user = auth()->user();
        $isOwner = $user->role && in_array($user->role->name, ['owner', 'super_admin']);
        $isLocked = in_array($this->booking->booking_status, ['Completed', 'Cancelled']);

        if ($isLocked && !$isOwner) {
            $this->addError('submission', 'Only owners or super admins can edit Completed or Cancelled bookings.');
            return;
        }

        $rules = [
            'selectedBranchId' => 'required|exists:branches,id',
            'selectedCustomerId' => 'required|exists:customers,id',
            'selectedEventTypeId' => 'required|exists:event_types,id',
            'selectedHallIds' => 'required|array|min:1',
            'selectedDate' => 'required|date',
            'startTime' => 'required',
            'endTime' => 'required',
            'guestCount' => 'required|integer|min:1',
            'confirmedGuests' => 'required|integer|min:1',
            'tentativeGuests' => 'nullable|integer|min:1',
            'perPlatePrice' => 'required|numeric|min:0',
            'hallCharges' => 'required|numeric|min:0',
            'extraCharges' => 'required|numeric|min:0',
            'discountAmount' => 'required|numeric|min:0',
            'securityDeposit' => 'required|numeric|min:0',
            'taxRate' => 'required|numeric|min:0',
            'bookingStatus' => 'required|in:Draft,Reserved,Confirmed,Completed,Cancelled,Rejected',
        ];

        if (!$this->noFood) {
            $rules['selectedPackageId'] = 'required|exists:packages,id';
        }

        if ($this->privacyRequired) {
            $rules['privacyLadiesPercentage'] = 'required|integer|min:0|max:100';
            $rules['privacyGentsPercentage'] = 'required|integer|min:0|max:100';
        }

        $this->validate($rules, [
            'selectedBranchId.required' => 'Please select a branch for this booking.',
            'selectedBranchId.exists' => 'The selected branch is invalid.',
            'confirmedGuests.required' => 'Confirmed Guests is mandatory.',
            'confirmedGuests.min' => 'Confirmed Guests must be at least 1.',
            'tentativeGuests.min' => 'Tentative Guests must be at least 1.',
        ]);

        $user = auth()->user();
        $marqueeId = $this->booking->marquee_id ?? $user->getActiveMarqueeId();

        // If branch changed, verify authorization and lock status
        if ((int)$this->selectedBranchId !== (int)$this->booking->branch_id) {
            if (!$this->canChangeBranch) {
                $this->addError('selectedBranchId', 'Branch cannot be modified for confirmed or completed bookings.');
                return;
            }
            if (!$user->hasAccessToBranch($this->selectedBranchId, $marqueeId)) {
                $this->addError('selectedBranchId', 'You are not authorized to assign this branch.');
                return;
            }
        }

        $validHallCount = Hall::where('marquee_id', $marqueeId)
            ->where('branch_id', $this->selectedBranchId)
            ->whereIn('id', $this->selectedHallIds)
            ->count();

        if ($validHallCount !== count($this->selectedHallIds)) {
            $this->addError('selectedHallIds', 'One or more selected halls do not belong to the chosen branch.');
            return;
        }

        if ($this->bookingStatus === 'Completed' && Carbon::parse($this->selectedDate)->startOfDay()->gt(Carbon::today())) {
            $this->addError('bookingStatus', 'Future bookings cannot be marked as Completed.');
            return;
        }

        if ($this->privacyRequired) {
            $ladies = intval($this->privacyLadiesPercentage);
            $gents = intval($this->privacyGentsPercentage);
            if (($ladies + $gents) !== 100) {
                $this->addError('privacyLadiesPercentage', 'Ladies and Gents percentages must total exactly 100%.');
                $this->addError('privacyGentsPercentage', 'Ladies and Gents percentages must total exactly 100%.');
                return;
            }
        }

        $userId = $user->id;
        $primaryHallId = reset($this->selectedHallIds);
        $branchId = (int) $this->selectedBranchId;

        try {
            $normalizedDate = $this->getNormalizedDate();

            DB::transaction(function () use ($marqueeId, $userId, $branchId, $primaryHallId, $normalizedDate) {
                $service = new AvailabilityService();

                // Shared lock checking & availability verification
                foreach ($this->selectedHallIds as $hId) {
                    DB::table('bookings')
                        ->where('marquee_id', $marqueeId)
                        ->where('hall_id', $hId)
                        ->where('booking_date', $normalizedDate)
                        ->where('id', '!=', $this->booking->id)
                        ->lockForUpdate()
                        ->get();

                    $isStillAvailable = $service->checkAvailability(
                        $hId,
                        $normalizedDate,
                        Carbon::parse($this->startTime)->format('H:i:s'),
                        Carbon::parse($this->endTime)->format('H:i:s'),
                        $this->booking->id
                    );

                    // Check for double-booking unless we are saving as Draft or Cancelled/Rejected
                    if (in_array($this->bookingStatus, ['Reserved', 'Confirmed']) && !$isStillAvailable) {
                        $hallModel = Hall::find($hId);
                        $hallName = $hallModel ? $hallModel->hall_name : 'Hall';
                        throw new \Exception("Double-booking clash: The selected slot overlaps with another reservation in {$hallName}.");
                    }
                }

                $oldStatus = $this->booking->booking_status;
                $oldPaymentStatus = $this->booking->payment_status;
                $oldRates = [
                    'per_plate_price' => round((float) ($this->booking->per_plate_price ?? 0), 2),
                    'hall_charges' => round((float) ($this->booking->hall_charges ?? 0), 2),
                    'extra_charges' => round((float) ($this->booking->extra_charges ?? 0), 2),
                    'discount_amount' => round((float) ($this->booking->discount_amount ?? 0), 2),
                    'security_deposit' => round((float) ($this->booking->security_deposit ?? 0), 2),
                    'tax_rate' => round((float) ($this->booking->tax_rate ?? 0), 2),
                    'grand_total' => round((float) ($this->booking->grand_total ?? 0), 2),
                ];

                $this->booking->load('menuItems');
                $oldMenuSnapshot = $this->booking->menuItems->values()->map(function ($item, $idx) {
                    return [
                        'id' => (int) $item->id,
                        'item_name' => (string) $item->item_name,
                        'custom_note' => trim((string) ($item->pivot->custom_note ?? '')),
                        'managed_by_host' => (bool) ($item->pivot->managed_by_host ?? false),
                        'position' => (int) $idx,
                    ];
                })->all();

                // Update
                $this->booking->update([
                    'branch_id' => $branchId,
                    'customer_id' => $this->selectedCustomerId,
                    'event_type_id' => $this->selectedEventTypeId,
                    'hall_id' => $primaryHallId, // primary hall fallback
                    'slot_id' => $this->selectedSlotId ?: null,
                    'package_id' => $this->noFood ? null : $this->selectedPackageId,
                    'booking_date' => $normalizedDate,
                    'start_time' => $this->startTime,
                    'end_time' => $this->endTime,
                    'guest_count' => $this->guestCount,
                    'tentative_guests' => (is_numeric($this->tentativeGuests) && intval($this->tentativeGuests) > 0) ? intval($this->tentativeGuests) : null,
                    'confirmed_guests' => intval($this->confirmedGuests),
                    'guest_status' => $this->guestStatus ?: 'Confirmed',
                    'per_plate_price' => $this->perPlatePrice,
                    'package_amount' => $this->packageAmount,
                    'hall_charges' => $this->hallCharges,
                    'extra_charges' => $this->extraCharges,
                    'host_deduction_amount' => $this->hostDeductionAmount,
                    'discount_amount' => $this->discountAmount,
                    'security_deposit' => $this->securityDeposit,
                    'tax_amount' => $this->taxAmount,
                    'tax_rate' => $this->taxRate !== null ? (float) $this->taxRate : 0.00,
                    'subtotal' => $this->subtotal,
                    'grand_total' => $this->grandTotal,
                    'special_instructions' => $this->specialInstructions ?: null,
                    'booking_status' => $this->bookingStatus,
                    'no_food' => $this->noFood,
                    'privacy_required' => $this->privacyRequired,
                    'privacy_ladies_percentage' => $this->privacyRequired ? intval($this->privacyLadiesPercentage) : null,
                    'privacy_gents_percentage' => $this->privacyRequired ? intval($this->privacyGentsPercentage) : null,
                ]);

                // Automatically reconcile payment status and receivables with updated grand total
                app(\App\Services\BookingFinancialService::class)->recalculateBookingFinancials($this->booking);
                $this->booking->refresh();

                // Sync allocated halls pivot table
                $this->booking->halls()->sync($this->selectedHallIds);

                // Sync extra services (add-ons)
                $this->booking->extraServices()->delete();
                foreach ($this->selectedAddons as $addonId => $addon) {
                    if (!empty($addon['selected'])) {
                        $price = floatval($addon['price']);
                        $qty = intval($addon['quantity']);
                        \App\Models\BookingExtraService::create([
                            'booking_id' => $this->booking->id,
                            'extra_service_id' => is_numeric($addonId) ? $addonId : null,
                            'service_name' => $addon['name'],
                            'unit_price' => $price,
                            'quantity' => $qty,
                            'total_price' => $price * $qty,
                        ]);
                    }
                }

                // Sync customized menu items with managed_by_host pivot values
                $this->booking->menuItems()->detach();
                $newMenuSnapshot = [];
                foreach (array_values($this->bookingMenuItems) as $index => $menuItem) {
                    \App\Models\BookingMenuItem::create([
                        'booking_id' => $this->booking->id,
                        'menu_item_id' => $menuItem['id'],
                        'custom_note' => $menuItem['custom_note'] ?: null,
                        'managed_by_host' => !empty($menuItem['managed_by_host']),
                        'host_deduction_type' => ($menuItem['host_deduction_type'] ?? 'flat') === 'per_plate' ? 'per_plate' : 'flat',
                        'host_deduction_value' => !empty($menuItem['managed_by_host']) ? max(0, (float) ($menuItem['host_deduction_value'] ?? 0)) : 0.00,
                        'sort_order' => $index,
                    ]);

                    $newMenuSnapshot[] = [
                        'id' => (int) $menuItem['id'],
                        'item_name' => (string) ($menuItem['item_name'] ?? ('Item #' . $menuItem['id'])),
                        'custom_note' => trim((string) ($menuItem['custom_note'] ?? '')),
                        'managed_by_host' => !empty($menuItem['managed_by_host']),
                        'position' => (int) $index,
                    ];
                }

                $menuAudit = $this->buildMenuChangeAuditData($oldMenuSnapshot, $newMenuSnapshot);
                $newRates = [
                    'per_plate_price' => round((float) ($this->booking->per_plate_price ?? 0), 2),
                    'hall_charges' => round((float) ($this->booking->hall_charges ?? 0), 2),
                    'extra_charges' => round((float) ($this->booking->extra_charges ?? 0), 2),
                    'discount_amount' => round((float) ($this->booking->discount_amount ?? 0), 2),
                    'security_deposit' => round((float) ($this->booking->security_deposit ?? 0), 2),
                    'tax_rate' => round((float) ($this->booking->tax_rate ?? 0), 2),
                    'grand_total' => round((float) ($this->booking->grand_total ?? 0), 2),
                ];
                $rateAudit = $this->buildRateChangeAuditData($oldRates, $newRates);

                // Create history record if status, payment status, rate/charges, or menu changed
                if ($oldStatus !== $this->bookingStatus || $oldPaymentStatus !== $this->booking->payment_status || $rateAudit['changed'] || $menuAudit['changed']) {
                    $historyNotes = [];
                    if ($oldStatus !== $this->bookingStatus || $oldPaymentStatus !== $this->booking->payment_status) {
                        $historyNotes[] = 'Booking details updated by staff. Financial balances reconciled.';
                    }
                    if ($rateAudit['changed']) {
                        $historyNotes[] = 'Rates updated: ' . $rateAudit['summary'];
                    }
                    if ($menuAudit['changed']) {
                        $historyNotes[] = 'Menu updated: ' . $menuAudit['summary'];
                    }

                    BookingHistory::create([
                        'booking_id' => $this->booking->id,
                        'user_id' => $userId,
                        'status_from' => $oldStatus,
                        'status_to' => $this->bookingStatus,
                        'payment_status_from' => $oldPaymentStatus,
                        'payment_status_to' => $this->booking->payment_status,
                        'notes' => implode(' ', $historyNotes),
                    ]);
                }

                // Ensure menu pivot changes are also recorded in central ActivityLog (Audit Log)
                if ($menuAudit['changed']) {
                    ActivityLog::create([
                        'marquee_id' => $marqueeId,
                        'user_id' => $userId,
                        'action' => 'updated',
                        'model_type' => Booking::class,
                        'model_id' => $this->booking->id,
                        'old_values' => ['menu_items' => $menuAudit['old_text']],
                        'new_values' => ['menu_items' => $menuAudit['new_text']],
                        'description' => "Booking #{$this->booking->booking_number} menu updated ({$menuAudit['summary']})",
                        'ip_address' => request()->ip(),
                        'user_agent' => request()->userAgent(),
                    ]);
                }
            });

            session()->flash('success', 'Booking #' . $this->booking->booking_number . ' has been updated successfully.');
            return redirect()->route('bookings.show', $this->booking->id);

        } catch (\Exception $e) {
            $this->addError('submission', $e->getMessage());
        }
    }

    /**
     * Build a structured menu diff and human-readable summary for audit logging.
     */
    private function buildMenuChangeAuditData(array $oldMenu, array $newMenu): array
    {
        if ($oldMenu === $newMenu) {
            return [
                'changed' => false,
                'summary' => '',
                'old_text' => '',
                'new_text' => '',
            ];
        }

        $oldById = collect($oldMenu)->keyBy('id');
        $newById = collect($newMenu)->keyBy('id');

        $added = [];
        $removed = [];
        $modified = [];

        foreach ($newMenu as $item) {
            if (! $oldById->has($item['id'])) {
                $added[] = $item['item_name'];
            } else {
                $prev = $oldById->get($item['id']);
                if ($prev['custom_note'] !== $item['custom_note'] || $prev['managed_by_host'] !== $item['managed_by_host']) {
                    $modified[] = $item['item_name'];
                }
            }
        }

        foreach ($oldMenu as $item) {
            if (! $newById->has($item['id'])) {
                $removed[] = $item['item_name'];
            }
        }

        $parts = [];
        if (! empty($added)) {
            $parts[] = 'Added: ' . implode(', ', $added);
        }
        if (! empty($removed)) {
            $parts[] = 'Removed: ' . implode(', ', $removed);
        }
        if (! empty($modified)) {
            $parts[] = 'Updated details: ' . implode(', ', $modified);
        }
        if (empty($parts)) {
            $parts[] = 'Reordered menu items';
        }

        return [
            'changed' => true,
            'summary' => implode('; ', $parts),
            'old_text' => $this->formatMenuSnapshotForLog($oldMenu),
            'new_text' => $this->formatMenuSnapshotForLog($newMenu),
        ];
    }

    /**
     * Format a menu snapshot list into a readable single-line string for audit diffs.
     */
    private function formatMenuSnapshotForLog(array $menu): string
    {
        if (empty($menu)) {
            return 'None';
        }

        $formatted = [];
        foreach ($menu as $idx => $item) {
            $line = ($idx + 1) . '. ' . $item['item_name'];
            if (! empty($item['custom_note'])) {
                $line .= ' (' . $item['custom_note'] . ')';
            }
            if (! empty($item['managed_by_host'])) {
                $line .= ' [By Host]';
            }
            $formatted[] = $line;
        }

        return implode(' | ', $formatted);
    }

    /**
     * Build a human-readable diff summary when booking rate or charge fields change.
     */
    private function buildRateChangeAuditData(array $oldRates, array $newRates): array
    {
        $labels = [
            'per_plate_price' => ['label' => 'Per-Plate Rate', 'type' => 'currency'],
            'hall_charges' => ['label' => 'Hall Charges', 'type' => 'currency'],
            'extra_charges' => ['label' => 'Extra Charges', 'type' => 'currency'],
            'discount_amount' => ['label' => 'Discount', 'type' => 'currency'],
            'security_deposit' => ['label' => 'Security Deposit', 'type' => 'currency'],
            'tax_rate' => ['label' => 'Tax Rate', 'type' => 'percent'],
        ];

        $changes = [];
        foreach ($labels as $field => $meta) {
            $oldVal = $oldRates[$field] ?? 0.0;
            $newVal = $newRates[$field] ?? 0.0;
            if (abs($oldVal - $newVal) > 0.001) {
                if ($meta['type'] === 'percent') {
                    $changes[] = $meta['label'] . ': ' . number_format($oldVal, 2) . '% → ' . number_format($newVal, 2) . '%';
                } else {
                    $changes[] = $meta['label'] . ': Rs. ' . number_format($oldVal, 2) . ' → Rs. ' . number_format($newVal, 2);
                }
            }
        }

        if (empty($changes)) {
            return [
                'changed' => false,
                'summary' => '',
            ];
        }

        $oldTotal = $oldRates['grand_total'] ?? 0.0;
        $newTotal = $newRates['grand_total'] ?? 0.0;
        if (abs($oldTotal - $newTotal) > 0.001) {
            $changes[] = 'Grand Total: Rs. ' . number_format($oldTotal, 2) . ' → Rs. ' . number_format($newTotal, 2);
        }

        return [
            'changed' => true,
            'summary' => implode('; ', $changes),
        ];
    }

    public function render()
    {
        $this->recalculatePrices();
        return view('livewire.booking-edit');
    }
}
