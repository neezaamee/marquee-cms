<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Vendor Ledger - {{ $vendor->name }}</title>
    <style>
        @page {
            margin: 24px 28px 32px 28px;
            size: a4 portrait;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', Arial, sans-serif;
            font-size: 11px;
            line-height: 1.4;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table {
            border-bottom: 2.5px solid #1e3a8a;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .company-title {
            font-size: 18px;
            font-weight: bold;
            color: #1e3a8a;
            text-transform: uppercase;
            margin: 0 0 3px 0;
        }
        .doc-title {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            text-align: right;
            text-transform: uppercase;
            margin: 0 0 4px 0;
        }
        .info-box {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 8px 10px;
            margin-bottom: 12px;
        }
        .ledger-table th, .ledger-table td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            font-size: 10px;
        }
        .ledger-table th {
            background: #f1f5f9;
            font-weight: bold;
            text-align: left;
            color: #0f172a;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .summary-box {
            margin-top: 12px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 8px 10px;
        }
    </style>
</head>
<body>
<table class="header-table">
    <tr>
        <td style="width: 60%; vertical-align: top;">
            <div class="company-title">{{ $marquee->name ?? config('app.name', 'MarqueeCMS') }}</div>
            @if($marquee?->address || $marquee?->phone)
                <div style="font-size: 10px; color: #475569;">
                    {{ $marquee->address ? $marquee->address : '' }}
                    @if($marquee->phone) • Phone: {{ $marquee->phone }} @endif
                </div>
            @endif
        </td>
        <td style="width: 40%; vertical-align: top; text-align: right;">
            <div class="doc-title">Service Provider Ledger</div>
            <div style="font-size: 10px;"><strong>Period:</strong> {{ $periodLabel ?? 'All Records' }}</div>
            <div style="font-size: 10px;"><strong>Generated:</strong> {{ now()->format('d-M-Y h:i A') }}</div>
        </td>
    </tr>
</table>

<div class="info-box">
    <table>
        <tr>
            <td style="width: 60%; vertical-align: top;">
                <div style="font-weight: bold; font-size: 12px;">{{ $vendor->name }}</div>
                <div>Code: <strong>{{ $vendor->vendor_code }}</strong> | Type: {{ $vendor->vendor_type ?? 'Service Provider' }}</div>
                @if($vendor->phone)<div>Phone: {{ $vendor->phone }}</div>@endif
            </td>
            <td style="width: 40%; vertical-align: top; text-align: right;">
                <div style="font-size: 10px; color: #475569;">Closing Net Balance</div>
                <div style="font-size: 14px; font-weight: bold; color: {{ $closingBalance > 0 ? '#b91c1c' : ($closingBalance < 0 ? '#1d4ed8' : '#15803d') }};">
                    Rs. {{ number_format(abs($closingBalance), 2) }}
                    <span style="font-size: 10px;">
                        {{ $closingBalance > 0 ? '(Payable to Provider)' : ($closingBalance < 0 ? '(Receivable from Provider)' : '(Settled)') }}
                    </span>
                </div>
            </td>
        </tr>
    </table>
</div>

<table class="ledger-table">
    <thead>
        <tr>
            <th style="width: 72px;">Date</th>
            <th style="width: 90px;">Ref #</th>
            <th>Booking / Description</th>
            <th class="text-right" style="width: 78px;">Sale</th>
            <th class="text-right" style="width: 78px;">Commission</th>
            <th class="text-right" style="width: 78px;">Payout</th>
            <th class="text-right" style="width: 85px;">Balance</th>
        </tr>
    </thead>
    <tbody>
        @forelse($ledgers as $entry)
            <tr>
                <td>{{ $entry->transaction_date ? $entry->transaction_date->format('d-M-Y') : '—' }}</td>
                <td><strong>{{ $entry->reference_number ?: '—' }}</strong></td>
                <td>
                    @if($entry->booking)
                        <strong>#{{ $entry->booking->booking_number }}</strong>
                        @if($entry->booking->customer) ({{ $entry->booking->customer->full_name }}) @endif
                        <br>
                    @endif
                    <span style="color: #475569;">{{ $entry->description ?: '—' }}</span>
                </td>
                <td class="text-right">{{ $entry->sale_amount > 0 ? number_format((float) $entry->sale_amount, 2) : '—' }}</td>
                <td class="text-right" style="color: #b45309;">{{ $entry->commission_amount > 0 ? number_format((float) $entry->commission_amount, 2) : '—' }}</td>
                <td class="text-right" style="color: #15803d;">{{ $entry->payment_amount > 0 ? number_format((float) $entry->payment_amount, 2) : '—' }}</td>
                <td class="text-right"><strong>{{ number_format((float) $entry->running_balance, 2) }}</strong></td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="text-center" style="padding: 16px; color: #64748b;">No ledger entries found for the selected period.</td>
            </tr>
        @endforelse
    </tbody>
</table>

<div class="summary-box">
    <table>
        <tr>
            <td><strong>Total Sales Credited:</strong> Rs. {{ number_format((float) $totalSaleAmount, 2) }}</td>
            <td><strong>Total Commission:</strong> Rs. {{ number_format((float) $totalCommissionAmount, 2) }}</td>
            <td class="text-right"><strong>Total Payouts:</strong> Rs. {{ number_format((float) $totalPaymentAmount, 2) }}</td>
        </tr>
    </table>
</div>
</body>
</html>
