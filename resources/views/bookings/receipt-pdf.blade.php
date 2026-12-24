<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payment Receipt - {{ $payment->payment_number ?: ('PAY-' . $payment->id) }}</title>
    <style>
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            font-size: 11px;
            line-height: 1.45;
            color: #1e293b;
            margin: 0;
            padding: 16px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header {
            border-bottom: 2px solid #0f766e;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .box {
            border: 1px solid #cbd5e1;
            padding: 10px;
            margin-bottom: 14px;
        }
        .items th, .items td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
        }
        .items th {
            background: #f1f5f9;
            text-align: left;
        }
        .text-right { text-align: right; }
    </style>
</head>
<body>
@php
    $marquee = $booking?->marquee;
    $branch = $booking?->effective_branch ?? $booking?->branch;
    $grandTotal = (float) ($booking?->finalBill?->grand_total ?? $booking?->grand_total ?? 0);
    $totalPaid = (float) ($booking?->total_paid ?? 0);
    $balance = max(0.00, $grandTotal - $totalPaid);
    $payNo = $payment->payment_number ?: ('PAY-' . $payment->id);
@endphp

<table class="header">
    <tr>
        <td style="width: 60%; vertical-align: top;">
            <div style="font-size: 18px; font-weight: bold; color: #0f766e; text-transform: uppercase;">
                {{ $marquee->name ?? 'Royal Event Marquee' }}
            </div>
            @if($branch)
                <div><strong>{{ $branch->name }}</strong></div>
                <div>{{ $branch->address ? $branch->address . ', ' : '' }}{{ $branch->city ?? '' }}</div>
                @if($branch->phone || ($marquee->phone ?? null))
                    <div>Phone: {{ $branch->phone ?: $marquee->phone }}</div>
                @endif
            @endif
        </td>
        <td style="width: 40%; text-align: right; vertical-align: top;">
            <div style="font-size: 16px; font-weight: bold; text-transform: uppercase;">Payment Receipt</div>
            <div><strong>Receipt #:</strong> {{ $payNo }}</div>
            <div><strong>Date:</strong> {{ $payment->payment_date ? $payment->payment_date->format('d-M-Y') : '—' }}</div>
            <div><strong>Status:</strong> {{ ucfirst(str_replace('_', ' ', $payment->status)) }}</div>
        </td>
    </tr>
</table>

<div class="box">
    <div><strong>Received From:</strong> {{ $booking?->customer?->full_name ?? 'Valued Customer' }}</div>
    <div><strong>Phone:</strong> {{ $booking?->customer?->phone_number ?? '—' }}</div>
    <div><strong>Booking Reference:</strong> #{{ $booking?->booking_number ?? '—' }} ({{ $booking?->booking_date ? $booking->booking_date->format('d-M-Y') : '—' }})</div>
</div>

<table class="items" style="margin-bottom: 14px;">
    <thead>
        <tr>
            <th>Payment Type</th>
            <th>Method / Reference</th>
            <th class="text-right">Amount Received (PKR)</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ ucfirst(str_replace('_', ' ', $payment->payment_type ?? 'advance')) }}</td>
            <td>
                {{ $payment->payment_method ?? 'Cash' }}
                @if($payment->transaction_reference || $payment->cheque_number)
                    ({{ $payment->transaction_reference ?: ('Chq: ' . $payment->cheque_number) }})
                @endif
            </td>
            <td class="text-right" style="font-size: 13px; font-weight: bold;">Rs. {{ number_format((float) $payment->amount, 2) }}</td>
        </tr>
    </tbody>
</table>

<div class="box">
    <table>
        <tr>
            <td>Total Booking Invoice Amount:</td>
            <td class="text-right"><strong>Rs. {{ number_format($grandTotal, 2) }}</strong></td>
        </tr>
        <tr>
            <td>Total Payments Received to Date:</td>
            <td class="text-right" style="color: #0f766e;"><strong>Rs. {{ number_format($totalPaid, 2) }}</strong></td>
        </tr>
        <tr>
            <td style="border-top: 1px solid #cbd5e1; padding-top: 5px;"><strong>Remaining Balance Due:</strong></td>
            <td class="text-right" style="border-top: 1px solid #cbd5e1; padding-top: 5px; font-size: 13px; color: #b91c1c;"><strong>Rs. {{ number_format($balance, 2) }}</strong></td>
        </tr>
    </table>
</div>
</body>
</html>
