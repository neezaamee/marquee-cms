<div class="row g-3">
    <div class="col-lg-10 mx-auto">
        <!-- Title Card -->
        <div class="card mb-3">
            <div class="card-header bg-light d-flex justify-content-between align-items-center py-2">
                <h5 class="mb-0 text-primary">
                    <span class="fas fa-file-invoice-dollar me-2"></span>
                    {{ $editId ? 'Edit Receipt Voucher: ' . $voucher_no : 'Create Receipt Voucher' }}
                </h5>
                <a href="{{ route('finance.receipt-vouchers.index') }}" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-arrow-left me-1"></span>Back to List
                </a>
            </div>

            <div class="card-body">
                @if(session()->has('error'))
                    <div class="alert alert-danger alert-dismissible fade show fs-12 py-2" role="alert">
                        <span class="fas fa-times-circle me-1"></span>{{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <form wire:submit.prevent="save">
                    <!-- Voucher Type & Core Info -->
                    <div class="p-3 bg-light rounded border mb-4">
                        <div class="row g-3 align-items-center">
                            <div class="col-md-5">
                                <label class="form-label fs-11 fw-bold text-uppercase text-secondary">Voucher Type</label>
                                <div class="btn-group w-100" role="group">
                                    <button type="button" wire:click="$set('voucher_type', 'CRV')" class="btn btn-sm {{ $voucher_type === 'CRV' ? 'btn-success fw-bold' : 'btn-outline-secondary' }}">
                                        <i class="fas fa-money-bill-wave me-1"></i>Cash Receipt (CRV)
                                    </button>
                                    <button type="button" wire:click="$set('voucher_type', 'BRV')" class="btn btn-sm {{ $voucher_type === 'BRV' ? 'btn-primary fw-bold' : 'btn-outline-secondary' }}">
                                        <i class="fas fa-university me-1"></i>Bank Receipt (BRV)
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fs-11 fw-bold text-uppercase text-secondary">Voucher No</label>
                                <input type="text" wire:model="voucher_no" class="form-control form-control-sm font-mono fw-bold bg-white" readonly>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label fs-11 fw-bold text-uppercase text-secondary">Voucher Date</label>
                                <input type="date" wire:model="voucher_date" class="form-control form-control-sm @error('voucher_date') is-invalid @enderror" required>
                                @error('voucher_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            @if(count($branches) > 1)
                            <div class="col-md-2">
                                <label class="form-label fs-11 fw-bold text-uppercase text-secondary">Branch</label>
                                <x-searchable-select id="rv_branch_id" model="branch_id" :options="$branchesFormatted" placeholder="Head Office" :live="true" />
                            </div>
                            @endif
                        </div>
                    </div>

                    <!-- Payer Section -->
                    <div class="card mb-4 border shadow-none">
                        <div class="card-header bg-200 py-2">
                            <h6 class="mb-0 text-800 fs-12">
                                <span class="fas fa-user-tag me-2 text-primary"></span>Payer / Remitter Information
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label fs-11 fw-bold">Payer Category</label>
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="button" wire:click="setPayerType('general')" class="btn btn-sm {{ $payer_type === 'general' ? 'btn-falcon-primary fw-bold' : 'btn-falcon-default' }}">
                                        <i class="fas fa-user me-1"></i>General / Capital / Misc Income
                                    </button>
                                    <button type="button" wire:click="setPayerType('customer')" class="btn btn-sm {{ $payer_type === 'customer' ? 'btn-falcon-primary fw-bold' : 'btn-falcon-default' }}">
                                        <i class="fas fa-users me-1"></i>Customer
                                    </button>
                                    <button type="button" wire:click="setPayerType('vendor')" class="btn btn-sm {{ $payer_type === 'vendor' ? 'btn-falcon-primary fw-bold' : 'btn-falcon-default' }}">
                                        <i class="fas fa-handshake me-1"></i>Third-Party Vendor (Commission / Refund)
                                    </button>
                                    <button type="button" wire:click="setPayerType('supplier')" class="btn btn-sm {{ $payer_type === 'supplier' ? 'btn-falcon-primary fw-bold' : 'btn-falcon-default' }}">
                                        <i class="fas fa-truck me-1"></i>Supplier (Refund / Rebate)
                                    </button>
                                </div>
                            </div>

                            <div class="row g-3">
                                @if($payer_type === 'customer')
                                    <div class="col-md-6" wire:key="payer-customer-select">
                                        <label class="form-label fs-11 fw-bold">Select Customer</label>
                                        <x-searchable-select id="rv_customer_select" model="payer_id" :options="$customersFormatted" placeholder="-- Choose Customer --" :live="true" />
                                    </div>
                                @elseif($payer_type === 'vendor')
                                    <div class="col-md-6" wire:key="payer-vendor-select">
                                        <label class="form-label fs-11 fw-bold">Select Vendor / Service Provider</label>
                                        <x-searchable-select id="rv_vendor_select" model="payer_id" :options="$vendorsFormatted" placeholder="-- Choose Vendor --" :live="true" />
                                    </div>
                                @elseif($payer_type === 'supplier')
                                    <div class="col-md-6" wire:key="payer-supplier-select">
                                        <label class="form-label fs-11 fw-bold">Select Supplier</label>
                                        <x-searchable-select id="rv_supplier_select" model="payer_id" :options="$suppliersFormatted" placeholder="-- Choose Supplier --" :live="true" />
                                    </div>
                                @endif

                                <div class="col-md-6">
                                    <label class="form-label fs-11 fw-bold">Received From (Payer Name)</label>
                                    <input type="text" wire:model="payer_name" class="form-control form-control-sm @error('payer_name') is-invalid @enderror" placeholder="Name of person / firm making payment" required>
                                    @error('payer_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fs-11 fw-bold">Payer CNIC</label>
                                    <input type="text" wire:model="payer_cnic" class="form-control form-control-sm" placeholder="e.g. 35201-1234567-1">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fs-11 fw-bold">Contact / Phone Number</label>
                                    <input type="text" wire:model="payer_phone" class="form-control form-control-sm" placeholder="0300-1234567">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fs-11 fw-bold">Reference / Slip / Challan #</label>
                                    <input type="text" wire:model="reference_no" class="form-control form-control-sm font-mono" placeholder="e.g. COMM-2026 / DEP-101">
                                </div>

                                @if($payerOutstandingBalance !== null)
                                    <div class="col-12">
                                        <div class="alert alert-subtle-info py-2 mb-0 fs-11">
                                            <i class="fas fa-info-circle me-1"></i>Current Ledger Balance for <strong>{{ $payer_name }}</strong>:
                                            <strong class="font-mono fs-12 ms-1">Rs. {{ number_format($payerOutstandingBalance, 2) }}</strong>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <!-- Financial & Account Details -->
                    <div class="card mb-4 border shadow-none">
                        <div class="card-header bg-200 py-2">
                            <h6 class="mb-0 text-800 fs-12">
                                <span class="fas fa-coins me-2 text-primary"></span>Receipt &amp; Accounting Specifications
                            </h6>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <!-- Receiving Cash / Bank Account (DEBITED) -->
                                <div class="col-md-6" wire:key="rv-receiving-acc-{{ $voucher_type }}">
                                    <label class="form-label fs-11 fw-bold">
                                        {{ $voucher_type === 'CRV' ? 'Receiving Cash Drawer / Safe' : 'Receiving Bank Account' }}
                                    </label>
                                    <x-searchable-select id="rv_cash_bank_account" model="cash_bank_account_id" :options="$cashBankAccountsFormatted" placeholder="-- Choose Account --" :required="true" :live="true" />
                                    @error('cash_bank_account_id') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                </div>

                                <!-- Credit Account Head (CREDITED) -->
                                <div class="col-md-6" wire:key="rv-credit-account-head-select">
                                    <label class="form-label fs-11 fw-bold">Credit Account Head (General Ledger)</label>
                                    <x-searchable-select id="rv_credit_account" model="credit_account_id" :options="$creditAccountsFormatted" placeholder="-- Choose GL Account --" :required="true" :live="true" />
                                    @error('credit_account_id') <div class="text-danger fs-11 mt-1">{{ $message }}</div> @enderror
                                    <div class="fs-10 text-muted mt-1">This account will be credited upon posting (e.g. Income, Capital, Commission Receivable, Accounts Receivable).</div>
                                </div>

                                <!-- Amount (PKR) -->
                                <div class="col-md-4">
                                    <label class="form-label fs-11 fw-bold">Amount Received (PKR)</label>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text fw-bold">Rs.</span>
                                        <input type="number" step="0.01" wire:model.live.debounce.300ms="amount" class="form-control form-control-sm font-mono fw-bold fs-13 @error('amount') is-invalid @enderror" placeholder="0.00" required>
                                        @error('amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>

                                <!-- Receipt Method -->
                                <div class="col-md-4">
                                    <label class="form-label fs-11 fw-bold">Receipt Method</label>
                                    <x-searchable-select id="rv_payment_method" model="payment_method" :options="$paymentMethodsFormatted" placeholder="Select Method" />
                                </div>

                                @if($voucher_type === 'BRV' || $payment_method === 'Cheque')
                                    <div class="col-md-2">
                                        <label class="form-label fs-11 fw-bold">Cheque Number</label>
                                        <input type="text" wire:model="cheque_no" class="form-control form-control-sm font-mono" placeholder="CHQ-001245">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label fs-11 fw-bold">Cheque Date</label>
                                        <input type="date" wire:model="cheque_date" class="form-control form-control-sm">
                                    </div>
                                @endif

                                <!-- Amount in Words -->
                                <div class="col-12">
                                    <label class="form-label fs-11 fw-bold">Amount in Words</label>
                                    <input type="text" wire:model="amount_in_words" class="form-control form-control-sm font-italic bg-light text-dark fw-bold" placeholder="Auto-generated in words...">
                                </div>

                                <!-- Description / Particulars -->
                                <div class="col-12">
                                    <label class="form-label fs-11 fw-bold">Particulars / Receipt Description</label>
                                    <textarea wire:model="description" class="form-control form-control-sm" rows="3" placeholder="Provide details of what this receipt is for..."></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Workflow Stage Option -->
                    <div class="p-3 bg-light rounded border mb-4">
                        <label class="form-label fs-11 fw-bold text-uppercase text-secondary d-block">Initial Workflow Status</label>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" wire:model="status" id="rvStatusApproved" value="approved">
                            <label class="form-check-label fs-12 fw-bold text-success" for="rvStatusApproved">
                                <i class="fas fa-check-circle me-1"></i>Approved (Ready to Print &amp; Confirm)
                            </label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" wire:model="status" id="rvStatusDraft" value="draft">
                            <label class="form-check-label fs-12 text-secondary" for="rvStatusDraft">
                                <i class="fas fa-pencil-alt me-1"></i>Draft (Unapproved)
                            </label>
                        </div>
                        <div class="fs-10 text-muted mt-2">
                            <i class="fas fa-shield-alt me-1"></i>Regardless of status, <strong>no GL entries are posted</strong> until you confirm &ldquo;Confirm Receipt &amp; Post to GL&rdquo;.
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="d-flex justify-content-between align-items-center">
                        <a href="{{ route('finance.receipt-vouchers.index') }}" class="btn btn-falcon-default btn-sm">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            <span class="fas fa-save me-1"></span>{{ $editId ? 'Update Receipt Voucher' : 'Save & Generate Receipt Voucher' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
