<?php

namespace App\Services;

use App\Models\Account;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\Department;
use App\Models\JournalVoucher;
use App\Models\MenuItem;
use App\Models\TakeawayOrder;
use App\Models\TakeawayOrderItem;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TakeawayOrderService
{
    public function __construct(
        protected AccountingService $accountingService,
        protected BookingFinancialService $bookingFinancialService,
        protected DepartmentStockService $departmentStockService,
        protected InventoryService $inventoryService
    ) {}

    /**
     * Generate a sequential collision-proof order number (TKW-YYYYMMDD-00001).
     */
    public function generateOrderNumber(int $marqueeId, ?string $date = null): string
    {
        $datePart = $date ? date('Ymd', strtotime($date)) : date('Ymd');
        $prefix = "TKW-{$datePart}-";

        $existing = TakeawayOrder::withTrashed()
            ->withoutGlobalScopes()
            ->where('marquee_id', $marqueeId)
            ->where('order_number', 'like', "{$prefix}%")
            ->pluck('order_number');

        $maxSeq = 0;
        foreach ($existing as $num) {
            $suffix = substr($num, strlen($prefix));
            if (is_numeric($suffix)) {
                $seq = (int) $suffix;
                if ($seq > $maxSeq) {
                    $maxSeq = $seq;
                }
            }
        }

        $next = $maxSeq + 1;
        do {
            $candidate = $prefix . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
            $exists = TakeawayOrder::withTrashed()
                ->withoutGlobalScopes()
                ->where('marquee_id', $marqueeId)
                ->where('order_number', $candidate)
                ->exists();
            if (!$exists) {
                return $candidate;
            }
            $next++;
        } while (true);
    }

    /**
     * Compute subtotal, tax, and grand total (discount deducted last).
     */
    public function calculateTotals(
        array $items,
        float $packagingCharges = 0.0,
        float $taxRate = 0.0,
        float $discountAmount = 0.0
    ): array {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $qty = max(0.0, (float) ($item['quantity'] ?? 0));
            $price = max(0.0, (float) ($item['unit_price'] ?? 0));
            $subtotal += round($qty * $price, 2);
        }

        $subtotal = round($subtotal, 2);
        $packagingCharges = round(max(0.0, $packagingCharges), 2);
        $taxRate = round(max(0.0, $taxRate), 2);
        $discountAmount = round(max(0.0, $discountAmount), 2);

        $taxable = round($subtotal + $packagingCharges, 2);
        $taxAmount = round(($taxable * $taxRate) / 100, 2);
        $grandTotal = round(max(0.0, $taxable + $taxAmount - $discountAmount), 2);

        return [
            'subtotal' => $subtotal,
            'packaging_charges' => $packagingCharges,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'discount_amount' => $discountAmount,
            'grand_total' => $grandTotal,
        ];
    }

    /**
     * Save an unposted/open takeaway bill (standalone Save — no GL posting or stock deduction yet).
     */
    public function saveDraftOrder(array $orderData, array $items, int $userId, ?TakeawayOrder $existingOrder = null): TakeawayOrder
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Please add at least one food item to the takeaway order.');
        }

        return DB::transaction(function () use ($orderData, $items, $userId, $existingOrder) {
            $lockedExisting = null;
            if ($existingOrder) {
                $lockedExisting = TakeawayOrder::withoutGlobalScopes()
                    ->where('id', $existingOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (!$lockedExisting->isEditable()) {
                    throw new InvalidArgumentException('This bill has already been posted and can no longer be edited.');
                }
            }

            $order = $this->persistOrderWithItems($orderData, $items, $userId, $lockedExisting, false);

            return $order->fresh(['items', 'customer', 'branch', 'cashBankAccount.account', 'journalVoucher']);
        });
    }

    /**
     * Create a takeaway/counter food sale order, post balanced accounting JV,
     * and optionally deduct kitchen ingredients from department stock.
     */
    public function createAndPostOrder(array $orderData, array $items, int $userId): TakeawayOrder
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Please add at least one food item to the takeaway order.');
        }

        return DB::transaction(function () use ($orderData, $items, $userId) {
            $order = $this->persistOrderWithItems($orderData, $items, $userId, null, true);

            return $this->finalizeOrderPosting($order, $userId);
        });
    }

    /**
     * Update an existing unposted takeaway bill and post its sale & accounting voucher.
     */
    public function postExistingOrder(TakeawayOrder $existingOrder, array $orderData, array $items, int $userId): TakeawayOrder
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Please add at least one food item to the takeaway order.');
        }

        return DB::transaction(function () use ($existingOrder, $orderData, $items, $userId) {
            $lockedExisting = TakeawayOrder::withoutGlobalScopes()
                ->where('id', $existingOrder->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedExisting->isEditable()) {
                throw new InvalidArgumentException('This bill has already been posted and can no longer be edited.');
            }

            $order = $this->persistOrderWithItems($orderData, $items, $userId, $lockedExisting, true);

            return $this->finalizeOrderPosting($order, $userId);
        });
    }

    /**
     * Shared persistence helper for both draft/open bills and posted takeaway sales.
     */
    protected function persistOrderWithItems(
        array $orderData,
        array $items,
        int $userId,
        ?TakeawayOrder $existingOrder,
        bool $isPosting
    ): TakeawayOrder {
        $marqueeId = (int) $orderData['marquee_id'];
        $branchId = (int) $orderData['branch_id'];
        $orderDate = $orderData['order_date'] ?? date('Y-m-d');

        $totals = $this->calculateTotals(
            $items,
            (float) ($orderData['packaging_charges'] ?? 0),
            (float) ($orderData['tax_rate'] ?? 0),
            (float) ($orderData['discount_amount'] ?? 0)
        );

        $grandTotal = $totals['grand_total'];
        $paymentMethod = $orderData['payment_method'] ?? 'Cash';
        $isCreditSale = strtolower(trim($paymentMethod)) === 'credit';

        if ($isPosting) {
            $requestedPaid = $isCreditSale
                ? 0.00
                : (isset($orderData['paid_amount']) ? (float) $orderData['paid_amount'] : $grandTotal);
            $paidAmount = round(min(max(0.00, $requestedPaid), $grandTotal), 2);

            if ($grandTotal <= 0 || $paidAmount >= $grandTotal) {
                $paymentStatus = 'Paid';
            } elseif ($paidAmount > 0) {
                $paymentStatus = 'Partial';
            } else {
                $paymentStatus = 'Unpaid';
            }
        } else {
            // Standalone Save keeps the bill unposted with zero posted payment until finalized.
            $paidAmount = 0.00;
            $paymentStatus = 'Unpaid';
        }

        $customerId = !empty($orderData['customer_id']) ? (int) $orderData['customer_id'] : null;
        $customerName = trim((string) ($orderData['customer_name'] ?? ''));
        $customerPhone = trim((string) ($orderData['customer_phone'] ?? ''));

        if ($customerId) {
            $customer = Customer::where('marquee_id', $marqueeId)->find($customerId);
            if ($customer) {
                if ($customerName === '') {
                    $customerName = $customer->full_name ?: $customer->name;
                }
                if ($customerPhone === '') {
                    $customerPhone = (string) ($customer->phone_number ?? '');
                }
            }
        }
        if ($customerName === '') {
            $customerName = 'Walk-In Customer';
        }

        $cashBankAccountId = !empty($orderData['cash_bank_account_id']) ? (int) $orderData['cash_bank_account_id'] : null;
        if ($isPosting && $paidAmount > 0 && !$cashBankAccountId) {
            $cashBankAccountId = $this->resolveDefaultCashBankAccountId($marqueeId, $paymentMethod);
        }

        $attributes = [
            'marquee_id' => $marqueeId,
            'branch_id' => $branchId,
            'order_date' => $orderDate,
            'customer_id' => $customerId,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone ?: null,
            'order_type' => $orderData['order_type'] ?? 'Takeaway',
            'subtotal' => $totals['subtotal'],
            'packaging_charges' => $totals['packaging_charges'],
            'tax_rate' => $totals['tax_rate'],
            'tax_amount' => $totals['tax_amount'],
            'discount_amount' => $totals['discount_amount'],
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'payment_method' => $paymentMethod,
            'cash_bank_account_id' => $cashBankAccountId,
            'payment_reference' => $orderData['payment_reference'] ?? null,
            'payment_status' => $paymentStatus,
            'status' => $isPosting ? ($orderData['status'] ?? 'Completed') : 'Pending',
            'deduct_kitchen_stock' => (bool) ($orderData['deduct_kitchen_stock'] ?? false),
            'department_id' => !empty($orderData['department_id']) ? (int) $orderData['department_id'] : null,
            'notes' => $orderData['notes'] ?? null,
            'updated_by' => $userId,
        ];

        if ($existingOrder) {
            $existingOrder->update($attributes);
            $existingOrder->items()->delete();
            $order = $existingOrder;
        } else {
            $attributes['order_number'] = !empty($orderData['order_number'])
                ? $orderData['order_number']
                : $this->generateOrderNumber($marqueeId, $orderDate);
            $attributes['kitchen_stock_deducted'] = false;
            $attributes['created_by'] = $userId;
            $order = TakeawayOrder::create($attributes);
        }

        foreach ($items as $item) {
            $qty = round(max(0.01, (float) ($item['quantity'] ?? 1)), 2);
            $price = round(max(0.0, (float) ($item['unit_price'] ?? 0)), 2);
            TakeawayOrderItem::create([
                'takeaway_order_id' => $order->id,
                'menu_item_id' => !empty($item['menu_item_id']) ? (int) $item['menu_item_id'] : null,
                'item_name' => trim((string) $item['item_name']),
                'unit' => trim((string) ($item['unit'] ?? 'Kg')) ?: 'Kg',
                'quantity' => $qty,
                'unit_price' => $price,
                'line_total' => round($qty * $price, 2),
                'notes' => $item['notes'] ?? null,
            ]);
        }

        return $order;
    }

    /**
     * Post balanced Journal Voucher and optionally deduct kitchen ingredients.
     */
    protected function finalizeOrderPosting(TakeawayOrder $order, int $userId): TakeawayOrder
    {
        if ((float) $order->grand_total > 0 && !$order->journal_voucher_id) {
            $jv = $this->postOrderJournalVoucher(
                $order,
                (int) $order->marquee_id,
                (int) $order->branch_id,
                $order->order_date->format('Y-m-d'),
                $userId
            );
            $order->update(['journal_voucher_id' => $jv->id]);
        }

        if ($order->deduct_kitchen_stock && $order->department_id && !$order->kitchen_stock_deducted) {
            $this->deductKitchenStock($order->fresh('items.menuItem.recipe.details'), $userId);
        }

        return $order->fresh(['items', 'customer', 'branch', 'cashBankAccount.account', 'journalVoucher']);
    }

    /**
     * Collect remaining balance on a Partial or Unpaid takeaway order.
     */
    public function recordBalancePayment(TakeawayOrder $order, array $paymentData, int $userId): TakeawayOrder
    {
        return DB::transaction(function () use ($order, $paymentData, $userId) {
            $order = TakeawayOrder::withoutGlobalScopes()->where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === 'Cancelled') {
                throw new InvalidArgumentException('Cannot collect payment for a cancelled order.');
            }
            if ($order->status === 'Pending' && !$order->journal_voucher_id) {
                throw new InvalidArgumentException('Please open Edit/Tap Bill and post this saved bill before collecting payment.');
            }

            $balanceDue = $order->balance_due;
            $amount = round((float) ($paymentData['amount'] ?? 0), 2);

            if ($amount <= 0) {
                throw new InvalidArgumentException('Payment amount must be greater than zero.');
            }
            if ($amount > $balanceDue + 0.01) {
                throw new InvalidArgumentException("Payment amount cannot exceed remaining balance of Rs. " . number_format($balanceDue, 2) . ".");
            }

            $amount = min($amount, $balanceDue);
            $paymentMethod = $paymentData['payment_method'] ?? 'Cash';
            $paymentDate = $paymentData['payment_date'] ?? date('Y-m-d');
            $cashBankId = !empty($paymentData['cash_bank_account_id'])
                ? (int) $paymentData['cash_bank_account_id']
                : $this->resolveDefaultCashBankAccountId((int) $order->marquee_id, $paymentMethod);

            $debitAccountId = $this->resolvePaymentAssetAccountId((int) $order->marquee_id, $cashBankId, $paymentMethod);
            $receivableAccountId = $this->resolveLeafAccountId(
                (int) $order->marquee_id,
                '1003',
                'Accounts Receivable',
                'Asset',
                'CURRENT_ASSETS'
            );

            $this->accountingService->createJournalVoucher([
                'marquee_id' => $order->marquee_id,
                'branch_id' => $order->branch_id,
                'voucher_date' => $paymentDate,
                'reference' => $order->order_number,
                'notes' => "Takeaway balance receipt for Order #{$order->order_number} ({$order->customer_name})",
                'status' => 'posted',
                'created_by' => $userId,
            ], [
                [
                    'account_id' => $debitAccountId,
                    'debit' => $amount,
                    'credit' => 0.00,
                    'narration' => "Cash/Bank received for Takeaway Order #{$order->order_number} via {$paymentMethod}",
                ],
                [
                    'account_id' => $receivableAccountId,
                    'debit' => 0.00,
                    'credit' => $amount,
                    'narration' => "Receivable settled for Takeaway Order #{$order->order_number}",
                ],
            ]);

            $newPaid = round((float) $order->paid_amount + $amount, 2);
            $newStatus = $newPaid >= (float) $order->grand_total ? 'Paid' : 'Partial';

            $order->update([
                'paid_amount' => $newPaid,
                'payment_method' => $paymentMethod,
                'cash_bank_account_id' => $cashBankId ?: $order->cash_bank_account_id,
                'payment_reference' => $paymentData['payment_reference'] ?? $order->payment_reference,
                'payment_status' => $newStatus,
                'updated_by' => $userId,
            ]);

            return $order->fresh(['items', 'customer', 'branch', 'cashBankAccount.account', 'journalVoucher']);
        });
    }

    /**
     * Cancel a takeaway order and post a balancing reversal Journal Voucher if posted.
     */
    public function cancelOrder(TakeawayOrder $order, int $userId, ?string $reason = null): TakeawayOrder
    {
        return DB::transaction(function () use ($order, $userId, $reason) {
            $order = TakeawayOrder::withoutGlobalScopes()->where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === 'Cancelled') {
                throw new InvalidArgumentException('This takeaway order is already cancelled.');
            }

            if ((float) $order->grand_total > 0 && $order->journal_voucher_id) {
                $this->postReversalJournalVoucher($order, $userId, $reason);
            }

            $cancelNote = trim((string) ($reason ?: 'Cancelled by user'));
            $notes = trim(($order->notes ? $order->notes . "\n" : '') . "[Cancelled " . date('Y-m-d') . ": {$cancelNote}]");

            $order->update([
                'status' => 'Cancelled',
                'payment_status' => (float) $order->paid_amount > 0 ? 'Refunded' : 'Cancelled',
                'notes' => $notes,
                'updated_by' => $userId,
            ]);

            return $order->fresh();
        });
    }

    protected function postOrderJournalVoucher(
        TakeawayOrder $order,
        int $marqueeId,
        int $branchId,
        string $orderDate,
        int $userId
    ): JournalVoucher {
        $grandTotal = round((float) $order->grand_total, 2);
        $paidAmount = round((float) $order->paid_amount, 2);
        $unpaidAmount = round(max(0.00, $grandTotal - $paidAmount), 2);
        $taxPortion = round(min((float) $order->tax_amount, $grandTotal), 2);
        $netRevenue = round(max(0.00, $grandTotal - $taxPortion), 2);

        $jvItems = [];

        if ($paidAmount > 0) {
            $cashBankAccId = $this->resolvePaymentAssetAccountId(
                $marqueeId,
                $order->cash_bank_account_id,
                $order->payment_method
            );
            $jvItems[] = [
                'account_id' => $cashBankAccId,
                'debit' => $paidAmount,
                'credit' => 0.00,
                'narration' => "Takeaway Sale #{$order->order_number} ({$order->customer_name}) via {$order->payment_method}",
            ];
        }

        if ($unpaidAmount > 0) {
            $receivableAccId = $this->resolveLeafAccountId(
                $marqueeId,
                '1003',
                'Accounts Receivable',
                'Asset',
                'CURRENT_ASSETS'
            );
            $jvItems[] = [
                'account_id' => $receivableAccId,
                'debit' => $unpaidAmount,
                'credit' => 0.00,
                'narration' => "Takeaway Receivable #{$order->order_number} ({$order->customer_name})",
            ];
        }

        if ($netRevenue > 0) {
            $revenueAccId = $this->resolveLeafAccountId(
                $marqueeId,
                '4007',
                'Takeaway & Counter Food Sales',
                'Income',
                'OPERATING_REVENUE'
            );
            $jvItems[] = [
                'account_id' => $revenueAccId,
                'debit' => 0.00,
                'credit' => $netRevenue,
                'narration' => "Cooked Food Takeaway Revenue - Order #{$order->order_number}",
            ];
        }

        if ($taxPortion > 0) {
            $taxAccId = $this->resolveLeafAccountId(
                $marqueeId,
                '2004',
                'Sales Tax Payable',
                'Liability',
                'CURRENT_LIABILITIES'
            );
            $jvItems[] = [
                'account_id' => $taxAccId,
                'debit' => 0.00,
                'credit' => $taxPortion,
                'narration' => "Sales Tax on Takeaway Order #{$order->order_number}",
            ];
        }

        return $this->accountingService->createJournalVoucher([
            'marquee_id' => $marqueeId,
            'branch_id' => $branchId,
            'voucher_date' => $orderDate,
            'reference' => $order->order_number,
            'notes' => "Takeaway Sale #{$order->order_number} ({$order->order_type}) - {$order->customer_name}",
            'status' => 'posted',
            'created_by' => $userId,
        ], $jvItems);
    }

    protected function postReversalJournalVoucher(TakeawayOrder $order, int $userId, ?string $reason = null): void
    {
        $marqueeId = (int) $order->marquee_id;
        $grandTotal = round((float) $order->grand_total, 2);
        $paidAmount = round((float) $order->paid_amount, 2);
        $unpaidAmount = round(max(0.00, $grandTotal - $paidAmount), 2);
        $taxPortion = round(min((float) $order->tax_amount, $grandTotal), 2);
        $netRevenue = round(max(0.00, $grandTotal - $taxPortion), 2);

        $jvItems = [];

        if ($netRevenue > 0) {
            $revenueAccId = $this->resolveLeafAccountId(
                $marqueeId,
                '4007',
                'Takeaway & Counter Food Sales',
                'Income',
                'OPERATING_REVENUE'
            );
            $jvItems[] = [
                'account_id' => $revenueAccId,
                'debit' => $netRevenue,
                'credit' => 0.00,
                'narration' => "Reversal: Takeaway Revenue - Order #{$order->order_number}",
            ];
        }

        if ($taxPortion > 0) {
            $taxAccId = $this->resolveLeafAccountId(
                $marqueeId,
                '2004',
                'Sales Tax Payable',
                'Liability',
                'CURRENT_LIABILITIES'
            );
            $jvItems[] = [
                'account_id' => $taxAccId,
                'debit' => $taxPortion,
                'credit' => 0.00,
                'narration' => "Reversal: Sales Tax - Order #{$order->order_number}",
            ];
        }

        if ($paidAmount > 0) {
            $cashBankAccId = $this->resolvePaymentAssetAccountId(
                $marqueeId,
                $order->cash_bank_account_id,
                $order->payment_method
            );
            $jvItems[] = [
                'account_id' => $cashBankAccId,
                'debit' => 0.00,
                'credit' => $paidAmount,
                'narration' => "Reversal/Refund: Takeaway Order #{$order->order_number}",
            ];
        }

        if ($unpaidAmount > 0) {
            $receivableAccId = $this->resolveLeafAccountId(
                $marqueeId,
                '1003',
                'Accounts Receivable',
                'Asset',
                'CURRENT_ASSETS'
            );
            $jvItems[] = [
                'account_id' => $receivableAccId,
                'debit' => 0.00,
                'credit' => $unpaidAmount,
                'narration' => "Reversal: Takeaway Receivable #{$order->order_number}",
            ];
        }

        if (count($jvItems) >= 2) {
            $this->accountingService->createJournalVoucher([
                'marquee_id' => $marqueeId,
                'branch_id' => $order->branch_id,
                'voucher_date' => date('Y-m-d'),
                'reference' => "REV-{$order->order_number}",
                'notes' => "Reversal of cancelled Takeaway Order #{$order->order_number}" . ($reason ? ": {$reason}" : ''),
                'status' => 'posted',
                'created_by' => $userId,
            ], $jvItems);
        }
    }

    protected function deductKitchenStock(TakeawayOrder $order, int $userId): void
    {
        $department = Department::withoutGlobalScopes()
            ->where('marquee_id', $order->marquee_id)
            ->find($order->department_id);

        if (!$department) {
            return;
        }

        $consumeItems = [];
        foreach ($order->items as $item) {
            if (!$item->menu_item_id) {
                continue;
            }
            $menuItem = $item->menuItem;
            if (!$menuItem || !$menuItem->recipe) {
                continue;
            }

            foreach ($menuItem->recipe->details as $detail) {
                $qty = round((float) $detail->quantity_per_head * (float) $item->quantity, 4);
                if ($qty <= 0) {
                    continue;
                }
                $consumeItems[$detail->inventory_item_id] = round(($consumeItems[$detail->inventory_item_id] ?? 0) + $qty, 4);
            }
        }

        if (!empty($consumeItems)) {
            $this->departmentStockService->recordConsumption($department, $consumeItems, $userId, 'Consumption');
            $order->update(['kitchen_stock_deducted' => true]);
        }
    }

    protected function resolveDefaultCashBankAccountId(int $marqueeId, string $paymentMethod): ?int
    {
        CashBankAccount::ensureDefaultAccountsForMarquee($marqueeId);
        $targetType = strtolower(trim($paymentMethod)) === 'cash' ? 'cash' : 'bank';

        $account = CashBankAccount::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where('status', 'active')
            ->where('type', $targetType)
            ->first();

        return $account?->id;
    }

    protected function resolvePaymentAssetAccountId(int $marqueeId, ?int $cashBankAccountId, string $paymentMethod): int
    {
        if ($cashBankAccountId) {
            $cb = CashBankAccount::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->find($cashBankAccountId);
            if ($cb && $cb->account_id) {
                $resolved = $this->inventoryService->resolvePostingAccountId(
                    $marqueeId,
                    (int) $cb->account_id,
                    strtolower(trim($paymentMethod)) === 'cash' ? '1001' : '1002'
                );
                if ($resolved) {
                    return $resolved;
                }
            }
        }

        $isCash = strtolower(trim($paymentMethod)) === 'cash';
        return $this->resolveLeafAccountId(
            $marqueeId,
            $isCash ? '1001' : '1002',
            $isCash ? 'Cash' : 'Bank',
            'Asset',
            'CURRENT_ASSETS'
        );
    }

    protected function resolveLeafAccountId(
        int $marqueeId,
        string $accountCode,
        string $defaultName,
        string $nature,
        string $typeCode
    ): int {
        $account = $this->bookingFinancialService->resolveCoaAccount(
            $marqueeId,
            $accountCode,
            $defaultName,
            $nature,
            $typeCode
        );

        $resolved = $this->inventoryService->resolvePostingAccountId($marqueeId, (int) $account->id, $accountCode);
        if ($resolved) {
            return $resolved;
        }

        throw new InvalidArgumentException(
            "Cannot post to header/parent account '{$account->name}' ({$account->account_code}). Please keep a single active sub-account or use a leaf account."
        );
    }
}
