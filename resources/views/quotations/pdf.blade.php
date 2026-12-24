<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Booking Quotation - {{ $quotation->quotation_number }}</title>
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.4;
            color: #1e293b;
            margin: 0;
            padding: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table {
            border-bottom: 2px solid #0056b3;
            margin-bottom: 14px;
            padding-bottom: 8px;
        }
        .brand-title {
            font-size: 18px;
            font-weight: bold;
            color: #0056b3;
            text-transform: uppercase;
            margin: 0 0 3px 0;
        }
        .doc-title {
            font-size: 16px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            text-transform: uppercase;
            margin: 0 0 4px 0;
        }
        .box {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 8px;
        }
        .items-table th, .items-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 7px;
        }
        .items-table th {
            background: #f1f5f9;
            text-align: left;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .menu-block {
            border: 1px solid #cbd5e1;
            padding: 8px 10px;
            margin-bottom: 12px;
        }
        .rate-line {
            margin-top: 6px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            font-size: 13px;
            font-weight: bold;
            color: #004085;
        }
    </style>
</head>
<body>
@php
    $marquee = $quotation->marquee;
    $branch = $quotation->branch;
    $hallsText = $quotation->halls->isNotEmpty()
        ? $quotation->halls->pluck('hall_name')->implode(', ')
        : ($quotation->hall->hall_name ?? 'Event Hall');
    $qTaxRate = (float) ($quotation->tax_rate ?? 0);
    $qTaxStr = floor($qTaxRate) == $qTaxRate ? number_format($qTaxRate, 0) : number_format($qTaxRate, 1);
@endphp

<table class="header-table">
    <tr>
        <td style="width: 60%; vertical-align: top;">
            <div class="brand-title">{{ $marquee->name ?? 'Royal Event Marquee' }}</div>
            @if($branch)
                <div><strong>{{ $branch->name }}</strong></div>
                <div>{{ $branch->address ? $branch->address . ', ' : '' }}{{ $branch->city ?? '' }}</div>
                @if($branch->phone || ($marquee->phone ?? null))
                    <div>Phone: {{ $branch->phone ?: $marquee->phone }}</div>
                @endif
            @endif
        </td>
        <td style="width: 40%; vertical-align: top; text-align: right;">
            <div class="doc-title">Booking Quotation</div>
            <div><strong>Quote #:</strong> {{ $quotation->quotation_number }}</div>
            <div><strong>Date:</strong> {{ $quotation->quotation_date->format('d-M-Y') }}</div>
            <div style="color: #b91c1c;"><strong>Valid Until:</strong> {{ $quotation->valid_until->format('d-M-Y') }}</div>
        </td>
    </tr>
</table>

<table style="margin-bottom: 12px;">
    <tr>
        <td class="box" style="width: 49%; vertical-align: top;">
            <div style="font-size: 9px; text-transform: uppercase; color: #64748b; font-weight: bold;">Prepared For</div>
            <div style="font-size: 13px; font-weight: bold;">{{ $quotation->client_name }}</div>
            <div>Phone: {{ $quotation->client_phone }}</div>
            @if($quotation->client_email)<div>Email: {{ $quotation->client_email }}</div>@endif
            <div>City: {{ $quotation->client_city ?? '—' }}</div>
        </td>
        <td style="width: 2%;"></td>
        <td class="box" style="width: 49%; vertical-align: top;">
            <div style="font-size: 9px; text-transform: uppercase; color: #64748b; font-weight: bold;">Event Summary</div>
            <div><strong>Date:</strong> {{ $quotation->event_date->format('l, d M Y') }}</div>
            <div><strong>Event Type:</strong> {{ $quotation->eventType->event_type_name ?? 'Event' }}</div>
            <div><strong>Hall(s):</strong> {{ $hallsText }}</div>
            <div><strong>Slot:</strong> {{ $quotation->slot->slot_name ?? 'Flexible' }} | <strong>Guests:</strong> {{ number_format($quotation->guest_count) }}</div>
        </td>
    </tr>
</table>

<div class="menu-block">
    <div style="font-weight: bold; text-transform: uppercase; margin-bottom: 4px;">
        Menu @if($quotation->package) — {{ $quotation->package->package_name }} @endif
    </div>
    @if($quotation->menuItems->isNotEmpty())
        <ol style="margin: 0; padding-left: 18px;">
            @foreach($quotation->menuItems as $item)
                <li style="margin-bottom: 2px;">
                    <strong>{{ $item->item_name }}</strong>
                    @if(!empty($item->pivot->managed_by_host))
                        <span style="color: #b91c1c; font-weight: bold;">(By Host)</span>
                    @endif
                    @if(!empty($item->pivot->custom_note))
                        <span style="color: #475569; font-style: italic;">— ({{ $item->pivot->custom_note }})</span>
                    @endif
                </li>
            @endforeach
        </ol>
    @else
        <div>No dishes attached.</div>
    @endif

    @if(!$quotation->no_food)
        <div class="rate-line">
            @if($qTaxRate > 0)
                Rate: Rs. {{ number_format($quotation->per_plate_price) }}/- + ({{ $qTaxStr }}% Tax)
            @else
                Rate: Rs. {{ number_format($quotation->per_plate_price) }}/-
            @endif
        </div>
    @endif
</div>

<table class="items-table" style="margin-bottom: 12px;">
    <thead>
        <tr>
            <th>Description</th>
            <th class="text-center" style="width: 90px;">Qty / Pax</th>
            <th class="text-right" style="width: 110px;">Rate (PKR)</th>
            <th class="text-right" style="width: 120px;">Amount (PKR)</th>
        </tr>
    </thead>
    <tbody>
        @if(!$quotation->no_food)
            <tr>
                <td><strong>{{ $quotation->package->package_name ?? 'Catering & Menu Package' }}</strong></td>
                <td class="text-center">{{ number_format($quotation->guest_count) }} pax</td>
                <td class="text-right">{{ number_format($quotation->per_plate_price, 2) }}</td>
                <td class="text-right"><strong>{{ number_format($quotation->package_amount, 2) }}</strong></td>
            </tr>
        @endif
        <tr>
            <td><strong>Venue Hall Charges</strong> ({{ $hallsText }})</td>
            <td class="text-center">1 Shift</td>
            <td class="text-right">{{ number_format($quotation->hall_charges, 2) }}</td>
            <td class="text-right"><strong>{{ number_format($quotation->hall_charges, 2) }}</strong></td>
        </tr>
        @foreach($quotation->extraServices as $srv)
            <tr>
                <td>{{ $srv->service_name }}</td>
                <td class="text-center">{{ $srv->quantity }}</td>
                <td class="text-right">{{ number_format($srv->unit_price, 2) }}</td>
                <td class="text-right"><strong>{{ number_format($srv->total_price, 2) }}</strong></td>
            </tr>
        @endforeach
    </tbody>
</table>

<table>
    <tr>
        <td style="width: 58%; vertical-align: top; padding-right: 12px;">
            @if($quotation->terms_and_conditions)
                <div style="font-weight: bold; margin-bottom: 3px;">Terms & Validity</div>
                <div style="color: #475569; white-space: pre-line;">{{ $quotation->terms_and_conditions }}</div>
            @endif
        </td>
        <td style="width: 42%; vertical-align: top;">
            <table>
                @if((float)$quotation->discount_amount > 0)
                    <tr>
                        <td>Discount:</td>
                        <td class="text-right" style="color: #b91c1c;">- Rs. {{ number_format($quotation->discount_amount, 2) }}</td>
                    </tr>
                @endif
                <tr>
                    <td>Subtotal:</td>
                    <td class="text-right"><strong>Rs. {{ number_format($quotation->subtotal, 2) }}</strong></td>
                </tr>
                <tr>
                    <td>Sales Tax ({{ number_format($quotation->tax_rate, 1) }}%):</td>
                    <td class="text-right">Rs. {{ number_format($quotation->tax_amount, 2) }}</td>
                </tr>
                @if((float)$quotation->security_deposit > 0)
                    <tr>
                        <td>Security Deposit:</td>
                        <td class="text-right">Rs. {{ number_format($quotation->security_deposit, 2) }}</td>
                    </tr>
                @endif
                <tr>
                    <td style="border-top: 2px solid #0056b3; padding-top: 4px; font-size: 13px; font-weight: bold; color: #0056b3;">Estimated Total:</td>
                    <td class="text-right" style="border-top: 2px solid #0056b3; padding-top: 4px; font-size: 13px; font-weight: bold; color: #0056b3;">Rs. {{ number_format($quotation->grand_total, 2) }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
