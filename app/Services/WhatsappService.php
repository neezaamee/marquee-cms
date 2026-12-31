<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Customer;
use App\Models\Marquee;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\Vendor;
use App\Models\VendorLedger;
use App\Models\WhatsappLog;
use App\Models\WhatsappSetting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;

class WhatsappService
{
    public function getSetting(int $marqueeId): ?WhatsappSetting
    {
        return WhatsappSetting::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->first();
    }

    /**
     * Format phone number to E.164 digits without leading '+' (e.g. 923001234567).
     */
    public function formatPhone(?string $phone, string $countryCode = '92'): ?string
    {
        if (empty($phone)) {
            return null;
        }

        $digits = preg_replace('/[^0-9]/', '', $phone);
        if (empty($digits)) {
            return null;
        }

        $cc = preg_replace('/[^0-9]/', '', $countryCode) ?: '92';

        if (str_starts_with($digits, '00')) {
            return substr($digits, 2);
        }

        if ($cc === '92') {
            return PhoneNumberService::toInternational($phone);
        }

        if (str_starts_with($digits, '0')) {
            return $cc . substr($digits, 1);
        }

        if (str_starts_with($digits, $cc)) {
            return $digits;
        }

        return $cc . $digits;
    }

    public function buildWaMeUrl(?string $phone, string $message, string $countryCode = '92'): string
    {
        $cleanPhone = $this->formatPhone($phone, $countryCode);
        $encoded = urlencode($message);

        return $cleanPhone
            ? "https://wa.me/{$cleanPhone}?text={$encoded}"
            : "https://api.whatsapp.com/send?text={$encoded}";
    }

    /**
     * Generate signed temporary PDF download links (valid for 7 days).
     */
    public function signedQuotationPdfUrl(Quotation $quotation): string
    {
        return URL::temporarySignedRoute('quotations.signed-pdf', now()->addDays(7), [
            'quotation' => $quotation->id,
        ]);
    }

    public function signedBookingPdfUrl(Booking $booking): string
    {
        return URL::temporarySignedRoute('bookings.signed-pdf', now()->addDays(7), [
            'booking' => $booking->id,
        ]);
    }

    public function signedPaymentReceiptPdfUrl(BookingPayment $payment): string
    {
        return URL::temporarySignedRoute('payments.signed-pdf', now()->addDays(7), [
            'payment' => $payment->id,
        ]);
    }

    public function signedVendorLedgerPdfUrl(Vendor $vendor, ?string $dateFrom = null, ?string $dateTo = null): string
    {
        $params = ['vendor' => $vendor->id];
        if (! empty($dateFrom)) {
            $params['date_from'] = $dateFrom;
        }
        if (! empty($dateTo)) {
            $params['date_to'] = $dateTo;
        }

        return URL::temporarySignedRoute('vendors.ledger.signed-pdf', now()->addDays(7), $params);
    }

    public function signedSupplierLedgerPdfUrl(Supplier $supplier): string
    {
        return URL::temporarySignedRoute('suppliers.ledger.signed-pdf', now()->addDays(7), [
            'supplier' => $supplier->id,
        ]);
    }

    /**
     * Message builders.
     */
    public function buildQuotationMessage(Quotation $quotation, ?string $pdfUrl = null): string
    {
        $quotation->loadMissing(['marquee', 'branch', 'hall', 'halls', 'slot']);
        $marqueeName = $quotation->marquee->name ?? 'Royal Event Marquee';
        $hallsText = $quotation->halls->isNotEmpty()
            ? $quotation->halls->pluck('hall_name')->implode(', ')
            : ($quotation->hall->hall_name ?? 'Event Hall');

        $lines = [
            "Assalam-o-Alaikum {$quotation->client_name},",
            "Thank you for your inquiry with *{$marqueeName}*.",
            '',
            "*Event Quotation #{$quotation->quotation_number}*",
            '• Event Date: ' . $quotation->event_date->format('D, d M Y'),
            "• Hall: {$hallsText}",
            '• Guests: ' . number_format($quotation->guest_count) . ' pax',
            '• Rate / Plate: ' . ($quotation->no_food ? 'Sitting Only' : 'Rs. ' . number_format((float) $quotation->per_plate_price, 0)),
            '• Estimated Total: *Rs. ' . number_format((float) $quotation->grand_total, 2) . '*',
            '• Valid Until: ' . $quotation->valid_until->format('d-M-Y'),
        ];

        if ($pdfUrl) {
            $lines[] = '';
            $lines[] = "View / Download Quotation PDF: {$pdfUrl}";
        }

        $lines[] = '';
        $lines[] = 'Please let us know if you would like to confirm this booking.';

        return implode("\n", $lines);
    }

    public function buildBookingInvoiceMessage(Booking $booking, ?string $pdfUrl = null): string
    {
        $booking->loadMissing(['marquee', 'customer', 'hall', 'halls', 'finalBill']);
        $marqueeName = $booking->marquee->name ?? 'Royal Event Marquee';
        $clientName = $booking->customer->full_name ?? 'Valued Client';
        $grandTotal = (float) ($booking->finalBill->grand_total ?? $booking->grand_total ?? 0);
        $totalPaid = (float) ($booking->total_paid ?? 0);
        $balanceDue = max(0.00, $grandTotal - $totalPaid);

        $lines = [
            "Assalam-o-Alaikum {$clientName},",
            "Here is your event invoice summary from *{$marqueeName}*:",
            '',
            "*Booking Invoice #{$booking->booking_number}*",
            '• Event Date: ' . ($booking->booking_date ? $booking->booking_date->format('D, d M Y') : '—'),
            '• Guests: ' . number_format($booking->effective_guest_count) . ' pax',
            '• Total Bill: *Rs. ' . number_format($grandTotal, 2) . '*',
            '• Paid / Advance: Rs. ' . number_format($totalPaid, 2),
            '• Outstanding Balance: *Rs. ' . number_format($balanceDue, 2) . '*',
        ];

        if ($pdfUrl) {
            $lines[] = '';
            $lines[] = "Download Invoice PDF: {$pdfUrl}";
        }

        return implode("\n", $lines);
    }

    public function buildPaymentReceiptMessage(BookingPayment $payment, ?string $pdfUrl = null): string
    {
        $payment->loadMissing(['booking.marquee', 'booking.customer']);
        $booking = $payment->booking;
        $marqueeName = $booking?->marquee?->name ?? 'Royal Event Marquee';
        $clientName = $booking?->customer?->full_name ?? 'Valued Client';
        $grandTotal = (float) ($booking?->finalBill?->grand_total ?? $booking?->grand_total ?? 0);
        $totalPaid = (float) ($booking?->total_paid ?? 0);
        $remaining = max(0.00, $grandTotal - $totalPaid);
        $payNo = $payment->payment_number ?: ('PAY-' . $payment->id);

        $lines = [
            "Assalam-o-Alaikum {$clientName},",
            "We acknowledge with thanks receipt of your payment at *{$marqueeName}*:",
            '',
            "*Payment Receipt #{$payNo}*",
            '• Booking #: ' . ($booking?->booking_number ?? '—'),
            '• Payment Date: ' . ($payment->payment_date ? $payment->payment_date->format('d-M-Y') : '—'),
            '• Method: ' . ($payment->payment_method ?? 'Cash'),
            '• Amount Received: *Rs. ' . number_format((float) $payment->amount, 2) . '*',
            '• Status: ' . ucfirst(str_replace('_', ' ', $payment->status)),
            '• Total Paid to Date: Rs. ' . number_format($totalPaid, 2),
            '• Remaining Balance: *Rs. ' . number_format($remaining, 2) . '*',
        ];

        if ($pdfUrl) {
            $lines[] = '';
            $lines[] = "Download Receipt PDF: {$pdfUrl}";
        }

        return implode("\n", $lines);
    }

    public function buildBalanceReminderMessage(Booking $booking, ?string $pdfUrl = null): string
    {
        $booking->loadMissing(['marquee', 'customer', 'finalBill']);
        $marqueeName = $booking->marquee->name ?? 'Royal Event Marquee';
        $clientName = $booking->customer->full_name ?? 'Valued Client';
        $grandTotal = (float) ($booking->finalBill->grand_total ?? $booking->grand_total ?? 0);
        $totalPaid = (float) ($booking->total_paid ?? 0);
        $balanceDue = max(0.00, $grandTotal - $totalPaid);

        $lines = [
            "Assalam-o-Alaikum {$clientName},",
            "Gentle reminder regarding your event account with *{$marqueeName}*:",
            '',
            "• Booking #: *{$booking->booking_number}*",
            '• Event Date: ' . ($booking->booking_date ? $booking->booking_date->format('d-M-Y') : '—'),
            '• Total Contract Amount: Rs. ' . number_format($grandTotal, 2),
            '• Advance / Payments Received: Rs. ' . number_format($totalPaid, 2),
            '• *Outstanding Balance Due: Rs. ' . number_format($balanceDue, 2) . '*',
        ];

        if ($pdfUrl) {
            $lines[] = '';
            $lines[] = "View Invoice PDF: {$pdfUrl}";
        }

        $lines[] = '';
        $lines[] = 'Thank you for choosing us!';

        return implode("\n", $lines);
    }

    public function buildCustomerBalanceMessage(Customer $customer): string
    {
        $customer->loadMissing('marquee');
        $marqueeName = $customer->marquee->name ?? 'Royal Event Marquee';
        $balance = (float) ($customer->outstanding_balance ?? 0);

        $lines = [
            "Assalam-o-Alaikum {$customer->full_name},",
            "Account statement summary from *{$marqueeName}*:",
            '',
            '• Total Billed: Rs. ' . number_format((float) ($customer->total_billed_amount ?? 0), 2),
            '• Total Paid / Advances: Rs. ' . number_format((float) ($customer->total_paid_amount ?? 0), 2),
            '• *Net Outstanding Balance: Rs. ' . number_format($balance, 2) . '*',
            '',
            'Kindly contact our accounts desk for any clarification.',
        ];

        return implode("\n", $lines);
    }

    public function buildVendorLedgerMessage(Vendor $vendor, float $closingBalance, ?string $pdfUrl = null): string
    {
        $vendor->loadMissing('marquee');
        $marqueeName = $vendor->marquee->name ?? 'Royal Event Marquee';
        $balLabel = $closingBalance > 0
            ? 'Payable to You'
            : ($closingBalance < 0 ? 'Commission Receivable from You' : 'Settled');

        $lines = [
            "Assalam-o-Alaikum {$vendor->name},",
            "Here is your Service Provider Financial Ledger Statement from *{$marqueeName}*:",
            '',
            "• Provider Code: {$vendor->vendor_code}",
            '• Closing Balance: *Rs. ' . number_format(abs($closingBalance), 2) . "* ({$balLabel})",
        ];

        if ($pdfUrl) {
            $lines[] = '';
            $lines[] = "Download Ledger PDF: {$pdfUrl}";
        }

        return implode("\n", $lines);
    }

    public function buildSupplierLedgerMessage(Supplier $supplier, ?string $pdfUrl = null): string
    {
        $supplier->loadMissing('marquee');
        $marqueeName = $supplier->marquee->name ?? 'Royal Event Marquee';

        $lines = [
            "Assalam-o-Alaikum {$supplier->name},",
            "Here is your Supplier Ledger Statement from *{$marqueeName}*:",
            '',
            '• Supplier Code: ' . ($supplier->supplier_code ?? '—'),
            '• Outstanding Balance: *Rs. ' . number_format((float) $supplier->current_balance, 2) . '*',
        ];

        if ($pdfUrl) {
            $lines[] = '';
            $lines[] = "Download Ledger PDF: {$pdfUrl}";
        }

        return implode("\n", $lines);
    }

    /**
     * Build Vendor ledger PDF data & render binary.
     */
    public function buildVendorLedgerPdfPayload(Vendor $vendor, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $query = VendorLedger::withoutGlobalScope('tenant')
            ->where('vendor_id', $vendor->id)
            ->with(['sale', 'booking.customer']);

        if (! empty($dateFrom)) {
            $query->whereDate('transaction_date', '>=', $dateFrom);
        }
        if (! empty($dateTo)) {
            $query->whereDate('transaction_date', '<=', $dateTo);
        }

        $ledgers = $query->orderBy('transaction_date', 'asc')->orderBy('id', 'asc')->get();
        $marquee = $vendor->marquee ?? Marquee::find($vendor->marquee_id);

        $fromStr = $dateFrom ? \Carbon\Carbon::parse($dateFrom)->format('d-M-Y') : 'Beginning';
        $toStr = $dateTo ? \Carbon\Carbon::parse($dateTo)->format('d-M-Y') : 'Current';
        $periodLabel = ($dateFrom || $dateTo) ? "{$fromStr} to {$toStr}" : 'All Records';

        $totalSaleAmount = (float) $ledgers->sum('sale_amount');
        $totalCommissionAmount = (float) $ledgers->sum('commission_amount');
        $totalPaymentAmount = (float) $ledgers->sum('payment_amount');
        $closingBalance = $ledgers->isNotEmpty()
            ? (float) $ledgers->last()->running_balance
            : (float) $vendor->current_balance;

        $pdfBinary = Pdf::loadView('vendors.ledger-pdf', compact(
            'vendor',
            'ledgers',
            'marquee',
            'periodLabel',
            'totalSaleAmount',
            'totalCommissionAmount',
            'totalPaymentAmount',
            'closingBalance'
        ))->setPaper('a4', 'portrait')->output();

        return [
            'binary' => $pdfBinary,
            'closingBalance' => $closingBalance,
        ];
    }

    /**
     * High-level dispatch helpers.
     */
    public function sendQuotation(Quotation $quotation, ?int $userId = null): array
    {
        $pdfUrl = $this->signedQuotationPdfUrl($quotation);
        $message = $this->buildQuotationMessage($quotation, $pdfUrl);

        $quotation->load(['marquee', 'branch', 'eventType', 'hall', 'halls', 'slot', 'package', 'menuItems', 'extraServices', 'creator']);
        $pdfBinary = Pdf::loadView('quotations.pdf', compact('quotation'))
            ->setPaper('a4', 'portrait')
            ->output();

        return $this->dispatch(
            marqueeId: (int) $quotation->marquee_id,
            branchId: (int) $quotation->branch_id,
            recipientPhone: $quotation->client_phone,
            recipientName: $quotation->client_name,
            documentType: 'quotation',
            referenceType: Quotation::class,
            referenceId: (int) $quotation->id,
            message: $message,
            pdfBinary: $pdfBinary,
            pdfFilename: 'Quotation_' . $quotation->quotation_number . '.pdf',
            userId: $userId
        );
    }

    public function sendBookingInvoice(Booking $booking, ?int $userId = null): array
    {
        $booking->load(['customer', 'hall', 'halls', 'slot', 'package', 'eventType', 'extraServices', 'menuItems', 'branch', 'marquee', 'hall.branch', 'payments', 'finalBill.extraServices', 'vendorSales.service', 'vendorSales.vendor']);
        $pdfUrl = $this->signedBookingPdfUrl($booking);
        $message = $this->buildBookingInvoiceMessage($booking, $pdfUrl);

        $pdfBinary = Pdf::loadView('bookings.pdf', compact('booking'))
            ->setPaper('a4', 'portrait')
            ->output();

        return $this->dispatch(
            marqueeId: (int) $booking->marquee_id,
            branchId: $booking->branch_id ? (int) $booking->branch_id : null,
            recipientPhone: $booking->customer?->alternate_phone ?: $booking->customer?->phone_number,
            recipientName: $booking->customer?->full_name,
            documentType: 'booking_invoice',
            referenceType: Booking::class,
            referenceId: (int) $booking->id,
            message: $message,
            pdfBinary: $pdfBinary,
            pdfFilename: 'Booking_Invoice_' . $booking->booking_number . '.pdf',
            userId: $userId
        );
    }

    public function sendPaymentReceipt(BookingPayment $payment, ?int $userId = null): array
    {
        $payment->load(['booking.customer', 'booking.hall', 'booking.halls', 'booking.slot', 'booking.branch', 'booking.marquee', 'booking.finalBill']);
        $booking = $payment->booking;
        $pdfUrl = $this->signedPaymentReceiptPdfUrl($payment);
        $message = $this->buildPaymentReceiptMessage($payment, $pdfUrl);

        $pdfBinary = Pdf::loadView('bookings.receipt-pdf', compact('payment', 'booking'))
            ->setPaper('a4', 'portrait')
            ->output();

        $payNo = $payment->payment_number ?: ('PAY-' . $payment->id);

        return $this->dispatch(
            marqueeId: (int) ($booking->marquee_id ?? $payment->marquee_id ?? 0),
            branchId: $booking?->branch_id ? (int) $booking->branch_id : null,
            recipientPhone: $booking?->customer?->alternate_phone ?: $booking?->customer?->phone_number,
            recipientName: $booking?->customer?->full_name,
            documentType: 'payment_receipt',
            referenceType: BookingPayment::class,
            referenceId: (int) $payment->id,
            message: $message,
            pdfBinary: $pdfBinary,
            pdfFilename: 'Payment_Receipt_' . $payNo . '.pdf',
            userId: $userId
        );
    }

    public function sendBalanceReminder(Booking $booking, ?int $userId = null): array
    {
        $booking->loadMissing(['customer', 'marquee', 'finalBill']);
        $pdfUrl = $this->signedBookingPdfUrl($booking);
        $message = $this->buildBalanceReminderMessage($booking, $pdfUrl);

        return $this->dispatch(
            marqueeId: (int) $booking->marquee_id,
            branchId: $booking->branch_id ? (int) $booking->branch_id : null,
            recipientPhone: $booking->customer?->alternate_phone ?: $booking->customer?->phone_number,
            recipientName: $booking->customer?->full_name,
            documentType: 'balance_reminder',
            referenceType: Booking::class,
            referenceId: (int) $booking->id,
            message: $message,
            pdfBinary: null,
            pdfFilename: null,
            userId: $userId
        );
    }

    public function sendCustomerBalanceReminder(Customer $customer, int $marqueeId, ?int $userId = null): array
    {
        $message = $this->buildCustomerBalanceMessage($customer);

        return $this->dispatch(
            marqueeId: $marqueeId,
            branchId: null,
            recipientPhone: $customer->alternate_phone ?: $customer->phone_number,
            recipientName: $customer->full_name,
            documentType: 'balance_reminder',
            referenceType: Customer::class,
            referenceId: (int) $customer->id,
            message: $message,
            pdfBinary: null,
            pdfFilename: null,
            userId: $userId
        );
    }

    public function sendVendorLedger(Vendor $vendor, ?string $dateFrom = null, ?string $dateTo = null, ?int $userId = null): array
    {
        $pdfData = $this->buildVendorLedgerPdfPayload($vendor, $dateFrom, $dateTo);
        $pdfUrl = $this->signedVendorLedgerPdfUrl($vendor, $dateFrom, $dateTo);
        $message = $this->buildVendorLedgerMessage($vendor, $pdfData['closingBalance'], $pdfUrl);

        return $this->dispatch(
            marqueeId: (int) $vendor->marquee_id,
            branchId: $vendor->branch_id ? (int) $vendor->branch_id : null,
            recipientPhone: $vendor->alternate_phone ?: $vendor->phone,
            recipientName: $vendor->name,
            documentType: 'vendor_ledger',
            referenceType: Vendor::class,
            referenceId: (int) $vendor->id,
            message: $message,
            pdfBinary: $pdfData['binary'],
            pdfFilename: 'Vendor_Ledger_' . ($vendor->vendor_code ?: $vendor->id) . '.pdf',
            userId: $userId
        );
    }

    public function sendSupplierLedger(Supplier $supplier, ?int $userId = null): array
    {
        $marquee = $supplier->marquee ?? Marquee::find($supplier->marquee_id);
        $ledgers = SupplierLedger::where('supplier_id', $supplier->id)
            ->with('purchaseInvoice')
            ->orderBy('transaction_date', 'asc')
            ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END ASC")
            ->orderBy('id', 'asc')
            ->get();
        $isPdf = true;
        $pdfBinary = Pdf::loadView('inventory.supplier-ledger-pdf', compact('supplier', 'ledgers', 'marquee', 'isPdf'))
            ->setPaper('a4', 'portrait')
            ->output();

        $pdfUrl = $this->signedSupplierLedgerPdfUrl($supplier);
        $message = $this->buildSupplierLedgerMessage($supplier, $pdfUrl);

        return $this->dispatch(
            marqueeId: (int) $supplier->marquee_id,
            branchId: null,
            recipientPhone: $supplier->whatsapp_number ?: $supplier->mobile_number,
            recipientName: $supplier->name,
            documentType: 'supplier_ledger',
            referenceType: Supplier::class,
            referenceId: (int) $supplier->id,
            message: $message,
            pdfBinary: $pdfBinary,
            pdfFilename: 'Supplier_Ledger_' . ($supplier->supplier_code ?: $supplier->id) . '.pdf',
            userId: $userId
        );
    }

    /**
     * Core dispatcher: sends via Meta WhatsApp Cloud API when configured, or provides wa.me link fallback.
     */
    public function dispatch(
        int $marqueeId,
        ?int $branchId,
        ?string $recipientPhone,
        ?string $recipientName,
        string $documentType,
        string $referenceType,
        int $referenceId,
        string $message,
        ?string $pdfBinary = null,
        ?string $pdfFilename = null,
        ?int $userId = null
    ): array {
        $setting = $this->getSetting($marqueeId);
        $countryCode = $setting?->default_country_code ?: '92';
        $formattedPhone = $this->formatPhone($recipientPhone, $countryCode);
        $waUrl = $this->buildWaMeUrl($recipientPhone, $message, $countryCode);
        $actorId = $userId ?? auth()->id();

        if ($setting && $setting->isCloudApiReady() && $formattedPhone) {
            $apiResult = $this->sendViaCloudApi($setting, $formattedPhone, $message, $pdfBinary, $pdfFilename);

            WhatsappLog::create([
                'marquee_id' => $marqueeId,
                'branch_id' => $branchId,
                'user_id' => $actorId,
                'recipient_phone' => $formattedPhone,
                'recipient_name' => $recipientName,
                'document_type' => $documentType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'delivery_mode' => 'cloud_api',
                'status' => $apiResult['success'] ? 'sent' : 'failed',
                'message_body' => $message,
                'attachment_name' => $pdfFilename,
                'provider_message_id' => $apiResult['message_id'] ?? null,
                'error_message' => $apiResult['error'] ?? null,
                'provider_response' => $apiResult['raw'] ?? null,
                'sent_at' => $apiResult['success'] ? now() : null,
            ]);

            return [
                'success' => $apiResult['success'],
                'mode' => 'cloud_api',
                'wa_url' => $waUrl,
                'message_id' => $apiResult['message_id'] ?? null,
                'error' => $apiResult['error'] ?? null,
            ];
        }

        WhatsappLog::create([
            'marquee_id' => $marqueeId,
            'branch_id' => $branchId,
            'user_id' => $actorId,
            'recipient_phone' => $formattedPhone ?: ($recipientPhone ?? ''),
            'recipient_name' => $recipientName,
            'document_type' => $documentType,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'delivery_mode' => 'wa_link',
            'status' => 'opened_link',
            'message_body' => $message,
            'attachment_name' => $pdfFilename,
            'sent_at' => now(),
        ]);

        return [
            'success' => true,
            'mode' => 'wa_link',
            'wa_url' => $waUrl,
            'message_id' => null,
            'error' => null,
        ];
    }

    /**
     * Send text or PDF document directly via Meta WhatsApp Cloud API.
     */
    public function sendViaCloudApi(
        WhatsappSetting $setting,
        string $toPhone,
        string $message,
        ?string $pdfBinary = null,
        ?string $pdfFilename = null
    ): array {
        $version = $setting->api_version ?: 'v21.0';
        $baseUrl = "https://graph.facebook.com/{$version}/{$setting->phone_number_id}";

        try {
            $mediaId = null;

            if (! empty($pdfBinary) && ! empty($pdfFilename)) {
                $uploadResp = Http::withToken($setting->access_token)
                    ->timeout(20)
                    ->attach('file', $pdfBinary, $pdfFilename, ['Content-Type' => 'application/pdf'])
                    ->post("{$baseUrl}/media", [
                        'messaging_product' => 'whatsapp',
                        'type' => 'application/pdf',
                    ]);

                if ($uploadResp->successful() && ! empty($uploadResp->json('id'))) {
                    $mediaId = $uploadResp->json('id');
                } else {
                    return [
                        'success' => false,
                        'error' => 'Media upload failed: ' . ($uploadResp->json('error.message') ?? $uploadResp->body()),
                        'raw' => $uploadResp->json(),
                    ];
                }
            }

            $payload = [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $toPhone,
            ];

            if ($mediaId) {
                $payload['type'] = 'document';
                $payload['document'] = [
                    'id' => $mediaId,
                    'filename' => $pdfFilename,
                    'caption' => mb_substr($message, 0, 1024),
                ];
            } else {
                $payload['type'] = 'text';
                $payload['text'] = [
                    'preview_url' => true,
                    'body' => $message,
                ];
            }

            $sendResp = Http::withToken($setting->access_token)
                ->timeout(20)
                ->post("{$baseUrl}/messages", $payload);

            if ($sendResp->successful()) {
                return [
                    'success' => true,
                    'message_id' => $sendResp->json('messages.0.id'),
                    'raw' => $sendResp->json(),
                ];
            }

            return [
                'success' => false,
                'error' => $sendResp->json('error.message') ?? 'WhatsApp API returned HTTP ' . $sendResp->status(),
                'raw' => $sendResp->json(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'raw' => null,
            ];
        }
    }
}
