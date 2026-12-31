<div>
    @if (session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show py-2 px-3 fs-12 mb-3 no-print" role="alert">
            <span class="fas fa-check-circle me-1"></span> {{ session('success') }}
            <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if (session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show py-2 px-3 fs-12 mb-3 no-print" role="alert">
            <span class="fas fa-exclamation-triangle me-1"></span> {{ session('error') }}
            <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Supplier Ledger Details Header -->
    <div class="card mb-3 border border-200 shadow-sm">
        <div class="card-body py-3 px-4 bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4 class="mb-1 text-primary fw-bold">{{ $supplier->name }}</h4>
                <p class="mb-1 text-600 fs-12">
                    <span class="badge badge-subtle-secondary font-monospace me-2">{{ $supplier->supplier_code }}</span>
                    @if($supplier->contact_person) <span class="fas fa-user-alt me-1"></span>{{ $supplier->contact_person }} | @endif
                    <span class="fas fa-phone-alt me-1"></span>{{ $supplier->mobile_number }} |
                    <span class="fas fa-map-marker-alt me-1"></span>{{ $supplier->city ?: 'No City' }}
                </p>
                @if($supplier->categories->isNotEmpty())
                    <div class="d-flex align-items-center gap-1 flex-wrap mt-1">
                        <span class="text-500 fs-11 me-1"><span class="fas fa-tags me-1"></span>Categories:</span>
                        @foreach($supplier->categories as $cat)
                            <span class="badge badge-subtle-primary rounded-pill fs-11">{{ $cat->name }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="text-end">
                <span class="fs-12 text-600 fw-bold d-block">Outstanding Balance:</span>
                <h3 class="mb-0 font-monospace fw-black text-danger">Rs. {{ number_format($supplier->current_balance, 2) }}</h3>
            </div>
        </div>
    </div>

    <!-- Quick action links -->
    <div class="card mb-3">
        <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <a href="{{ route('suppliers.index') }}" class="btn btn-falcon-default btn-sm">
                <span class="fas fa-arrow-left me-1"></span>Back to Directory
            </a>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <!-- Recalculate Ledger -->
                <button wire:click="recalculateLedger" wire:loading.attr="disabled" type="button" class="btn btn-falcon-default btn-sm" title="Recalculate and synchronize all chronological running balances">
                    <span wire:loading.remove wire:target="recalculateLedger" class="fas fa-sync-alt me-1 text-primary"></span>
                    <span wire:loading wire:target="recalculateLedger" class="spinner-border spinner-border-sm me-1"></span>Recalculate Ledger
                </button>

                <!-- Export to Excel -->
                <button wire:click="exportExcel" type="button" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-file-excel me-1 text-success"></span>Export to Excel
                </button>

                <!-- Download PDF -->
                <a href="{{ route('suppliers.ledger.pdf', $supplier->id) }}" target="_blank" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-file-pdf me-1 text-danger"></span>Download PDF
                </a>

                <!-- Print -->
                <a href="{{ route('suppliers.ledger.print', $supplier->id) }}" target="_blank" class="btn btn-falcon-default btn-sm">
                    <span class="fas fa-print me-1 text-primary"></span>Print
                </a>

                <!-- Share -->
                <div class="dropdown font-sans-serif d-inline-block">
                    <button class="btn btn-falcon-default btn-sm dropdown-toggle" type="button" id="shareLedgerDropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <span class="fas fa-share-alt me-1 text-info"></span>Share
                    </button>
                    <div class="dropdown-menu dropdown-menu-end py-2" aria-labelledby="shareLedgerDropdown" style="min-width: 220px;">
                        <button class="dropdown-item d-flex align-items-center" type="button" wire:click="sendWhatsapp" wire:loading.attr="disabled" wire:target="sendWhatsapp">
                            <span class="fab fa-whatsapp me-2 text-success fs-9"></span>
                            <span wire:loading.remove wire:target="sendWhatsapp">Send PDF via WhatsApp</span>
                            <span wire:loading wire:target="sendWhatsapp">Preparing WhatsApp...</span>
                        </button>
                        <button class="dropdown-item d-flex align-items-center" type="button" onclick="navigator.clipboard.writeText('{{ route('suppliers.ledger', $supplier->id) }}'); alert('Ledger link copied to clipboard!');">
                            <span class="fas fa-link me-2 text-primary fs-10"></span>Copy Ledger Link
                        </button>
                    </div>
                </div>

                @if(auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('manage_accounting'))
                    <button wire:click="$set('showPaymentModal', true)" class="btn btn-falcon-primary btn-sm">
                        <span class="fas fa-wallet me-1"></span>Record Vendor Payment
                    </button>
                @endif
            </div>
        </div>
    </div>

    @if($showPaymentModal)
        <!-- Manual Payment Card Form -->
        <div class="card mb-3 border border-success">
            <div class="card-header bg-success text-white py-2">
                <h6 class="mb-0 text-white"><span class="fas fa-money-bill-wave me-2"></span>Record Manual Payment to Supplier</h6>
            </div>
            <div class="card-body">
                <form wire:submit.prevent="recordPayment">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label" for="pay-amount">Payment Amount (Rs.) *</label>
                            <input wire:model="payment_amount" type="number" step="0.01" class="form-control form-control-sm @error('payment_amount') is-invalid @enderror" id="pay-amount" />
                            @error('payment_amount') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-3">
                            <label class="form-label" for="pay-date">Payment Date *</label>
                            <input wire:model="payment_date" type="date" class="form-control form-control-sm @error('payment_date') is-invalid @enderror" id="pay-date" />
                            @error('payment_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-3">
                            <label class="form-label" for="pay-account">Cash/Bank Account *</label>
                            <select wire:model="cash_bank_account_id" class="form-select form-select-sm @error('cash_bank_account_id') is-invalid @enderror" id="pay-account">
                                <option value="">Select Cash/Bank Account</option>
                                @php
                                    $cashGroup = $cashAccounts->where('type', 'cash');
                                    $bankGroup = $cashAccounts->where('type', 'bank');
                                @endphp
                                @if($cashGroup->isNotEmpty())
                                    <optgroup label="Cash in Hand / Cash Drawers">
                                        @foreach($cashGroup as $acc)
                                            <option value="{{ $acc->id }}">{{ $acc->display_name }} (Bal: Rs. {{ number_format($acc->current_balance, 2) }})</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if($bankGroup->isNotEmpty())
                                    <optgroup label="Bank Accounts">
                                        @foreach($bankGroup as $acc)
                                            <option value="{{ $acc->id }}">{{ $acc->display_name }} (Bal: Rs. {{ number_format($acc->current_balance, 2) }})</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                                @if($cashGroup->isEmpty() && $bankGroup->isEmpty())
                                    @foreach($cashAccounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->display_name }} (Bal: Rs. {{ number_format($acc->current_balance, 2) }})</option>
                                    @endforeach
                                @endif
                            </select>
                            @error('cash_bank_account_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-3">
                            <label class="form-label" for="pay-ref">Reference No / Chq #</label>
                            <input wire:model="reference_no" type="text" class="form-control form-control-sm" id="pay-ref" placeholder="e.g. Cheque-12345" />
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="pay-desc">Payment Narration / Remarks</label>
                            <input wire:model="description" type="text" class="form-control form-control-sm" id="pay-desc" placeholder="Details of payment..." />
                        </div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-3">
                        <button type="button" wire:click="resetPaymentForm" class="btn btn-falcon-default btn-sm">Cancel</button>
                        <button type="submit" class="btn btn-success btn-sm">
                            <span class="fas fa-check-circle me-1"></span>Post Payment
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Ledger Transaction statement grid -->
    <div class="card">
        <div class="card-header bg-light">
            <h6 class="mb-0 fw-bold">Supplier Transaction Ledger Statement</h6>
        </div>
        <div class="card-body p-0">
            @if(session('success'))
                <div class="alert alert-success border-2 d-flex align-items-center m-3" role="alert">
                    <div class="bg-success me-3 icon-item"><span class="fas fa-check-circle text-white fs-8"></span></div>
                    <p class="mb-0 flex-1">{{ session('success') }}</p>
                    <button class="btn-close" type="button" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="table-responsive scrollbar">
                <table class="table table-sm table-striped fs-9 mb-0 align-middle">
                    <thead class="bg-200 text-900">
                        <tr>
                            <th class="px-3" style="width: 100px;">Date</th>
                            <th style="width: 120px;">Voucher No</th>
                            <th style="width: 150px;">Supplier Invoice #</th>
                            <th style="width: 140px;">Transaction Type</th>
                            <th>Description</th>
                            <th class="text-end" style="width: 120px;">Debit (Paid/Ret)</th>
                            <th class="text-end" style="width: 120px;">Credit (Billed)</th>
                            <th class="text-end px-3" style="width: 140px;">Balance (Payable)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ledgers as $ledger)
                            <tr>
                                <td class="px-3 text-nowrap">{{ $ledger->transaction_date->format('Y-m-d') }}</td>
                                <td class="font-monospace fw-bold">{{ $ledger->voucher_no ?: '—' }}</td>
                                <td class="font-monospace">
                                    @php
                                        $suppInv = $ledger->resolved_supplier_invoice_number;
                                    @endphp
                                    @if($suppInv)
                                        <span class="badge badge-subtle-primary font-monospace fs-11 fw-bold">{{ $suppInv }}</span>
                                        @if($ledger->purchaseInvoice && $ledger->purchaseInvoice->reference_number && $ledger->purchaseInvoice->invoice_number && $ledger->purchaseInvoice->reference_number !== $ledger->purchaseInvoice->invoice_number)
                                            <div class="fs-11 text-muted" title="Internal System Invoice #">{{ $ledger->purchaseInvoice->invoice_number }}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    @php
                                        $badges = [
                                            'OpeningBalance' => 'secondary',
                                            'PurchaseInvoice' => 'primary',
                                            'PurchaseReturn' => 'warning',
                                            'VendorPayment' => 'success'
                                        ];
                                        $bc = $badges[$ledger->reference_type] ?? 'dark';
                                    @endphp
                                    <span class="badge badge-subtle-{{ $bc }}">{{ $ledger->reference_type }}</span>
                                </td>
                                <td class="text-muted">{{ $ledger->description }}</td>
                                <td class="text-end font-monospace text-success fw-semi-bold">
                                    {{ $ledger->debit > 0 ? 'Rs. ' . number_format($ledger->debit, 2) : '—' }}
                                </td>
                                <td class="text-end font-monospace text-dark fw-semi-bold">
                                    {{ $ledger->credit > 0 ? 'Rs. ' . number_format($ledger->credit, 2) : '—' }}
                                </td>
                                <td class="text-end px-3 font-monospace fw-bold text-danger">
                                    Rs. {{ number_format($ledger->running_balance, 2) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-4 text-muted">No transaction history recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($ledgers->hasPages())
            <div class="card-footer d-flex align-items-center justify-content-center bg-light">
                {{ $ledgers->links() }}
            </div>
        @endif
    </div>
</div>
