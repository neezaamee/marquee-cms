<div>
    <!-- Header Bar -->
    <div class="card mb-3">
        <div class="card-header bg-body-tertiary d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3">
            <div>
                <h5 class="mb-0 fw-bold text-primary">
                    <span class="fas fa-file-invoice-dollar me-2"></span>
                    {{ $quotation ? 'Edit Quotation #' . $quotation->quotation_number : 'Create Booking Quotation' }}
                </h5>
                <small class="text-muted">Prepare a non-binding event estimate & menu proposal without locking booking numbers or accounting ledgers.</small>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('quotations.index') }}" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-arrow-left me-1"></span> Back to Quotations
                </a>
            </div>
        </div>
    </div>

    @if($availabilityWarning)
        <div class="alert alert-warning py-2 fs-11 mb-3">
            <span class="fas fa-exclamation-triangle me-1"></span> {{ $availabilityWarning }}
        </div>
    @endif

    <div class="row g-3">
        <!-- Left Column: Client, Event, Menu & Addons -->
        <div class="col-lg-8">
            <!-- Client & CRM Source -->
            <div class="card mb-3">
                <div class="card-header bg-light py-2">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-user me-2 text-primary"></span>Client & Inquiry Source</h6>
                </div>
                <div class="card-body fs-11">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Link CRM Lead / Inquiry (Optional)</label>
                            <select wire:model.live="leadId" class="form-select form-select-sm">
                                <option value="">— Standalone Quotation (No Lead) —</option>
                                @foreach($leadsList as $ld)
                                    <option value="{{ $ld->id }}">{{ $ld->name }} ({{ $ld->phone }}) {{ $ld->preferred_date ? '- ' . $ld->preferred_date->format('d M Y') : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold">Pick Existing Customer (Optional)</label>
                            <div class="position-relative" x-data="{ open: false }" @click.outside="open = false">
                                <input wire:model.live.debounce.250ms="customerSearch" type="text" class="form-control form-control-sm" placeholder="Search existing customer by name or phone..." @focus="open = true" @click="open = true" />
                                @if(!empty($customersAutocomplete))
                                    <div x-show="open" class="position-absolute bg-white border rounded shadow w-100 z-3 mt-1" style="max-height: 200px; overflow-y: auto;">
                                        @foreach($customersAutocomplete as $cust)
                                            <button type="button" wire:click="selectCustomer({{ $cust->id }}); open = false;" class="btn btn-link w-100 text-start text-decoration-none text-900 py-1.5 px-3 border-bottom hover-bg-light">
                                                <span class="fw-bold">{{ $cust->full_name }}</span>
                                                <span class="text-muted fs-10 ms-1">({{ $cust->phone_number }})</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold">Client Name <span class="text-danger">*</span></label>
                            <input wire:model="clientName" type="text" class="form-control form-control-sm @error('clientName') is-invalid @enderror" placeholder="Full Name" />
                            @error('clientName') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Phone Number <span class="text-danger">*</span></label>
                            <input wire:model="clientPhone" type="text" class="form-control form-control-sm @error('clientPhone') is-invalid @enderror" placeholder="03XX-XXXXXXX" />
                            @error('clientPhone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Email / City</label>
                            <div class="input-group input-group-sm">
                                <input wire:model="clientEmail" type="email" class="form-control" placeholder="Email (optional)" />
                                <input wire:model="clientCity" type="text" class="form-control" placeholder="City" style="max-width: 110px;" />
                            </div>
                            @error('clientEmail') <div class="text-danger fs-10 mt-1">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <!-- Event & Venue Details -->
            <div class="card mb-3">
                <div class="card-header bg-light py-2">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-calendar-alt me-2 text-primary"></span>Event, Hall & Quotation Validity</h6>
                </div>
                <div class="card-body fs-11">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Branch <span class="text-danger">*</span></label>
                            <select wire:model.live="selectedBranchId" class="form-select form-select-sm @error('selectedBranchId') is-invalid @enderror">
                                <option value="">Choose Branch...</option>
                                @foreach($branchesList as $br)
                                    <option value="{{ $br->id }}">{{ $br->name }}</option>
                                @endforeach
                            </select>
                            @error('selectedBranchId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Event Type</label>
                            <select wire:model="selectedEventTypeId" class="form-select form-select-sm">
                                <option value="">Select Event Type...</option>
                                @foreach($eventTypesList as $et)
                                    <option value="{{ $et->id }}">{{ $et->event_type_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Expected Guests <span class="text-danger">*</span></label>
                            <input wire:model.live="guestCount" type="number" min="1" class="form-control form-control-sm @error('guestCount') is-invalid @enderror" />
                            @error('guestCount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-bold">Event Date <span class="text-danger">*</span></label>
                            <input wire:model.live="eventDate" type="date" class="form-control form-control-sm @error('eventDate') is-invalid @enderror" />
                            @error('eventDate') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Shift Slot</label>
                            <select wire:model.live="selectedSlotId" class="form-select form-select-sm">
                                <option value="">Choose Slot...</option>
                                @foreach($slotsList as $sl)
                                    <option value="{{ $sl->id }}">{{ $sl->slot_name }} ({{ \Carbon\Carbon::parse($sl->start_time)->format('h:i A') }} - {{ \Carbon\Carbon::parse($sl->end_time)->format('h:i A') }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold">Quote Date / Valid Until <span class="text-danger">*</span></label>
                            <div class="input-group input-group-sm">
                                <input wire:model="quotationDate" type="date" class="form-control" title="Quotation Date" />
                                <input wire:model="validUntil" type="date" class="form-control @error('validUntil') is-invalid @enderror" title="Valid Until" />
                            </div>
                            @error('validUntil') <div class="text-danger fs-10 mt-1">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-bold">Select Hall(s) <span class="text-danger">*</span></label>
                            <div class="d-flex flex-wrap gap-2">
                                @forelse($hallsList as $hall)
                                    @php $isSelectedHall = in_array((string) $hall->id, $selectedHallIds, true); @endphp
                                    <button type="button" wire:click="toggleHall({{ $hall->id }})"
                                            class="btn btn-sm {{ $isSelectedHall ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        <span class="fas {{ $isSelectedHall ? 'fa-check-square' : 'fa-square' }} me-1"></span>
                                        {{ $hall->hall_name }} (Cap: {{ $hall->capacity }})
                                    </button>
                                @empty
                                    <span class="text-muted">No active halls configured for the selected branch.</span>
                                @endforelse
                            </div>
                            @error('selectedHallIds') <div class="text-danger fs-10 mt-1">{{ $message }}</div> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <!-- Catering Package & Menu Dishes -->
            <div class="card mb-3">
                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-utensils me-2 text-primary"></span>Menu Package & Dishes Selection</h6>
                    <div class="form-check form-switch mb-0 fs-11">
                        <input wire:model.live="noFood" class="form-check-input" type="checkbox" id="quoteNoFoodToggle">
                        <label class="form-check-label fw-bold text-warning" for="quoteNoFoodToggle">Sitting / Hall Rent Only (No Food)</label>
                    </div>
                </div>
                <div class="card-body fs-11">
                    @if(!$noFood)
                        <div class="row g-2 mb-3">
                            <div class="col-md-7">
                                <label class="form-label fw-bold">Catering Package (Optional)</label>
                                <select wire:model.live="selectedPackageId" class="form-select form-select-sm">
                                    <option value="">Custom Menu (Pick Individual Dishes Below)</option>
                                    @foreach($packagesList as $pkg)
                                        <option value="{{ $pkg->id }}">{{ $pkg->package_name }} — Rs. {{ number_format($pkg->per_plate_price, 0) }}/head</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label fw-bold">Quoted Rate Per Plate (PKR)</label>
                                <input wire:model.live="perPlatePrice" type="number" step="0.01" min="0" class="form-control form-control-sm fw-bold text-primary" />
                            </div>
                        </div>
                    @endif

                    <!-- Searchable Menu Dishes Dropdown -->
                    <div class="position-relative mb-3"
                         x-data="{
                             open: false,
                             activeIndex: -1,
                             handleKey(e) {
                                 let items = this.$refs.itemsList ? this.$refs.itemsList.querySelectorAll('[data-item-btn]') : [];
                                 let count = items.length;
                                 if (!this.open && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                                     this.open = true;
                                     this.activeIndex = 0;
                                     e.preventDefault();
                                     return;
                                 }
                                 if (!this.open || count === 0) return;
                                 if (e.key === 'ArrowDown') {
                                     e.preventDefault();
                                     this.activeIndex = (this.activeIndex + 1) % count;
                                 } else if (e.key === 'ArrowUp') {
                                     e.preventDefault();
                                     this.activeIndex = (this.activeIndex - 1 + count) % count;
                                 } else if (e.key === 'Enter' && this.activeIndex >= 0 && items[this.activeIndex]) {
                                     e.preventDefault();
                                     items[this.activeIndex].click();
                                 } else if (e.key === 'Escape') {
                                     this.open = false;
                                     this.activeIndex = -1;
                                 }
                             }
                         }"
                         @click.outside="open = false; activeIndex = -1">
                        <div class="input-group input-group-sm">
                            <input wire:model.live.debounce.250ms="menuItemSearch"
                                   @keydown="handleKey($event)"
                                   @focus="open = true" @click="open = true"
                                   type="text" class="form-control"
                                   placeholder="Search or select a dish from dropdown..." />
                            <button type="button" class="btn btn-outline-secondary" @click="open = !open" title="Toggle menu dishes dropdown">
                                <span class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'"></span>
                            </button>
                        </div>
                        <div x-show="open" x-ref="itemsList" class="position-absolute bg-white border rounded shadow w-100 z-3 mt-1" style="max-height: 230px; overflow-y: auto; display: none;">
                            @forelse($menuItemsAutocomplete as $idx => $mi)
                                <button data-item-btn
                                        @mouseenter="activeIndex = {{ $idx }}"
                                        :class="activeIndex === {{ $idx }} ? 'bg-primary text-white' : 'hover-bg-light text-900'"
                                        wire:click="selectMenuItem({{ $mi->id }}); open = false; activeIndex = -1;"
                                        class="btn btn-link w-100 text-start text-decoration-none py-1.5 px-3 border-bottom d-flex justify-content-between align-items-center" type="button">
                                    <div>
                                        <span class="fw-bold">{{ $mi->item_name }}</span>
                                        @if($mi->urdu_name)
                                            <span class="fs-11 ms-1 opacity-75">({{ $mi->urdu_name }})</span>
                                        @endif
                                        <span class="badge badge-subtle-secondary ms-1 fs-12">{{ $mi->category->category_name ?? 'N/A' }}</span>
                                    </div>
                                    <span class="fs-11 fw-semibold ms-2" :class="activeIndex === {{ $idx }} ? 'text-white' : 'text-primary'">
                                        <span class="fas fa-plus-circle me-1"></span>Select
                                    </span>
                                </button>
                            @empty
                                <div class="text-center py-2 fs-11 text-muted">No matching dishes available.</div>
                            @endforelse
                        </div>
                    </div>

                    @if(count($quotationMenuItems) > 0)
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0">
                                <thead class="bg-200">
                                    <tr>
                                        <th>#</th>
                                        <th>Dish Name</th>
                                        <th>Notes / Instructions</th>
                                        <th class="text-center" style="width: 110px;">By Host</th>
                                        <th class="text-center" style="width: 90px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($quotationMenuItems as $idx => $mItem)
                                        <tr>
                                            <td class="text-center">{{ $idx + 1 }}</td>
                                            <td class="fw-bold">{{ $mItem['item_name'] }}</td>
                                            <td><input wire:model="quotationMenuItems.{{ $idx }}.custom_note" type="text" class="form-control form-control-sm" placeholder="Optional note" /></td>
                                            <td class="text-center"><input wire:model="quotationMenuItems.{{ $idx }}.managed_by_host" type="checkbox" class="form-check-input" {{ $noFood ? 'disabled checked' : '' }} /></td>
                                            <td class="text-center">
                                                <button type="button" wire:click="moveMenuItemUp({{ $idx }})" class="btn btn-link btn-xs p-0 text-secondary" {{ $idx === 0 ? 'disabled' : '' }}><span class="fas fa-arrow-up"></span></button>
                                                <button type="button" wire:click="moveMenuItemDown({{ $idx }})" class="btn btn-link btn-xs p-0 text-secondary mx-1" {{ $idx === count($quotationMenuItems) - 1 ? 'disabled' : '' }}><span class="fas fa-arrow-down"></span></button>
                                                <button type="button" wire:click="removeMenuItem({{ $idx }})" class="btn btn-link btn-xs p-0 text-danger"><span class="fas fa-trash"></span></button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="text-center text-muted py-2">No dishes added yet. Choose a package or pick dishes above.</div>
                    @endif
                </div>
            </div>

            <!-- Extra Services Addons -->
            @if($addonsList->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header bg-light py-2">
                        <h6 class="mb-0 fw-bold text-700"><span class="fas fa-concierge-bell me-2 text-primary"></span>Optional Extra Services / Add-ons</h6>
                    </div>
                    <div class="card-body p-0 fs-11">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="bg-200">
                                <tr>
                                    <th class="ps-3" style="width: 40px;">Pick</th>
                                    <th>Service</th>
                                    <th style="width: 130px;">Price (PKR)</th>
                                    <th style="width: 90px;">Qty</th>
                                    <th class="pe-3 text-end" style="width: 120px;">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($addonsList as $addon)
                                    <tr>
                                        <td class="ps-3"><input type="checkbox" class="form-check-input" wire:model.live="selectedAddons.{{ $addon->id }}.selected" /></td>
                                        <td class="fw-semi-bold">{{ $addon->service_name }}</td>
                                        <td><input type="number" step="0.01" class="form-control form-control-sm text-end" wire:model.live="selectedAddons.{{ $addon->id }}.price" {{ empty($selectedAddons[$addon->id]['selected']) ? 'disabled' : '' }} /></td>
                                        <td><input type="number" min="1" class="form-control form-control-sm text-center" wire:model.live="selectedAddons.{{ $addon->id }}.quantity" {{ empty($selectedAddons[$addon->id]['selected']) ? 'disabled' : '' }} /></td>
                                        <td class="pe-3 text-end font-monospace fw-bold">
                                            Rs. {{ number_format((float)($selectedAddons[$addon->id]['price'] ?? 0) * (int)($selectedAddons[$addon->id]['quantity'] ?? 1), 2) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <!-- Right Column: Pricing Summary & Save -->
        <div class="col-lg-4">
            <div class="card sticky-top" style="top: 1rem;">
                <div class="card-header bg-primary text-white py-2">
                    <h6 class="mb-0 text-white fw-bold"><span class="fas fa-calculator me-2"></span>Quotation Pricing Summary</h6>
                </div>
                <div class="card-body fs-11">
                    <div class="mb-2">
                        <label class="form-label fw-bold mb-1">Hall Charges (PKR)</label>
                        <input wire:model.live="hallCharges" type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace" />
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-bold mb-1">Extra Add-ons Total (PKR)</label>
                        <input value="{{ number_format($extraCharges, 2, '.', '') }}" type="text" readonly class="form-control form-control-sm text-end font-monospace bg-light" />
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label fw-bold mb-1">Discount (PKR)</label>
                            <input wire:model.live="discountAmount" type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace text-danger" />
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-bold mb-1">Security Deposit</label>
                            <input wire:model.live="securityDeposit" type="number" step="0.01" min="0" class="form-control form-control-sm text-end font-monospace" />
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold mb-1">Sales Tax Rate (%)</label>
                        <input wire:model.live="taxRate" type="number" step="0.01" min="0" max="100" class="form-control form-control-sm text-end font-monospace" />
                    </div>

                    <div class="border-top pt-2 mb-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-600">Catering ({{ number_format((int)$guestCount) }} × Rs. {{ number_format((float)$perPlatePrice, 2) }}):</span>
                            <span class="font-monospace fw-bold">Rs. {{ number_format((float)$packageAmount, 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-600">Subtotal (After Discount):</span>
                            <span class="font-monospace fw-bold">Rs. {{ number_format((float)$subtotal, 2) }}</span>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-600">Tax ({{ number_format((float)$taxRate, 1) }}%):</span>
                            <span class="font-monospace fw-bold">Rs. {{ number_format((float)$taxAmount, 2) }}</span>
                        </div>
                        @if((float)$securityDeposit > 0)
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-600">Security Deposit:</span>
                                <span class="font-monospace fw-bold">Rs. {{ number_format((float)$securityDeposit, 2) }}</span>
                            </div>
                        @endif
                        <div class="d-flex justify-content-between border-top pt-2 mt-2 fs-9 fw-bold text-primary">
                            <span>Estimated Grand Total:</span>
                            <span class="font-monospace">Rs. {{ number_format((float)$grandTotal, 2) }}</span>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold mb-1">Internal / Event Notes</label>
                        <textarea wire:model="notes" rows="2" class="form-control form-control-sm" placeholder="Client preferences or setup notes..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold mb-1">Terms & Conditions</label>
                        <textarea wire:model="termsAndConditions" rows="3" class="form-control form-control-sm"></textarea>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="button" wire:click="save('draft')" class="btn btn-primary btn-sm fw-bold">
                            <span class="fas fa-save me-1"></span> {{ $quotation ? 'Save Changes' : 'Save Quotation (Draft)' }}
                        </button>
                        <button type="button" wire:click="save('sent')" class="btn btn-falcon-info btn-sm fw-bold">
                            <span class="fas fa-paper-plane me-1"></span> Save & Mark as Sent
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
