<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Takeaway Receipt - {{ $order->order_number }}</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 20px;
            color: #1e293b;
        }
        .toolbar {
            max-width: 720px;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }
        .btn {
            padding: 7px 14px;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #fff;
            cursor: pointer;
            font-size: 13px;
            text-decoration: none;
            color: #0f172a;
        }
        .btn-primary {
            background: #2c7be5;
            border-color: #2c7be5;
            color: #fff;
        }
        .receipt-sheet {
            max-width: 720px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 24px;
        }
        .receipt-sheet.thermal {
            max-width: 310px;
            padding: 12px;
            font-size: 12px;
        }
        .header {
            text-align: center;
            border-bottom: 1px dashed #cbd5e1;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }
        .header h2 {
            margin: 0 0 4px;
            font-size: 18px;
        }
        .meta {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 12px;
            margin-bottom: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 12px;
        }
        th, td {
            padding: 6px 4px;
            border-bottom: 1px solid #e2e8f0;
        }
        th {
            text-align: left;
            background: #f8fafc;
        }
        .text-right {
            text-align: right;
        }
        .totals {
            max-width: 280px;
            margin-left: auto;
            font-size: 13px;
        }
        .totals-row {
            display: flex;
            justify-content: space-between;
            padding: 3px 0;
        }
        .totals-row.grand {
            font-weight: 700;
            font-size: 15px;
            border-top: 1px dashed #94a3b8;
            margin-top: 4px;
            padding-top: 6px;
        }
        .footer {
            text-align: center;
            margin-top: 16px;
            border-top: 1px dashed #cbd5e1;
            padding-top: 10px;
            font-size: 11px;
            color: #64748b;
        }
        @media print {
            body {
                background: #fff;
                padding: 0;
            }
            .toolbar {
                display: none !important;
            }
            .receipt-sheet {
                border: none;
                border-radius: 0;
                margin: 0;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('takeaway.index') }}" class="btn">Back to Takeaway Sales</a>
        <div>
            <button type="button" class="btn" onclick="document.getElementById('receiptSheet').classList.toggle('thermal')">
                Toggle 80mm Thermal / A4
            </button>
            <button type="button" class="btn btn-primary" onclick="window.print()">Print Receipt</button>
        </div>
    </div>

    <div id="receiptSheet" class="receipt-sheet">
        <div class="header">
            <h2>{{ $order->marquee->name ?? 'MarqueeCMS' }}</h2>
            @if($order->branch)
                <div>{{ $order->branch->name }}</div>
                @if($order->branch->address || $order->branch->phone)
                    <div style="font-size: 11px; color: #64748b;">
                        {{ $order->branch->address }} {{ $order->branch->phone ? ' | ' . $order->branch->phone : '' }}
                    </div>
                @endif
            @endif
            <div style="margin-top: 6px; font-weight: 700;">{{ strtoupper($order->order_type) }} RECEIPT</div>
        </div>

        <div class="meta">
            <div>
                <div><strong>Order #:</strong> {{ $order->order_number }}</div>
                <div><strong>Date:</strong> {{ $order->order_date->format('d M Y') }}</div>
                @if($order->journalVoucher)
                    <div><strong>Voucher:</strong> {{ $order->journalVoucher->voucher_no }}</div>
                @endif
            </div>
            <div>
                <div><strong>Customer:</strong> {{ $order->customer_name }}</div>
                @if($order->customer_phone)
                    <div><strong>Phone:</strong> {{ $order->customer_phone }}</div>
                @endif
                <div><strong>Payment:</strong> {{ $order->payment_method }} ({{ $order->payment_status }})</div>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Item</th>
                    <th>Qty</th>
                    <th class="text-right">Rate</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($order->items as $item)
                    <tr>
                        <td>{{ $item->item_name }}</td>
                        <td>{{ rtrim(rtrim(number_format($item->quantity, 2), '0'), '.') }} {{ $item->unit }}</td>
                        <td class="text-right">{{ number_format($item->unit_price, 2) }}</td>
                        <td class="text-right">{{ number_format($item->line_total, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <div class="totals-row">
                <span>Subtotal:</span>
                <span>Rs. {{ number_format($order->subtotal, 2) }}</span>
            </div>
            @if($order->packaging_charges > 0)
                <div class="totals-row">
                    <span>Packaging:</span>
                    <span>Rs. {{ number_format($order->packaging_charges, 2) }}</span>
                </div>
            @endif
            @if($order->tax_amount > 0)
                <div class="totals-row">
                    <span>Tax ({{ number_format($order->tax_rate, 2) }}%):</span>
                    <span>Rs. {{ number_format($order->tax_amount, 2) }}</span>
                </div>
            @endif
            @if($order->discount_amount > 0)
                <div class="totals-row">
                    <span>Discount:</span>
                    <span>-Rs. {{ number_format($order->discount_amount, 2) }}</span>
                </div>
            @endif
            <div class="totals-row grand">
                <span>Grand Total:</span>
                <span>Rs. {{ number_format($order->grand_total, 2) }}</span>
            </div>
            <div class="totals-row">
                <span>Paid:</span>
                <span>Rs. {{ number_format($order->paid_amount, 2) }}</span>
            </div>
            @if($order->balance_due > 0)
                <div class="totals-row" style="font-weight: 700;">
                    <span>Balance Due:</span>
                    <span>Rs. {{ number_format($order->balance_due, 2) }}</span>
                </div>
            @endif
        </div>

        @if($order->notes)
            <div style="margin-top: 10px; font-size: 11px;"><strong>Notes:</strong> {{ $order->notes }}</div>
        @endif

        <div class="footer">
            Thank you for your order!
        </div>
    </div>
</body>
</html>
