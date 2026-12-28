<?php
 
namespace App\Livewire;
 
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

class BookingWizard extends Component
{
    // Wizard State
    public $currentStep = 1;
    public $marquee_id = null;
    public $lead_id = null;

    // Branch state
    public $selectedBranchId = '';
    public $branchesList = [];
    public $isMultiBranchUser = false;
    public $autoSelectedBranch = null;

    // Step 1: Customer Selection & Quick Add
    public $selectedCustomerId = '';
    public $customerSearch = '';
    public $showQuickCustomerModal = false;
    
    // Quick Customer Form Fields
    public $newCustomerType = 'Individual';
    public $newCustomerName = '';
    public $newFirstName = '';
    public $newLastName = '';
    public $newCompanyName = '';
    public $newGender = '';
    public $newEmail = '';
    public $newPhone = '';
    public $newCNIC = '';
    public $newCity = 'Lahore';
    public $newProvince = 'Punjab';

    // Step 2: Event Details & Location
    public $selectedEventTypeId = '';
    public $selectedHallId = '';
    public $selectedDate = '';

    // Step 3: Shift / Slot Selection
    public $checkType = 'slot'; // slot, custom
    public $selectedSlotId = '';
    public $customStart = '';
    public $customEnd = '';
    
    // Auto-loaded Time Bounds
    public $startTime = '';
    public $endTime = '';

    // Availability Result State
    public $isAvailable = false;
    public $availabilityChecked = false;
    public $conflictDetails = null;
    public $availableSlotsList = [];

    // Step 4: Package & Pricing
    public $selectedPackageId = '';
    public $guestCount = 100;
    public $tentativeGuests = null;
    public $confirmedGuests = null;
    public $guestStatus = 'Tentative';
    public $perPlatePrice = 0.00;
    public $hallCharges = 0.00;
    public $extraCharges = 0.00;
    public $discountAmount = 0.00;
    public $securityDeposit = 0.00;
    public $taxRate = 13.00;
    public $hostDeductionAmount = 0.00;

    // Add-on selection properties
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

    // Pricing calculation outputs
    public $packageAmount = 0.00;
    public $subtotal = 0.00;
    public $taxAmount = 0.00;
    public $grandTotal = 0.00;

    // Step 5: Review
    public $specialInstructions = '';
    public $bookingStatus = 'Reserved'; // Reserved, Confirmed, Draft

    // Cache lists
    public $customersList = [];
    public $eventTypesList = [];
    public $hallsList = [];
    public $packagesList = [];

    // Quick customer additional additions
    public $newNTN = '';
    public $newReferralName = '';
    public $newReferralContact = '';

    // Constants for Quick Customer
    public $cities = ['Lahore', 'Karachi', 'Islamabad', 'Rawalpindi', 'Faisalabad', 'Multan', 'Peshawar', 'Quetta', 'Gujranwala', 'Sialkot'];
    public $provinces = ['Punjab', 'Sindh', 'Khyber Pakhtunkhwa', 'Balochistan', 'Islamabad Capital Territory'];

    public $missingDependencies = [];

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

    public function mount()
    {
        $this->selectedDate = Carbon::today()->addDay()->format('d-m-Y');
        
        $user = auth()->user();
        $marqueeId = $user ? $user->getActiveMarqueeId() : null;
        $this->marquee_id = $marqueeId;
        $accessibleBranches = $user ? $user->getAccessibleBranches($marqueeId) : collect();
        $this->branchesList = $accessibleBranches;

        if ($accessibleBranches->count() === 1) {
            $this->selectedBranchId = (string) $accessibleBranches->first()->id;
            $this->autoSelectedBranch = $accessibleBranches->first();
            $this->isMultiBranchUser = false;
        } elseif ($accessibleBranches->count() > 1) {
            $this->isMultiBranchUser = true;
            if ($user && $user->branch_id && $user->hasAccessToBranch($user->branch_id, $marqueeId)) {
                $this->selectedBranchId = (string) $user->branch_id;
            } else {
                $headOffice = $accessibleBranches->firstWhere('is_head_office', true);
                $this->selectedBranchId = (string) ($headOffice ? $headOffice->id : $accessibleBranches->first()->id);
            }
        }

        // Load dynamic tax rate & default security deposit from selected branch
        if ($this->selectedBranchId) {
            $branch = \App\Models\Branch::find($this->selectedBranchId);
            if ($branch) {
                if ($branch->tax_rate !== null) {
                    $this->taxRate = (float) $branch->tax_rate;
                }
                if ($branch->default_security_deposit !== null) {
                    $this->securityDeposit = (float) $branch->default_security_deposit;
                }
            }
        }

        $this->loadDropdowns();

        // Pre-fill from Lead/Inquiry if converted from CRM
        if (request()->has('lead_id')) {
            $this->lead_id = (int) request()->query('lead_id');
            $lead = \App\Models\Lead::withoutGlobalScope('tenant')->find($this->lead_id);
            if ($lead) {
                if ($lead->customer_id) {
                    $this->selectedCustomerId = (string) $lead->customer_id;
                }
                if ($lead->branch_id) {
                    $this->selectedBranchId = (string) $lead->branch_id;
                    $this->updatedSelectedBranchId($this->selectedBranchId);
                }
                if ($lead->event_type_id) {
                    $this->selectedEventTypeId = (string) $lead->event_type_id;
                }
                if ($lead->preferred_date) {
                    $this->selectedDate = $lead->preferred_date->format('d-m-Y');
                }
                if ($lead->hall_id) {
                    $this->selectedHallId = (string) $lead->hall_id;
                    $this->selectedHallIds = [(string) $lead->hall_id];
                }
                if ($lead->slot_id) {
                    $this->selectedSlotId = (string) $lead->slot_id;
                }
                if ($lead->guest_count) {
                    $this->guestCount = (int) $lead->guest_count;
                }
                if ($lead->notes) {
                    $this->specialInstructions = "Converted from Lead #" . $lead->id . " (" . $lead->name . "):\n" . $lead->notes;
                }
            }
        }

        $this->checkBookingReadiness();
    }

    public function updatedSelectedBranchId($value)
    {
        $marqueeId = auth()->user()->getActiveMarqueeId();
        $this->selectedHallIds = [];
        $this->selectedHallId = '';

        if (!empty($value)) {
            $branch = \App\Models\Branch::find($value);
            if ($branch) {
                if ($branch->tax_rate !== null) {
                    $this->taxRate = (float) $branch->tax_rate;
                }
                if ($branch->default_security_deposit !== null) {
                    $this->securityDeposit = (float) $branch->default_security_deposit;
                }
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

    public function checkBookingReadiness()
    {
        $marqueeId = auth()->user()->getActiveMarqueeId();
        $this->missingDependencies = [];

        $branchCount = \App\Models\Branch::where('marquee_id', $marqueeId)->where('status', 'active')->count();
        if ($branchCount === 0) {
            $this->missingDependencies[] = [
                'name' => 'Active Branch',
                'action_label' => 'Configure Branch',
                'route' => route('branches.index'),
            ];
        }

        $hallCount = Hall::where('marquee_id', $marqueeId)->whereIn('status', ['active', 'Active'])->count();
        if ($hallCount === 0) {
            $this->missingDependencies[] = [
                'name' => 'Active Hall / Venue',
                'action_label' => 'Configure Halls',
                'route' => route('halls.index'),
            ];
        }

        $eventTypeCount = EventType::where('marquee_id', $marqueeId)->whereIn('status', ['active', 'Active'])->count();
        if ($eventTypeCount === 0) {
            $this->missingDependencies[] = [
                'name' => 'Active Event Type',
                'action_label' => 'Import / Configure Event Types',
                'route' => route('owner.default-data'),
            ];
        }
    }

    public function loadDropdowns()
    {
        $marqueeId = auth()->user()->getActiveMarqueeId();

        $this->eventTypesList = EventType::where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('sort_order')
            ->get();

        if (!empty($this->selectedBranchId)) {
            $this->hallsList = Hall::where('marquee_id', $marqueeId)
                ->where('branch_id', $this->selectedBranchId)
                ->whereIn('status', ['active', 'Active'])
                ->orderBy('hall_name')
                ->get();
        } else {
            $this->hallsList = collect();
        }

        $this->packagesList = Package::where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('package_name')
            ->get();

        // Load active extra services catalog
        $this->addonsList = ExtraService::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->orderBy('service_name')
            ->get();

        // Initialize selectedAddons
        $this->selectedAddons = [];
        foreach ($this->addonsList as $addon) {
            $this->selectedAddons[$addon->id] = [
                'selected' => false,
                'price' => $addon->default_price,
                'quantity' => 1,
                'name' => $addon->service_name,
            ];
        }

        // Load all menu items for autocomplete/addition dropdown
        $this->updatedMenuItemSearch();

        $this->filteredEventTypes = $this->eventTypesList->toArray();
        $this->filteredHalls = $this->hallsList->toArray();

        if ($this->hallsList->isNotEmpty() && empty($this->selectedHallIds)) {
            $this->selectedHallIds = [(string)$this->hallsList->first()->id];
            $this->selectedHallId = $this->selectedHallIds[0];
            $this->hallCharges = (float) $this->hallsList->first()->default_booking_price;
        }

        $this->searchCustomers();
    }

    public function searchCustomers()
    {
        $user = auth()->user();
        $marqueeId = $this->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null);

        $query = Customer::where('marquee_id', $marqueeId)
            ->where('status', 'Active');

        if (!empty($this->customerSearch)) {
            $term = '%' . $this->customerSearch . '%';
            $cleanDigits = preg_replace('/[^0-9]/', '', $this->customerSearch);
            $query->where(function ($q) use ($term, $cleanDigits) {
                $q->where('first_name', 'like', $term)
                  ->orWhere('last_name', 'like', $term)
                  ->orWhere('customer_code', 'like', $term);
                  
                if (!empty($cleanDigits)) {
                    $q->orWhere('phone_number', 'like', '%' . $cleanDigits . '%');
                }
            });
        }

        $this->customersList = $query->orderBy('first_name')->limit(10)->get();
    }

    public function updatedCustomerSearch()
    {
        $this->searchCustomers();
    }

    public function selectCustomer($id)
    {
        $this->selectedCustomerId = $id;
        $customer = Customer::find($id);
        if ($customer) {
            $this->customerSearch = $customer->full_name . ' (' . $customer->customer_code . ')';
        }
    }

    /**
     * Create a customer quick-add flow.
     */
    public function createCustomer()
    {
        $this->newPhone = str_replace(['-', ' '], '', $this->newPhone);
        if ($this->newReferralContact) {
            $this->newReferralContact = str_replace(['-', ' '], '', $this->newReferralContact);
        }

        if (empty($this->newCustomerName) && (!empty($this->newFirstName) || !empty($this->newLastName))) {
            $this->newCustomerName = trim($this->newFirstName . ' ' . $this->newLastName);
        }

        $trimmedName = trim($this->newCustomerName);
        $nameParts = preg_split('/\s+/', $trimmedName, 2);
        $firstName = $nameParts[0] ?? $trimmedName;
        $lastName = $nameParts[1] ?? '';

        $this->newFirstName = $firstName;
        $this->newLastName = $lastName;

        $user = auth()->user();
        $marqueeId = $this->marquee_id ?: ($user ? $user->getActiveMarqueeId() : null);

        $this->validate([
            'newCustomerName' => 'required|string|max:255',
            'newCustomerType' => 'required|in:Individual,Corporate',
            'newCompanyName' => 'required_if:newCustomerType,Corporate|nullable|string|max:255',
            'newPhone' => 'required|string|max:20',
            'newCNIC' => [
                'nullable',
                'string',
                'max:20',
                'regex:/^\d{5}-\d{7}-\d{1}$/',
                \Illuminate\Validation\Rule::unique('customers', 'cnic_national_id')
                    ->where('marquee_id', $marqueeId)
                    ->whereNull('deleted_at'),
            ],
            'newEmail' => [
                'nullable',
                'email',
                'max:255',
                \Illuminate\Validation\Rule::unique('customers', 'email')
                    ->where('marquee_id', $marqueeId)
                    ->whereNull('deleted_at'),
            ],
            'newCity' => 'required|string',
            'newProvince' => 'required|string',
            'newNTN' => 'nullable|string|max:50',
            'newReferralName' => 'nullable|string|max:255',
            'newReferralContact' => 'nullable|string|max:50',
        ], [
            'newCustomerName.required' => 'The customer name field is required.',
            'newCNIC.regex' => 'The CNIC format must be XXXXX-XXXXXXX-X.',
            'newCNIC.unique' => 'This CNIC is already registered in your Marquee database.',
            'newEmail.unique' => 'This email is already registered in your Marquee database.',
            'newCompanyName.required_if' => 'The company name field is required for Corporate customers.',
        ]);

        $customer = Customer::create([
            'marquee_id' => $marqueeId,
            'customer_type' => $this->newCustomerType,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'company_name' => $this->newCustomerType === 'Corporate' ? $this->newCompanyName : null,
            'gender' => $this->newGender ?: null,
            'email' => $this->newEmail ?: null,
            'phone_number' => $this->newPhone,
            'cnic_national_id' => $this->newCNIC ?: null,
            'city' => $this->newCity,
            'province' => $this->newProvince,
            'status' => 'Active',
            'ntn_number' => $this->newNTN ?: null,
            'referred_by_name' => $this->newReferralName ?: null,
            'referred_by_contact' => $this->newReferralContact ?: null,
        ]);

        // Auto select
        $this->selectedCustomerId = $customer->id;
        $this->customerSearch = $customer->full_name . ' (' . $customer->customer_code . ')';
        
        // Reset fields
        $this->resetQuickCustomerForm();
        $this->showQuickCustomerModal = false;
        
        $this->searchCustomers();
        session()->flash('success', 'Customer profile created and selected successfully.');
    }

    private function resetQuickCustomerForm()
    {
        $this->newCustomerType = 'Individual';
        $this->newCustomerName = '';
        $this->newFirstName = '';
        $this->newLastName = '';
        $this->newCompanyName = '';
        $this->newGender = '';
        $this->newEmail = '';
        $this->newPhone = '';
        $this->newCNIC = '';
        $this->newCity = 'Lahore';
        $this->newNTN = '';
        $this->newReferralName = '';
        $this->newReferralContact = '';
        $this->newProvince = 'Punjab';
    }

    public function updatedSelectedHallId()
    {
        $this->resetSlotState();
        $this->loadSlotsAndCheck();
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

    private function resetSlotState()
    {
        $this->selectedSlotId = '';
        $this->customStart = '';
        $this->customEnd = '';
        $this->startTime = '';
        $this->endTime = '';
        $this->isAvailable = false;
        $this->availabilityChecked = false;
        $this->conflictDetails = null;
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

    /**
     * Loads dynamic slot choices and performs initial analysis.
     */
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
                if (!$service->checkAvailability($hallId, $date, $slot->start_time, $slot->end_time)) {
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

        // Midnight crossing logic: if end time is earlier than start time, it ends next day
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
                Carbon::parse($this->endTime)->format('H:i:s')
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
        $this->guestCount = $this->confirmedGuests ?: ($package->minimum_guests ?: 100);
        
        // Auto default security deposit from selected branch configuration
        $branch = $this->selectedBranchId ? \App\Models\Branch::find($this->selectedBranchId) : null;
        $this->securityDeposit = $branch && $branch->default_security_deposit !== null
            ? (float) $branch->default_security_deposit
            : 15000.00;

        // Copy package menu items to booking level for customization
        $this->bookingMenuItems = [];
        foreach ($package->menuItems as $item) {
            $this->bookingMenuItems[] = [
                'id' => $item->id,
                'item_name' => $item->item_name,
                'urdu_name' => $item->urdu_name,
                'custom_note' => '',
                'managed_by_host' => false,
            ];
        }

        $this->updatedMenuItemSearch();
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

        if (empty($this->menuItemSearch)) {
            $this->menuItemsAutocomplete = $query->orderBy('item_name')->get();
        } else {
            $term = '%' . $this->menuItemSearch . '%';
            $this->menuItemsAutocomplete = $query
                ->where('item_name', 'like', $term)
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

    public function updatedTentativeGuests()
    {
        $this->syncGuestCounts();
        $this->recalculatePrices();
    }

    public function updatedConfirmedGuests()
    {
        $this->syncGuestCounts();
        $this->recalculatePrices();
    }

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
        if (is_numeric($this->guestCount) && intval($this->guestCount) > 0) {
            $this->confirmedGuests = intval($this->guestCount);
        }
        $this->syncGuestCounts();
        $this->recalculatePrices();
    }

    public function updatedPerPlatePrice()
    {
        $this->recalculatePrices();
    }

    public function updatedHallCharges()
    {
        $this->recalculatePrices();
    }

    public function updatedExtraCharges()
    {
        $this->recalculatePrices();
    }

    public function updatedDiscountAmount()
    {
        $this->recalculatePrices();
    }

    public function updatedSecurityDeposit()
    {
        $this->recalculatePrices();
    }

    public function updatedTaxRate()
    {
        $this->recalculatePrices();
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
        $this->extraCharges = $addonsSum;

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

    public function nextStep()
    {
        if ($this->currentStep === 1) {
            $this->validate([
                'selectedCustomerId' => 'required|exists:customers,id'
            ], [
                'selectedCustomerId.required' => 'You must select or add a customer to proceed.'
            ]);
        } elseif ($this->currentStep === 2) {
            $this->validate([
                'selectedBranchId' => 'required|exists:branches,id',
                'selectedEventTypeId' => 'required|exists:event_types,id',
                'selectedHallIds' => 'required|array|min:1',
                'selectedDate' => 'required|date|after_or_equal:today',
            ], [
                'selectedBranchId.required' => 'Please select a branch for this booking.',
                'selectedHallIds.required' => 'You must select at least one hall.',
                'selectedHallIds.min' => 'You must select at least one hall.',
            ]);

            $user = auth()->user();
            $marqueeId = $user->getActiveMarqueeId();

            if (!$user->hasAccessToBranch($this->selectedBranchId, $marqueeId)) {
                $this->addError('selectedBranchId', 'You are not authorized to create bookings for this branch.');
                return;
            }

            $validHallCount = Hall::where('marquee_id', $marqueeId)
                ->where('branch_id', $this->selectedBranchId)
                ->whereIn('id', $this->selectedHallIds)
                ->count();

            if ($validHallCount !== count($this->selectedHallIds)) {
                $this->addError('selectedHallIds', 'One or more selected halls do not belong to the chosen branch.');
                return;
            }

            $this->loadSlotsAndCheck();
        } elseif ($this->currentStep === 3) {
            $this->calculateTimes();
            $this->runAvailabilityCheck();

            $this->validate([
                'startTime' => 'required',
                'endTime' => 'required',
            ]);

            if (!$this->isAvailable) {
                $this->addError('availability', 'The selected hall is not available during this time. Please choose another slot or time range.');
                return;
            }
        } elseif ($this->currentStep === 4) {
            $rules = [
                'guestCount' => 'required|integer|min:1',
                'confirmedGuests' => 'required|integer|min:1',
                'tentativeGuests' => 'nullable|integer|min:1',
                'perPlatePrice' => 'required|numeric|min:0',
                'hallCharges' => 'required|numeric|min:0',
                'extraCharges' => 'required|numeric|min:0',
                'discountAmount' => 'required|numeric|min:0',
                'securityDeposit' => 'required|numeric|min:0',
                'taxRate' => 'required|numeric|min:0',
            ];

            if (!$this->noFood) {
                $rules['selectedPackageId'] = 'required|exists:packages,id';
            }

            if ($this->privacyRequired) {
                $rules['privacyLadiesPercentage'] = 'required|integer|min:0|max:100';
                $rules['privacyGentsPercentage'] = 'required|integer|min:0|max:100';
            }

            $this->validate($rules, [
                'confirmedGuests.required' => 'Confirmed Guests is mandatory.',
                'confirmedGuests.min' => 'Confirmed Guests must be at least 1.',
                'tentativeGuests.min' => 'Tentative Guests must be at least 1.',
            ]);

            if ($this->privacyRequired) {
                $ladies = intval($this->privacyLadiesPercentage);
                $gents = intval($this->privacyGentsPercentage);
                if (($ladies + $gents) !== 100) {
                    $this->addError('privacyLadiesPercentage', 'Ladies and Gents percentages must total exactly 100%.');
                    $this->addError('privacyGentsPercentage', 'Ladies and Gents percentages must total exactly 100%.');
                    return;
                }
            }

            if (!$this->noFood) {
                // Package guest bounds warning check
                $package = Package::find($this->selectedPackageId);
                if ($package) {
                    if ($this->guestCount < $package->minimum_guests) {
                        session()->flash('warning', "Warning: Headcount ({$this->guestCount}) is below the minimum limit ({$package->minimum_guests}) of this package.");
                    } elseif ($package->maximum_guests && $this->guestCount > $package->maximum_guests) {
                        session()->flash('warning', "Warning: Headcount ({$this->guestCount}) exceeds the maximum limit ({$package->maximum_guests}) of this package.");
                    }
                }
            }
        }

        $this->currentStep++;
    }

    public function prevStep()
    {
        $this->currentStep--;
        if ($this->currentStep === 3) {
            $this->loadSlotsAndCheck();
        }
    }

    /**
     * Final submission: Create booking inside transaction.
     */
    public function submitBooking()
    {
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
            'bookingStatus' => 'required|in:Draft,Reserved,Confirmed',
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
        $marqueeId = $user->getActiveMarqueeId();
        $userId = $user->id;

        if (!$user->hasAccessToBranch($this->selectedBranchId, $marqueeId)) {
            $this->addError('selectedBranchId', 'You are not authorized to create bookings for this branch.');
            return;
        }

        $validHallCount = Hall::where('marquee_id', $marqueeId)
            ->where('branch_id', $this->selectedBranchId)
            ->whereIn('id', $this->selectedHallIds)
            ->count();

        if ($validHallCount !== count($this->selectedHallIds)) {
            $this->addError('selectedHallIds', 'One or more selected halls do not belong to the chosen branch.');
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

        $primaryHallId = reset($this->selectedHallIds);
        $branchId = (int) $this->selectedBranchId;

        // Perform transactional creation and final double-booking check
        try {
            $normalizedDate = $this->getNormalizedDate();

            $booking = DB::transaction(function () use ($marqueeId, $userId, $branchId, $primaryHallId, $normalizedDate) {
                $service = new AvailabilityService();
                
                // 1. Lock existing bookings to prevent race conditions & 2. Final check inside transaction
                foreach ($this->selectedHallIds as $hId) {
                    DB::table('bookings')
                        ->where('marquee_id', $marqueeId)
                        ->where('hall_id', $hId)
                        ->where('booking_date', $normalizedDate)
                        ->lockForUpdate()
                        ->get();

                    $isStillAvailable = $service->checkAvailability(
                        $hId,
                        $normalizedDate,
                        Carbon::parse($this->startTime)->format('H:i:s'),
                        Carbon::parse($this->endTime)->format('H:i:s')
                    );

                    if (!$isStillAvailable) {
                        $hallModel = Hall::find($hId);
                        $hallName = $hallModel ? $hallModel->hall_name : 'Hall';
                        throw new \Exception("Double-booking prevented: The selected hall ({$hallName}) was just booked by another operator.");
                    }
                }

                // 3. Create the Booking
                $newBooking = Booking::create([
                    'marquee_id' => $marqueeId,
                    'branch_id' => $branchId,
                    'customer_id' => $this->selectedCustomerId,
                    'event_type_id' => $this->selectedEventTypeId,
                    'hall_id' => $primaryHallId, // primary hall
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
                    'payment_status' => 'Unpaid',
                    'created_by' => $userId,
                    'deposit_status' => 'Held',
                    'no_food' => $this->noFood,
                    'privacy_required' => $this->privacyRequired,
                    'privacy_ladies_percentage' => $this->privacyRequired ? intval($this->privacyLadiesPercentage) : null,
                    'privacy_gents_percentage' => $this->privacyRequired ? intval($this->privacyGentsPercentage) : null,
                ]);

                // 3.5 Sync allocated halls
                $newBooking->halls()->sync($this->selectedHallIds);

                // 4. Save selected extra services (add-ons)
                foreach ($this->selectedAddons as $addonId => $addon) {
                    if (!empty($addon['selected'])) {
                        $price = floatval($addon['price']);
                        $qty = intval($addon['quantity']);
                        \App\Models\BookingExtraService::create([
                            'booking_id' => $newBooking->id,
                            'extra_service_id' => $addonId,
                            'service_name' => $addon['name'],
                            'unit_price' => $price,
                            'quantity' => $qty,
                            'total_price' => $price * $qty,
                        ]);
                    }
                }

                // 5. Save customized menu items
                foreach ($this->bookingMenuItems as $index => $menuItem) {
                    \App\Models\BookingMenuItem::create([
                        'booking_id' => $newBooking->id,
                        'menu_item_id' => $menuItem['id'],
                        'custom_note' => $menuItem['custom_note'] ?: null,
                        'managed_by_host' => !empty($menuItem['managed_by_host']),
                        'host_deduction_type' => ($menuItem['host_deduction_type'] ?? 'flat') === 'per_plate' ? 'per_plate' : 'flat',
                        'host_deduction_value' => !empty($menuItem['managed_by_host']) ? max(0, (float) ($menuItem['host_deduction_value'] ?? 0)) : 0.00,
                        'sort_order' => $index,
                    ]);
                }

                // 6. Create history record
                BookingHistory::create([
                    'booking_id' => $newBooking->id,
                    'user_id' => $userId,
                    'status_from' => null,
                    'status_to' => $this->bookingStatus,
                    'payment_status_from' => null,
                    'payment_status_to' => 'Unpaid',
                    'notes' => 'Booking created via Booking Wizard.',
                ]);

                // 7. Mark linked Lead as Converted if originating from CRM
                if ($this->lead_id) {
                    $lead = \App\Models\Lead::withoutGlobalScope('tenant')->find($this->lead_id);
                    if ($lead) {
                        $lead->update([
                            'status' => 'converted',
                            'converted_booking_id' => $newBooking->id,
                        ]);
                        \App\Models\LeadActivity::create([
                            'lead_id' => $lead->id,
                            'user_id' => $userId,
                            'activity_type' => 'status_change',
                            'notes' => 'Inquiry converted to official Booking #' . $newBooking->booking_number,
                        ]);
                    }
                }

                return $newBooking;
            });

            session()->flash('success', 'Booking #' . $booking->booking_number . ' has been registered successfully.');
            return redirect()->route('bookings.show', $booking->id);

        } catch (\Exception $e) {
            $this->addError('submission', $e->getMessage());
            return;
        }
    }

    public function render()
    {
        $this->recalculatePrices();
        return view('livewire.booking-wizard');
    }
}
