<div>
    <!-- Page Header -->
    <div class="card mb-3">
        <div class="card-header bg-body-tertiary d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3">
            <div>
                <h5 class="mb-0 fw-bold text-primary">
                    <span class="fas fa-file-invoice-dollar me-2"></span>Booking Quotations
                </h5>
                <small class="text-muted">Create price proposals for prospective events, track client approval, and convert to bookings in one click.</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <a href="{{ route('leads.index') }}" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-funnel-dollar me-1"></span> Leads / Inquiries
                </a>
                @if(auth()->user()->isSuperAdmin() || auth()->user()->isBusinessOwner() || auth()->user()->hasPermission('create_bookings'))
                    <a href="{{ route('quotations.create') }}" class="btn btn-falcon-primary btn-sm fw-bold">
                        <span class="fas fa-plus me-1"></span> Create Quotation
                    </a>
                @endif
            </div>
        </div>
    </div>

    @if(session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show fs-11 py-2" role="alert">
            <span class="fas fa-check-circle me-1"></span> {{ session('success') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show fs-11 py-2" role="alert">
            <span class="fas fa-exclamation-triangle me-1"></span> {{ session('error') }}
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <!-- KPI Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card h-100 border-start border-4 border-primary shadow-none">
                <div class="card-body py-2 px-3">
                    <div class="text-500 fw-bold fs-11 text-uppercase">Total Quotations</div>
                    <div class="fs-7 fw-bold text-900">{{ number_format($totalCount) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 border-start border-4 border-info shadow-none">
                <div class="card-body py-2 px-3">
                    <div class="text-500 fw-bold fs-11 text-uppercase">Sent / Accepted</div>
                    <div class="fs-7 fw-bold text-info">{{ number_format($sentCount + $acceptedCount) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 border-start border-4 border-success shadow-none">
                <div class="card-body py-2 px-3">
                    <div class="text-500 fw-bold fs-11 text-uppercase">Converted Bookings</div>
                    <div class="fs-7 fw-bold text-success">{{ number_format($convertedCount) }}</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card h-100 border-start border-4 border-warning shadow-none">
                <div class="card-body py-2 px-3">
                    <div class="text-500 fw-bold fs-11 text-uppercase">Active Pipeline Value</div>
                    <div class="fs-8 fw-bold text-dark font-monospace">Rs. {{ number_format($pipelineValue, 0) }}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-3">
        <div class="card-body py-2 px-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label fs-11 fw-bold mb-1">Search</label>
                    <input wire:model.live.debounce.250ms="search" type="search" class="form-control form-control-sm" placeholder="Quotation #, Client Name, Phone..." />
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fs-11 fw-bold mb-1">Status</label>
                    <select wire:model.live="filterStatus" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="draft">Draft</option>
                        <option value="sent">Sent to Client</option>
                        <option value="accepted">Accepted</option>
                        <option value="converted">Converted to Booking</option>
                        <option value="rejected">Rejected</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fs-11 fw-bold mb-1">Branch</label>
                    <select wire:model.live="filterBranch" class="form-select form-select-sm">
                        <option value="">All Branches</option>
                        @foreach($branches as $br)
                            <option value="{{ $br->id }}">{{ $br->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fs-11 fw-bold mb-1">Event From</label>
                    <input wire:model.live="dateFrom" type="date" class="form-control form-control-sm" />
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label fs-11 fw-bold mb-1">Event To</label>
                    <input wire:model.live="dateTo" type="date" class="form-control form-control-sm" />
                </div>
                <div class="col-auto">
                    <button wire:click="resetFilters" type="button" class="btn btn-falcon-default btn-sm">Reset</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quotations Table -->
    <div class="card">
        <div class="table-responsive fs-11">
            <table class="table table-sm table-striped table-hover align-middle mb-0">
                <thead class="bg-200 text-800">
                    <tr>
                        <th class="ps-3 py-2">Quotation #</th>
                        <th class="py-2">Client</th>
                        <th class="py-2">Event Date & Venue</th>
                        <th class="py-2 text-center">Guests</th>
                        <th class="py-2 text-end">Rate / Plate</th>
                        <th class="py-2 text-end">Estimated Total</th>
                        <th class="py-2">Valid Until</th>
                        <th class="py-2 text-center">Status</th>
                        <th class="pe-3 py-2 text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($quotations as $quote)
                        <tr>
                            <td class="ps-3 fw-bold font-monospace">
                                <a href="{{ route('quotations.show', $quote->id) }}" class="text-primary text-decoration-none">
                                    {{ $quote->quotation_number }}
                                </a>
                                <div class="text-muted fs-10 fw-normal">{{ $quote->quotation_date->format('d-M-Y') }}</div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $quote->client_name }}</div>
                                <div class="text-muted fs-10">{{ $quote->client_phone }}</div>
                            </td>
                            <td>
                                <div class="fw-semi-bold text-dark">{{ $quote->event_date->format('d-M-Y') }}</div>
                                <div class="text-muted fs-10">
                                    {{ $quote->halls->isNotEmpty() ? $quote->halls->pluck('hall_name')->implode(', ') : ($quote->hall->hall_name ?? '—') }}
                                    @if($quote->slot) • {{ $quote->slot->slot_name }} @endif
                                </div>
                            </td>
                            <td class="text-center font-monospace fw-semi-bold">
                                {{ number_format($quote->guest_count) }}
                            </td>
                            <td class="text-end font-monospace">
                                {{ $quote->no_food ? 'Sitting Only' : 'Rs. ' . number_format($quote->per_plate_price, 0) }}
                            </td>
                            <td class="text-end font-monospace fw-bold text-dark">
                                Rs. {{ number_format($quote->grand_total, 2) }}
                            </td>
                            <td class="text-nowrap">
                                <span class="{{ $quote->is_expired ? 'text-danger fw-bold' : 'text-700' }}">
                                    {{ $quote->valid_until->format('d-M-Y') }}
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="badge {{ $quote->status_badge_class }} rounded-pill">
                                    {{ $quote->status_label }}
                                </span>
                                @if($quote->convertedBooking)
                                    <div class="mt-1">
                                        <a href="{{ route('bookings.show', $quote->converted_booking_id) }}" class="fs-10 text-success fw-bold text-decoration-none">
                                            #{{ $quote->convertedBooking->booking_number }}
                                        </a>
                                    </div>
                                @endif
                            </td>
                            <td class="pe-3 text-end text-nowrap">
                                <div class="btn-group btn-group-sm">
                                    <a href="{{ route('quotations.show', $quote->id) }}" class="btn btn-falcon-default btn-xs" title="View Quotation">
                                        <span class="fas fa-eye text-primary"></span>
                                    </a>
                                    <button wire:click="sendWhatsapp({{ $quote->id }})" type="button" class="btn btn-falcon-default btn-xs" title="Send via WhatsApp">
                                        <span class="fab fa-whatsapp text-success"></span>
                                    </button>
                                    <a href="{{ route('quotations.print', $quote->id) }}" target="_blank" class="btn btn-falcon-default btn-xs" title="Print Quotation">
                                        <span class="fas fa-print text-secondary"></span>
                                    </a>
                                    @if($quote->can_edit)
                                        <a href="{{ route('quotations.edit', $quote->id) }}" class="btn btn-falcon-default btn-xs" title="Edit Quotation">
                                            <span class="fas fa-edit text-info"></span>
                                        </a>
                                    @endif
                                    @if($quote->can_convert && $quote->status !== 'rejected')
                                        <button wire:click="convertToBooking({{ $quote->id }})"
                                                wire:confirm="Convert Quotation #{{ $quote->quotation_number }} into a Reserved Booking?"
                                                type="button" class="btn btn-falcon-success btn-xs" title="Convert to Booking">
                                            <span class="fas fa-calendar-check text-success"></span>
                                        </button>
                                    @endif
                                    @if($quote->status !== 'converted' && (auth()->user()->isSuperAdmin() || auth()->user()->isBusinessOwner() || auth()->user()->hasPermission('delete_bookings')))
                                        <button wire:click="deleteQuotation({{ $quote->id }})"
                                                wire:confirm="Delete Quotation #{{ $quote->quotation_number }}?"
                                                type="button" class="btn btn-falcon-default btn-xs" title="Delete Quotation">
                                            <span class="fas fa-trash text-danger"></span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                <span class="fas fa-file-invoice-dollar fa-2x text-300 mb-2 d-block"></span>
                                No quotations found. Click <strong>Create Quotation</strong> to prepare a customer proposal.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($quotations->hasPages())
            <div class="card-footer py-2">
                {{ $quotations->links() }}
            </div>
        @endif
    </div>
</div>
