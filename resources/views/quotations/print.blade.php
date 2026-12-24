<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Quotation — {{ $quotation->quotation_number }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background: #f1f5f9;
            color: #0f172a;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 13px;
        }
        .quote-sheet {
            max-width: 210mm;
            margin: 16px auto;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 14mm 14mm;
            box-shadow: 0 4px 18px rgba(0, 0, 0, 0.06);
        }
        .section-component-title {
            font-size: 13.5px;
            font-weight: 700;
            text-transform: uppercase;
            color: #0f172a;
            letter-spacing: 0.3px;
        }
        .menu-items-list {
            font-size: 13.5px;
            line-height: 1.4;
            color: #0f172a;
        }
        .menu-items-columns {
            column-count: 2;
            column-gap: 28px;
        }
        .menu-item-li {
            margin-bottom: 3px;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        #rate-block .rate-value {
            display: inline-block;
            font-size: 17px;
            font-weight: 800;
            color: #004085;
            line-height: 1.3;
        }
        @page {
            size: A4 portrait;
            margin: 10mm 12mm;
        }
        @media print {
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .quote-sheet {
                box-shadow: none !important;
                border: none !important;
                margin: 0 !important;
                padding: 0 !important;
                max-width: 100% !important;
            }
            .section-component-title {
                font-size: 11pt !important;
            }
            .menu-items-list {
                font-size: 11pt !important;
                line-height: 1.25 !important;
            }
            #rate-block .rate-value {
                font-size: 14pt !important;
                font-weight: 800 !important;
                color: #004085 !important;
            }
        }
    </style>
</head>
<body>
    <div class="container no-print my-3" style="max-width: 210mm;">
        <div class="d-flex justify-content-between align-items-center bg-white border rounded p-2 shadow-sm">
            <span class="fw-semibold text-secondary small">
                <i class="fas fa-file-invoice-dollar me-1 text-primary"></i>
                Non-Binding Event Estimate / Quotation Preview
            </span>
            <div class="d-flex gap-2">
                <a href="{{ route('quotations.show', $quotation->id) }}" class="btn btn-outline-secondary btn-sm">Back</a>
                <button onclick="window.print()" class="btn btn-primary btn-sm fw-bold">
                    <i class="fas fa-print me-1"></i> Print Quotation
                </button>
            </div>
        </div>
    </div>

    @php
        $marquee = $quotation->marquee;
        $branch = $quotation->branch;
        $hallsText = $quotation->halls->isNotEmpty()
            ? $quotation->halls->pluck('hall_name')->implode(', ')
            : ($quotation->hall->hall_name ?? 'Event Hall');
    @endphp

    <div class="quote-sheet">
        <!-- Brand Header -->
        <div class="row align-items-center pb-3 mb-3 border-bottom border-2 border-primary">
            <div class="col-7">
                <h3 class="text-primary fw-bold text-uppercase mb-1">{{ $marquee->name ?? 'Royal Event Marquee' }}</h3>
                @if($branch)
                    <div class="fw-bold text-secondary text-uppercase small">{{ $branch->name }}</div>
                    <div class="text-muted small">
                        {{ $branch->address ? $branch->address . ', ' : '' }}{{ $branch->city ?? ($marquee->city ?? '') }}
                        @if($branch->phone || ($marquee->phone ?? null))
                            • Phone: {{ $branch->phone ?: $marquee->phone }}
                        @endif
                    </div>
                @endif
            </div>
            <div class="col-5 text-end">
                <h4 class="text-uppercase fw-bold text-dark mb-1">Booking Quotation</h4>
                <div class="font-monospace small">
                    <div><strong>Quote #:</strong> {{ $quotation->quotation_number }}</div>
                    <div><strong>Date:</strong> {{ $quotation->quotation_date->format('d-M-Y') }}</div>
                    <div class="text-danger"><strong>Valid Until:</strong> {{ $quotation->valid_until->format('d-M-Y') }}</div>
                </div>
            </div>
        </div>

        <!-- Client & Event Info -->
        <div class="row g-3 mb-3">
            <div class="col-6">
                <div class="p-2 border rounded bg-light h-100">
                    <div class="text-uppercase text-muted fw-bold small mb-1">Quotation Prepared For</div>
                    <div class="fw-bold fs-6">{{ $quotation->client_name }}</div>
                    <div><strong>Phone:</strong> {{ $quotation->client_phone }}</div>
                    @if($quotation->client_email)
                        <div><strong>Email:</strong> {{ $quotation->client_email }}</div>
                    @endif
                    <div><strong>City:</strong> {{ $quotation->client_city ?? '—' }}</div>
                </div>
            </div>
            <div class="col-6">
                <div class="p-2 border rounded bg-light h-100">
                    <div class="text-uppercase text-muted fw-bold small mb-1">Proposed Event Summary</div>
                    <div><strong>Event Date:</strong> {{ $quotation->event_date->format('l, d M Y') }}</div>
                    <div><strong>Event Type:</strong> {{ $quotation->eventType->event_type_name ?? 'Event' }}</div>
                    <div><strong>Venue / Hall:</strong> {{ $hallsText }}</div>
                    <div><strong>Slot:</strong> {{ $quotation->slot->slot_name ?? 'Flexible' }}</div>
                    <div><strong>Estimated Guests:</strong> <span class="fw-bold">{{ number_format($quotation->guest_count) }} Persons</span></div>
                </div>
            </div>
        </div>

        <!-- Menu Section (Booking / Reservation Sheet Format) -->
        <div class="mb-3 pb-2 border-bottom">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="section-component-title">Menu</span>
                @if($quotation->package)
                    <span class="small text-muted fw-semibold">{{ $quotation->package->package_name }}</span>
                @endif
            </div>

            @if($quotation->menuItems->isNotEmpty())
                <ol class="ps-4 mb-0 menu-items-list {{ $quotation->menuItems->count() > 10 ? 'menu-items-columns' : '' }}">
                    @foreach($quotation->menuItems as $item)
                        <li class="menu-item-li">
                            <span class="fw-bold">{{ $item->item_name }}</span>
                            @if(!empty($item->pivot->managed_by_host))
                                <span class="text-danger fw-bold small ms-1">(By Host)</span>
                            @endif
                            @if(!empty($item->pivot->custom_note))
                                <span class="text-secondary small ms-1 fst-italic">— ({{ $item->pivot->custom_note }})</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @else
                <div class="small text-muted">No menu dishes listed.</div>
            @endif

            @if(!$quotation->no_food)
                <div class="mt-2 pt-2 border-top" id="rate-block">
                    @php
                        $qTaxRate = (float) ($quotation->tax_rate ?? 0);
                        $qTaxStr = floor($qTaxRate) == $qTaxRate ? number_format($qTaxRate, 0) : number_format($qTaxRate, 1);
                    @endphp
                    @if($qTaxRate > 0)
                        <span class="rate-value">Rate: Rs. {{ number_format($quotation->per_plate_price) }}/- + ({{ $qTaxStr }}% Tax)</span>
                    @else
                        <span class="rate-value">Rate: Rs. {{ number_format($quotation->per_plate_price) }}/-</span>
                    @endif
                </div>
            @endif
        </div>

        <!-- Commercial Estimate Table -->
        <table class="table table-bordered table-sm mb-3">
            <thead class="table-light">
                <tr>
                    <th>Description</th>
                    <th class="text-center" style="width: 110px;">Qty / Guests</th>
                    <th class="text-end" style="width: 130px;">Rate (PKR)</th>
                    <th class="text-end" style="width: 140px;">Amount (PKR)</th>
                </tr>
            </thead>
            <tbody>
                @if(!$quotation->no_food)
                    <tr>
                        <td>
                            <strong>{{ $quotation->package->package_name ?? 'Proposed Event Catering & Menu' }}</strong>
                        </td>
                        <td class="text-center font-monospace">{{ number_format($quotation->guest_count) }} pax</td>
                        <td class="text-end font-monospace">{{ number_format($quotation->per_plate_price, 2) }}</td>
                        <td class="text-end font-monospace fw-bold">{{ number_format($quotation->package_amount, 2) }}</td>
                    </tr>
                @else
                    <tr>
                        <td><strong>Hall Rental & Sitting Arrangement (No Food)</strong></td>
                        <td class="text-center font-monospace">{{ number_format($quotation->guest_count) }} pax</td>
                        <td class="text-end font-monospace">—</td>
                        <td class="text-end font-monospace fw-bold">0.00</td>
                    </tr>
                @endif

                <tr>
                    <td><strong>Venue Hall Charges</strong> ({{ $hallsText }})</td>
                    <td class="text-center">1 Shift</td>
                    <td class="text-end font-monospace">{{ number_format($quotation->hall_charges, 2) }}</td>
                    <td class="text-end font-monospace fw-bold">{{ number_format($quotation->hall_charges, 2) }}</td>
                </tr>

                @foreach($quotation->extraServices as $srv)
                    <tr>
                        <td>{{ $srv->service_name }}</td>
                        <td class="text-center font-monospace">{{ $srv->quantity }}</td>
                        <td class="text-end font-monospace">{{ number_format($srv->unit_price, 2) }}</td>
                        <td class="text-end font-monospace fw-bold">{{ number_format($srv->total_price, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <!-- Summary & Terms -->
        <div class="row g-3">
            <div class="col-7">
                @if($quotation->notes)
                    <div class="mb-2">
                        <strong class="small text-uppercase text-muted">Special Notes</strong>
                        <div class="small border rounded p-2 bg-light">{{ $quotation->notes }}</div>
                    </div>
                @endif
                @if($quotation->terms_and_conditions)
                    <div>
                        <strong class="small text-uppercase text-muted">Quotation Terms & Validity</strong>
                        <div class="small text-muted" style="white-space: pre-line;">{{ $quotation->terms_and_conditions }}</div>
                    </div>
                @endif
            </div>
            <div class="col-5">
                <table class="table table-sm table-borderless mb-0">
                    @if((float)$quotation->discount_amount > 0)
                        <tr class="text-danger">
                            <td>Discount:</td>
                            <td class="text-end font-monospace">- Rs. {{ number_format($quotation->discount_amount, 2) }}</td>
                        </tr>
                    @endif
                    <tr class="border-top">
                        <td>Subtotal:</td>
                        <td class="text-end font-monospace fw-semibold">Rs. {{ number_format($quotation->subtotal, 2) }}</td>
                    </tr>
                    <tr>
                        <td>Sales Tax ({{ number_format($quotation->tax_rate, 1) }}%):</td>
                        <td class="text-end font-monospace">Rs. {{ number_format($quotation->tax_amount, 2) }}</td>
                    </tr>
                    @if((float)$quotation->security_deposit > 0)
                        <tr>
                            <td>Refundable Security Deposit:</td>
                            <td class="text-end font-monospace">Rs. {{ number_format($quotation->security_deposit, 2) }}</td>
                        </tr>
                    @endif
                    <tr class="border-top border-2 border-primary">
                        <th class="text-primary fs-6">Estimated Total:</th>
                        <th class="text-end text-primary fs-6 font-monospace">Rs. {{ number_format($quotation->grand_total, 2) }}</th>
                    </tr>
                </table>
            </div>
        </div>

        <div class="row mt-5 pt-4 text-center small text-muted">
            <div class="col-6">
                <div class="border-top mx-4 pt-1">Prepared By ({{ $quotation->creator->name ?? 'Sales Staff' }})</div>
            </div>
            <div class="col-6">
                <div class="border-top mx-4 pt-1">Client Acceptance & Signature</div>
            </div>
        </div>
    </div>
</body>
</html>
