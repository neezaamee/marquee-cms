<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\FinancialYear;
use App\Models\ReceiptVoucher;
use App\Models\Supplier;
use App\Models\Vendor;
use App\Models\VendorLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReceiptVoucherService
{
    public function __construct(
        protected AccountingService $accountingService,
        protected InventoryService $inventoryService,
        protected PaymentVoucherService $paymentVoucherService
    ) {}

    /**
     * Generate sequential voucher number (e.g. CRV-2026-HO-0001 or BRV-2026-HO-0001).
     */
    public function generateVoucherNo(string $type, int $marqueeId, ?int $financialYearId = null, ?int $branchId = null): string
    {
        $prefix = strtoupper($type) === 'BRV' ? 'BRV' : 'CRV';

        $yearSuffix = date('Y');
        if ($financialYearId) {
            $fy = FinancialYear::find($financialYearId);
            if ($fy && $fy->start_date) {
                $yearSuffix = date('Y', strtotime($fy->start_date));
            }
        }

        if ($branchId) {
            $branch = Branch::find($branchId);
            $clean = $branch ? preg_replace('/[^A-Za-z0-9]/', '', $branch->name) : '';
            $branchCode = !empty($clean) ? strtoupper(substr($clean, 0, 3)) : 'BR';
        } else {
            $branchCode = 'HO';
        }

        $fullPrefix = "{$prefix}-{$yearSuffix}-{$branchCode}-";

        $existingVouchers = ReceiptVoucher::withTrashed()
            ->withoutGlobalScopes()
            ->where('marquee_id', $marqueeId)
            ->where('voucher_type', $prefix)
            ->when($financialYearId, fn($q) => $q->where('financial_year_id', $financialYearId))
            ->where('voucher_no', 'like', "{$fullPrefix}%")
            ->pluck('voucher_no');

        $maxSeq = 0;
        foreach ($existingVouchers as $vNo) {
            $suffix = substr($vNo, strlen($fullPrefix));
            if (is_numeric($suffix)) {
                $num = (int) $suffix;
                if ($num > $maxSeq) {
                    $maxSeq = $num;
                }
            }
        }

        $nextSeq = $maxSeq + 1;

        do {
            $sequenceStr = str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
            $candidate = "{$fullPrefix}{$sequenceStr}";

            $exists = ReceiptVoucher::withTrashed()
                ->withoutGlobalScopes()
                ->where('marquee_id', $marqueeId)
                ->where('voucher_no', $candidate)
                ->exists();

            if (!$exists) {
                return $candidate;
            }

            $nextSeq++;
        } while (true);
    }

    /**
     * Convert currency amount to words (Rupees in Words).
     */
    public function numberToWords(float $amount): string
    {
        return $this->paymentVoucherService->numberToWords($amount);
    }

    /**
     * Create a new unposted receipt voucher (Stage 1).
     */
    public function createReceiptVoucher(array $data, int $userId): ReceiptVoucher
    {
        return DB::transaction(function () use ($data, $userId) {
            $marqueeId = (int) $data['marquee_id'];
            $type = strtoupper($data['voucher_type'] ?? 'CRV') === 'BRV' ? 'BRV' : 'CRV';

            $fy = $this->accountingService->getActiveFinancialYear($marqueeId);
            $financialYearId = $data['financial_year_id'] ?? ($fy ? $fy->id : null);
            $branchId = $data['branch_id'] ?? null;

            $voucherNo = $data['voucher_no'] ?? $this->generateVoucherNo($type, $marqueeId, $financialYearId, $branchId);
            $amount = (float) ($data['amount'] ?? 0);
            $amountInWords = !empty($data['amount_in_words']) ? $data['amount_in_words'] : $this->numberToWords($amount);

            [$customerId, $vendorId, $supplierId] = $this->resolvePayerRelations(
                $marqueeId,
                $data['payer_type'] ?? 'general',
                $data['payer_id'] ?? null
            );

            return ReceiptVoucher::create([
                'marquee_id' => $marqueeId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'voucher_no' => $voucherNo,
                'voucher_type' => $type,
                'voucher_date' => $data['voucher_date'] ?? date('Y-m-d'),
                'payer_type' => $data['payer_type'] ?? 'general',
                'payer_id' => $data['payer_id'] ?? null,
                'payer_name' => $data['payer_name'] ?? '—',
                'payer_cnic' => $data['payer_cnic'] ?? null,
                'payer_phone' => $data['payer_phone'] ?? null,
                'cash_bank_account_id' => $data['cash_bank_account_id'],
                'credit_account_id' => $data['credit_account_id'],
                'amount' => $amount,
                'amount_in_words' => $amountInWords,
                'payment_method' => $data['payment_method'] ?? ($type === 'CRV' ? 'Cash' : 'Bank Transfer'),
                'cheque_no' => $data['cheque_no'] ?? null,
                'cheque_date' => $data['cheque_date'] ?? null,
                'reference_no' => $data['reference_no'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => $data['status'] ?? ReceiptVoucher::STATUS_APPROVED,
                'customer_id' => $customerId,
                'vendor_id' => $vendorId,
                'supplier_id' => $supplierId,
                'prepared_by' => $userId,
                'approved_by' => in_array($data['status'] ?? '', [ReceiptVoucher::STATUS_APPROVED, ReceiptVoucher::STATUS_POSTED], true) ? $userId : null,
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Update an existing unposted receipt voucher.
     */
    public function updateReceiptVoucher(ReceiptVoucher $voucher, array $data, int $userId): ReceiptVoucher
    {
        if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
            throw new InvalidArgumentException('Cannot modify a posted receipt voucher.');
        }

        $amount = isset($data['amount']) ? (float) $data['amount'] : (float) $voucher->amount;
        $amountInWords = $data['amount_in_words'] ?? $this->numberToWords($amount);

        $payerType = $data['payer_type'] ?? $voucher->payer_type;
        $payerId = $data['payer_id'] ?? $voucher->payer_id;
        $marqueeId = (int) $voucher->marquee_id;

        [$customerId, $vendorId, $supplierId] = $this->resolvePayerRelations($marqueeId, $payerType, $payerId);

        $voucher->update([
            'branch_id' => $data['branch_id'] ?? $voucher->branch_id,
            'voucher_type' => isset($data['voucher_type']) ? (strtoupper($data['voucher_type']) === 'BRV' ? 'BRV' : 'CRV') : $voucher->voucher_type,
            'voucher_date' => $data['voucher_date'] ?? $voucher->voucher_date,
            'payer_type' => $payerType,
            'payer_id' => $payerId,
            'payer_name' => $data['payer_name'] ?? $voucher->payer_name,
            'payer_cnic' => $data['payer_cnic'] ?? $voucher->payer_cnic,
            'payer_phone' => $data['payer_phone'] ?? $voucher->payer_phone,
            'cash_bank_account_id' => $data['cash_bank_account_id'] ?? $voucher->cash_bank_account_id,
            'credit_account_id' => $data['credit_account_id'] ?? $voucher->credit_account_id,
            'amount' => $amount,
            'amount_in_words' => $amountInWords,
            'payment_method' => $data['payment_method'] ?? $voucher->payment_method,
            'cheque_no' => $data['cheque_no'] ?? $voucher->cheque_no,
            'cheque_date' => $data['cheque_date'] ?? $voucher->cheque_date,
            'reference_no' => $data['reference_no'] ?? $voucher->reference_no,
            'description' => $data['description'] ?? $voucher->description,
            'status' => $data['status'] ?? $voucher->status,
            'customer_id' => $customerId,
            'vendor_id' => $vendorId,
            'supplier_id' => $supplierId,
            'updated_by' => $userId,
        ]);

        return $voucher;
    }

    /**
     * Approve receipt voucher for collection and printing.
     */
    public function approveReceiptVoucher(ReceiptVoucher $voucher, int $userId): ReceiptVoucher
    {
        if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
            throw new InvalidArgumentException('Voucher is already posted.');
        }

        $voucher->update([
            'status' => ReceiptVoucher::STATUS_APPROVED,
            'approved_by' => $userId,
            'updated_by' => $userId,
        ]);

        return $voucher;
    }

    /**
     * Confirm funds received and post to General Ledger & Subledgers (Stage 2).
     */
    public function receiveAndPost(ReceiptVoucher $voucher, int $receivedById, array $receiptData = []): ReceiptVoucher
    {
        return DB::transaction(function () use ($voucher, $receivedById, $receiptData) {
            $voucher = ReceiptVoucher::withoutGlobalScopes()->where('id', $voucher->id)->lockForUpdate()->firstOrFail();

            if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
                throw new InvalidArgumentException('This voucher has already been received and posted.');
            }
            if ($voucher->status === ReceiptVoucher::STATUS_CANCELLED) {
                throw new InvalidArgumentException('Cancelled receipt vouchers cannot be posted.');
            }

            $receivedDate = $receiptData['received_date'] ?? date('Y-m-d');
            $marqueeId = (int) $voucher->marquee_id;

            // 1. Debit Account from receiving CashBankAccount
            $cashBankAcc = CashBankAccount::withoutGlobalScope('tenant')->with('account')->findOrFail($voucher->cash_bank_account_id);
            $debitAccountId = $cashBankAcc->account_id;

            if (!$debitAccountId) {
                throw new InvalidArgumentException('Destination Cash/Bank account is missing a mapped Chart of Accounts head.');
            }

            // 2. Credit Account
            $creditAccountId = $voucher->credit_account_id;
            if (!$creditAccountId) {
                throw new InvalidArgumentException('Credit account is not specified on this receipt voucher.');
            }

            // 3. Post General Ledger double-entry Journal Voucher (Debit Cash/Bank, Credit Source GL)
            $header = [
                'marquee_id' => $marqueeId,
                'branch_id' => $voucher->branch_id,
                'voucher_date' => $receivedDate,
                'reference' => $voucher->voucher_no,
                'notes' => "Auto-posted from {$voucher->voucher_type_full} #{$voucher->voucher_no}. Payer: {$voucher->payer_name}. " . ($voucher->description ?? ''),
                'status' => 'posted',
            ];

            $items = [
                [
                    'account_id' => $debitAccountId,
                    'debit' => $voucher->amount,
                    'credit' => 0.00,
                    'narration' => "Debit - Received into " . ($cashBankAcc->account->name ?? $cashBankAcc->account_name) . " ({$voucher->voucher_type} #{$voucher->voucher_no})",
                ],
                [
                    'account_id' => $creditAccountId,
                    'debit' => 0.00,
                    'credit' => $voucher->amount,
                    'narration' => "Credit - {$voucher->voucher_type} #{$voucher->voucher_no} from {$voucher->payer_name}",
                ],
            ];

            $jv = $this->accountingService->createJournalVoucher($header, $items);

            // 4. Update Subledgers based on payer type
            // A. Customer Ledger (Credit reduces customer balance / records receipt)
            if ($voucher->payer_type === ReceiptVoucher::PAYER_CUSTOMER && $voucher->customer_id) {
                $lastCustomerBalance = (float) (CustomerLedger::where('customer_id', $voucher->customer_id)
                    ->orderBy('transaction_date', 'desc')
                    ->orderBy('id', 'desc')
                    ->value('running_balance') ?? 0.00);

                $newCustomerBalance = round($lastCustomerBalance - (float) $voucher->amount, 2);

                CustomerLedger::create([
                    'marquee_id' => $marqueeId,
                    'branch_id' => $voucher->branch_id,
                    'customer_id' => $voucher->customer_id,
                    'journal_voucher_id' => $jv->id,
                    'transaction_date' => $receivedDate,
                    'transaction_type' => 'receipt_voucher',
                    'reference_number' => $voucher->voucher_no,
                    'description' => "Receipt via {$voucher->voucher_type} #{$voucher->voucher_no}. " . ($voucher->description ?? ''),
                    'debit' => 0.00,
                    'credit' => $voucher->amount,
                    'running_balance' => $newCustomerBalance,
                    'created_by' => $receivedById,
                ]);
            }

            // B. Vendor Ledger (Credit commission/refund received from vendor)
            if ($voucher->payer_type === ReceiptVoucher::PAYER_VENDOR && $voucher->vendor_id) {
                $vendor = Vendor::withoutGlobalScope('tenant')->find($voucher->vendor_id);
                if ($vendor) {
                    $newVendorBalance = round((float) $vendor->current_balance + (float) $voucher->amount, 2);
                    VendorLedger::create([
                        'marquee_id' => $marqueeId,
                        'branch_id' => $voucher->branch_id ?? $vendor->branch_id,
                        'vendor_id' => $vendor->id,
                        'transaction_date' => $receivedDate,
                        'reference_number' => $voucher->voucher_no,
                        'transaction_type' => 'receipt_voucher',
                        'description' => "Receipt via {$voucher->voucher_type} #{$voucher->voucher_no} ({$voucher->payment_method}). " . ($voucher->description ?? ''),
                        'sale_amount' => 0.00,
                        'commission_amount' => $voucher->amount,
                        'payment_amount' => 0.00,
                        'running_balance' => $newVendorBalance,
                        'created_by' => $receivedById,
                    ]);
                }
            }

            // C. Supplier Ledger (Refund received from supplier increases payable / clears debit advance)
            if ($voucher->payer_type === ReceiptVoucher::PAYER_SUPPLIER && $voucher->supplier_id) {
                $this->inventoryService->recordSupplierTransaction(
                    $marqueeId,
                    $voucher->supplier_id,
                    $receivedDate,
                    0.00,
                    (float) $voucher->amount,
                    'SupplierRefund',
                    $cashBankAcc->id,
                    $voucher->voucher_no,
                    "Refund received via {$voucher->voucher_type} #{$voucher->voucher_no}. " . ($voucher->description ?? '')
                );
            }

            // 5. Mark Receipt Voucher as Posted
            $voucher->update([
                'status' => ReceiptVoucher::STATUS_POSTED,
                'journal_voucher_id' => $jv->id,
                'received_by' => $receivedById,
                'received_at' => now(),
                'payer_signature_notes' => $receiptData['notes'] ?? $voucher->payer_signature_notes,
                'updated_by' => $receivedById,
            ]);

            return $voucher;
        });
    }

    /**
     * Cancel an unposted receipt voucher.
     */
    public function cancelReceiptVoucher(ReceiptVoucher $voucher, int $userId, string $reason = ''): ReceiptVoucher
    {
        if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
            throw new InvalidArgumentException('Posted vouchers cannot be cancelled. Use an accounting adjustment or reversal instead.');
        }

        $voucher->update([
            'status' => ReceiptVoucher::STATUS_CANCELLED,
            'description' => trim($voucher->description . "\n[Cancelled on " . date('Y-m-d') . ": {$reason}]"),
            'updated_by' => $userId,
        ]);

        return $voucher;
    }

    protected function resolvePayerRelations(int $marqueeId, string $payerType, $payerId): array
    {
        $customerId = null;
        $vendorId = null;
        $supplierId = null;

        if ($payerType === ReceiptVoucher::PAYER_CUSTOMER && $payerId) {
            $customerId = Customer::where('id', $payerId)->where('marquee_id', $marqueeId)->value('id');
        } elseif ($payerType === ReceiptVoucher::PAYER_VENDOR && $payerId) {
            $vendorId = Vendor::withoutGlobalScope('tenant')->where('id', $payerId)->where('marquee_id', $marqueeId)->value('id');
        } elseif ($payerType === ReceiptVoucher::PAYER_SUPPLIER && $payerId) {
            $supplierId = Supplier::where('id', $payerId)->where('marquee_id', $marqueeId)->value('id');
        }

        return [$customerId, $vendorId, $supplierId];
    }
}
