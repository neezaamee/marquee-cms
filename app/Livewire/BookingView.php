<?php

namespace App\Livewire;

use App\Models\Booking;
use App\Models\BookingHistory;
use Livewire\Component;

class BookingView extends Component
{
    public Booking $booking;
    
    // Quick Payment Record Modal State
    public $showPaymentModal = false;
    public $amountPaid = 0.00;
    public $paymentDate = '';
    public $paymentMethod = 'Cash';
    public $paymentAccountId = null;
    public $paymentType = 'advance';
    public $transactionReference = '';
    public $chequeNumber = '';
    public $bankReference = '';
    public $paymentNote = '';

    // Accountant Post Modal State
    public $showAccountantPostModal = false;
    public $bvPostingPaymentId = null;
    public $bvTargetAccountId = '';
    public $bvPostingDate = '';
    public $bvAccountantNotes = '';

    // Booking Cancellation Modal State
    public $showBookingCancelModal = false;
    public $bkCancelRefundAmount = 0.00;
    public $bkCancelFeeAmount = 0.00;
    public $bkCancelReason = '';
    public $bkCancelPaymentMethod = 'Cash';
    public $bkCancelAccountId = null;

    // Deposit Processing Modal State
    public $showDepositModal = false;
    public $depositAction = 'refund_full';
    public $depositRefundedAmount = 0.00;
    public $depositDeductedAmount = 0.00;
    public $depositNotes = '';
    public $depositPaymentMethod = 'Cash';
    public $depositAccountId = null;

    // Complete Event & Revenue Recognition Modal State
    public $showCompleteEventModal = false;

    // Guest Confirmation Modal State
    public $showGuestModal = false;
    public $modalTentativeGuests = 100;
    public $modalConfirmedGuests = null;
    public $modalGuestStatus = 'Tentative';

    // Event Day Final Bill Modal State
    public $showFinalBillModal = false;
    public $fbGuestCount = 0;
    public $fbPerPlatePrice = 0.00;
    public $fbHallCharges = 0.00;
    public $fbExtraCharges = 0.00;
    public $fbHostDeductionAmount = 0.00;
    public $fbDiscountAmount = 0.00;
    public $fbApplyTax = false;
    public $fbTaxRate = 13.00;
    public $fbTaxAmount = 0.00;
    public $fbVendorCharges = 0.00;
    public $fbNotes = '';
    public $fbAddonsList = []; // Array of ['service_name' => string, 'unit_price' => float, 'quantity' => int, 'total_price' => float]
    public $fbHostManagedItems = []; // Array of ['pivot_id' => int, 'menu_item_id' => int, 'item_name' => string, 'host_deduction_type' => string, 'host_deduction_value' => float, 'computed_deduction' => float]
    public $newAddonName = '';
    public $newAddonPrice = 0.00;
    public $newAddonQty = 1;

    // Kitchen Slip Modal State
    public $showKitchenSlipModal = false;
    public $kitchenLang = 'bilingual';
    public $kitchenInstructions = '';
    public $kitchenSlipVersion = 'v2';

    // Vendor Service Sale Modal State (Create)
    public $showVendorSaleModal = false;
    public $vsVendorId = '';
    public $vsServiceId = '';
    public $vsCustomerCharge = 0.00;
    public $vsCustomerAdvance = 0.00;
    public $vsCustomerPaymentMethod = 'Cash';
    public $vsCustomerReference = '';
    public $vsVendorCost = 0.00;
    public $vsCommissionRate = null;
    public $vsAdvanceAmount = 0.00;
    public $vsPaymentMethod = 'Cash';
    public $vsAccountId = null;
    public $vsReference = '';
    public $vsNotes = '';
    public $vsIncludeInInvoice = true;

    // Customer Subsequent Advance Installment Modal State
    public $showCustomerPaymentModal = false;
    public $cpSaleId = '';
    public $cpVendorName = '';
    public $cpServiceName = '';
    public $cpCustomerCharge = 0.00;
    public $cpCustomerPaid = 0.00;
    public $cpCustomerRemaining = 0.00;
    public $cpPaymentAmount = 0.00;
    public $cpPaymentDate = '';
    public $cpPaymentMethod = 'Cash';
    public $cpReference = '';
    public $cpNotes = '';

    // Vendor Subsequent Installment Modal State
    public $showVendorPaymentModal = false;
    public $vpSaleId = '';
    public $vpVendorName = '';
    public $vpServiceName = '';
    public $vpRemainingBalance = 0.00;
    public $vpPaymentAmount = 0.00;
    public $vpPaymentDate = '';
    public $vpPaymentMethod = 'Cash';
    public $vpReference = '';
    public $vpAccountId = null;
    public $vpRemarks = '';
    public $vpIsDirectDeduction = false; // When true, clears vendor remaining as deducted by vendor directly

    // Vendor Commission Collection Modal State
    public $showCollectCommissionModal = false;
    public $ccSaleId = '';
    public $ccVendorName = '';
    public $ccServiceName = '';
    public $ccTotalCommission = 0.00;
    public $ccAlreadyCollected = 0.00;
    public $ccRemainingCommission = 0.00;
    public $ccCollectionAmount = 0.00;
    public $ccPaymentDate = '';
    public $ccPaymentMethod = 'Cash';
    public $ccAccountId = null;
    public $ccReference = '';
    public $ccRemarks = '';

    // Vendor View Modal State
    public $showVendorViewModal = false;
    public $viewingVendorSaleId = null;

    // Vendor Edit Modal State
    public $showVendorEditModal = false;
    public $veSaleId = null;
    public $veVendorName = '';
    public $veServiceName = '';
    public $veCustomerCharge = 0.00;
    public $veVendorCost = 0.00;
    public $veCommissionRate = null;
    public $veIncludeInInvoice = true;
    public $veNotes = '';

    // Vendor Delete / Cancel Confirmation Modal State
    public $showVendorDeleteModal = false;
    public $deletingVendorSaleId = null;
    public $cancelReason = '';

    public function mount(Booking $booking)
    {
        $user = auth()->user();
        abort_unless($user && $user->can('view', $booking), 403, 'Unauthorized access to this booking.');

        $this->booking = $booking;
        $this->paymentDate = date('d.m.Y');
        $this->vpPaymentDate = date('Y-m-d');
        $this->cpPaymentDate = date('Y-m-d');
    }

    public function getMarqueeId(): ?int
    {
        $user = auth()->user();
        return $this->booking->marquee_id
            ?: ($user ? ($user->getActiveMarqueeId() ?: $user->marquee_id) : null);
    }

    public function openVendorSaleModal()
    {
        $this->vsVendorId = '';
        $this->vsServiceId = '';
        $this->vsCustomerCharge = 0.00;
        $this->vsCustomerAdvance = 0.00;
        $this->vsCustomerPaymentMethod = 'Cash';
        $this->vsCustomerReference = '';
        $this->vsVendorCost = 0.00;
        $this->vsCommissionRate = null;
        $this->vsAdvanceAmount = 0.00;
        $this->vsPaymentMethod = 'Cash';
        $this->vsAccountId = null;
        $this->vsReference = '';
        $this->vsNotes = '';
        $this->vsIncludeInInvoice = true;
        $this->showVendorSaleModal = true;
    }

    public function updatedVsVendorId($val)
    {
        $this->vsServiceId = '';
        $this->recalculateVendorCosts();
    }

    public function updatedVsServiceId($val)
    {
        if ($val) {
            $service = \App\Models\VendorService::withoutGlobalScope('tenant')->find($val);
            if ($service && floatval($service->default_sale_price) > 0) {
                $this->vsCustomerCharge = (float) $service->default_sale_price;
            }
        }
        $this->recalculateVendorCosts();
    }

    public function updatedVsCustomerCharge($val)
    {
        $this->recalculateVendorCosts();
    }

    public function updatedVsCommissionRate($val)
    {
        $this->recalculateVendorCosts();
    }

    protected function recalculateVendorCosts()
    {
        if (!$this->vsVendorId) {
            return;
        }

        $vendor = \App\Models\Vendor::withoutGlobalScope('tenant')->find($this->vsVendorId);
        if (!$vendor) return;

        $service = $this->vsServiceId ? \App\Models\VendorService::withoutGlobalScope('tenant')->find($this->vsServiceId) : null;
        $serviceEngine = app(\App\Services\VendorCommissionService::class);
        $bookingDate = $this->booking->booking_date
            ? ($this->booking->booking_date instanceof \DateTimeInterface
                ? $this->booking->booking_date->format('Y-m-d')
                : \Carbon\Carbon::parse($this->booking->booking_date)->format('Y-m-d'))
            : date('Y-m-d');
        $agreement = $serviceEngine->resolveAgreement($vendor, $service, $bookingDate);
        
        $customerCharge = floatval($this->vsCustomerCharge);
        $calc = $serviceEngine->calculateCommission(
            $agreement,
            $customerCharge,
            $this->vsCommissionRate !== null && $this->vsCommissionRate !== '' ? floatval($this->vsCommissionRate) : null
        );

        $this->vsVendorCost = $calc['vendor_net_amount'];
        if ($this->vsCommissionRate === null || $this->vsCommissionRate === '') {
            $this->vsCommissionRate = $calc['commission_rate'];
        }
    }

    public function saveBookingVendorSale()
    {
        $this->validate([
            'vsVendorId' => 'required|exists:vendors,id',
            'vsCustomerCharge' => 'required|numeric|min:1',
            'vsCustomerAdvance' => 'required|numeric|min:0',
            'vsVendorCost' => 'required|numeric|min:0',
            'vsAdvanceAmount' => 'nullable|numeric|min:0',
        ]);

        if (floatval($this->vsCustomerAdvance) > floatval($this->vsCustomerCharge)) {
            $this->addError('vsCustomerAdvance', 'Customer advance cannot exceed total customer charge (Rs. ' . number_format($this->vsCustomerCharge, 2) . ').');
            return;
        }

        if (floatval($this->vsAdvanceAmount) > floatval($this->vsVendorCost)) {
            $this->addError('vsAdvanceAmount', 'Advance paid to vendor cannot exceed total Vendor Cost (Rs. ' . number_format($this->vsVendorCost, 2) . ').');
            return;
        }

        $eventDate = $this->booking->booking_date
            ? ($this->booking->booking_date instanceof \DateTimeInterface
                ? $this->booking->booking_date->format('Y-m-d')
                : \Carbon\Carbon::parse($this->booking->booking_date)->format('Y-m-d'))
            : date('Y-m-d');

        $serviceEngine = app(\App\Services\VendorCommissionService::class);
        $sale = $serviceEngine->createVendorSale([
            'vendor_id' => $this->vsVendorId,
            'vendor_service_id' => $this->vsServiceId ?: null,
            'booking_id' => $this->booking->id,
            'customer_id' => $this->booking->customer_id,
            'branch_id' => $this->booking->branch_id,
            'event_date' => $eventDate,
            'sale_date' => date('Y-m-d'),
            'quantity' => 1,
            'unit' => 'Event',
            'sale_amount' => floatval($this->vsCustomerCharge),
            'customer_advance_amount' => floatval($this->vsCustomerAdvance),
            'customer_payment_method' => $this->vsCustomerPaymentMethod,
            'customer_payment_reference' => $this->vsCustomerReference ?: null,
            'commission_rate' => $this->vsCommissionRate !== null && $this->vsCommissionRate !== '' ? floatval($this->vsCommissionRate) : null,
            'advance_amount' => floatval($this->vsAdvanceAmount),
            'payment_method' => $this->vsPaymentMethod,
            'account_id' => $this->vsAccountId ?: null,
            'reference_number' => $this->vsReference ?: null,
            'include_in_invoice' => (bool) $this->vsIncludeInInvoice,
            'notes' => $this->vsNotes,
        ]);

        $this->booking->refresh();
        $this->showVendorSaleModal = false;
        session()->flash('success', 'Service Provider assigned to booking successfully. Customer advance, vendor cost, and ledger balance recorded.');
    }

    public function openCustomerPaymentModal($saleId)
    {
        $sale = \App\Models\VendorSale::with(['vendor', 'service'])->findOrFail($saleId);
        $this->cpSaleId = $sale->id;
        $this->cpVendorName = $sale->vendor->name;
        $this->cpServiceName = $sale->service?->service_name ?? 'Vendor Service';
        $this->cpCustomerCharge = (float) $sale->sale_amount;
        $this->cpCustomerPaid = (float) $sale->customer_paid;
        $this->cpCustomerRemaining = (float) $sale->customer_remaining;
        $this->cpPaymentAmount = (float) $sale->customer_remaining;
        $this->cpPaymentDate = date('Y-m-d');
        $this->cpPaymentMethod = 'Cash';
        $this->cpReference = '';
        $this->cpNotes = '';
        $this->showCustomerPaymentModal = true;
    }

    public function recordCustomerAdvancePayment()
    {
        $this->validate([
            'cpPaymentAmount' => 'required|numeric|min:1',
            'cpPaymentDate' => 'required|date',
            'cpPaymentMethod' => 'required|string',
        ]);

        $sale = \App\Models\VendorSale::findOrFail($this->cpSaleId);
        if (floatval($this->cpPaymentAmount) > floatval($sale->customer_remaining)) {
            $this->addError('cpPaymentAmount', 'Payment amount cannot exceed remaining customer balance (Rs. ' . number_format($sale->customer_remaining, 2) . ').');
            return;
        }

        $serviceEngine = app(\App\Services\VendorCommissionService::class);
        $serviceEngine->recordCustomerSalePayment($sale, floatval($this->cpPaymentAmount), [
            'payment_date' => $this->cpPaymentDate,
            'payment_method' => $this->cpPaymentMethod,
            'transaction_reference' => $this->cpReference ?: null,
            'notes' => $this->cpNotes ?: ("Customer advance payment for " . ($sale->service?->service_name ?? $sale->vendor?->name ?? 'Vendor Service')),
        ]);

        $this->booking->refresh();
        $this->showCustomerPaymentModal = false;
        session()->flash('success', 'Customer advance payment recorded successfully.');
    }

    public function openVendorViewModal($saleId)
    {
        $this->viewingVendorSaleId = $saleId;
        $this->showVendorViewModal = true;
    }

    public function openVendorEditModal($saleId)
    {
        $sale = \App\Models\VendorSale::with(['vendor', 'service'])->findOrFail($saleId);
        $this->veSaleId = $sale->id;
        $this->veVendorName = $sale->vendor->name;
        $this->veServiceName = $sale->service?->service_name ?? 'Custom Service';
        $this->veCustomerCharge = (float) $sale->sale_amount;
        $this->veVendorCost = (float) $sale->vendor_net_amount;
        $this->veCommissionRate = (float) $sale->commission_rate;
        $this->veIncludeInInvoice = (bool) $sale->include_in_invoice;
        $this->veNotes = $sale->notes ?? '';
        $this->showVendorEditModal = true;
    }

    public function updatedVeCustomerCharge($val)
    {
        $this->recalculateEditVendorCosts();
    }

    public function updatedVeCommissionRate($val)
    {
        $this->recalculateEditVendorCosts();
    }

    protected function recalculateEditVendorCosts()
    {
        $sale = \App\Models\VendorSale::find($this->veSaleId);
        if (!$sale) return;

        $customerCharge = floatval($this->veCustomerCharge);
        $rate = $this->veCommissionRate !== null && $this->veCommissionRate !== '' ? floatval($this->veCommissionRate) : (float) $sale->commission_rate;
        $commAmount = $customerCharge * ($rate / 100);
        $this->veVendorCost = max(0.00, $customerCharge - $commAmount);
    }

    public function saveEditedVendorSale()
    {
        $this->validate([
            'veCustomerCharge' => 'required|numeric|min:1',
            'veVendorCost' => 'required|numeric|min:0',
        ]);

        $sale = \App\Models\VendorSale::findOrFail($this->veSaleId);
        $serviceEngine = app(\App\Services\VendorCommissionService::class);

        $serviceEngine->updateVendorSale($sale, [
            'sale_amount' => floatval($this->veCustomerCharge),
            'vendor_cost' => floatval($this->veVendorCost),
            'commission_rate' => $this->veCommissionRate !== null && $this->veCommissionRate !== '' ? floatval($this->veCommissionRate) : null,
            'include_in_invoice' => (bool) $this->veIncludeInInvoice,
            'notes' => $this->veNotes,
        ]);

        $this->booking->refresh();
        $this->showVendorEditModal = false;
        session()->flash('success', 'Service Provider details updated successfully.');
    }

    public function confirmCancelVendorSale($saleId)
    {
        $this->deletingVendorSaleId = $saleId;
        $this->cancelReason = '';
        $this->showVendorDeleteModal = true;
    }

    public function executeDeleteOrCancelVendorSale()
    {
        $sale = \App\Models\VendorSale::findOrFail($this->deletingVendorSaleId);
        $serviceEngine = app(\App\Services\VendorCommissionService::class);

        if ((float) $sale->paid_amount > 0) {
            $serviceEngine->cancelVendorSale($sale, $this->cancelReason ?: 'Cancelled from booking view');
            session()->flash('warning', 'Vendor service cancelled. Unpaid payable obligations reversed on ledger.');
        } else {
            $serviceEngine->deleteVendorSale($sale);
            session()->flash('success', 'Vendor service removed from booking successfully.');
        }

        $this->booking->refresh();
        $this->showVendorDeleteModal = false;
    }

    public function openVendorPaymentModal($saleId)
    {
        $sale = \App\Models\VendorSale::with(['vendor', 'service'])->findOrFail($saleId);
        $this->vpSaleId = $sale->id;
        $this->vpVendorName = $sale->vendor->name;
        $this->vpServiceName = $sale->service?->service_name ?? 'Vendor Service';
        $this->vpRemainingBalance = (float) $sale->remaining_amount;
        $this->vpPaymentAmount = (float) $sale->remaining_amount;
        $this->vpPaymentDate = date('Y-m-d');
        $this->vpPaymentMethod = 'Cash';
        $this->vpReference = '';

        $marqueeId = $this->booking->marquee_id ?? (auth()->check() ? auth()->user()->getActiveMarqueeId() : null);
        $defaultCashAccount = \App\Models\Account::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where(function ($q) {
                $q->where('account_code', '1001')
                  ->orWhere('account_code', 'like', '1001%')
                  ->orWhere('name', 'like', '%Cash%');
            })
            ->where('nature', 'Asset')
            ->first();
        $this->vpAccountId = $defaultCashAccount?->id ?? null;

        $this->vpRemarks = '';
        $this->vpIsDirectDeduction = false;
        $this->showVendorPaymentModal = true;
    }

    public function updatedVpPaymentMethod($val)
    {
        $marqueeId = $this->booking->marquee_id ?? (auth()->check() ? auth()->user()->getActiveMarqueeId() : null);
        $isCash = in_array(strtolower($val), ['cash', 'cash in hand']);
        $targetCode = $isCash ? '1001' : '1002';
        $targetKeyword = $isCash ? '%Cash%' : '%Bank%';

        $account = \App\Models\Account::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where(function ($q) use ($targetCode, $targetKeyword) {
                $q->where('account_code', $targetCode)
                  ->orWhere('account_code', 'like', $targetCode . '%')
                  ->orWhere('name', 'like', $targetKeyword);
            })
            ->where('nature', 'Asset')
            ->first();

        if ($account) {
            $this->vpAccountId = $account->id;
        }
    }

    public function recordVendorInstallmentPayment()
    {
        $sale = \App\Models\VendorSale::findOrFail($this->vpSaleId);
        $serviceEngine = app(\App\Services\VendorCommissionService::class);

        // If marked as Direct Customer Payment (Vendor Deducted Fee)
        if ($this->vpIsDirectDeduction) {
            $serviceEngine->updateVendorSale($sale, [
                'include_in_invoice' => false,
                'notes' => ($sale->notes ? $sale->notes . "\n" : "") . "Cleared via Booking View: Marked as Direct Customer Payment (Vendor Deducted Fee)",
            ]);

            $this->booking->refresh();
            $this->showVendorPaymentModal = false;
            session()->flash('success', 'Vendor payment marked as cleared (deducted by vendor directly). Remaining vendor payable cleared to Rs. 0.00 and Marquee commission recorded.');
            return;
        }

        $this->validate([
            'vpPaymentAmount' => 'required|numeric|min:1',
            'vpPaymentDate' => 'required|date',
            'vpPaymentMethod' => 'required|string',
        ]);

        if (floatval($this->vpPaymentAmount) > floatval($sale->remaining_amount)) {
            $this->addError('vpPaymentAmount', 'Payment amount cannot exceed remaining payable balance (Rs. ' . number_format($sale->remaining_amount, 2) . ').');
            return;
        }

        $serviceEngine->recordVendorSalePayment($sale, floatval($this->vpPaymentAmount), [
            'payment_date' => $this->vpPaymentDate,
            'payment_method' => $this->vpPaymentMethod,
            'reference_number' => $this->vpReference ?: null,
            'account_id' => $this->vpAccountId ?: null,
            'remarks' => $this->vpRemarks ?: 'Installment payment against booking',
        ]);

        $this->booking->refresh();
        $this->showVendorPaymentModal = false;
        session()->flash('success', 'Vendor payment installment recorded successfully with ledger & accounting voucher.');
    }

    public function openCollectCommissionModal($saleId)
    {
        $sale = \App\Models\VendorSale::with(['vendor', 'service'])->findOrFail($saleId);
        $this->ccSaleId = $sale->id;
        $this->ccVendorName = $sale->vendor->name;
        $this->ccServiceName = $sale->service?->service_name ?? 'Vendor Service';
        $this->ccTotalCommission = (float) $sale->commission_amount;
        $this->ccAlreadyCollected = (float) $sale->commission_collected;
        $this->ccRemainingCommission = (float) $sale->commission_remaining_amount;
        $this->ccCollectionAmount = $this->ccRemainingCommission;
        $this->ccPaymentDate = date('Y-m-d');
        $this->ccPaymentMethod = 'Cash';
        $this->ccReference = '';
        $this->ccRemarks = '';

        $marqueeId = $this->booking->marquee_id ?? (auth()->check() ? auth()->user()->getActiveMarqueeId() : null);
        $defaultCashAccount = \App\Models\Account::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where(function ($q) {
                $q->where('account_code', '1001')
                  ->orWhere('account_code', 'like', '1001%')
                  ->orWhere('name', 'like', '%Cash%');
            })
            ->where('nature', 'Asset')
            ->first();
        $this->ccAccountId = $defaultCashAccount?->id ?? null;

        $this->showCollectCommissionModal = true;
    }

    public function updatedCcPaymentMethod($val)
    {
        $marqueeId = $this->booking->marquee_id ?? (auth()->check() ? auth()->user()->getActiveMarqueeId() : null);
        $isCash = in_array(strtolower($val), ['cash', 'cash in hand']);
        $targetCode = $isCash ? '1001' : '1002';
        $targetKeyword = $isCash ? '%Cash%' : '%Bank%';

        $account = \App\Models\Account::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where(function ($q) use ($targetCode, $targetKeyword) {
                $q->where('account_code', $targetCode)
                  ->orWhere('account_code', 'like', $targetCode . '%')
                  ->orWhere('name', 'like', $targetKeyword);
            })
            ->where('nature', 'Asset')
            ->first();

        if ($account) {
            $this->ccAccountId = $account->id;
        }
    }

    public function recordVendorCommissionCollection()
    {
        $this->validate([
            'ccCollectionAmount' => 'required|numeric|min:1',
            'ccPaymentDate' => 'required|date',
            'ccPaymentMethod' => 'required|string',
        ]);

        $sale = \App\Models\VendorSale::findOrFail($this->ccSaleId);
        if (floatval($this->ccCollectionAmount) > floatval($sale->commission_remaining_amount)) {
            $this->addError('ccCollectionAmount', 'Collection amount cannot exceed remaining commission due (Rs. ' . number_format($sale->commission_remaining_amount, 2) . ').');
            return;
        }

        $serviceEngine = app(\App\Services\VendorCommissionService::class);
        $serviceEngine->recordVendorCommissionCollection($sale, floatval($this->ccCollectionAmount), [
            'payment_date' => $this->ccPaymentDate,
            'payment_method' => $this->ccPaymentMethod,
            'reference_number' => $this->ccReference ?: null,
            'account_id' => $this->ccAccountId ?: null,
            'remarks' => $this->ccRemarks ?: 'Commission remitted by service provider',
        ]);

        $this->booking->refresh();
        $this->showCollectCommissionModal = false;
        session()->flash('success', 'Vendor commission collected successfully and deposited into cash/bank account with GL voucher.');
    }

    /**
     * Open Quick Payment Record Modal with smart defaults.
     */
    public function openPaymentModal()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->isBookingOfficer() || $user->hasRole('booking_officer') || $user->hasPermission('create_payments') || $user->hasPermission('manage_bookings')), 403, 'Unauthorized to record payments.');
        abort_unless($user->can('update', $this->booking), 403, 'Unauthorized access to update this booking.');

        $this->paymentDate = date('d.m.Y');
        $this->paymentMethod = 'Cash';
        $this->paymentAccountId = null;
        $this->transactionReference = '';
        $this->chequeNumber = '';
        $this->bankReference = '';
        $this->paymentNote = '';

        if ($this->booking->is_revenue_recognized) {
            $this->paymentType = 'receivable_payment';
            $this->amountPaid = (float) $this->booking->effective_receivable;
        } else {
            $this->paymentType = 'advance';
            $remainingToPay = max(0.00, (float) $this->booking->effective_invoice_amount - (float) $this->booking->total_paid);
            $this->amountPaid = $remainingToPay;
        }

        $this->showPaymentModal = true;
    }

    /**
     * Record a payment transaction (Stage 1: Manager Entry).
     * Saved as Pending Posting without direct Cash/Bank or Journal Voucher impact.
     */
    public function recordPayment()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->isBookingOfficer() || $user->hasRole('booking_officer') || $user->hasPermission('create_payments') || $user->hasPermission('manage_bookings')), 403, 'Unauthorized to record payments.');
        abort_unless($user->can('update', $this->booking), 403, 'Unauthorized access to update this booking.');

        $this->validate([
            'amountPaid' => 'required|numeric|min:1',
            'paymentDate' => 'required|string',
            'paymentMethod' => 'required|string',
            'paymentAccountId' => 'nullable|exists:accounts,id',
            'transactionReference' => 'nullable|string|max:255',
            'chequeNumber' => 'nullable|string|max:100',
            'bankReference' => 'nullable|string|max:100',
            'paymentNote' => 'nullable|string|max:255',
        ]);

        $formattedDate = date('Y-m-d');
        if (!empty($this->paymentDate)) {
            try {
                if (preg_match('/^\d{1,2}\.\d{1,2}\.\d{4}$/', trim($this->paymentDate))) {
                    $formattedDate = \Carbon\Carbon::createFromFormat('d.m.Y', trim($this->paymentDate))->format('Y-m-d');
                } else {
                    $formattedDate = \Carbon\Carbon::parse($this->paymentDate)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $formattedDate = date('Y-m-d');
            }
        }

        $financialService = app(\App\Services\BookingFinancialService::class);

        $payment = $financialService->recordPayment($this->booking, [
            'amount' => floatval($this->amountPaid),
            'payment_date' => $formattedDate,
            'payment_method' => $this->paymentMethod,
            'account_id' => $this->paymentAccountId ?: null,
            'payment_type' => $this->booking->is_revenue_recognized ? 'receivable_payment' : 'advance',
            'transaction_reference' => $this->transactionReference ?: null,
            'cheque_number' => $this->chequeNumber ?: null,
            'bank_reference' => $this->bankReference ?: null,
            'notes' => $this->paymentNote ?: null,
            'recorded_by' => auth()->id(),
        ]);

        $this->booking->refresh();
        $this->amountPaid = 0.00;
        $this->paymentNote = '';
        $this->transactionReference = '';
        $this->chequeNumber = '';
        $this->bankReference = '';
        $this->paymentDate = date('d.m.Y');
        $this->paymentAccountId = null;
        $this->showPaymentModal = false;

        session()->flash('success', "Payment #{$payment->payment_number} of Rs. " . number_format($payment->amount, 2) . " received and submitted for accountant posting.");
    }

    /**
     * Move a menu dish up in the order sequence.
     */
    public function moveMenuItemUp($pivotId)
    {
        if ($this->booking->trashed()) {
            return;
        }

        $items = \Illuminate\Support\Facades\DB::table('booking_menu_items')
            ->where('booking_id', $this->booking->id)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $targetIndex = null;
        foreach ($items as $idx => $item) {
            if ($item->id == $pivotId) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex !== null && $targetIndex > 0) {
            $prevItem = $items[$targetIndex - 1];
            $currentItem = $items[$targetIndex];

            \Illuminate\Support\Facades\DB::table('booking_menu_items')
                ->where('id', $currentItem->id)
                ->update(['sort_order' => $targetIndex - 1]);

            \Illuminate\Support\Facades\DB::table('booking_menu_items')
                ->where('id', $prevItem->id)
                ->update(['sort_order' => $targetIndex]);

            $allUpdated = \Illuminate\Support\Facades\DB::table('booking_menu_items')
                ->where('booking_id', $this->booking->id)
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            foreach ($allUpdated as $seq => $row) {
                \Illuminate\Support\Facades\DB::table('booking_menu_items')
                    ->where('id', $row->id)
                    ->update(['sort_order' => $seq]);
            }

            $this->booking->load('menuItems');
            session()->flash('success', 'Menu dish order sequence updated successfully.');
        }
    }

    /**
     * Move a menu dish down in the order sequence.
     */
    public function moveMenuItemDown($pivotId)
    {
        if ($this->booking->trashed()) {
            return;
        }

        $items = \Illuminate\Support\Facades\DB::table('booking_menu_items')
            ->where('booking_id', $this->booking->id)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $targetIndex = null;
        foreach ($items as $idx => $item) {
            if ($item->id == $pivotId) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex !== null && $targetIndex < count($items) - 1) {
            $nextItem = $items[$targetIndex + 1];
            $currentItem = $items[$targetIndex];

            \Illuminate\Support\Facades\DB::table('booking_menu_items')
                ->where('id', $currentItem->id)
                ->update(['sort_order' => $targetIndex + 1]);

            \Illuminate\Support\Facades\DB::table('booking_menu_items')
                ->where('id', $nextItem->id)
                ->update(['sort_order' => $targetIndex]);

            $allUpdated = \Illuminate\Support\Facades\DB::table('booking_menu_items')
                ->where('booking_id', $this->booking->id)
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            foreach ($allUpdated as $seq => $row) {
                \Illuminate\Support\Facades\DB::table('booking_menu_items')
                    ->where('id', $row->id)
                    ->update(['sort_order' => $seq]);
            }

            $this->booking->load('menuItems');
            session()->flash('success', 'Menu dish order sequence updated successfully.');
        }
    }

    /**
     * Open Accountant Post Modal for a specific payment.
     */
    public function openAccountantPostModal($paymentId)
    {
        $user = auth()->user();
        if (!$user->isSuperAdmin() && !$user->isBusinessOwner() && !$user->hasPermission('post_payments')) {
            session()->flash('error', 'You are not authorized to post payments to financial accounts.');
            return;
        }

        $payment = \App\Models\BookingPayment::where('booking_id', $this->booking->id)->findOrFail($paymentId);
        if (!$payment->isPendingPosting()) {
            session()->flash('error', 'This payment is not awaiting posting.');
            return;
        }

        $this->bvPostingPaymentId = $payment->id;
        $this->bvPostingDate = date('Y-m-d');
        $this->bvAccountantNotes = '';

        $marqueeId = $this->getMarqueeId();
        $targetCode = (strtolower($payment->payment_method) === 'cash') ? '1001' : '1002';
        $defaultAcc = \App\Models\Account::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where('account_code', $targetCode)
            ->first();

        $this->bvTargetAccountId = $payment->account_id ?: ($defaultAcc?->id ?? '');
        $this->showAccountantPostModal = true;
    }

    /**
     * Confirm Accountant Post Payment.
     */
    public function confirmAccountantPostPayment()
    {
        $user = auth()->user();
        if (!$user->isSuperAdmin() && !$user->isBusinessOwner() && !$user->hasPermission('post_payments')) {
            session()->flash('error', 'Unauthorized.');
            return;
        }

        $this->validate([
            'bvPostingPaymentId' => 'required|exists:booking_payments,id',
            'bvTargetAccountId' => 'required|exists:accounts,id',
            'bvPostingDate' => 'required|date',
            'bvAccountantNotes' => 'nullable|string|max:500',
        ]);

        try {
            $financialService = app(\App\Services\BookingFinancialService::class);
            $payment = \App\Models\BookingPayment::where('booking_id', $this->booking->id)->findOrFail($this->bvPostingPaymentId);

            $targetAccValid = \App\Models\Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $this->booking->marquee_id)
                ->where('id', (int) $this->bvTargetAccountId)
                ->exists();
            if (!$targetAccValid) {
                session()->flash('error', 'Selected financial account does not belong to this marquee.');
                return;
            }

            $financialService->postPayment($payment, [
                'account_id' => (int) $this->bvTargetAccountId,
                'posting_date' => $this->bvPostingDate,
                'accountant_notes' => $this->bvAccountantNotes,
                'posted_by' => $user->id,
            ]);

            $this->booking->refresh();
            $this->showAccountantPostModal = false;
            $this->bvPostingPaymentId = null;
            session()->flash('success', "Payment #{$payment->payment_number} posted successfully into financial accounts.");
        } catch (\Exception $e) {
            session()->flash('error', 'Posting failed: ' . $e->getMessage());
        }
    }

    /**
     * Open final bill modal and load original details as template.
     */
    public function openFinalBillModal()
    {
        $booking = $this->booking;
        
        $branchRate = ($booking->branch && $booking->branch->tax_rate !== null) ? (float) $booking->branch->tax_rate : 13.00;

        if ($booking->finalBill) {
            $this->fbGuestCount = $booking->finalBill->guest_count;
            $this->fbPerPlatePrice = $booking->finalBill->per_plate_price;
            $this->fbHallCharges = $booking->finalBill->hall_charges;
            $this->fbDiscountAmount = $booking->finalBill->discount_amount;
            $this->fbNotes = $booking->finalBill->notes;
            
            if ($booking->finalBill->tax_rate !== null) {
                $this->fbApplyTax = (float) $booking->finalBill->tax_rate > 0;
                $this->fbTaxRate = (float) $booking->finalBill->tax_rate > 0 ? (float) $booking->finalBill->tax_rate : $branchRate;
            } elseif ($booking->finalBill->tax_amount !== null && (float) $booking->finalBill->tax_amount == 0.0) {
                $this->fbApplyTax = false;
                $this->fbTaxRate = $branchRate;
            } elseif ((float) $booking->finalBill->tax_amount > 0) {
                $this->fbApplyTax = true;
                $fbTaxable = max(0, (float) $booking->finalBill->package_amount + (float) $booking->finalBill->hall_charges + (float) $booking->finalBill->extra_charges);
                $this->fbTaxRate = $fbTaxable > 0 ? round(((float) $booking->finalBill->tax_amount / $fbTaxable) * 100, 2) : $branchRate;
            } else {
                $this->fbApplyTax = false;
                $this->fbTaxRate = $branchRate;
            }

            $this->fbAddonsList = [];
            foreach ($booking->finalBill->extraServices as $addon) {
                $this->fbAddonsList[] = [
                    'service_name' => $addon->service_name,
                    'unit_price' => $addon->unit_price,
                    'quantity' => $addon->quantity,
                    'total_price' => $addon->total_price,
                ];
            }
        } else {
            $this->fbGuestCount = $booking->guest_count;
            $this->fbPerPlatePrice = $booking->per_plate_price;
            $this->fbHallCharges = $booking->hall_charges;
            $this->fbDiscountAmount = $booking->discount_amount;
            $this->fbNotes = '';

            if ($booking->tax_rate !== null) {
                $this->fbApplyTax = (float) $booking->tax_rate > 0;
                $this->fbTaxRate = (float) $booking->tax_rate > 0 ? (float) $booking->tax_rate : $branchRate;
            } elseif ($booking->tax_amount !== null && (float) $booking->tax_amount == 0.0) {
                $this->fbApplyTax = false;
                $this->fbTaxRate = $branchRate;
            } elseif ((float) $booking->tax_amount > 0) {
                $this->fbApplyTax = true;
                $bTaxable = max(0, (float) $booking->package_amount + (float) $booking->hall_charges + (float) $booking->extra_charges);
                $this->fbTaxRate = $bTaxable > 0 ? round(((float) $booking->tax_amount / $bTaxable) * 100, 2) : $branchRate;
            } else {
                $this->fbApplyTax = false;
                $this->fbTaxRate = $branchRate;
            }
            
            $this->fbAddonsList = [];
            foreach ($booking->extraServices as $addon) {
                $this->fbAddonsList[] = [
                    'service_name' => $addon->service_name,
                    'unit_price' => $addon->unit_price,
                    'quantity' => $addon->quantity,
                    'total_price' => $addon->total_price,
                ];
            }
        }
        
        $booking->loadMissing('menuItems');
        $this->fbHostManagedItems = [];
        foreach ($booking->menuItems as $mItem) {
            if (! empty($mItem->pivot->managed_by_host)) {
                $dType = $mItem->pivot->host_deduction_type ?? 'flat';
                $dVal = (float) ($mItem->pivot->host_deduction_value ?? 0.00);
                $this->fbHostManagedItems[] = [
                    'pivot_id' => $mItem->pivot->id,
                    'menu_item_id' => $mItem->id,
                    'item_name' => $mItem->item_name,
                    'host_deduction_type' => $dType,
                    'host_deduction_value' => $dVal,
                    'computed_deduction' => \App\Services\BookingPricingService::calculateHostItemDeduction(true, $dType, $dVal, (int) $this->fbGuestCount),
                ];
            }
        }

        $this->recalculateFinalBill();
        $this->showFinalBillModal = true;
    }

    /**
     * Recalculate billing values of final bill.
     */
    public function recalculateFinalBill()
    {
        $this->fbGuestCount = is_numeric($this->fbGuestCount) ? intval($this->fbGuestCount) : 0;
        $this->fbPerPlatePrice = is_numeric($this->fbPerPlatePrice) ? floatval($this->fbPerPlatePrice) : 0.00;
        $this->fbHallCharges = is_numeric($this->fbHallCharges) ? floatval($this->fbHallCharges) : 0.00;
        $this->fbDiscountAmount = is_numeric($this->fbDiscountAmount) ? floatval($this->fbDiscountAmount) : 0.00;
        $this->fbTaxRate = is_numeric($this->fbTaxRate) ? floatval($this->fbTaxRate) : 0.00;

        $packageAmount = $this->booking->no_food ? 0.00 : ($this->fbGuestCount * $this->fbPerPlatePrice);
        
        $addonsSum = 0.00;
        foreach ($this->fbAddonsList as &$addon) {
            $addon['total_price'] = floatval($addon['unit_price']) * intval($addon['quantity']);
            $addonsSum += $addon['total_price'];
        }
        $this->fbExtraCharges = $addonsSum;

        $vendorCharges = (float) \App\Models\VendorSale::where('booking_id', $this->booking->id)
            ->whereIn('status', ['confirmed', 'settled'])
            ->where('include_in_invoice', true)
            ->sum('sale_amount');
        $this->fbVendorCharges = $vendorCharges;

        $hostDeductionSum = 0.00;
        foreach ($this->fbHostManagedItems as &$hItem) {
            $dType = ($hItem['host_deduction_type'] ?? 'flat') === 'per_plate' ? 'per_plate' : 'flat';
            $dVal = is_numeric($hItem['host_deduction_value'] ?? null) ? max(0, (float) $hItem['host_deduction_value']) : 0.00;
            $computed = $this->booking->no_food
                ? 0.00
                : \App\Services\BookingPricingService::calculateHostItemDeduction(true, $dType, $dVal, $this->fbGuestCount);
            $hItem['computed_deduction'] = $computed;
            $hostDeductionSum += $computed;
        }
        unset($hItem);
        $this->fbHostDeductionAmount = round($hostDeductionSum, 2);

        // Event services subtotal after before-tax host deduction, before final discount
        $subtotal = max(0.00, $packageAmount + $this->fbHallCharges + $this->fbExtraCharges - $this->fbHostDeductionAmount);
        
        // Taxable base excludes vendor charges (tax is NOT applied on service providers)
        $taxableAmount = max(0, $subtotal);

        if ($this->fbApplyTax) {
            $effectiveRate = max(0, (float) $this->fbTaxRate);
            $this->fbTaxAmount = round(($taxableAmount * $effectiveRate) / 100, 2);
        } else {
            $this->fbTaxAmount = 0.00;
        }
    }

    public function updatedFbGuestCount()
    {
        $this->recalculateFinalBill();
    }

    public function updatedFbPerPlatePrice()
    {
        $this->recalculateFinalBill();
    }

    public function updatedFbHallCharges()
    {
        $this->recalculateFinalBill();
    }

    public function updatedFbDiscountAmount()
    {
        $this->recalculateFinalBill();
    }

    public function updatedFbApplyTax()
    {
        $this->recalculateFinalBill();
    }

    public function updatedFbTaxRate()
    {
        $this->recalculateFinalBill();
    }

    public function updatedFbHostManagedItems()
    {
        $this->recalculateFinalBill();
    }

    /**
     * Add new extra service addon inside final bill modal.
     */
    public function addFbAddon()
    {
        $this->validate([
            'newAddonName' => 'required|string|max:255',
            'newAddonPrice' => 'required|numeric|min:0',
            'newAddonQty' => 'required|integer|min:1',
        ]);

        $this->fbAddonsList[] = [
            'service_name' => $this->newAddonName,
            'unit_price' => floatval($this->newAddonPrice),
            'quantity' => intval($this->newAddonQty),
            'total_price' => floatval($this->newAddonPrice) * intval($this->newAddonQty),
        ];

        $this->newAddonName = '';
        $this->newAddonPrice = 0.00;
        $this->newAddonQty = 1;

        $this->recalculateFinalBill();
    }

    /**
     * Remove addon from final bill list.
     */
    public function removeFbAddon($index)
    {
        if (isset($this->fbAddonsList[$index])) {
            unset($this->fbAddonsList[$index]);
            $this->fbAddonsList = array_values($this->fbAddonsList);
        }
        $this->recalculateFinalBill();
    }

    /**
     * Save the prepared final bill adjustments record.
     *
     * @param bool $lockAndPostToPra Whether to also sync/lock with PRA/FBR POS (Booking Manager)
     */
    public function saveFinalBill($lockAndPostToPra = false)
    {
        $user = auth()->user();
        abort_unless($user && $user->can('update', $this->booking), 403, 'Unauthorized access to update this booking.');

        if ($lockAndPostToPra) {
            abort_unless(
                $user->isSuperAdmin() || 
                $user->isBusinessOwner() || 
                $user->hasRole(['branch_manager', 'booking_manager', 'booking_manager_pra']) || 
                $user->hasPermission('post_final_bill_pra'),
                403,
                'Unauthorized to lock and post final invoices to PRA / FBR.'
            );
        }

        $this->recalculateFinalBill();

        $this->validate([
            'fbGuestCount' => 'required|integer|min:1',
            'fbPerPlatePrice' => 'required|numeric|min:0',
            'fbHallCharges' => 'required|numeric|min:0',
            'fbDiscountAmount' => 'required|numeric|min:0',
            'fbNotes' => 'nullable|string',
        ]);

        $packageAmount = $this->booking->no_food ? 0.00 : ($this->fbGuestCount * $this->fbPerPlatePrice);
        $subtotal = max(0.00, $packageAmount + $this->fbHallCharges + $this->fbExtraCharges - $this->fbHostDeductionAmount);
        // Discount is calculated in last, deducted from the total charges
        $grandTotal = max(0.00, $subtotal + $this->fbTaxAmount + $this->booking->security_deposit - $this->fbDiscountAmount);

        $finalBill = \Illuminate\Support\Facades\DB::transaction(function () use ($packageAmount, $subtotal, $grandTotal, $lockAndPostToPra) {
            // Remove existing final bill and its details if they exist
            if ($this->booking->finalBill) {
                $this->booking->finalBill->extraServices()->delete();
                $this->booking->finalBill->delete();
            }

            $effectiveTaxRate = $this->fbApplyTax ? max(0, (float) $this->fbTaxRate) : 0.00;

            // Create new final bill
            $finalBill = \App\Models\BookingFinalBill::create([
                'booking_id' => $this->booking->id,
                'guest_count' => $this->fbGuestCount,
                'per_plate_price' => $this->fbPerPlatePrice,
                'package_amount' => $packageAmount,
                'hall_charges' => $this->fbHallCharges,
                'extra_charges' => $this->fbExtraCharges,
                'vendor_charges' => $this->fbVendorCharges,
                'host_deduction_amount' => $this->fbHostDeductionAmount,
                'discount_amount' => $this->fbDiscountAmount,
                'tax_rate' => $effectiveTaxRate,
                'tax_amount' => $this->fbTaxAmount,
                'subtotal' => $subtotal,
                'grand_total' => $grandTotal,
                'notes' => $this->fbNotes ?: null,
                'created_by' => auth()->id(),
            ]);

            // Persist any host-managed dish deduction adjustments back to pivot rows
            foreach ($this->fbHostManagedItems as $hItem) {
                if (! empty($hItem['pivot_id'])) {
                    \App\Models\BookingMenuItem::where('id', $hItem['pivot_id'])
                        ->where('booking_id', $this->booking->id)
                        ->update([
                            'host_deduction_type' => ($hItem['host_deduction_type'] ?? 'flat') === 'per_plate' ? 'per_plate' : 'flat',
                            'host_deduction_value' => max(0, (float) ($hItem['host_deduction_value'] ?? 0)),
                        ]);
                }
            }

            // Save final bill addons
            foreach ($this->fbAddonsList as $addon) {
                \App\Models\BookingFinalBillExtraService::create([
                    'final_bill_id' => $finalBill->id,
                    'service_name' => $addon['service_name'],
                    'unit_price' => $addon['unit_price'],
                    'quantity' => $addon['quantity'],
                    'total_price' => $addon['total_price'],
                ]);
            }

            $oldPerPlatePrice = round((float) ($this->booking->per_plate_price ?? 0), 2);
            $newPerPlatePrice = round((float) $this->fbPerPlatePrice, 2);

            // Synchronize the booking record with finalized headcount and commercial figures
            $this->booking->update([
                'guest_count' => $this->fbGuestCount,
                'confirmed_guests' => $this->fbGuestCount,
                'guest_status' => 'Confirmed',
                'per_plate_price' => $this->fbPerPlatePrice,
                'package_amount' => $packageAmount,
                'hall_charges' => $this->fbHallCharges,
                'extra_charges' => $this->fbExtraCharges,
                'host_deduction_amount' => $this->fbHostDeductionAmount,
                'discount_amount' => $this->fbDiscountAmount,
                'tax_rate' => $effectiveTaxRate,
                'tax_amount' => $this->fbTaxAmount,
                'subtotal' => $subtotal,
                'grand_total' => $grandTotal,
            ]);

            // Recalculate financial balances, revenue recognition, and payment status
            app(\App\Services\BookingFinancialService::class)->recalculateBookingFinancials($this->booking);

            // Log history
            $auditNote = $lockAndPostToPra
                ? 'Prepared & Locked Event-Day Final Bill (PRA/FBR). Actual guests: ' . $this->fbGuestCount . '. Grand Total: Rs. ' . number_format($grandTotal, 2)
                : 'Prepared Event-Day Final Bill (Saved). Actual guests: ' . $this->fbGuestCount . '. Grand Total: Rs. ' . number_format($grandTotal, 2);

            if (abs($oldPerPlatePrice - $newPerPlatePrice) > 0.001) {
                $auditNote .= ' Per-Plate Rate: Rs. ' . number_format($oldPerPlatePrice, 2) . ' → Rs. ' . number_format($newPerPlatePrice, 2) . '.';
            }

            BookingHistory::create([
                'booking_id' => $this->booking->id,
                'user_id' => auth()->id(),
                'status_from' => $this->booking->booking_status,
                'status_to' => $this->booking->booking_status,
                'notes' => $auditNote,
            ]);

            return $finalBill;
        });

        // Trigger FBR / PRA Sync ONLY if requested (Lock & Post)
        $syncMessage = '';
        if ($finalBill && $lockAndPostToPra) {
            $fbrService = app(\App\Services\FbrPosService::class);
            $syncResult = $fbrService->syncFinalBill($finalBill);
            $taxAuth = strtoupper($this->booking->marquee->tax_authority ?? 'PRA / FBR');
            if (!empty($syncResult['success'])) {
                $invNum = $syncResult['fbr_invoice_number'] ?? '';
                $syncMessage = " Invoice posted to {$taxAuth}" . ($invNum ? " (#{$invNum})" : '') . '.';
            } elseif (!empty($syncResult['message'])) {
                $syncMessage = " (Notice: {$syncResult['message']})";
            }
        }

        // Recalculate and update the booking's payment status based on the new final bill amount
        $this->updatePaymentStatusBasedOnFinalBill();

        $this->booking->refresh();
        $this->showFinalBillModal = false;
        
        $actionDesc = $lockAndPostToPra ? 'generated and locked' : 'saved';
        session()->flash('success', "Event-day final bill has been {$actionDesc} successfully." . $syncMessage);
    }

    /**
     * Dedicated method for Booking Manager to Save, Lock, and Post final bill to PRA/FBR.
     */
    public function saveAndLockFinalBill()
    {
        $this->saveFinalBill(true);
    }

    /**
     * Explicitly post / re-sync final bill invoice with PRA / FBR.
     */
    public function postInvoiceToPraFbr()
    {
        $user = auth()->user();
        abort_unless(
            $user->isSuperAdmin() || 
            $user->isBusinessOwner() || 
            $user->hasRole(['branch_manager', 'booking_manager', 'booking_manager_pra', 'booking_officer', 'accountant']) || 
            $user->hasPermission('post_final_bill_pra') || 
            $user->hasPermission('edit_bookings'), 
            403,
            'Unauthorized to post final invoices to PRA / FBR.'
        );

        if (!$this->booking->finalBill) {
            session()->flash('error', 'Please prepare and save the final bill before posting to PRA / FBR.');
            return;
        }

        $taxAuth = strtoupper($this->booking->marquee->tax_authority ?? 'PRA / FBR');
        $fbrService = app(\App\Services\FbrPosService::class);
        $result = $fbrService->syncFinalBill($this->booking->finalBill);

        $this->booking->refresh();

        if (!empty($result['success'])) {
            $invNum = $this->booking->finalBill->fbr_invoice_number ?? ($result['fbr_invoice_number'] ?? '');
            session()->flash('success', "Final invoice successfully posted to {$taxAuth}!" . ($invNum ? " Invoice #: {$invNum}" : ''));
        } else {
            $errorMsg = $result['message'] ?? "Failed to post invoice to {$taxAuth}.";
            session()->flash('warning', "{$taxAuth} Notice: {$errorMsg}");
        }
    }

    /**
     * Recalculate and update booking's payment status based on final bill.
     */
    public function updatePaymentStatusBasedOnFinalBill()
    {
        app(\App\Services\BookingFinancialService::class)->recalculateBookingFinancials($this->booking);
    }

    /**
     * Process refundable security deposit.
     */
    public function processDeposit()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasRole(['branch_manager', 'booking_manager']) || $user->hasPermission('manage_deposits') || $user->hasPermission('edit_bookings')), 403, 'Unauthorized to process deposit.');
        abort_unless($user->can('update', $this->booking), 403, 'Unauthorized access to update this booking.');

        if ($this->depositAction === 'refund_full') {
            $this->depositRefundedAmount = $this->booking->security_deposit;
            $this->depositDeductedAmount = 0.00;
        } else {
            $this->validate([
                'depositRefundedAmount' => 'required|numeric|min:0',
                'depositDeductedAmount' => 'required|numeric|min:0',
                'depositNotes' => 'required|string|min:5',
            ]);

            // Verify totals
            $sum = floatval($this->depositRefundedAmount) + floatval($this->depositDeductedAmount);
            if (abs($sum - $this->booking->security_deposit) > 0.01) {
                $this->addError('depositSum', 'Refunded + Deducted amount must equal security deposit (Rs. ' . number_format($this->booking->security_deposit, 2) . ').');
                return;
            }
        }

        app(\App\Services\BookingFinancialService::class)->processSecurityDeposit($this->booking, [
            'refund_amount' => (float) $this->depositRefundedAmount,
            'deducted_amount' => (float) $this->depositDeductedAmount,
            'notes' => $this->depositNotes ?: 'Full security deposit refunded.',
            'payment_method' => $this->depositPaymentMethod ?: 'Cash',
            'account_id' => $this->depositAccountId ?: null,
            'recorded_by' => auth()->id(),
        ]);

        $this->booking->refresh();
        $this->showDepositModal = false;
        $this->depositNotes = '';
        $this->depositRefundedAmount = 0.00;
        $this->depositDeductedAmount = 0.00;
        $this->depositPaymentMethod = 'Cash';
        $this->depositAccountId = null;

        session()->flash('success', 'Refundable security deposit processed with accounting entries.');
    }

    /**
     * Transition booking status. Handles Revenue Recognition on Completion and Cancellation Settlement.
     */
    public function updateStatus($newStatus)
    {
        $user = auth()->user();
        abort_unless($user && $user->can('update', $this->booking), 403, 'Unauthorized access to update this booking.');

        if (!in_array($newStatus, ['Draft', 'Reserved', 'Confirmed', 'Completed', 'Cancelled', 'Rejected'])) {
            return;
        }

        if ($newStatus === 'Cancelled') {
            $this->openBookingCancelModal();
            return;
        }

        if ($newStatus === 'Completed') {
            if (\Carbon\Carbon::parse($this->booking->booking_date)->startOfDay()->gt(\Carbon\Carbon::today())) {
                session()->flash('error', 'Future bookings cannot be marked as Completed.');
                return;
            }

            try {
                $recService = app(\App\Services\RevenueRecognitionService::class);
                $jv = $recService->recognizeRevenue($this->booking, date('Y-m-d'), auth()->id());
                $this->booking->refresh();
                session()->flash('success', "Event Completed! Revenue recognized successfully (Voucher: {$jv->voucher_no}).");
                return;
            } catch (\Exception $e) {
                session()->flash('error', 'Failed to recognize revenue: ' . $e->getMessage());
                return;
            }
        }

        $user = auth()->user();
        $isOwner = $user->role && in_array($user->role->name, ['owner', 'super_admin', 'business_owner']);

        if ($this->booking->booking_status === 'Completed' && !$isOwner) {
            session()->flash('error', 'Completed bookings cannot be changed to another status.');
            return;
        }
        $isLocked = $this->booking->booking_status === 'Cancelled';

        if ($isLocked && !$isOwner) {
            session()->flash('error', 'Only owners or super admins can unlock or change status of Cancelled bookings.');
            return;
        }

        $oldStatus = $this->booking->booking_status;

        $this->booking->update([
            'booking_status' => $newStatus
        ]);

        BookingHistory::create([
            'booking_id' => $this->booking->id,
            'user_id' => auth()->id(),
            'status_from' => $oldStatus,
            'status_to' => $newStatus,
            'notes' => 'Booking status manually transitioned to ' . $newStatus,
        ]);

        $this->booking->refresh();
        session()->flash('success', 'Booking status updated to ' . $newStatus);
    }

    /**
     * Open Complete Event & Recognize Revenue Confirmation Modal.
     */
    public function openCompleteEventModal()
    {
        if (\Carbon\Carbon::parse($this->booking->booking_date)->startOfDay()->gt(\Carbon\Carbon::today())) {
            session()->flash('error', 'Future bookings cannot be marked as Completed.');
            return;
        }

        $this->showCompleteEventModal = true;
    }

    /**
     * Close Complete Event & Recognize Revenue Modal.
     */
    public function closeCompleteEventModal()
    {
        $this->showCompleteEventModal = false;
    }

    /**
     * Confirm Event Completion and Revenue Recognition.
     */
    public function confirmCompleteEvent()
    {
        $this->showCompleteEventModal = false;
        $this->updateStatus('Completed');
    }

    /**
     * Open Booking Cancellation Settlement Modal.
     */
    public function openBookingCancelModal()
    {
        $advanceHeld = (float) $this->booking->advance_received;
        $this->bkCancelRefundAmount = $advanceHeld;
        $this->bkCancelFeeAmount = 0.00;
        $this->bkCancelReason = '';
        $this->bkCancelPaymentMethod = 'Cash';
        $this->bkCancelAccountId = null;
        $this->showBookingCancelModal = true;
    }

    public function updatedBkCancelRefundAmount($val)
    {
        $advanceHeld = (float) $this->booking->advance_received;
        $refund = floatval($val);
        $this->bkCancelFeeAmount = max(0.00, $advanceHeld - $refund);
    }

    public function updatedBkCancelFeeAmount($val)
    {
        $advanceHeld = (float) $this->booking->advance_received;
        $fee = floatval($val);
        $this->bkCancelRefundAmount = max(0.00, $advanceHeld - $fee);
    }

    /**
     * Execute Booking Cancellation with accounting entries.
     */
    public function executeBookingCancellation()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasRole(['branch_manager', 'booking_manager']) || $user->hasPermission('cancel_bookings')), 403, 'Unauthorized to cancel bookings.');
        abort_unless($user->can('update', $this->booking), 403, 'Unauthorized access to update this booking.');

        $this->validate([
            'bkCancelRefundAmount' => 'required|numeric|min:0',
            'bkCancelFeeAmount' => 'required|numeric|min:0',
            'bkCancelReason' => 'required|string|min:3',
            'bkCancelPaymentMethod' => 'required|string',
        ]);

        $advanceHeld = (float) $this->booking->advance_received;
        $sum = floatval($this->bkCancelRefundAmount) + floatval($this->bkCancelFeeAmount);

        if (abs($sum - $advanceHeld) > 0.01) {
            $this->addError('bkCancelSum', 'Refund Amount + Cancellation Fee must equal total Advance Liability held (Rs. ' . number_format($advanceHeld, 2) . ').');
            return;
        }

        try {
            $financialService = app(\App\Services\BookingFinancialService::class);
            $financialService->processCancellation($this->booking, [
                'refund_amount' => floatval($this->bkCancelRefundAmount),
                'cancellation_fee' => floatval($this->bkCancelFeeAmount),
                'reason' => $this->bkCancelReason,
                'payment_method' => $this->bkCancelPaymentMethod,
                'account_id' => $this->bkCancelAccountId ?: null,
                'recorded_by' => auth()->id(),
            ]);

            $this->booking->refresh();
            $this->showBookingCancelModal = false;
            session()->flash('success', 'Booking cancelled and financial liability settled.');
        } catch (\Exception $e) {
            $this->addError('cancellation', 'Cancellation failed: ' . $e->getMessage());
        }
    }

    public function openGuestModal()
    {
        $this->modalTentativeGuests = $this->booking->tentative_guests ?? $this->booking->guest_count;
        $this->modalConfirmedGuests = $this->booking->confirmed_guests;
        $this->modalGuestStatus = $this->booking->guest_status ?? ($this->booking->confirmed_guests ? 'Confirmed' : 'Tentative');
        $this->showGuestModal = true;
    }

    public function confirmGuestCount()
    {
        $this->validate([
            'modalTentativeGuests' => 'required|integer|min:1',
            'modalConfirmedGuests' => 'nullable|integer|min:0',
        ]);

        $tentative = intval($this->modalTentativeGuests);
        $confirmed = (is_numeric($this->modalConfirmedGuests) && intval($this->modalConfirmedGuests) > 0) ? intval($this->modalConfirmedGuests) : null;
        
        $effectiveCount = $confirmed ?? $tentative;
        $status = !is_null($confirmed) ? 'Confirmed' : 'Tentative';

        // Recalculate package amount if applicable
        $perPlatePrice = $this->booking->per_plate_price ?? 0.00;
        $packageAmount = $this->booking->no_food ? 0.00 : ($effectiveCount * $perPlatePrice);

        $headcountTaxRate = 0.00;
        if ($this->booking->tax_rate !== null) {
            $headcountTaxRate = (float) $this->booking->tax_rate;
        } elseif ($this->booking->tax_amount !== null && (float) $this->booking->tax_amount == 0.0) {
            $headcountTaxRate = 0.00;
        } elseif ($this->booking->subtotal > 0) {
            $headcountTaxRate = round(($this->booking->tax_amount * 100) / $this->booking->subtotal, 2);
        } elseif ($this->booking->branch && $this->booking->branch->tax_rate !== null) {
            $headcountTaxRate = (float) $this->booking->branch->tax_rate;
        } else {
            $headcountTaxRate = 13.00;
        }

        $pricing = \App\Services\BookingPricingService::calculate([
            'guest_count' => $effectiveCount,
            'per_plate_price' => $perPlatePrice,
            'hall_charges' => $this->booking->hall_charges,
            'extra_charges' => $this->booking->extra_charges,
            'discount_amount' => $this->booking->discount_amount,
            'security_deposit' => $this->booking->security_deposit,
            'tax_rate' => $headcountTaxRate,
        ]);

        $this->booking->update([
            'tentative_guests' => $tentative,
            'confirmed_guests' => $confirmed,
            'guest_status' => $status,
            'guest_count' => $effectiveCount,
            'package_amount' => $pricing['package_amount'],
            'subtotal' => $pricing['subtotal'],
            'tax_rate' => $headcountTaxRate,
            'tax_amount' => $pricing['tax_amount'],
            'grand_total' => $pricing['grand_total'],
        ]);

        BookingHistory::create([
            'booking_id' => $this->booking->id,
            'user_id' => auth()->id(),
            'status_from' => $this->booking->booking_status,
            'status_to' => $this->booking->booking_status,
            'notes' => "Updated Guest Headcount: Tentative={$tentative}, Confirmed=" . ($confirmed ?? 'None') . ", Status={$status}. Effective Headcount: {$effectiveCount}.",
        ]);

        $this->booking->refresh();
        $this->showGuestModal = false;
        session()->flash('success', 'Guest headcount and status updated successfully.');
    }

    /**
     * Open Kitchen Slip printing options modal.
     */
    public function openKitchenSlipModal()
    {
        $this->kitchenInstructions = $this->booking->kitchen_special_instructions ?? $this->booking->special_instructions ?? '';
        $this->showKitchenSlipModal = true;
    }

    /**
     * Save special kitchen instructions and trigger print window redirect.
     */
    public function saveKitchenInstructionsAndPrint()
    {
        $this->booking->update([
            'kitchen_special_instructions' => $this->kitchenInstructions,
        ]);

        $this->showKitchenSlipModal = false;
        $routeName = ($this->kitchenSlipVersion === 'v1') ? 'bookings.kitchen-slip' : 'bookings.kitchen-slip-v2';

        $url = route($routeName, [
            'booking' => $this->booking->id,
            'lang' => $this->kitchenLang,
            'kitchen_special_instructions' => $this->kitchenInstructions
        ]);

        $this->dispatch('open-print-window', url: $url);
    }

    public function sendInvoiceOnWhatsapp()
    {
        $this->dispatchBookingWhatsapp('invoice');
    }

    public function sendBalanceReminderOnWhatsapp()
    {
        $this->dispatchBookingWhatsapp('balance');
    }

    public function sendPaymentReceiptOnWhatsapp(int $paymentId)
    {
        $user = auth()->user();
        abort_unless($user && $user->can('view', $this->booking), 403);

        $payment = \App\Models\BookingPayment::where('booking_id', $this->booking->id)->findOrFail($paymentId);
        $result = app(\App\Services\WhatsappService::class)->sendPaymentReceipt($payment, $user->id);

        if ($result['mode'] === 'cloud_api') {
            if ($result['success']) {
                session()->flash('success', 'Payment receipt PDF sent to customer via WhatsApp Cloud API.');
            } else {
                $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
                session()->flash('error', 'WhatsApp Cloud API failed (' . ($result['error'] ?? 'Error') . '); opened WhatsApp link instead.');
            }
            return;
        }

        $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
        session()->flash('success', 'WhatsApp payment receipt link opened.');
    }

    private function dispatchBookingWhatsapp(string $type): void
    {
        $user = auth()->user();
        abort_unless($user && $user->can('view', $this->booking), 403);

        /** @var \App\Services\WhatsappService $wa */
        $wa = app(\App\Services\WhatsappService::class);
        $result = $type === 'balance'
            ? $wa->sendBalanceReminder($this->booking, $user->id)
            : $wa->sendBookingInvoice($this->booking, $user->id);

        $label = $type === 'balance' ? 'Balance reminder' : 'Booking invoice';
        if ($result['mode'] === 'cloud_api') {
            if ($result['success']) {
                session()->flash('success', "{$label} sent to customer via WhatsApp Cloud API.");
            } else {
                $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
                session()->flash('error', "WhatsApp Cloud API failed (" . ($result['error'] ?? 'Error') . '); opened WhatsApp link instead.');
            }
            return;
        }

        $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
        session()->flash('success', "{$label} WhatsApp link opened.");
    }

    public function render()
    {
        $histories = $this->booking->histories()->with('user')->get();
        $marqueeId = $this->getMarqueeId();

        $vendorSales = \App\Models\VendorSale::withoutGlobalScope('tenant')
            ->where('booking_id', $this->booking->id)
            ->with(['vendor', 'service'])
            ->get();

        $allVendors = \App\Models\Vendor::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->whereIn('status', ['active', 'Active'])
            ->orderBy('name')
            ->get();

        $vsVendorServices = $this->vsVendorId
            ? \App\Models\VendorService::withoutGlobalScope('tenant')
                ->where('vendor_id', $this->vsVendorId)
                ->whereIn('status', ['active', 'Active'])
                ->orderBy('service_name')
                ->get()
            : collect();

        $accounts = \App\Models\Account::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)->where('is_active', true)->orderBy('name')->get();

        $viewingVendorSale = $this->viewingVendorSaleId
            ? \App\Models\VendorSale::withoutGlobalScope('tenant')->with(['vendor', 'service', 'booking', 'ledgers.creator', 'customerPayments.recorder'])->find($this->viewingVendorSaleId)
            : null;

        $deletingVendorSale = $this->deletingVendorSaleId
            ? \App\Models\VendorSale::withoutGlobalScope('tenant')->with(['vendor', 'service'])->find($this->deletingVendorSaleId)
            : null;

        $cashBankAccounts = \App\Models\CashBankAccount::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where('status', 'active')
            ->with(['account'])
            ->get();

        $customerLedgers = $this->booking->customerLedgers()
            ->with(['creator', 'journalVoucher'])
            ->get();

        return view('livewire.booking-view', [
            'histories' => $histories,
            'vendorSales' => $vendorSales,
            'allVendors' => $allVendors,
            'vsVendorServices' => $vsVendorServices,
            'accounts' => $accounts,
            'cashBankAccounts' => $cashBankAccounts,
            'customerLedgers' => $customerLedgers,
            'viewingVendorSale' => $viewingVendorSale,
            'deletingVendorSale' => $deletingVendorSale,
        ]);
    }
}
