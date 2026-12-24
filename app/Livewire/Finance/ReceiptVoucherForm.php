<?php

namespace App\Livewire\Finance;

use App\Models\Account;
use App\Models\Branch;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\ReceiptVoucher;
use App\Models\Supplier;
use App\Models\Vendor;
use App\Services\InventoryService;
use App\Services\ReceiptVoucherService;
use Livewire\Component;

class ReceiptVoucherForm extends Component
{
    public $editId = null;

    // Voucher Core
    public $voucher_type = 'CRV'; // CRV, BRV
    public $voucher_no = '';
    public $voucher_date = '';
    public $branch_id = '';
    public $status = 'approved';

    // Payer / Remitter
    public $payer_type = 'general'; // general, customer, vendor, supplier
    public $payer_id = '';
    public $payer_name = '';
    public $payer_cnic = '';
    public $payer_phone = '';

    // Banking & GL Accounts
    public $cash_bank_account_id = '';
    public $credit_account_id = '';

    // Amounts & Instruments
    public $amount = '';
    public $amount_in_words = '';
    public $payment_method = 'Cash';
    public $cheque_no = '';
    public $cheque_date = '';
    public $reference_no = '';
    public $description = '';

    // Master Data
    public $branches = [];
    public $cashBankAccounts = [];
    public $creditAccounts = [];
    public $customers = [];
    public $vendors = [];
    public $suppliers = [];

    public $payerOutstandingBalance = null;

    protected function rules()
    {
        return [
            'voucher_type' => 'required|in:CRV,BRV',
            'voucher_date' => 'required|date',
            'branch_id' => 'nullable|exists:branches,id',
            'payer_type' => 'required|in:general,customer,vendor,supplier',
            'payer_name' => 'required|string|max:150',
            'payer_cnic' => 'nullable|string|max:50',
            'payer_phone' => 'nullable|string|max:50',
            'cash_bank_account_id' => 'required|exists:cash_bank_accounts,id',
            'credit_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:0.01',
            'amount_in_words' => 'nullable|string|max:500',
            'payment_method' => 'required|string|max:30',
            'cheque_no' => 'nullable|string|max:50',
            'cheque_date' => 'nullable|date',
            'reference_no' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:1000',
            'status' => 'required|in:draft,approved',
        ];
    }

    public function getMarqueeId(): ?int
    {
        $user = auth()->user();
        return $user ? ($user->getActiveMarqueeId() ?: $user->marquee_id) : null;
    }

    public function mount($id = null)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('manage_accounting')), 403, 'Unauthorized access to receipt vouchers.');

        $marqueeId = $this->getMarqueeId();
        if ($marqueeId) {
            CashBankAccount::ensureDefaultAccountsForMarquee($marqueeId);
        }

        $this->branches = Branch::where('marquee_id', $marqueeId)->where('status', 'active')->get();
        $this->customers = Customer::where('marquee_id', $marqueeId)->orderBy('first_name')->orderBy('last_name')->get();
        $this->vendors = Vendor::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)->where('status', 'active')->orderBy('name')->get();
        $this->suppliers = Supplier::where('marquee_id', $marqueeId)->where('status', 'active')->orderBy('name')->get();

        // Leaf GL accounts eager-loaded with accountType
        $this->creditAccounts = Account::with('accountType')
            ->where('marquee_id', $marqueeId)
            ->whereDoesntHave('children')
            ->where('is_active', true)
            ->orderBy('account_code')
            ->get();

        if ($id) {
            $voucher = ReceiptVoucher::where('marquee_id', $marqueeId)->findOrFail($id);
            if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
                session()->flash('error', 'Cannot edit a posted receipt voucher.');
                return redirect()->route('finance.receipt-vouchers.index');
            }

            $this->editId = $voucher->id;
            $this->voucher_type = $voucher->voucher_type;
            $this->voucher_no = $voucher->voucher_no;
            $this->voucher_date = $voucher->voucher_date->format('Y-m-d');
            $this->branch_id = $voucher->branch_id ?? '';
            $this->status = $voucher->status;
            $this->payer_type = $voucher->payer_type;
            $this->payer_id = $voucher->payer_id ? (string) $voucher->payer_id : '';
            $this->payer_name = $voucher->payer_name;
            $this->payer_cnic = $voucher->payer_cnic;
            $this->payer_phone = $voucher->payer_phone;
            $this->cash_bank_account_id = $voucher->cash_bank_account_id;
            $this->credit_account_id = $voucher->credit_account_id;
            $this->amount = $voucher->amount;
            $this->amount_in_words = $voucher->amount_in_words;
            $this->payment_method = $voucher->payment_method;
            $this->cheque_no = $voucher->cheque_no;
            $this->cheque_date = $voucher->cheque_date ? $voucher->cheque_date->format('Y-m-d') : '';
            $this->reference_no = $voucher->reference_no;
            $this->description = $voucher->description;
        } else {
            $requestedType = strtoupper((string) request()->query('type', ''));
            if (in_array($requestedType, ['CRV', 'BRV'], true)) {
                $this->voucher_type = $requestedType;
                $this->payment_method = $this->voucher_type === 'CRV' ? 'Cash' : 'Bank Transfer';
            }
            $this->voucher_date = date('Y-m-d');
            if ($user && $user->branch_id) {
                $this->branch_id = $user->branch_id;
            }
            $this->refreshVoucherNo();
        }

        $this->loadCashBankAccounts();
    }

    public function updatedVoucherType($val)
    {
        $this->payment_method = $val === 'CRV' ? 'Cash' : 'Bank Transfer';
        $this->cash_bank_account_id = '';
        $this->loadCashBankAccounts();
        if (!$this->editId) {
            $this->refreshVoucherNo();
        }
    }

    public function updatedBranchId()
    {
        if (!$this->editId) {
            $this->refreshVoucherNo();
        }
    }

    public function refreshVoucherNo()
    {
        $service = app(ReceiptVoucherService::class);
        $marqueeId = $this->getMarqueeId();
        $branchId = $this->branch_id ? (int) $this->branch_id : null;
        $this->voucher_no = $service->generateVoucherNo($this->voucher_type, $marqueeId, null, $branchId);
    }

    public function loadCashBankAccounts()
    {
        $marqueeId = $this->getMarqueeId();
        $query = CashBankAccount::with('account')->where('marquee_id', $marqueeId)->where('status', 'active');

        if ($this->voucher_type === 'CRV') {
            $query->where('type', 'cash');
        } else {
            $query->where('type', 'bank');
        }

        $this->cashBankAccounts = $query->get();
        if ($this->cashBankAccounts->isNotEmpty() && !$this->cash_bank_account_id) {
            $this->cash_bank_account_id = (string) $this->cashBankAccounts->first()->id;
        }
    }

    public function setPayerType($type)
    {
        $this->payer_type = $type;
        $this->updatedPayerType($type);
    }

    public function updatedPayerType($val)
    {
        $this->payer_id = '';
        $this->payer_name = '';
        $this->payer_cnic = '';
        $this->payer_phone = '';
        $this->payerOutstandingBalance = null;

        $marqueeId = $this->getMarqueeId();
        if (!$marqueeId) {
            return;
        }

        $inventoryService = app(InventoryService::class);

        if ($val === 'customer') {
            $arId = $inventoryService->resolvePostingAccountId($marqueeId, null, '1003');
            if ($arId) {
                $this->ensureCreditAccountLoaded($arId, $marqueeId);
                $this->credit_account_id = (string) $arId;
            }
        } elseif ($val === 'vendor') {
            $commAcc = Account::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->whereDoesntHave('children')
                ->where(function ($q) {
                    $q->where('account_code', '1005-VEN')
                      ->orWhere('account_code', '4005')
                      ->orWhere('name', 'like', '%Commission%');
                })
                ->first();
            if ($commAcc) {
                $this->ensureCreditAccountLoaded((int) $commAcc->id, $marqueeId);
                $this->credit_account_id = (string) $commAcc->id;
            }
        } elseif ($val === 'supplier') {
            $apId = $inventoryService->resolvePostingAccountId($marqueeId, null, '2001');
            if ($apId) {
                $this->ensureCreditAccountLoaded($apId, $marqueeId);
                $this->credit_account_id = (string) $apId;
            }
        }
    }

    protected function ensureCreditAccountLoaded(int $accountId, int $marqueeId): void
    {
        if ($this->creditAccounts && !$this->creditAccounts->contains('id', $accountId)) {
            $acc = Account::with('accountType')
                ->withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->find($accountId);
            if ($acc) {
                if ($this->creditAccounts instanceof \Illuminate\Support\Collection) {
                    $this->creditAccounts->push($acc);
                } else {
                    $this->creditAccounts = collect([$acc]);
                }
            }
        }
    }

    public function updatedPayerId($val)
    {
        if (!$val) {
            $this->payerOutstandingBalance = null;
            return;
        }

        $marqueeId = $this->getMarqueeId();

        if ($this->payer_type === 'customer') {
            $cust = Customer::where('marquee_id', $marqueeId)->find($val);
            if ($cust) {
                $this->payer_name = $cust->full_name ?: $cust->name;
                $this->payer_phone = $cust->phone_number ?? '';
                $this->payer_cnic = $cust->cnic_national_id ?? '';
            }
        } elseif ($this->payer_type === 'vendor') {
            $vend = Vendor::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)->find($val);
            if ($vend) {
                $this->payer_name = $vend->name;
                $this->payer_phone = $vend->phone ?? '';
                $this->payerOutstandingBalance = $vend->current_balance ?? 0;
            }
        } elseif ($this->payer_type === 'supplier') {
            $sup = Supplier::where('marquee_id', $marqueeId)->find($val);
            if ($sup) {
                $this->payer_name = $sup->name;
                $this->payer_phone = $sup->mobile_number ?? '';
                $this->payerOutstandingBalance = $sup->current_balance ?? 0;
            }
        }
    }

    public function updatedAmount($val)
    {
        $service = app(ReceiptVoucherService::class);
        if (is_numeric($val) && (float) $val > 0) {
            $this->amount_in_words = $service->numberToWords((float) $val);
        } else {
            $this->amount_in_words = '';
        }
    }

    public function save()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('manage_accounting')), 403, 'Unauthorized.');

        $service = app(ReceiptVoucherService::class);
        $this->validate();

        $marqueeId = $this->getMarqueeId();

        $cbValid = CashBankAccount::where('marquee_id', $marqueeId)->where('id', (int) $this->cash_bank_account_id)->exists();
        if (!$cbValid) {
            $this->addError('cash_bank_account_id', 'Selected Cash/Bank account does not belong to your organization.');
            return;
        }

        $creditAcc = Account::where('marquee_id', $marqueeId)->withCount('children')->find((int) $this->credit_account_id);
        if (!$creditAcc) {
            $this->addError('credit_account_id', 'Selected credit account does not belong to your organization.');
            return;
        }
        if ($creditAcc->children_count > 0) {
            $this->addError('credit_account_id', "Cannot credit header/parent account '{$creditAcc->name}' ({$creditAcc->account_code}). Please select a sub-account.");
            return;
        }

        $cleanPayerId = is_numeric($this->payer_id) ? (int) $this->payer_id : null;

        $payload = [
            'marquee_id' => $marqueeId,
            'branch_id' => $this->branch_id ?: null,
            'voucher_type' => $this->voucher_type,
            'voucher_no' => $this->voucher_no,
            'voucher_date' => $this->voucher_date,
            'payer_type' => $this->payer_type,
            'payer_id' => $cleanPayerId,
            'payer_name' => $this->payer_name,
            'payer_cnic' => $this->payer_cnic,
            'payer_phone' => $this->payer_phone,
            'cash_bank_account_id' => $this->cash_bank_account_id,
            'credit_account_id' => $this->credit_account_id,
            'amount' => $this->amount,
            'amount_in_words' => $this->amount_in_words,
            'payment_method' => $this->payment_method,
            'cheque_no' => $this->cheque_no,
            'cheque_date' => $this->cheque_date ?: null,
            'reference_no' => $this->reference_no,
            'description' => $this->description,
            'status' => $this->status,
        ];

        try {
            if ($this->editId) {
                $voucher = ReceiptVoucher::where('marquee_id', $marqueeId)->findOrFail($this->editId);
                $service->updateReceiptVoucher($voucher, $payload, auth()->id());

                \App\Models\ActivityLog::create([
                    'user_id' => $user->id,
                    'marquee_id' => $marqueeId,
                    'action' => 'receipt_voucher_updated',
                    'description' => "Updated Receipt Voucher #{$voucher->voucher_no}",
                    'model_type' => ReceiptVoucher::class,
                    'model_id' => $voucher->id,
                ]);

                session()->flash('success', "Receipt Voucher {$voucher->voucher_no} updated successfully.");
            } else {
                $voucher = $service->createReceiptVoucher($payload, auth()->id());

                \App\Models\ActivityLog::create([
                    'user_id' => $user->id,
                    'marquee_id' => $marqueeId,
                    'action' => 'receipt_voucher_created',
                    'description' => "Created Receipt Voucher #{$voucher->voucher_no}",
                    'model_type' => ReceiptVoucher::class,
                    'model_id' => $voucher->id,
                ]);

                session()->flash('success', "Receipt Voucher {$voucher->voucher_no} created successfully.");
            }

            return redirect()->route('finance.receipt-vouchers.show', $voucher->id);
        } catch (\Throwable $e) {
            session()->flash('error', 'Failed to save receipt voucher: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $branchesFormatted = collect([
            ['id' => '', 'label' => 'Head Office', 'subtext' => 'Main Office'],
        ])->concat(collect($this->branches)->map(fn($b) => [
            'id' => (string) $b->id,
            'label' => $b->name,
            'subtext' => $b->code ?? null,
            'code' => $b->code ?? null,
        ]))->values()->all();

        $customersFormatted = collect($this->customers)->map(fn($c) => [
            'id' => (string) $c->id,
            'label' => $c->full_name ?: $c->name,
            'subtext' => $c->phone_number ?? '',
            'code' => $c->customer_code ?? null,
        ])->values()->all();

        $vendorsFormatted = collect($this->vendors)->map(fn($ven) => [
            'id' => (string) $ven->id,
            'label' => $ven->name,
            'subtext' => ($ven->vendor_type ?? 'Vendor') . ' • Balance: Rs. ' . number_format($ven->current_balance ?? 0, 0),
        ])->values()->all();

        $suppliersFormatted = collect($this->suppliers)->map(fn($sup) => [
            'id' => (string) $sup->id,
            'label' => $sup->name,
            'subtext' => 'Balance: Rs. ' . number_format($sup->current_balance ?? 0, 0),
            'code' => $sup->supplier_code ?? null,
        ])->values()->all();

        $cashBankAccountsFormatted = collect($this->cashBankAccounts)->map(function ($cba) {
            $bankInfo = $cba->bank_name ? " ({$cba->bank_name} - {$cba->account_number})" : '';
            return [
                'id' => (string) $cba->id,
                'label' => ($cba->account ? $cba->account->name : 'Account #' . $cba->id) . $bankInfo,
                'subtext' => ucfirst($cba->type) . ($cba->branch ? ' • ' . $cba->branch->name : ''),
                'code' => $cba->account_number ?? null,
            ];
        })->values()->all();

        $creditAccountsFormatted = collect($this->creditAccounts)->map(function ($acc) {
            $typeGroup = $acc->accountType ? $acc->accountType->name : $acc->nature;
            return [
                'id' => (string) $acc->id,
                'label' => "[{$acc->account_code}] {$acc->name}",
                'subtext' => $typeGroup,
                'code' => $acc->account_code,
                'group' => $typeGroup,
            ];
        })->values()->all();

        $paymentMethodsFormatted = [
            ['id' => 'Cash', 'label' => 'Cash', 'subtext' => 'Cash in Hand'],
            ['id' => 'Cheque', 'label' => 'Cheque / Demand Draft', 'subtext' => 'Bank Instrument'],
            ['id' => 'Bank Transfer', 'label' => 'Bank Transfer / IBFT', 'subtext' => 'Electronic'],
            ['id' => 'Online', 'label' => 'Online / Digital Payment', 'subtext' => 'Digital Gateway'],
        ];

        return view('livewire.finance.receipt-voucher-form', [
            'branchesFormatted' => $branchesFormatted,
            'customersFormatted' => $customersFormatted,
            'vendorsFormatted' => $vendorsFormatted,
            'suppliersFormatted' => $suppliersFormatted,
            'cashBankAccountsFormatted' => $cashBankAccountsFormatted,
            'creditAccountsFormatted' => $creditAccountsFormatted,
            'paymentMethodsFormatted' => $paymentMethodsFormatted,
        ]);
    }
}
