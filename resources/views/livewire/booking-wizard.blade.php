<div>
    <!-- Step Tracker Progress Bar -->
    <div class="card mb-3">
        <div class="card-body py-3">
            <div class="row justify-content-between align-items-center">
                <div class="col-auto">
                    <h5 class="mb-0"><span class="fas fa-magic me-2 text-primary"></span>New Booking Wizard</h5>
                </div>
                <div class="col-auto">
                    <span class="badge badge-subtle-primary fs-11 font-monospace">Step {{ $currentStep }} of 5</span>
                </div>
            </div>
            <!-- Progress Bar -->
            <div class="progress mt-3" style="height: 6px;">
                <div class="progress-bar bg-primary" role="progressbar" style="width: {{ ($currentStep - 1) * 25 }}%" aria-valuenow="{{ ($currentStep - 1) * 25 }}" aria-valuemin="0" aria-valuemax="100"></div>
            </div>
            <!-- Steps Names -->
            <div class="d-flex justify-content-between text-center mt-2 fs-11 text-600 fw-semi-bold">
                <span class="{{ $currentStep >= 1 ? 'text-primary' : '' }}">1. Customer Info</span>
                <span class="{{ $currentStep >= 2 ? 'text-primary' : '' }}">2. Event & Hall</span>
                <span class="{{ $currentStep >= 3 ? 'text-primary' : '' }}">3. Shift Slot</span>
                <span class="{{ $currentStep >= 4 ? 'text-primary' : '' }}">4. Packages & Math</span>
                <span class="{{ $currentStep >= 5 ? 'text-primary' : '' }}">5. Final Review</span>
            </div>
        </div>
    </div>

    <!-- Alert / Validation / Status Warnings -->
    @if(!empty($missingDependencies))
        <div class="alert alert-warning border-2 mb-3" role="alert">
            <div class="d-flex align-items-center">
                <div class="bg-warning me-3 icon-item"><span class="fas fa-exclamation-triangle text-white fs-8"></span></div>
                <div class="flex-grow-1">
                    <h6 class="fw-bold text-warning-900 mb-1">Booking Readiness Setup Required</h6>
                    <p class="mb-2 fs-11 text-warning-800">You must configure the following mandatory master data before completing new bookings:</p>
                    <div class="d-flex gap-2 flex-wrap">
                        @foreach($missingDependencies as $dep)
                            <a href="{{ $dep['route'] }}" class="btn btn-falcon-warning btn-xs text-nowrap">
                                <span class="fas fa-wrench me-1"></span>{{ $dep['action_label'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if($errors->has('submission'))
        <div class="alert alert-danger border-2 d-flex align-items-center mb-3" role="alert">
            <div class="bg-danger me-3 icon-item"><span class="fas fa-times-circle text-white fs-8"></span></div>
            <p class="mb-0 flex-grow-1 text-danger-800">{{ $errors->first('submission') }}</p>
        </div>
    @endif

    <!-- STEP 1: CUSTOMER SELECTION -->
    @if($currentStep === 1)
        <div class="card mb-3">
            <div class="card-header bg-light">
                <h6 class="mb-0 fw-bold"><span class="fas fa-user-circle me-2 text-primary"></span>Step 1: Select or Create Customer Profile</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label font-sans-serif fw-bold text-700">Search Existing Customer *</label>
                        <div class="position-relative">
                            <input wire:model.live.debounce.250ms="customerSearch" class="form-control" type="text" placeholder="Type first name, last name, phone, or customer code..." />
                            @if(!empty($customerSearch) && empty($selectedCustomerId))
                                <div class="position-absolute bg-white border rounded shadow w-100 z-1 mt-1 overflow-hidden">
                                    @forelse($customersList as $cust)
                                        <button wire:click="selectCustomer({{ $cust->id }})" class="btn btn-link w-100 text-start text-decoration-none text-900 py-2 px-3 hover-bg-light border-bottom border-translucent" type="button">
                                            <span class="fw-bold">{{ $cust->full_name }}</span> 
                                            <span class="badge badge-subtle-secondary ms-1">{{ $cust->customer_code }}</span> 
                                            <span class="text-secondary fs-11 float-end">{{ $cust->phone_number }}</span>
                                        </button>
                                    @empty
                                        <div class="text-center py-2 fs-11 text-muted">No active profiles found.</div>
                                    @endforelse
                                </div>
                            @endif
                        </div>
                        <p class="text-muted fs-11 mt-1 mb-0">Search will automatically list active profiles matching the details.</p>
                        @error('selectedCustomerId') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        @if($showQuickCustomerModal)
                            <button wire:click="$set('showQuickCustomerModal', false)" class="btn btn-falcon-default btn-sm w-100" type="button">
                                <span class="fas fa-times me-1"></span> Cancel New Profile
                            </button>
                        @else
                            <button wire:click="$set('showQuickCustomerModal', true)" class="btn btn-falcon-success btn-sm w-100" type="button">
                                <span class="fas fa-user-plus me-1"></span> Quick Create Customer
                            </button>
                        @endif
                    </div>
                </div>

                <!-- QUICK CUSTOMER CREATION BLOCK -->
                @if($showQuickCustomerModal)
                    <div class="card border border-success border-2 mt-4">
                        <div class="card-header bg-success-subtle py-2">
                            <h6 class="mb-0 text-success-800 fw-bold fs-11">
                                <span class="fas fa-user-plus me-2"></span>Quick Add New Customer Profile
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label fw-bold">Customer Type *</label>
                                    <div class="form-check form-check-inline">
                                        <input wire:model.live="newCustomerType" class="form-check-input" type="radio" id="new_type_ind" value="Individual">
                                        <label class="form-check-label cursor-pointer" for="new_type_ind">Individual</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input wire:model.live="newCustomerType" class="form-check-input" type="radio" id="new_type_corp" value="Corporate">
                                        <label class="form-check-label cursor-pointer" for="new_type_corp">Corporate</label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label" for="newCustomerName">Customer Name *</label>
                                    <input wire:model="newCustomerName" class="form-control form-control-sm" id="newCustomerName" type="text" placeholder="e.g. Muhammad Ajmal Khan" />
                                    @error('newCustomerName') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                    @error('newFirstName') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>

                                @if($newCustomerType === 'Corporate')
                                    <div class="col-12">
                                        <label class="form-label" for="newCompanyName">Company Name *</label>
                                        <input wire:model="newCompanyName" class="form-control form-control-sm" id="newCompanyName" type="text" placeholder="e.g. Acme Corporation" />
                                        @error('newCompanyName') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                    </div>
                                @endif

                                <div class="col-md-6">
                                    <label class="form-label" for="newPhone">Phone Number *</label>
                                    <input type="text" id="newPhone" class="form-control form-control-sm" placeholder="e.g. 0322-1234567" x-data x-init="IMask($el, { mask: '0000-0000000' })" wire:model.blur="newPhone" />
                                    @error('newPhone') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="newCNIC">CNIC Number</label>
                                    <input type="text" id="newCNIC" class="form-control form-control-sm" placeholder="e.g. 35201-1234567-1" x-data x-init="IMask($el, { mask: '00000-0000000-0' })" wire:model.blur="newCNIC" />
                                    @error('newCNIC') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="newEmail">Email Address</label>
                                    <input wire:model="newEmail" class="form-control form-control-sm" id="newEmail" type="email" placeholder="e.g. customer@example.com" />
                                    @error('newEmail') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label" for="newNTN">NTN Number</label>
                                    <input wire:model="newNTN" class="form-control form-control-sm" id="newNTN" type="text" placeholder="e.g. 1234567-8" />
                                    @error('newNTN') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-6">
                                     <label class="form-label" for="newReferralName">Referral Name</label>
                                     <input wire:model="newReferralName" class="form-control form-control-sm" id="newReferralName" type="text" placeholder="e.g. Saleem Akhter" />
                                     @error('newReferralName') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                 </div>

                                 <div class="col-md-6">
                                     <label class="form-label" for="newReferralContact">Referral Contact</label>
                                     <input type="text" id="newReferralContact" class="form-control form-control-sm" placeholder="e.g. 0322-1234567" x-data x-init="IMask($el, { mask: '0000-0000000' })" wire:model.blur="newReferralContact" />
                                     @error('newReferralContact') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                 </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="newGender">Gender</label>
                                    <select wire:model="newGender" class="form-select form-select-sm" id="newGender">
                                        <option value="">Choose...</option>
                                        <option value="Male">Male</option>
                                        <option value="Female">Female</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label" for="newCity">City *</label>
                                    <select wire:model="newCity" class="form-select form-select-sm" id="newCity">
                                        @foreach($cities as $c)
                                            <option value="{{ $c }}">{{ $c }}</option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 mt-3 text-end">
                                    <button wire:click="createCustomer" class="btn btn-success btn-sm px-4" type="button">
                                        Save & Select Customer
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <!-- SELECTED CUSTOMER DETAIL CARD -->
                @if($selectedCustomerId)
                    <div class="card border border-primary mt-4 bg-light">
                        <div class="card-body py-3">
                            <div class="d-flex align-items-center">
                                <div class="avatar avatar-xl me-3 bg-200" style="border-radius:50%;width:40px;height:40px;display:flex;align-items:center;justify-content:center;">
                                    <span class="fas fa-user text-primary"></span>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-0 text-primary">Selected: {{ \App\Models\Customer::find($selectedCustomerId)->full_name }}</h6>
                                    <p class="mb-0 fs-11 text-600">
                                        Code: <strong>{{ \App\Models\Customer::find($selectedCustomerId)->customer_code }}</strong> | 
                                        Phone: <strong>{{ \App\Models\Customer::find($selectedCustomerId)->phone_number }}</strong> | 
                                        Email: <strong>{{ \App\Models\Customer::find($selectedCustomerId)->email ?? '—' }}</strong> | 
                                        NTN: <strong>{{ \App\Models\Customer::find($selectedCustomerId)->ntn_number ?? '—' }}</strong> | 
                                        Referral: <strong>{{ \App\Models\Customer::find($selectedCustomerId)->referred_by_name ?? '—' }}</strong> | 
                                        City: <strong>{{ \App\Models\Customer::find($selectedCustomerId)->city }}</strong>
                                    </p>
                                </div>
                                <div>
                                    <button wire:click="$set('selectedCustomerId', '')" class="btn btn-link text-danger p-0" type="button" title="Clear selection">
                                        <span class="fas fa-trash-alt"></span> Clear Selection
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <!-- STEP 2: EVENT TYPE & HALL & DATE -->
    @if($currentStep === 2)
        <div class="card mb-3 text-start">
            <div class="card-header bg-light">
                <h6 class="mb-0 fw-bold"><span class="fas fa-map-marker-alt me-2 text-primary"></span>Step 2: Booking Location & Event Details</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <!-- Branch Selection -->
                    <div class="col-12">
                        <label class="form-label font-sans-serif fw-bold text-700" for="wizardBranchId">Branch / Location *</label>
                        @if($isMultiBranchUser)
                            <select wire:model.live="selectedBranchId" class="form-select @error('selectedBranchId') is-invalid @enderror" id="wizardBranchId">
                                <option value="">Choose Branch...</option>
                                @foreach($branchesList as $b)
                                    <option value="{{ $b->id }}">
                                        {{ $b->name }} @if($b->is_head_office) (Head Office) @endif — {{ $b->city }}
                                    </option>
                                @endforeach
                            </select>
                            @error('selectedBranchId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text fs-12 text-600 mt-1">
                                <span class="fas fa-info-circle me-1 text-primary"></span>Selecting a branch dynamically filters available halls and sets branch tax rate.
                            </div>
                        @else
                            <div class="p-2 border rounded bg-light d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center">
                                    <div class="avatar avatar-l me-2 bg-primary-subtle rounded-circle p-2 d-flex align-items-center justify-content-center">
                                        <span class="fas fa-building text-primary"></span>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-800 fs-12">
                                            {{ $autoSelectedBranch?->name ?? ($branchesList->first()?->name ?? 'Main Branch') }}
                                            @if($autoSelectedBranch?->is_head_office)
                                                <span class="badge badge-subtle-primary ms-1 fs-12">Head Office</span>
                                            @endif
                                        </div>
                                        <div class="fs-11 text-600">
                                            <span class="fas fa-map-marker-alt me-1"></span>{{ $autoSelectedBranch?->address ?? '' }}, {{ $autoSelectedBranch?->city ?? '' }}
                                            @if($autoSelectedBranch?->phone) | <span class="fas fa-phone me-1"></span>{{ $autoSelectedBranch?->phone }} @endif
                                        </div>
                                    </div>
                                </div>
                                <span class="badge badge-subtle-success fs-12"><span class="fas fa-lock me-1"></span>Active Branch</span>
                            </div>
                        @endif
                    </div>

                    <!-- Event Type (Searchable) -->
                    <div class="col-md-4">
                        <label class="form-label font-sans-serif fw-bold text-700">Event Type *</label>
                        <div class="position-relative" 
                             x-data="{ 
                                 open: false, 
                                 activeIndex: -1,
                                 handleKey(e) {
                                     let items = this.$refs.itemsList ? this.$refs.itemsList.querySelectorAll('[data-item-btn]') : [];
                                     let count = items.length;
                                     if (!this.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                                         this.open = true;
                                         this.activeIndex = 0;
                                         this.scrollToActive();
                                         e.preventDefault();
                                         return;
                                     }
                                     if (!this.open || count === 0) return;
                                     if (e.key === 'ArrowDown') {
                                         e.preventDefault();
                                         this.activeIndex = (this.activeIndex + 1) % count;
                                         this.scrollToActive();
                                     } else if (e.key === 'ArrowUp') {
                                         e.preventDefault();
                                         this.activeIndex = (this.activeIndex - 1 + count) % count;
                                         this.scrollToActive();
                                     } else if (e.key === 'Enter') {
                                         e.preventDefault();
                                         if (this.activeIndex >= 0 && items[this.activeIndex]) {
                                             items[this.activeIndex].click();
                                         }
                                     } else if (e.key === 'Escape') {
                                         this.open = false;
                                         this.activeIndex = -1;
                                     }
                                 },
                                 scrollToActive() {
                                     this.$nextTick(() => {
                                         if (this.$refs.itemsList) {
                                             let el = this.$refs.itemsList.querySelector(`[data-item-index='${this.activeIndex}']`);
                                             if (el) el.scrollIntoView({ block: 'nearest' });
                                         }
                                     });
                                 }
                             }" 
                             @click.outside="open = false; activeIndex = -1">
                            <input wire:model.live.debounce.250ms="eventTypeSearch" 
                                   @keydown="handleKey($event)"
                                   class="form-control" type="text" placeholder="Search event types (use arrow keys)..." 
                                   @focus="open = true" @click="open = true" />
                            <div x-show="open" x-ref="itemsList" class="position-absolute bg-white border rounded shadow w-100 z-3 mt-1 overflow-hidden" style="max-height: 220px; overflow-y: auto; display: none;">
                                @forelse($filteredEventTypes as $idx => $ev)
                                    <button data-item-btn data-item-index="{{ $idx }}"
                                            @mouseenter="activeIndex = {{ $idx }}"
                                            :class="activeIndex === {{ $idx }} ? 'bg-primary text-white' : 'hover-bg-light text-900'"
                                            wire:click="selectEventType({{ $ev['id'] }}, '{{ addslashes($ev['event_type_name']) }}'); open = false; activeIndex = -1;" 
                                            class="btn btn-link w-100 text-start text-decoration-none py-2 px-3 border-bottom border-translucent" type="button">
                                        <span class="fw-bold">{{ $ev['event_type_name'] }}</span>
                                    </button>
                                @empty
                                    <div class="text-center py-2 fs-11 text-muted">No matching event types.</div>
                                @endforelse
                            </div>
                        </div>
                        @if($selectedEventTypeId)
                            <div class="mt-2">
                                <span class="badge badge-subtle-success fs-11">
                                    Selected: {{ \App\Models\EventType::find($selectedEventTypeId)->event_type_name ?? '' }}
                                    <span wire:click="$set('selectedEventTypeId', ''); $set('eventTypeSearch', '')" class="fas fa-times ms-2 cursor-pointer text-danger" title="Clear selection"></span>
                                </span>
                            </div>
                        @endif
                        @error('selectedEventTypeId') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                    </div>

                    <!-- Select Multiple Halls (Searchable) -->
                    <div class="col-md-4">
                        <label class="form-label font-sans-serif fw-bold text-700">Select Hall(s) *</label>
                        @if(empty($selectedBranchId))
                            <div class="alert alert-subtle-warning fs-12 py-2 mb-0" role="alert">
                                <span class="fas fa-exclamation-triangle me-1"></span>Select a branch above first.
                            </div>
                        @elseif($hallsList->isEmpty())
                            <div class="alert alert-subtle-info fs-12 py-2 mb-0" role="alert">
                                <span class="fas fa-info-circle me-1"></span>No active halls for this branch.
                            </div>
                        @else
                            <div class="position-relative" 
                                 x-data="{ 
                                     open: false, 
                                     activeIndex: -1,
                                     handleKey(e) {
                                         let items = this.$refs.itemsList ? this.$refs.itemsList.querySelectorAll('[data-item-btn]') : [];
                                         let count = items.length;
                                         if (!this.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                                             this.open = true;
                                             this.activeIndex = 0;
                                             this.scrollToActive();
                                             e.preventDefault();
                                             return;
                                         }
                                         if (!this.open || count === 0) return;
                                         if (e.key === 'ArrowDown') {
                                             e.preventDefault();
                                             this.activeIndex = (this.activeIndex + 1) % count;
                                             this.scrollToActive();
                                         } else if (e.key === 'ArrowUp') {
                                             e.preventDefault();
                                             this.activeIndex = (this.activeIndex - 1 + count) % count;
                                             this.scrollToActive();
                                         } else if (e.key === 'Enter') {
                                             e.preventDefault();
                                             if (this.activeIndex >= 0 && items[this.activeIndex]) {
                                                 items[this.activeIndex].click();
                                             }
                                         } else if (e.key === 'Escape') {
                                             this.open = false;
                                             this.activeIndex = -1;
                                         }
                                     },
                                     scrollToActive() {
                                         this.$nextTick(() => {
                                             if (this.$refs.itemsList) {
                                                 let el = this.$refs.itemsList.querySelector(`[data-item-index='${this.activeIndex}']`);
                                                 if (el) el.scrollIntoView({ block: 'nearest' });
                                             }
                                         });
                                     }
                                 }" 
                                 @click.outside="open = false; activeIndex = -1">
                                <input wire:model.live.debounce.250ms="hallSearch" 
                                       @keydown="handleKey($event)"
                                       class="form-control" type="text" placeholder="Search and select halls (use arrow keys)..." 
                                       @focus="open = true" @click="open = true" />
                                <div x-show="open" x-ref="itemsList" class="position-absolute bg-white border rounded shadow w-100 z-3 mt-1 overflow-hidden" style="max-height: 200px; overflow-y: auto; display: none;">
                                    @forelse($filteredHalls as $idx => $hall)
                                        <button data-item-btn data-item-index="{{ $idx }}"
                                                @mouseenter="activeIndex = {{ $idx }}"
                                                :class="activeIndex === {{ $idx }} ? 'bg-primary text-white' : 'hover-bg-light text-900'"
                                                wire:click="toggleHall({{ $hall['id'] }})" 
                                                class="btn btn-link w-100 text-start text-decoration-none py-2 px-3 border-bottom border-translucent" type="button">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <span class="fw-bold">{{ $hall['hall_name'] }}</span>
                                                    <span class="badge badge-subtle-secondary ms-1 fs-12">(Cap: {{ $hall['capacity'] }})</span>
                                                </div>
                                                @if(in_array((string)$hall['id'], $selectedHallIds))
                                                    <span class="fas fa-check text-success"></span>
                                                @endif
                                            </div>
                                        </button>
                                    @empty
                                        <div class="text-center py-2 fs-11 text-muted">No matching halls.</div>
                                    @endforelse
                                </div>
                            </div>
                            <div class="mt-2 d-flex flex-wrap gap-2">
                                @forelse($selectedHallIds as $hId)
                                    @php $hModel = \App\Models\Hall::find($hId); @endphp
                                    @if($hModel)
                                        <span class="badge badge-subtle-primary fs-11 p-2">
                                            {{ $hModel->hall_name }} (Cap: {{ $hModel->capacity }})
                                            <span wire:click="toggleHall({{ $hId }})" class="fas fa-times ms-2 cursor-pointer text-danger" title="Remove Hall"></span>
                                        </span>
                                    @endif
                                @empty
                                    <span class="text-muted fs-11">No halls selected yet.</span>
                                @endforelse
                            </div>
                        @endif
                        @error('selectedHallIds') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                    </div>

                    <!-- Date -->
                    <div class="col-md-4">
                        <label class="form-label font-sans-serif fw-bold text-700" for="selectedDate">Event Date (DD-MM-YYYY) <span class="text-danger">*</span></label>
                        <div wire:ignore x-data x-init="
                            flatpickr($refs.datePicker, {
                                dateFormat: 'd-m-Y',
                                allowInput: true,
                                defaultDate: '{{ $selectedDate }}',
                                onChange: function(selectedDates, dateStr) {
                                    $wire.set('selectedDate', dateStr);
                                }
                            });
                        ">
                            <input x-ref="datePicker" wire:model="selectedDate" class="form-control font-monospace @error('selectedDate') is-invalid @enderror" type="text" id="selectedDate" placeholder="DD-MM-YYYY" />
                        </div>
                        @error('selectedDate') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- STEP 3: SLOT & AVAILABILITY CHECK -->
    @if($currentStep === 3)
        <div class="row g-3">
            <!-- Left Input Panel -->
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-header bg-light">
                        <h6 class="mb-0 fw-bold"><span class="fas fa-clock me-2 text-primary"></span>Step 3: Scheduling & Shifts</h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label font-sans-serif fw-bold text-700">Checking Method</label>
                                <div class="d-flex gap-3">
                                    <div class="form-check">
                                        <input wire:model.live="checkType" class="form-check-input" type="radio" name="checkType" id="check_slot" value="slot">
                                        <label class="form-check-label cursor-pointer text-800" for="check_slot">Predefined Shift Slot</label>
                                    </div>
                                    <div class="form-check">
                                        <input wire:model.live="checkType" class="form-check-input" type="radio" name="checkType" id="check_custom" value="custom">
                                        <label class="form-check-label cursor-pointer text-800" for="check_custom">Custom Time Range</label>
                                    </div>
                                </div>
                            </div>

                            @if($checkType === 'slot')
                                <div class="col-12">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="selectedSlotId">Predefined Shift Slot *</label>
                                    <select wire:model.live="selectedSlotId" class="form-select" id="selectedSlotId">
                                        <option value="">Choose a slot...</option>
                                        @foreach($availableSlotsList as $sl)
                                            <option value="{{ $sl['id'] }}" {{ !$sl['is_available'] ? 'disabled' : '' }}>
                                                {{ $sl['name'] }} ({{ $sl['start'] }} - {{ $sl['end'] }}) {{ !$sl['is_available'] ? '[BOOKED]' : '[FREE]' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @else
                                <div class="col-6">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="customStart">Start Time *</label>
                                    <input wire:model.live="customStart" class="form-control font-monospace" type="time" id="customStart" />
                                </div>
                                <div class="col-6">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="customEnd">End Time *</label>
                                    <input wire:model.live="customEnd" class="form-control font-monospace" type="time" id="customEnd" />
                                </div>
                            @endif
                        </div>

                        <!-- Results Alert Panel -->
                        @if($availabilityChecked)
                            <div class="border-top pt-3 mt-4">
                                @if($isAvailable)
                                    <div class="alert alert-success border-2 d-flex align-items-center mb-0" role="alert">
                                        <div class="bg-success me-3 icon-item">
                                            <span class="fas fa-check-circle text-white fs-8"></span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="alert-heading text-success mb-0 fw-bold">HALL AVAILABLE</h6>
                                            <span class="fs-11 text-success-800">Selected timings are open. You can safely proceed.</span>
                                        </div>
                                    </div>
                                @else
                                    <div class="alert alert-danger border-2 d-flex align-items-center mb-3" role="alert">
                                        <div class="bg-danger me-3 icon-item">
                                            <span class="fas fa-times-circle text-white fs-8"></span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="alert-heading text-danger mb-0 fw-bold">NOT AVAILABLE</h6>
                                            <span class="fs-11 text-danger-800">A conflicting booking blocks this time window.</span>
                                        </div>
                                    </div>

                                    @if($conflictDetails)
                                        <div class="card border border-2 border-danger shadow-sm mt-2">
                                            <div class="card-header bg-danger-subtle py-1">
                                                <span class="text-danger-800 fw-bold fs-11"><span class="fas fa-exclamation-triangle me-1"></span>Conflict Details</span>
                                            </div>
                                            <div class="card-body py-2 px-3 fs-11">
                                                <div>Booking Code: <strong>{{ $conflictDetails->booking_number }}</strong></div>
                                                <div>Status: <span class="badge badge-subtle-danger rounded-pill">{{ $conflictDetails->booking_status }}</span></div>
                                                <div>Conflicting Hall: <strong>{{ $conflictDetails->hall->hall_name ?? 'N/A' }}</strong></div>
                                                <div>Conflict Bounds: <span class="font-monospace fw-bold">{{ $conflictDetails->start_time->format('h:i A') }} → {{ $conflictDetails->end_time->format('h:i A') }}</span></div>
                                            </div>
                                        </div>
                                    @endif
                                @endif
                            </div>
                        @endif
                        
                        @error('availability') <div class="text-danger fs-11 mt-2">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>

            <!-- Right Timeline List -->
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-header bg-light">
                        <h6 class="mb-0 fw-bold"><span class="fas fa-calendar-check me-2 text-primary"></span>Predefined Shift Availability timeline</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-striped fs-11 mb-0 align-middle">
                                <thead class="bg-200">
                                    <tr>
                                        <th class="px-3">Shift Name</th>
                                        <th>Schedule Times</th>
                                        <th class="text-center" style="width: 100px;">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($availableSlotsList as $sl)
                                        <tr>
                                            <td class="px-3 fw-semi-bold text-900">{{ $sl['name'] }}</td>
                                            <td class="font-monospace text-secondary">{{ $sl['start'] }} - {{ $sl['end'] }}</td>
                                            <td class="text-center">
                                                <span class="badge badge-subtle-{{ $sl['is_available'] ? 'success' : 'danger' }} rounded-pill">
                                                    {{ $sl['is_available'] ? 'Available' : 'Booked' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted">No predefined shifts setup for this Hall.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- STEP 4: PACKAGE AND PRICING MATH -->
    @if($currentStep === 4)
        <div class="row g-3">
            <!-- Left Inputs Panel -->
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header bg-light">
                        <h6 class="mb-0 fw-bold"><span class="fas fa-utensils me-2 text-primary"></span>Step 4: Package Pricing & Billing</h6>
                    </div>
                    <div class="card-body">
                        @if(session('warning'))
                            <div class="alert alert-warning border-2 d-flex align-items-center mb-3" role="alert">
                                <div class="bg-warning me-2 icon-item"><span class="fas fa-exclamation-triangle text-white fs-11"></span></div>
                                <span class="mb-0 flex-grow-1 text-warning-800 fs-11 fw-semi-bold">{{ session('warning') }}</span>
                            </div>
                        @endif

                        <div class="row g-3">
                            <!-- Sitting Plan Switch -->
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="wizard_noFood" wire:model.live="noFood" />
                                    <label class="form-check-label fw-bold cursor-pointer" for="wizard_noFood">Sitting Plan Only (No Food Catering)</label>
                                </div>
                            </div>

                            <!-- Package Select -->
                            @if(!$noFood)
                                <div class="col-md-12">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="selectedPackageId">Select Package *</label>
                                    <select wire:model.live="selectedPackageId" class="form-select @error('selectedPackageId') is-invalid @enderror" id="selectedPackageId">
                                        <option value="">Choose Package...</option>
                                        @foreach($packagesList as $pkg)
                                            <option value="{{ $pkg->id }}">{{ $pkg->package_name }} (Rs. {{ number_format($pkg->per_plate_price) }}/plate)</option>
                                        @endforeach
                                    </select>
                                    @error('selectedPackageId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif

                            <!-- Headcount Section (Tentative & Confirmed) -->
                            <div class="col-md-3">
                                <label class="form-label font-sans-serif fw-bold text-700" for="confirmedGuests">Confirmed Guests *</label>
                                <input wire:model.live.debounce.350ms="confirmedGuests" class="form-control @error('confirmedGuests') is-invalid @enderror" type="number" id="confirmedGuests" min="1" placeholder="Confirmed count" />
                                @error('confirmedGuests') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-3">
                                <label class="form-label font-sans-serif fw-bold text-700" for="tentativeGuests">Tentative Guests</label>
                                <input wire:model.live.debounce.350ms="tentativeGuests" class="form-control @error('tentativeGuests') is-invalid @enderror" type="number" id="tentativeGuests" min="1" placeholder="Optional estimate" />
                                @error('tentativeGuests') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-md-6 d-flex align-items-center">
                                <div class="p-2 bg-light rounded border w-100 mt-3 mt-md-0">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="fs-11 text-muted fw-bold">EFFECTIVE HEADCOUNT:</span>
                                        <span class="font-monospace fw-bold text-primary fs-9">{{ number_format($guestCount) }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-1">
                                        <span class="fs-11 text-muted">Status:</span>
                                        @if($guestStatus === 'Confirmed')
                                            <span class="badge bg-success-subtle text-success fs-12">Confirmed</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning fs-12">Tentative</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Per Plate Price -->
                            @if(!$noFood)
                                <div class="col-md-6">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="perPlatePrice">Per Head Rate *</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">Rs.</span>
                                        <input wire:model.live.debounce.350ms="perPlatePrice" class="form-control" type="number" id="perPlatePrice" step="0.01" />
                                    </div>
                                    @error('perPlatePrice') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>
                            @endif

                            <!-- Hall Rent Charges -->
                            <div class="col-md-6">
                                <label class="form-label font-sans-serif fw-bold text-700" for="hallCharges">Hall Rent Charges</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rs.</span>
                                    <input wire:model.live.debounce.350ms="hallCharges" class="form-control" type="number" id="hallCharges" step="0.01" />
                                </div>
                                @error('hallCharges') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>

                            <!-- Extra Charges -->
                            <div class="col-md-6">
                                <label class="form-label font-sans-serif fw-bold text-700" for="extraCharges">Extra / Setup Charges (Sum of Add-ons)</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rs.</span>
                                    <input wire:model.live="extraCharges" class="form-control" type="number" id="extraCharges" step="0.01" disabled />
                                </div>
                                <span class="text-muted fs-11">Summed automatically from selected services.</span>
                            </div>

                            <!-- Security Deposit -->
                            <div class="col-md-6">
                                <label class="form-label font-sans-serif fw-bold text-700" for="securityDeposit">Refundable Security Deposit</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rs.</span>
                                    <input wire:model.live.debounce.350ms="securityDeposit" class="form-control" type="number" id="securityDeposit" step="0.01" />
                                </div>
                                <span class="text-muted fs-11">Tracked separately, not counted as event revenue.</span>
                                @error('securityDeposit') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>

                            <!-- Discount -->
                            <div class="col-md-6">
                                <label class="form-label font-sans-serif fw-bold text-700" for="discountAmount">Discount Amount</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Rs.</span>
                                    <input wire:model.live.debounce.350ms="discountAmount" class="form-control" type="number" id="discountAmount" step="0.01" />
                                </div>
                                @error('discountAmount') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>

                            <!-- Tax Rate -->
                            <div class="col-md-6">
                                <label class="form-label font-sans-serif fw-bold text-700" for="taxRate">Tax Rate (%)</label>
                                <div class="input-group input-group-sm">
                                    <input wire:model.live.debounce.350ms="taxRate" class="form-control" type="number" id="taxRate" step="0.01" />
                                    <span class="input-group-text">%</span>
                                </div>
                                @error('taxRate') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>

                            <!-- Privacy / Partition -->
                            <div class="col-12 mt-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="wizard_privacyRequired" wire:model.live="privacyRequired" />
                                    <label class="form-check-label fw-bold cursor-pointer" for="wizard_privacyRequired">Privacy / Partition Required?</label>
                                </div>
                            </div>

                            @if($privacyRequired)
                                <div class="col-md-6">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="privacyLadiesPercentage">Ladies Percentage (%) *</label>
                                    <div class="input-group input-group-sm">
                                        <input wire:model.live.debounce.350ms="privacyLadiesPercentage" class="form-control @error('privacyLadiesPercentage') is-invalid @enderror" type="number" id="privacyLadiesPercentage" min="0" max="100" />
                                        <span class="input-group-text">%</span>
                                    </div>
                                    @error('privacyLadiesPercentage') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label font-sans-serif fw-bold text-700" for="privacyGentsPercentage">Gents Percentage (%) *</label>
                                    <div class="input-group input-group-sm">
                                        <input wire:model.live.debounce.350ms="privacyGentsPercentage" class="form-control @error('privacyGentsPercentage') is-invalid @enderror" type="number" id="privacyGentsPercentage" min="0" max="100" />
                                        <span class="input-group-text">%</span>
                                    </div>
                                    @error('privacyGentsPercentage') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>
                            @endif

                            <!-- Add-ons / Services Section -->
                            <div class="col-12 mt-4">
                                <h6 class="border-bottom pb-2 mb-2 text-primary fw-bold fs-9">
                                    <span class="fas fa-cubes me-2"></span>Select Extra Add-ons & Services
                                </h6>
                                <div class="table-responsive">
                                    <table class="table table-sm table-striped border fs-11 mb-0">
                                        <thead>
                                            <tr class="bg-light">
                                                <th class="text-center" style="width: 50px;">Select</th>
                                                <th>Service Name</th>
                                                <th style="width: 150px;">Price (PKR)</th>
                                                <th style="width: 100px;">Qty</th>
                                                <th style="width: 120px;" class="text-end">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($addonsList as $addon)
                                                <tr>
                                                    <td class="align-middle text-center">
                                                        <input class="form-check-input" type="checkbox" wire:model.live="selectedAddons.{{ $addon->id }}.selected" />
                                                    </td>
                                                    <td class="align-middle fw-semi-bold">{{ $addon->service_name }}</td>
                                                    <td class="align-middle">
                                                        <input class="form-control form-control-sm text-end" type="number" step="0.01" wire:model.live="selectedAddons.{{ $addon->id }}.price" {{ empty($selectedAddons[$addon->id]['selected']) ? 'disabled' : '' }} />
                                                    </td>
                                                    <td class="align-middle">
                                                        <input class="form-control form-control-sm text-center" type="number" min="1" wire:model.live="selectedAddons.{{ $addon->id }}.quantity" {{ empty($selectedAddons[$addon->id]['selected']) ? 'disabled' : '' }} />
                                                    </td>
                                                    <td class="align-middle text-end font-monospace fw-bold text-700">
                                                        Rs. {{ number_format(floatval($selectedAddons[$addon->id]['price'] ?? 0) * intval($selectedAddons[$addon->id]['quantity'] ?? 1), 2) }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Menu Customization Section -->
                            <div class="col-12 mt-4">
                                <h6 class="border-bottom pb-2 mb-2 text-primary fw-bold fs-9">
                                    <span class="fas fa-utensils me-2"></span>Customize Event Menu Items
                                </h6>
                                
                                <div class="card bg-light border p-3">
                                    <div class="row g-2 align-items-center mb-3">
                                        <div class="col-12">
                                            <div class="position-relative" 
                                                 x-data="{ 
                                                     open: false, 
                                                     activeIndex: -1,
                                                     handleKey(e) {
                                                         let items = this.$refs.itemsList ? this.$refs.itemsList.querySelectorAll('[data-item-btn]') : [];
                                                         let count = items.length;
                                                         if (!this.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                                                             this.open = true;
                                                             this.activeIndex = 0;
                                                             this.scrollToActive();
                                                             e.preventDefault();
                                                             return;
                                                         }
                                                         if (!this.open || count === 0) return;
                                                         if (e.key === 'ArrowDown') {
                                                             e.preventDefault();
                                                             this.activeIndex = (this.activeIndex + 1) % count;
                                                             this.scrollToActive();
                                                         } else if (e.key === 'ArrowUp') {
                                                             e.preventDefault();
                                                             this.activeIndex = (this.activeIndex - 1 + count) % count;
                                                             this.scrollToActive();
                                                         } else if (e.key === 'Enter') {
                                                             e.preventDefault();
                                                             if (this.activeIndex >= 0 && items[this.activeIndex]) {
                                                                 items[this.activeIndex].click();
                                                             }
                                                         } else if (e.key === 'Escape') {
                                                             this.open = false;
                                                             this.activeIndex = -1;
                                                         }
                                                     },
                                                     scrollToActive() {
                                                         this.$nextTick(() => {
                                                             if (this.$refs.itemsList) {
                                                                 let el = this.$refs.itemsList.querySelector(`[data-item-index='${this.activeIndex}']`);
                                                                 if (el) el.scrollIntoView({ block: 'nearest' });
                                                             }
                                                         });
                                                     }
                                                 }" 
                                                 @click.outside="open = false; activeIndex = -1">
                                                <input wire:model.live.debounce.250ms="menuItemSearch" 
                                                       @keydown="handleKey($event)"
                                                       class="form-control form-control-sm" type="text" placeholder="Search and add a dish (use arrow keys)..." 
                                                       @focus="open = true" @click="open = true" />
                                                <div x-show="open" x-ref="itemsList" class="position-absolute bg-white border rounded shadow w-100 z-3 mt-1 overflow-hidden" style="max-height: 200px; overflow-y: auto; display: none;">
                                                    @forelse($menuItemsAutocomplete as $idx => $mi)
                                                        <button data-item-btn data-item-index="{{ $idx }}"
                                                                @mouseenter="activeIndex = {{ $idx }}"
                                                                :class="activeIndex === {{ $idx }} ? 'bg-primary text-white' : 'hover-bg-light text-900'"
                                                                wire:click="selectMenuItem({{ $mi->id }}); open = false; activeIndex = -1;" 
                                                                class="btn btn-link w-100 text-start text-decoration-none py-1.5 px-3 border-bottom border-translucent" type="button">
                                                            <span class="fw-bold">{{ $mi->item_name }}</span>
                                                            @if($mi->urdu_name)
                                                                <span class="fs-11 ms-1 opacity-75">({{ $mi->urdu_name }})</span>
                                                            @endif
                                                            <span class="badge badge-subtle-secondary ms-1 fs-12">{{ $mi->category->category_name ?? 'N/A' }}</span>
                                                        </button>
                                                    @empty
                                                        <div class="text-center py-2 fs-11 text-muted">No matching dishes.</div>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    @if(count($bookingMenuItems) > 0)
                                        <div class="table-responsive">
                                            <table class="table table-sm bg-white border fs-11 mb-0">
                                                <thead>
                                                    <tr class="bg-200">
                                                        <th style="width: 32px;" class="text-center px-1" title="Drag to reorder"><span class="fas fa-arrows-alt-v text-muted fs-11"></span></th>
                                                        <th>Dish Name</th>
                                                        <th>Custom Instructions (e.g. extra spicy, double serving)</th>
                                                        <th class="text-center" style="width: 150px;">Managed by Host</th>
                                                        <th class="text-center" style="width: 140px;">Action</th>
                                                    </tr>
                                                </thead>
                                                <tbody x-data x-init="
                                                    if (typeof Sortable !== 'undefined') {
                                                        Sortable.create($el, {
                                                            handle: '.drag-handle',
                                                            animation: 150,
                                                            ghostClass: 'table-primary',
                                                            onEnd: function(evt) {
                                                                if (evt.oldIndex !== evt.newIndex) {
                                                                    $wire.reorderMenuItems(evt.oldIndex, evt.newIndex);
                                                                }
                                                            }
                                                        });
                                                    }
                                                ">
                                                    @foreach($bookingMenuItems as $idx => $item)
                                                        <tr wire:key="wizard-menu-item-{{ $item['id'] ?? $idx }}-{{ $idx }}">
                                                            <td class="align-middle text-center px-1">
                                                                <span class="fas fa-grip-vertical text-400 drag-handle" style="cursor: grab;" title="Hold and move with mouse to reorder"></span>
                                                            </td>
                                                            <td class="align-middle fw-bold text-700">
                                                                {{ $item['item_name'] }}
                                                                @if(!empty($item['urdu_name']))
                                                                    <span class="text-muted fs-11 d-block">{{ $item['urdu_name'] }}</span>
                                                                @endif
                                                            </td>
                                                            <td>
                                                                <input type="text" class="form-control form-control-sm" placeholder="No instructions" wire:model="bookingMenuItems.{{ $idx }}.custom_note" />
                                                            </td>
                                                            @include('livewire.partials.host-managed-dish-cell', ['idx' => $idx, 'item' => $item, 'noFood' => $noFood, 'idPrefix' => 'wizard'])
                                                            <td class="align-middle text-center">
                                                                <div class="d-flex justify-content-center align-items-center gap-2">
                                                                    <button type="button" class="btn btn-sm btn-link text-primary p-0" wire:click="openReplaceDishModal({{ $idx }})" title="Replace / Swap this dish">
                                                                        <span class="fas fa-exchange-alt fs-11"></span>
                                                                    </button>
                                                                    <button type="button" class="btn btn-sm btn-link text-secondary p-0" wire:click="moveMenuItemUp({{ $idx }})" {{ $idx === 0 ? 'disabled' : '' }} title="Move Up">
                                                                        <span class="fas fa-arrow-up fs-11"></span>
                                                                    </button>
                                                                    <button type="button" class="btn btn-sm btn-link text-secondary p-0" wire:click="moveMenuItemDown({{ $idx }})" {{ $idx === count($bookingMenuItems) - 1 ? 'disabled' : '' }} title="Move Down">
                                                                        <span class="fas fa-arrow-down fs-11"></span>
                                                                    </button>
                                                                    <button type="button" class="btn btn-sm btn-link text-danger p-0" wire:click="removeMenuItem({{ $idx }})" title="Remove">
                                                                        <span class="fas fa-trash-alt fs-11"></span>
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @else
                                        <div class="text-center text-muted py-3">
                                            <span class="fas fa-info-circle me-1"></span>No dishes currently selected. Add custom dishes or choose a package.
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Pricing Panel -->
            <div class="col-lg-5">
                <div class="card border border-primary h-100">
                    <div class="card-header bg-primary py-2 text-white">
                        <h6 class="mb-0 text-white"><span class="fas fa-file-invoice-dollar me-2"></span>Invoice Summary Preview</h6>
                    </div>
                    <div class="card-body">
                        @if(!$noFood)
                            <div class="d-flex justify-content-between mb-2">
                                <span class="text-600">Base Package Amount:</span>
                                <span class="font-monospace">Rs. {{ number_format($packageAmount, 2) }}</span>
                            </div>
                        @else
                            <div class="d-flex justify-content-between mb-2 text-secondary fw-bold">
                                <span>Catering Plan:</span>
                                <span>Sitting Plan Only (No Food)</span>
                            </div>
                        @endif
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-600">Hall rent:</span>
                            <span class="font-monospace">Rs. {{ number_format($hallCharges, 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-600">Extra service fees:</span>
                            <span class="font-monospace">Rs. {{ number_format($extraCharges, 2) }}</span>
                        </div>
                        @if($hostDeductionAmount > 0)
                            <div class="d-flex justify-content-between text-warning-emphasis mb-2">
                                <span>Less: By-Host Items (Before Tax):</span>
                                <span class="font-monospace">- Rs. {{ number_format($hostDeductionAmount, 2) }}</span>
                            </div>
                        @endif
                        <div class="d-flex justify-content-between text-danger mb-3 border-bottom pb-2">
                            <span>Discount Allowed:</span>
                            <span class="font-monospace">- Rs. {{ number_format($discountAmount, 2) }}</span>
                        </div>
                        
                        <div class="d-flex justify-content-between fw-bold mb-2">
                            <span>Subtotal (Before Tax):</span>
                            <span class="font-monospace">Rs. {{ number_format($subtotal, 2) }}</span>
                        </div>
                        
                        <div class="d-flex justify-content-between text-secondary mb-2 border-bottom pb-2">
                            <span>Tax ({{ $taxRate }}%):</span>
                            <span class="font-monospace">Rs. {{ number_format($taxAmount, 2) }}</span>
                        </div>

                        <div class="d-flex justify-content-between text-info mb-3 border-bottom pb-2">
                            <span>Refundable Deposit:</span>
                            <span class="font-monospace">Rs. {{ number_format($securityDeposit, 2) }}</span>
                        </div>

                        <div class="d-flex justify-content-between fw-black fs-8 text-primary mt-4">
                            <span>Grand Total:</span>
                            <span class="font-monospace">Rs. {{ number_format($grandTotal, 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- STEP 5: FINAL REVIEW -->
    @if($currentStep === 5)
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header bg-light">
                        <h6 class="mb-0 fw-bold"><span class="fas fa-clipboard-check me-2 text-primary"></span>Step 5: Review & Instructions</h6>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <!-- Special Instructions -->
                            <div class="col-12">
                                <label class="form-label font-sans-serif fw-bold text-700" for="specialInstructions">Special Instructions / Notes</label>
                                <textarea wire:model="specialInstructions" class="form-control" id="specialInstructions" rows="4" placeholder="Enter custom setup details, stage configurations, menu exceptions, etc."></textarea>
                                @error('specialInstructions') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                            </div>

                            <!-- Booking Status Selection -->
                            <div class="col-md-6">
                                <label class="form-label font-sans-serif fw-bold text-700" for="bookingStatus">Initial Booking Status *</label>
                                <select wire:model="bookingStatus" class="form-select form-select-sm" id="bookingStatus">
                                    <option value="Draft">Draft (No lock)</option>
                                    <option value="Reserved">Reserved (Blocks slot)</option>
                                    <option value="Confirmed">Confirmed (Blocks slot)</option>
                                </select>
                                <p class="text-muted fs-11 mt-1 mb-0">Select 'Reserved' to hold slot availability temporarily, or 'Confirmed' for fully authorized events.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Booking Overview Summary Column -->
            <div class="col-lg-4">
                <div class="card h-100">
                    <div class="card-header bg-light">
                        <h6 class="mb-0 fw-bold"><span class="fas fa-list-alt me-2 text-primary"></span>Summary Details</h6>
                    </div>
                    <div class="card-body fs-11">
                        @php $customer = \App\Models\Customer::find($selectedCustomerId); @endphp
                        @if($customer)
                            <div class="mb-2"><strong>Customer:</strong> {{ $customer->full_name }}</div>
                            <div class="mb-2"><strong>Phone:</strong> {{ $customer->phone_number }}</div>
                            <div class="mb-2"><strong>Email:</strong> {{ $customer->email ?? '—' }}</div>
                            <div class="mb-2"><strong>CNIC:</strong> {{ $customer->cnic_national_id ?? '—' }}</div>
                            <div class="mb-2"><strong>NTN:</strong> {{ $customer->ntn_number ?? '—' }}</div>
                            <div class="mb-2"><strong>Referral Name:</strong> {{ $customer->referred_by_name ?? '—' }}</div>
                        @endif
                        <div class="mb-2"><strong>Hall(s):</strong> 
                            @foreach($selectedHallIds as $hId)
                                @php $hModel = \App\Models\Hall::find($hId); @endphp
                                @if($hModel)
                                    <span class="badge badge-subtle-primary me-1">{{ $hModel->hall_name }}</span>
                                @endif
                            @endforeach
                        </div>
                        <div class="mb-2"><strong>Date:</strong> {{ \Carbon\Carbon::parse($selectedDate)->format('d-m-Y') }}</div>
                        <div class="mb-2"><strong>Timings:</strong> {{ \Carbon\Carbon::parse($startTime)->format('h:i A') }} - {{ \Carbon\Carbon::parse($endTime)->format('h:i A') }}</div>
                        
                        @if(!$noFood)
                            <div class="mb-2"><strong>Package:</strong> {{ \App\Models\Package::find($selectedPackageId)->package_name ?? 'Custom Package' }}</div>
                            <div class="mb-2"><strong>Guests:</strong> {{ $guestCount }}</div>
                            <div class="mb-2">
                                <strong>Menu Selection:</strong>
                                <ul class="ps-3 mb-0">
                                    @foreach($bookingMenuItems as $menuItem)
                                        <li>
                                            {{ $menuItem['item_name'] }}
                                            @if(!empty($menuItem['custom_note']))
                                                <small class="text-muted">({{ $menuItem['custom_note'] }})</small>
                                            @endif
                                            @if(!empty($menuItem['managed_by_host']))
                                                <span class="badge badge-subtle-warning fs-11 ms-1">Host Managed</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @else
                            <div class="mb-2"><strong>Food Catering:</strong> <span class="badge badge-subtle-secondary">Sitting Plan Only (No Food)</span></div>
                        @endif
                        
                        <hr />
                        
                        <div class="d-flex justify-content-between mb-1">
                            <span>Subtotal:</span>
                            <strong>Rs. {{ number_format($subtotal, 2) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span>Tax:</span>
                            <strong>Rs. {{ number_format($taxAmount, 2) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span>Refundable Deposit:</span>
                            <strong>Rs. {{ number_format($securityDeposit, 2) }}</strong>
                        </div>
                        <div class="d-flex justify-content-between fs-10 fw-bold border-top pt-2 text-primary mt-2">
                            <span>Grand Total:</span>
                            <span>Rs. {{ number_format($grandTotal, 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Navigation Buttons -->
    <div class="card mt-3">
        <div class="card-body d-flex justify-content-between align-items-center py-2">
            <div>
                @if($currentStep > 1)
                    <button wire:click="prevStep" class="btn btn-falcon-default btn-sm" type="button">
                        <span class="fas fa-chevron-left me-1"></span> Previous
                    </button>
                @endif
            </div>
            <div>
                @if($currentStep < 5)
                    <button wire:click="nextStep" class="btn btn-primary btn-sm px-4" type="button">
                        Next <span class="fas fa-chevron-right ms-1"></span>
                    </button>
                @else
                    <button wire:click="submitBooking" class="btn btn-success btn-sm px-4" type="button">
                        <span wire:loading class="spinner-border spinner-border-sm me-1" role="status"></span>
                        Register & Save Booking <span class="fas fa-check-circle ms-1"></span>
                    </button>
                @endif
            </div>
        </div>
    </div>

    <!-- Replace / Add Dish Modal -->
    @if($replacingDishIndex !== null && isset($bookingMenuItems[$replacingDishIndex]))
        <div class="modal fade show d-block" tabindex="-1" style="background: rgba(0, 0, 0, 0.55); z-index: 1060; overflow-y: auto;" role="dialog" wire:keydown.escape="closeReplaceDishModal">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <div class="modal-content border-0 shadow-lg">
                    <div class="modal-header bg-primary text-white py-2.5">
                        <h6 class="modal-title mb-0 text-white fw-bold">
                            <span class="fas fa-exchange-alt me-2"></span>Replace Dish: <span class="badge bg-white text-primary fs-12 ms-1">{{ $bookingMenuItems[$replacingDishIndex]['item_name'] }}</span>
                        </h6>
                        <button type="button" class="btn-close btn-close-white" wire:click="closeReplaceDishModal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="row g-3">
                            <!-- Left Column: Search & Select from Existing Dishes -->
                            <div class="col-md-7 border-end-md">
                                <label class="form-label fw-bold text-700 fs-12 mb-1">
                                    <span class="fas fa-search me-1 text-primary"></span>Select from Existing Menu Items
                                </label>
                                <input type="text" 
                                       class="form-control form-control-sm mb-2" 
                                       placeholder="Type to search dishes by name..." 
                                       wire:model.live.debounce.250ms="replaceDishSearch" 
                                       autofocus />

                                <div class="border rounded bg-light overflow-auto p-1" style="max-height: 280px;">
                                    @forelse($replaceDishAutocomplete as $dish)
                                        <div class="d-flex align-items-center justify-content-between p-2 border-bottom bg-white rounded mb-1 hover-bg-100 transition-all">
                                            <div class="me-2 text-truncate">
                                                <span class="fw-bold text-800 fs-12">{{ $dish->item_name }}</span>
                                                @if($dish->urdu_name)
                                                    <span class="text-muted fs-11 ms-1">({{ $dish->urdu_name }})</span>
                                                @endif
                                                <div>
                                                    <span class="badge badge-subtle-secondary fs-11">{{ $dish->category->category_name ?? 'General' }}</span>
                                                </div>
                                            </div>
                                            <div class="btn-group btn-group-sm shrink-0">
                                                <button type="button" 
                                                        class="btn btn-falcon-primary btn-xs" 
                                                        wire:click="replaceWithExistingDish({{ $dish->id }})" 
                                                        title="Replace current dish with this dish">
                                                    <span class="fas fa-exchange-alt me-1"></span>Replace
                                                </button>
                                                <button type="button" 
                                                        class="btn btn-falcon-default btn-xs" 
                                                        wire:click="insertDishAfterCurrent({{ $dish->id }})" 
                                                        title="Insert this dish right below current dish">
                                                    <span class="fas fa-plus me-1"></span>Insert Below
                                                </button>
                                            </div>
                                        </div>
                                    @empty
                                        <div class="text-center py-4 text-muted fs-12">
                                            <span class="fas fa-info-circle me-1"></span>No matching menu dishes found.
                                        </div>
                                    @endforelse
                                </div>
                            </div>

                            <!-- Right Column: Add New Dish on the Fly -->
                            <div class="col-md-5">
                                <div class="card bg-100 border-0 h-100">
                                    <div class="card-body p-3">
                                        <h6 class="fw-bold text-primary fs-12 mb-1">
                                            <span class="fas fa-plus-circle me-1"></span>Add New Dish to System
                                        </h6>
                                        <p class="text-600 fs-11 mb-2">Can't find the dish? Create and save it here.</p>
                                        
                                        <div class="mb-2">
                                            <label class="form-label fs-11 fw-bold mb-1">Dish Name (English) <span class="text-danger">*</span></label>
                                            <input type="text" 
                                                   class="form-control form-control-sm @error('newCustomDishName') is-invalid @enderror" 
                                                   placeholder="e.g. Mutton Shinwari Karahi" 
                                                   wire:model.live.debounce.150ms="newCustomDishName"
                                                   wire:keydown.enter.prevent="replaceWithNewCustomDish" />
                                            @error('newCustomDishName')
                                                <div class="invalid-feedback fs-11">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label fs-11 fw-bold mb-1">Urdu Name (Optional)</label>
                                            <input type="text" 
                                                   class="form-control form-control-sm" 
                                                   placeholder="e.g. مٹن شنواری کڑاہی" 
                                                   style="direction: rtl;" 
                                                   wire:model.live.debounce.150ms="newCustomDishUrdu"
                                                   wire:keydown.enter.prevent="replaceWithNewCustomDish" />
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fs-11 fw-bold mb-1">Category</label>
                                            <select class="form-select form-select-sm" wire:model.live="newCustomDishCategory">
                                                <option value="">Select Category...</option>
                                                @foreach($availableCategories as $cat)
                                                    <option value="{{ $cat->id }}">{{ $cat->category_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="d-grid gap-2">
                                            <button type="button" 
                                                    class="btn btn-primary btn-sm fw-bold shadow-sm" 
                                                    wire:click="replaceWithNewCustomDish"
                                                    wire:loading.attr="disabled">
                                                <span wire:loading.remove wire:target="replaceWithNewCustomDish">
                                                    <span class="fas fa-save me-1"></span>Save & Replace Current
                                                </span>
                                                <span wire:loading wire:target="replaceWithNewCustomDish">
                                                    <span class="spinner-border spinner-border-sm me-1"></span>Saving...
                                                </span>
                                            </button>
                                            <button type="button" 
                                                    class="btn btn-falcon-default btn-sm" 
                                                    wire:click="insertNewCustomDishAfter"
                                                    wire:loading.attr="disabled">
                                                <span wire:loading.remove wire:target="insertNewCustomDishAfter">
                                                    <span class="fas fa-plus me-1"></span>Save & Insert Below
                                                </span>
                                                <span wire:loading wire:target="insertNewCustomDishAfter">
                                                    <span class="spinner-border spinner-border-sm me-1"></span>Saving...
                                                </span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light py-2 d-flex justify-content-between">
                        <span class="text-600 fs-11">
                            <span class="fas fa-lightbulb text-warning me-1"></span>Tip: Press <kbd>Enter</kbd> in dish name to quickly save & replace.
                        </span>
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="closeReplaceDishModal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
