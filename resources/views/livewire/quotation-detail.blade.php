<div>
    <!-- Top Action Bar -->
    <div class="card mb-3">
        <div class="card-header bg-body-tertiary d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <a href="{{ route('quotations.index') }}" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-arrow-left me-1"></span> Quotations
                </a>
                <h5 class="mb-0 fw-bold text-dark font-monospace">{{ $quotation->quotation_number }}</h5>
                <span class="badge {{ $quotation->status_badge_class }} rounded-pill">{{ $quotation->status_label }}</span>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button wire:click="sendWhatsapp" type="button" class="btn btn-falcon-success btn-sm fw-bold">
                    <span class="fab fa-whatsapp me-1"></span> Send via WhatsApp
                </button>
                <a href="{{ route('quotations.print', $quotation->id) }}" target="_blank" class="btn btn-falcon-default btn-sm fw-bold">
                    <span class="fas fa-print me-1"></span> Print Quotation
                </a>

                @if($quotation->can_edit)
                    <a href="{{ route('quotations.edit', $quotation->id) }}" class="btn btn-falcon-primary btn-sm">
                        <span class="fas fa-edit me-1"></span> Edit
                    </a>
                @endif

                @if($quotation->status === 'draft')
                    <button wire:click="updateStatus('sent')" type="button" class="btn btn-falcon-info btn-sm">
                        <span class="fas fa-paper-plane me-1"></span> Mark Sent
                    </button>
                @endif

                @if(in_array($quotation->status, ['draft', 'sent']))
                    <button wire:click="updateStatus('accepted')" type="button" class="btn btn-falcon-primary btn-sm">
                        <span class="fas fa-thumbs-up me-1"></span> Mark Accepted
                    </button>
                @endif

                @if($quotation->can_convert && $quotation->status !== 'rejected')
                    <button wire:click="convertToBooking"
                            wire:confirm="Convert Quotation #{{ $quotation->quotation_number }} into a Reserved Booking? Availability will be checked automatically."
                            type="button" class="btn btn-success btn-sm fw-bold">
                        <span class="fas fa-calendar-check me-1"></span> Convert to Booking
                    </button>
                @endif

                @if($quotation->convertedBooking)
                    <a href="{{ route('bookings.show', $quotation->converted_booking_id) }}" class="btn btn-falcon-success btn-sm fw-bold">
                        <span class="fas fa-external-link-alt me-1"></span> View Booking #{{ $quotation->convertedBooking->booking_number }}
                    </a>
                @endif
            </div>
        </div>
    </div>

    @if(session()->has('success'))
        <div class="alert alert-success py-2 fs-11"><span class="fas fa-check-circle me-1"></span> {{ session('success') }}</div>
    @endif
    @if(session()->has('error'))
        <div class="alert alert-danger py-2 fs-11"><span class="fas fa-exclamation-triangle me-1"></span> {{ session('error') }}</div>
    @endif

    <div class="row g-3">
        <!-- Left Column: Client, Event & Menu -->
        <div class="col-lg-8">
            <div class="card mb-3">
                <div class="card-header bg-light py-2">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-info-circle me-2 text-primary"></span>Client & Event Proposal Details</h6>
                </div>
                <div class="card-body fs-11">
                    <div class="row g-3">
                        <div class="col-md-6 border-end">
                            <div class="text-500 fw-bold text-uppercase mb-1">Prepared For</div>
                            <h5 class="fw-bold text-dark mb-1">{{ $quotation->client_name }}</h5>
                            <div><strong>Phone:</strong> {{ $quotation->client_phone }}</div>
                            @if($quotation->client_email)
                                <div><strong>Email:</strong> {{ $quotation->client_email }}</div>
                            @endif
                            <div><strong>City:</strong> {{ $quotation->client_city ?? '—' }}</div>
                            @if($quotation->lead)
                                <div class="mt-2"><span class="badge badge-subtle-info">Linked to CRM Lead #{{ $quotation->lead->id }}</span></div>
                            @endif
                        </div>
                        <div class="col-md-6">
                            <div class="text-500 fw-bold text-uppercase mb-1">Event & Venue</div>
                            <div><strong>Branch:</strong> {{ $quotation->branch->name ?? '—' }}</div>
                            <div><strong>Event Date:</strong> {{ $quotation->event_date->format('l, d M Y') }}</div>
                            <div><strong>Event Type:</strong> {{ $quotation->eventType->event_type_name ?? '—' }}</div>
                            <div><strong>Hall(s):</strong> {{ $quotation->halls->isNotEmpty() ? $quotation->halls->pluck('hall_name')->implode(', ') : ($quotation->hall->hall_name ?? '—') }}</div>
                            <div><strong>Shift Slot:</strong> {{ $quotation->slot->slot_name ?? 'Flexible' }}</div>
                            <div><strong>Estimated Guests:</strong> <span class="fw-bold text-primary">{{ number_format($quotation->guest_count) }} pax</span></div>
                            <div><strong>Valid Until:</strong> <span class="{{ $quotation->is_expired ? 'text-danger fw-bold' : 'fw-bold text-dark' }}">{{ $quotation->valid_until->format('d-M-Y') }}</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Proposed Menu Items -->
            <div class="card mb-3">
                <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold text-700"><span class="fas fa-utensils me-2 text-primary"></span>Proposed Menu Dishes ({{ $quotation->menuItems->count() }})</h6>
                    @if($quotation->package)
                        <span class="badge badge-subtle-primary">{{ $quotation->package->package_name }}</span>
                    @endif
                </div>
                <div class="card-body fs-11">
                    @if($quotation->menuItems->isNotEmpty())
                        <ol class="mb-0 ps-3">
                            @foreach($quotation->menuItems as $item)
                                <li class="mb-1">
                                    <span class="fw-bold text-dark">{{ $item->item_name }}</span>
                                    @if($item->urdu_name)
                                        <span class="text-muted ms-1">({{ $item->urdu_name }})</span>
                                    @endif
                                    @if($item->pivot->managed_by_host)
                                        <span class="badge badge-subtle-warning ms-1">By Host</span>
                                    @endif
                                    @if($item->pivot->custom_note)
                                        <span class="text-muted fst-italic ms-1">— {{ $item->pivot->custom_note }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @else
                        <div class="text-muted">No menu dishes attached to this quotation.</div>
                    @endif
                </div>
            </div>

            @if($quotation->extraServices->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header bg-light py-2">
                        <h6 class="mb-0 fw-bold text-700"><span class="fas fa-concierge-bell me-2 text-primary"></span>Extra Services / Add-ons</h6>
                    </div>
                    <div class="table-responsive fs-11">
                        <table class="table table-sm mb-0">
                            <thead class="bg-200">
                                <tr>
                                    <th class="ps-3">Service</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Unit Price</th>
                                    <th class="pe-3 text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($quotation->extraServices as $srv)
                                    <tr>
                                        <td class="ps-3 fw-bold">{{ $srv->service_name }}</td>
                                        <td class="text-center">{{ $srv->quantity }}</td>
                                        <td class="text-end font-monospace">Rs. {{ number_format($srv->unit_price, 2) }}</td>
                                        <td class="pe-3 text-end font-monospace fw-bold">Rs. {{ number_format($srv->total_price, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <!-- Right Column: Pricing Breakdown & Terms -->
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header bg-dark text-white py-2">
                    <h6 class="mb-0 text-white fw-bold"><span class="fas fa-file-invoice me-2 text-warning"></span>Commercial Estimate</h6>
                </div>
                <div class="card-body fs-11">
                    <table class="table table-sm table-borderless mb-0">
                        <tr>
                            <td class="px-0 text-600">Rate Per Plate:</td>
                            <td class="px-0 text-end font-monospace fw-bold">{{ $quotation->no_food ? 'Sitting Only' : 'Rs. ' . number_format($quotation->per_plate_price, 2) }}</td>
                        </tr>
                        <tr>
                            <td class="px-0 text-600">Package Catering ({{ number_format($quotation->guest_count) }} pax):</td>
                            <td class="px-0 text-end font-monospace fw-bold">Rs. {{ number_format($quotation->package_amount, 2) }}</td>
                        </tr>
                        <tr>
                            <td class="px-0 text-600">Hall Rental Charges:</td>
                            <td class="px-0 text-end font-monospace fw-bold">Rs. {{ number_format($quotation->hall_charges, 2) }}</td>
                        </tr>
                        @if((float)$quotation->extra_charges > 0)
                            <tr>
                                <td class="px-0 text-600">Extra Add-ons:</td>
                                <td class="px-0 text-end font-monospace fw-bold">Rs. {{ number_format($quotation->extra_charges, 2) }}</td>
                            </tr>
                        @endif
                        @if((float)$quotation->discount_amount > 0)
                            <tr class="text-danger">
                                <td class="px-0">Discount:</td>
                                <td class="px-0 text-end font-monospace fw-bold">- Rs. {{ number_format($quotation->discount_amount, 2) }}</td>
                            </tr>
                        @endif
                        <tr class="border-top">
                            <td class="px-0 text-600">Subtotal:</td>
                            <td class="px-0 text-end font-monospace fw-bold">Rs. {{ number_format($quotation->subtotal, 2) }}</td>
                        </tr>
                        <tr>
                            <td class="px-0 text-600">Sales Tax ({{ number_format($quotation->tax_rate, 1) }}%):</td>
                            <td class="px-0 text-end font-monospace fw-bold">Rs. {{ number_format($quotation->tax_amount, 2) }}</td>
                        </tr>
                        @if((float)$quotation->security_deposit > 0)
                            <tr>
                                <td class="px-0 text-600">Refundable Security Deposit:</td>
                                <td class="px-0 text-end font-monospace fw-bold">Rs. {{ number_format($quotation->security_deposit, 2) }}</td>
                            </tr>
                        @endif
                        <tr class="border-top border-2">
                            <th class="px-0 fs-10 text-primary">Estimated Grand Total:</th>
                            <th class="px-0 text-end fs-10 text-primary font-monospace">Rs. {{ number_format($quotation->grand_total, 2) }}</th>
                        </tr>
                    </table>

                    @if($quotation->terms_and_conditions)
                        <div class="mt-3 pt-2 border-top">
                            <div class="fw-bold text-700 mb-1">Terms & Conditions</div>
                            <div class="text-muted fs-10" style="white-space: pre-line;">{{ $quotation->terms_and_conditions }}</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
