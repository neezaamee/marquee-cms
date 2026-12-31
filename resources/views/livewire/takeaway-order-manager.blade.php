<div class="container-fluid p-0">
    @if (session()->has('success'))
        <div class="alert alert-success alert-dismissible fade show mb-3 d-flex justify-content-between align-items-center" role="alert">
            <div>
                <i class="fas fa-check-circle me-1"></i>{{ session('success') }}
                @if($lastCreatedOrderId)
                    <a href="{{ route('takeaway.receipt', $lastCreatedOrderId) }}" target="_blank" class="btn btn-success btn-xs ms-2">
                        <i class="fas fa-print me-1"></i>Print Receipt ({{ $lastCreatedOrderNo }})
                    </a>
                @endif
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if (session()->has('error'))
        <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
            <i class="fas fa-exclamation-triangle me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if($isFormOpen)
        <!-- ======================================================= -->
        <!-- TAKEAWAY / COUNTER POS ORDER ENTRY                      -->
        <!-- ======================================================= -->
        <div class="row mb-3">
            <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" wire:click="closeCreateForm" class="btn btn-outline-secondary btn-sm">
                        <i class="fas fa-arrow-left me-1"></i>Back to Orders
                    </button>
                    <div>
                        <h4 class="mb-0 text-secondary">
                            <span class="fas fa-shopping-bag text-primary me-1"></span>
                            {{ $editingOrderId ? 'Edit / Tap Bill — ' . $editingOrderNumber : 'New Takeaway / Counter Sale' }}
                        </h4>
                        <div class="text-muted fs-11">
                            {{ $editingOrderId ? 'Tap to add or update items on this open bill, save changes, or post the final sale' : 'Sell cooked dishes (Qorma, Biryani, Naan/Roti, etc.) without a hall booking' }}
                        </div>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" wire:click="closeCreateForm" class="btn btn-outline-secondary btn-sm">Cancel</button>
                    <button type="button" wire:click="saveDraftOrder" wire:loading.attr="disabled" wire:target="saveDraftOrder,saveOrder" class="btn btn-outline-primary btn-sm px-3">
                        <span wire:loading.remove wire:target="saveDraftOrder">
                            <i class="fas fa-save me-1"></i>Save
                        </span>
                        <span wire:loading wire:target="saveDraftOrder">
                            <i class="fas fa-spinner fa-spin me-1"></i>Saving...
                        </span>
                    </button>
                    <button type="button" wire:click="saveOrder" wire:loading.attr="disabled" wire:target="saveDraftOrder,saveOrder" class="btn btn-primary btn-sm px-3">
                        <span wire:loading.remove wire:target="saveOrder">
                            <i class="fas fa-check-circle me-1"></i>Save & Post Sale
                        </span>
                        <span wire:loading wire:target="saveOrder">
                            <i class="fas fa-spinner fa-spin me-1"></i>Posting...
                        </span>
                    </button>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                <strong>Please fix the following:</strong>
                <ul class="mb-0 ps-3 fs-11 mt-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <div class="row g-3">
            <!-- LEFT COLUMN: MENU CATALOG & CUSTOM ITEM ENTRY -->
            <div class="col-lg-6">
                <div class="card border border-200 shadow-sm mb-3">
                    <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h6 class="mb-0 text-700">
                            <i class="fas fa-utensils me-1 text-primary"></i>Cooked Food Menu Catalog
                        </h6>
                        <div class="d-flex gap-2">
                            <input type="search" wire:model.live.debounce.250ms="menuSearch" class="form-control form-control-sm" placeholder="Search dish..." style="max-width: 170px;">
                            <select wire:model.live="menuCategoryFilter" class="form-select form-select-sm" style="max-width: 150px;">
                                <option value="">All Categories</option>
                                @foreach($menuCategories as $cat)
                                    <option value="{{ $cat->id }}">{{ $cat->category_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="card-body p-2" style="max-height: 360px; overflow-y: auto;">
                        @if($menuItems->isEmpty())
                            <div class="text-center py-4 text-muted fs-11">
                                No matching active menu items found. Use Quick Custom Item below to add any item directly.
                            </div>
                        @else
                            <div class="row g-2">
                                @foreach($menuItems as $mItem)
                                    <div class="col-6 col-md-4">
                                        <button type="button"
                                                wire:click="addMenuItem({{ $mItem->id }})"
                                                class="btn btn-outline-secondary btn-sm w-100 text-start p-2 h-100 d-flex flex-column justify-content-between border-200 bg-white">
                                            <div>
                                                <div class="fw-bold text-dark fs-11 text-truncate" title="{{ $mItem->item_name }}">
                                                    {{ $mItem->item_name }}
                                                </div>
                                                @if($mItem->urdu_name)
                                                    <div class="text-muted fs-11 text-truncate">{{ $mItem->urdu_name }}</div>
                                                @endif
                                                <div class="fs-11 text-500">{{ $mItem->category->category_name ?? '' }}</div>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center mt-2 pt-1 border-top border-100 w-100">
                                                <span class="badge bg-primary-subtle text-primary font-monospace">
                                                    Rs. {{ number_format($mItem->selling_price, 0) }}
                                                </span>
                                                <span class="fs-11 text-muted">{{ $mItem->unit ?: 'Plate' }}</span>
                                            </div>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <!-- QUICK CUSTOM ITEM / WEIGHT / NAAN-ROTI ENTRY -->
                <div class="card border border-200 shadow-sm">
                    <div class="card-header bg-light py-2">
                        <h6 class="mb-0 text-700">
                            <i class="fas fa-plus-circle me-1 text-success"></i>Quick Add Custom Dish / Weight / Bread
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label fs-11 mb-1">Item Name <span class="text-danger">*</span></label>
                                <input type="text" wire:model="custom_item_name" class="form-control form-control-sm" placeholder="e.g. Chicken Qorma / Naan">
                            </div>
                            <div class="col-md-2 col-4">
                                <label class="form-label fs-11 mb-1">Unit</label>
                                <input type="text" wire:model="custom_unit" list="takeawayUnits" class="form-control form-control-sm" placeholder="Kg">
                                <datalist id="takeawayUnits">
                                    <option value="Kg">
                                    <option value="Plate">
                                    <option value="Portion">
                                    <option value="Pcs">
                                    <option value="Naan">
                                    <option value="Roti">
                                    <option value="Box">
                                    <option value="Deg">
                                </datalist>
                            </div>
                            <div class="col-md-2 col-4">
                                <label class="form-label fs-11 mb-1">Qty</label>
                                <input type="number" step="0.01" min="0.01" wire:model="custom_qty" class="form-control form-control-sm text-end">
                            </div>
                            <div class="col-md-3 col-4">
                                <label class="form-label fs-11 mb-1">Rate (PKR)</label>
                                <input type="number" step="0.01" min="0" wire:model="custom_price" class="form-control form-control-sm text-end" placeholder="0.00">
                            </div>
                            <div class="col-12 text-end mt-2">
                                <button type="button" wire:click="addCustomItem" class="btn btn-success btn-sm">
                                    <i class="fas fa-plus me-1"></i>Add to Order
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RIGHT COLUMN: ORDER CART, CUSTOMER & PAYMENT -->
            <div class="col-lg-6">
                <div class="card border border-200 shadow-sm mb-3">
                    <div class="card-header bg-light py-2">
                        <h6 class="mb-0 text-700">
                            <i class="fas fa-receipt me-1 text-primary"></i>Order Details & Customer
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Branch <span class="text-danger">*</span></label>
                                <select wire:model.live="branch_id" class="form-select form-select-sm">
                                    <option value="">Select Branch</option>
                                    @foreach($branches as $b)
                                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Order Date <span class="text-danger">*</span></label>
                                <input type="date" wire:model="order_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Order Type</label>
                                <select wire:model="order_type" class="form-select form-select-sm">
                                    <option value="Takeaway">Takeaway</option>
                                    <option value="Carryout">Carryout</option>
                                    <option value="Counter">Counter Sale</option>
                                    <option value="Delivery">Delivery</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Existing Customer</label>
                                <select wire:model.live="customer_id" class="form-select form-select-sm">
                                    <option value="">Walk-In Customer</option>
                                    @foreach($customers as $cust)
                                        <option value="{{ $cust->id }}">{{ $cust->full_name }} ({{ $cust->phone_number }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Customer Name</label>
                                <input type="text" wire:model="customer_name" class="form-control form-control-sm" placeholder="Walk-In Customer">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Phone</label>
                                <input type="text" wire:model="customer_phone" class="form-control form-control-sm" placeholder="03XX-XXXXXXX">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ORDER LINE ITEMS TABLE -->
                <div class="card border border-200 shadow-sm mb-3">
                    <div class="card-header bg-light py-2 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0 text-700">
                            <i class="fas fa-shopping-cart me-1 text-primary"></i>Order Items
                            <span class="badge bg-primary-subtle text-primary ms-1">{{ count($formItems) }}</span>
                        </h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover mb-0 align-middle fs-11">
                                <thead class="bg-200 text-700">
                                    <tr>
                                        <th class="ps-3">Item</th>
                                        <th style="width: 85px;">Unit</th>
                                        <th style="width: 85px;" class="text-end">Qty</th>
                                        <th style="width: 100px;" class="text-end">Rate</th>
                                        <th style="width: 95px;" class="text-end">Total</th>
                                        <th style="width: 40px;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($formItems as $idx => $line)
                                        <tr>
                                            <td class="ps-3 fw-semi-bold text-dark">{{ $line['item_name'] }}</td>
                                            <td>
                                                <input type="text" wire:model.live.debounce.300ms="formItems.{{ $idx }}.unit" class="form-control form-control-sm px-1">
                                            </td>
                                            <td>
                                                <input type="number" step="0.01" min="0.01" wire:model.live.debounce.250ms="formItems.{{ $idx }}.quantity" class="form-control form-control-sm text-end px-1 font-monospace">
                                            </td>
                                            <td>
                                                <input type="number" step="0.01" min="0" wire:model.live.debounce.250ms="formItems.{{ $idx }}.unit_price" class="form-control form-control-sm text-end px-1 font-monospace">
                                            </td>
                                            <td class="text-end font-monospace fw-bold">
                                                {{ number_format((float) $line['quantity'] * (float) $line['unit_price'], 2) }}
                                            </td>
                                            <td class="text-center pe-2">
                                                <button type="button" wire:click="removeItemRow({{ $idx }})" class="btn btn-link text-danger p-0">
                                                    <i class="fas fa-trash-alt"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center py-4 text-muted">
                                                Click any dish on the left or add a custom item to start the order.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- BILLING, TAX, PAYMENT & KITCHEN DEDUCTION -->
                <div class="card border border-200 shadow-sm">
                    <div class="card-body p-3">
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="form-label fs-11 mb-1">Packaging (PKR)</label>
                                <input type="number" step="0.01" min="0" wire:model.live.debounce.250ms="packaging_charges" class="form-control form-control-sm text-end font-monospace">
                            </div>
                            <div class="col-4">
                                <label class="form-label fs-11 mb-1">Tax Rate (%)</label>
                                <input type="number" step="0.01" min="0" max="100" wire:model.live.debounce.250ms="tax_rate" class="form-control form-control-sm text-end font-monospace">
                            </div>
                            <div class="col-4">
                                <label class="form-label fs-11 mb-1">Discount (PKR)</label>
                                <input type="number" step="0.01" min="0" wire:model.live.debounce.250ms="discount_amount" class="form-control form-control-sm text-end font-monospace">
                            </div>
                        </div>

                        <div class="bg-light border rounded p-2 mb-3 fs-11">
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Items Subtotal:</span>
                                <span class="font-monospace fw-bold">Rs. {{ number_format($subtotal, 2) }}</span>
                            </div>
                            @if($tax_amount > 0)
                                <div class="d-flex justify-content-between">
                                    <span class="text-muted">Tax ({{ number_format($tax_rate, 2) }}%):</span>
                                    <span class="font-monospace">Rs. {{ number_format($tax_amount, 2) }}</span>
                                </div>
                            @endif
                            <div class="d-flex justify-content-between border-top mt-1 pt-1 fs-10">
                                <span class="fw-bold text-dark">Grand Total:</span>
                                <span class="font-monospace fw-bolder text-primary">Rs. {{ number_format($grand_total, 2) }}</span>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label fs-11 mb-1">Payment Method</label>
                                <select wire:model.live="payment_method" class="form-select form-select-sm">
                                    <option value="Cash">Cash</option>
                                    <option value="Bank Transfer">Bank Transfer</option>
                                    <option value="Card">Card</option>
                                    <option value="Online">Online / Wallet</option>
                                    <option value="Credit">Credit (Pay Later)</option>
                                </select>
                            </div>
                            @if($payment_method !== 'Credit')
                                <div class="col-md-4">
                                    <label class="form-label fs-11 mb-1">Deposit Account</label>
                                    <select wire:model="cash_bank_account_id" class="form-select form-select-sm">
                                        @foreach($cashBankAccounts as $cb)
                                            <option value="{{ $cb->id }}">{{ $cb->display_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fs-11 mb-1">Paid Amount</label>
                                    <input type="number" step="0.01" min="0" wire:model="paid_amount" class="form-control form-control-sm text-end font-monospace fw-bold">
                                </div>
                            @endif
                        </div>

                        <div class="border-top pt-2 mt-2">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="deductKitchenStock" wire:model.live="deduct_kitchen_stock">
                                <label class="form-check-label fs-11 fw-semi-bold" for="deductKitchenStock">
                                    Auto-deduct kitchen ingredients (for menu items with linked Recipes)
                                </label>
                            </div>
                            @if($deduct_kitchen_stock)
                                <div class="mb-2">
                                    <select wire:model="department_id" class="form-select form-select-sm">
                                        <option value="">Select Kitchen Department</option>
                                        @foreach($kitchenDepartments as $dept)
                                            <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>

                        <div class="mb-3">
                            <input type="text" wire:model="notes" class="form-control form-control-sm" placeholder="Order remarks / delivery or packing notes...">
                        </div>

                        <div class="d-flex justify-content-end gap-2 flex-wrap">
                            <button type="button" wire:click="closeCreateForm" class="btn btn-secondary btn-sm">Cancel</button>
                            <button type="button" wire:click="saveDraftOrder" wire:loading.attr="disabled" wire:target="saveDraftOrder,saveOrder" class="btn btn-outline-primary btn-sm px-3">
                                <span wire:loading.remove wire:target="saveDraftOrder">
                                    <i class="fas fa-save me-1"></i>Save
                                </span>
                                <span wire:loading wire:target="saveDraftOrder">
                                    <i class="fas fa-spinner fa-spin me-1"></i>Saving...
                                </span>
                            </button>
                            <button type="button" wire:click="saveOrder" wire:loading.attr="disabled" wire:target="saveDraftOrder,saveOrder" class="btn btn-primary btn-sm px-4">
                                <span wire:loading.remove wire:target="saveOrder">
                                    <i class="fas fa-check-circle me-1"></i>Complete & Post Sale
                                </span>
                                <span wire:loading wire:target="saveOrder">
                                    <i class="fas fa-spinner fa-spin me-1"></i>Posting...
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @else
        <!-- ======================================================= -->
        <!-- TAKEAWAY ORDERS REGISTER                                -->
        <!-- ======================================================= -->
        <div class="row mb-3">
            <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h4 class="mb-0 text-secondary">
                        <span class="fas fa-shopping-bag me-2 text-primary"></span>Takeaway & Counter Food Sales
                    </h4>
                    <div class="text-muted fs-11 mt-1">Manage walk-in, carryout, and counter sales of cooked dishes with automatic GL posting</div>
                </div>
                <button wire:click="openCreateForm" class="btn btn-primary btn-sm">
                    <span class="fas fa-plus me-1"></span>New Takeaway Sale
                </button>
            </div>
        </div>

        <!-- Today KPIs -->
        <div class="row g-3 mb-3">
            <div class="col-sm-6 col-xl-3">
                <div class="card border border-200 shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <div class="text-muted fs-11 text-uppercase fw-semi-bold">Today's Orders</div>
                        <div class="fs-7 fw-bold text-dark font-monospace">{{ $todayOrdersCount }}</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border border-200 shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <div class="text-muted fs-11 text-uppercase fw-semi-bold">Today's Sales</div>
                        <div class="fs-7 fw-bold text-primary font-monospace">Rs. {{ number_format($todaySalesTotal, 2) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border border-200 shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <div class="text-muted fs-11 text-uppercase fw-semi-bold">Today's Collected</div>
                        <div class="fs-7 fw-bold text-success font-monospace">Rs. {{ number_format($todayCollectedTotal, 2) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="card border border-200 shadow-sm h-100">
                    <div class="card-body py-2 px-3">
                        <div class="text-muted fs-11 text-uppercase fw-semi-bold">Today's Credit Due</div>
                        <div class="fs-7 fw-bold text-warning font-monospace">Rs. {{ number_format($todayPendingTotal, 2) }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border border-200 shadow-sm">
            <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h5 class="mb-0 text-700">Takeaway Sales Register</h5>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <input type="search" wire:model.live.debounce.300ms="search" class="form-control form-control-sm" placeholder="Search order #, item, customer..." style="max-width: 210px;">
                    @if(count($branches) > 1)
                        <select wire:model.live="filterBranch" class="form-select form-select-sm" style="max-width: 150px;">
                            <option value="">All Branches</option>
                            @foreach($branches as $b)
                                <option value="{{ $b->id }}">{{ $b->name }}</option>
                            @endforeach
                        </select>
                    @endif
                    <select wire:model.live="filterStatus" class="form-select form-select-sm" style="max-width: 135px;">
                        <option value="">All Status</option>
                        <option value="Pending">Pending / Open</option>
                        <option value="Completed">Completed</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                    <select wire:model.live="filterPaymentStatus" class="form-select form-select-sm" style="max-width: 130px;">
                        <option value="">All Payments</option>
                        <option value="Paid">Paid</option>
                        <option value="Partial">Partial</option>
                        <option value="Unpaid">Unpaid</option>
                        <option value="Refunded">Refunded</option>
                    </select>
                    <input type="date" wire:model.live="filterDateFrom" class="form-control form-control-sm" style="max-width: 135px;">
                    <input type="date" wire:model.live="filterDateTo" class="form-control form-control-sm" style="max-width: 135px;">
                    @if($filterDateFrom || $filterDateTo)
                        <button type="button" wire:click="clearDateFilters" class="btn btn-outline-secondary btn-sm">All Dates</button>
                    @endif
                </div>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-striped table-hover mb-0 align-middle fs-11">
                        <thead class="bg-200 text-800">
                            <tr>
                                <th class="ps-3">Order #</th>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Items</th>
                                <th class="text-end">Total</th>
                                <th class="text-end">Paid</th>
                                <th>Payment</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($orders as $order)
                                <tr>
                                    <td class="ps-3 font-monospace fw-bold">
                                        {{ $order->order_number }}
                                        <div class="fs-11 text-muted fw-normal">{{ $order->order_type }}</div>
                                    </td>
                                    <td>{{ $order->order_date->format('Y-m-d') }}</td>
                                    <td>
                                        <div class="fw-semi-bold text-dark">{{ $order->customer_name }}</div>
                                        @if($order->customer_phone)
                                            <div class="text-muted font-monospace">{{ $order->customer_phone }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge badge-subtle-secondary">{{ $order->items->count() }} items</span>
                                        <div class="text-muted text-truncate" style="max-width: 240px;">
                                            {{ $order->items->map(fn($i) => $i->item_name . ' (' . $i->quantity . ' ' . $i->unit . ')')->join(', ') }}
                                        </div>
                                    </td>
                                    <td class="text-end font-monospace fw-bold">Rs. {{ number_format($order->grand_total, 2) }}</td>
                                    <td class="text-end font-monospace">Rs. {{ number_format($order->paid_amount, 2) }}</td>
                                    <td>
                                        <span class="badge badge-subtle-{{ $order->payment_status === 'Paid' ? 'success' : ($order->payment_status === 'Partial' ? 'warning' : 'danger') }}">
                                            {{ $order->payment_status }}
                                        </span>
                                        <div class="text-muted fs-11">{{ $order->payment_method }}</div>
                                    </td>
                                    <td>
                                        <span class="badge badge-subtle-{{ $order->status === 'Completed' ? 'success' : ($order->status === 'Cancelled' ? 'secondary' : 'info') }}">
                                            {{ $order->status }}
                                        </span>
                                    </td>
                                    <td class="text-end pe-3 text-nowrap">
                                        <button wire:click="viewOrderDetails({{ $order->id }})" class="btn btn-outline-info btn-xs me-1" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <a href="{{ route('takeaway.receipt', $order->id) }}" target="_blank" class="btn btn-outline-secondary btn-xs me-1" title="Print Receipt">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        @if($order->isEditable())
                                            <button wire:click="openEditForm({{ $order->id }})" class="btn btn-outline-primary btn-xs me-1" title="Edit / Tap Bill">
                                                <i class="fas fa-edit me-1"></i>Edit/Tap Bill
                                            </button>
                                        @elseif($order->status !== 'Cancelled')
                                            <span class="badge bg-light text-secondary border me-1" title="Payment/Sale posted — locked">
                                                <i class="fas fa-lock"></i>
                                            </span>
                                        @endif
                                        @if(!$order->isEditable() && $order->status !== 'Cancelled' && $order->balance_due > 0)
                                            <button wire:click="openPaymentModal({{ $order->id }})" class="btn btn-outline-success btn-xs me-1" title="Collect Balance">
                                                <i class="fas fa-hand-holding-usd"></i>
                                            </button>
                                        @endif
                                        @if($order->status !== 'Cancelled')
                                            <button wire:click="openCancelModal({{ $order->id }})" class="btn btn-outline-danger btn-xs" title="Cancel & Reverse">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">No takeaway orders found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if($orders->hasPages())
                <div class="card-footer bg-light p-2">
                    {{ $orders->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- View Order Modal -->
    @if($isViewModalOpen && $viewOrder)
        <div class="modal fade show d-block" style="background: rgba(0,0,0,0.5);">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-light">
                        <h5 class="modal-title">Takeaway Order: {{ $viewOrder->order_number }}</h5>
                        <button type="button" class="btn-close" wire:click="$set('isViewModalOpen', false)"></button>
                    </div>
                    <div class="modal-body p-3 fs-11">
                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <div class="text-500 text-uppercase">Customer</div>
                                <div class="fw-bold">{{ $viewOrder->customer_name }}</div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-500 text-uppercase">Branch</div>
                                <div class="fw-bold">{{ $viewOrder->branch->name ?? '—' }}</div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-500 text-uppercase">Date / Type</div>
                                <div class="fw-bold">{{ $viewOrder->order_date->format('Y-m-d') }} ({{ $viewOrder->order_type }})</div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-500 text-uppercase">Journal Voucher</div>
                                <div class="fw-bold font-monospace">{{ $viewOrder->journalVoucher->voucher_no ?? '—' }}</div>
                            </div>
                        </div>

                        <div class="table-responsive mb-3">
                            <table class="table table-sm table-striped mb-0">
                                <thead class="bg-200">
                                    <tr>
                                        <th>Item</th>
                                        <th>Unit</th>
                                        <th class="text-end">Qty</th>
                                        <th class="text-end">Rate</th>
                                        <th class="text-end">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($viewOrder->items as $item)
                                        <tr>
                                            <td class="fw-semi-bold">{{ $item->item_name }}</td>
                                            <td>{{ $item->unit }}</td>
                                            <td class="text-end font-monospace">{{ number_format($item->quantity, 2) }}</td>
                                            <td class="text-end font-monospace">{{ number_format($item->unit_price, 2) }}</td>
                                            <td class="text-end font-monospace fw-bold">{{ number_format($item->line_total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="row justify-content-end">
                            <div class="col-md-5 bg-light p-2 rounded">
                                <div class="d-flex justify-content-between"><span>Subtotal:</span><span class="font-monospace">Rs. {{ number_format($viewOrder->subtotal, 2) }}</span></div>
                                @if($viewOrder->packaging_charges > 0)
                                    <div class="d-flex justify-content-between"><span>Packaging:</span><span class="font-monospace">Rs. {{ number_format($viewOrder->packaging_charges, 2) }}</span></div>
                                @endif
                                @if($viewOrder->tax_amount > 0)
                                    <div class="d-flex justify-content-between"><span>Tax:</span><span class="font-monospace">Rs. {{ number_format($viewOrder->tax_amount, 2) }}</span></div>
                                @endif
                                @if($viewOrder->discount_amount > 0)
                                    <div class="d-flex justify-content-between text-danger"><span>Discount:</span><span class="font-monospace">-Rs. {{ number_format($viewOrder->discount_amount, 2) }}</span></div>
                                @endif
                                <div class="d-flex justify-content-between fw-bold border-top mt-1 pt-1"><span>Grand Total:</span><span class="font-monospace">Rs. {{ number_format($viewOrder->grand_total, 2) }}</span></div>
                                <div class="d-flex justify-content-between text-success"><span>Paid:</span><span class="font-monospace">Rs. {{ number_format($viewOrder->paid_amount, 2) }}</span></div>
                                <div class="d-flex justify-content-between text-warning fw-bold"><span>Balance Due:</span><span class="font-monospace">Rs. {{ number_format($viewOrder->balance_due, 2) }}</span></div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2">
                        <a href="{{ route('takeaway.receipt', $viewOrder->id) }}" target="_blank" class="btn btn-primary btn-sm">
                            <i class="fas fa-print me-1"></i>Print Receipt
                        </a>
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="$set('isViewModalOpen', false)">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Collect Balance Payment Modal -->
    @if($isPaymentModalOpen)
        <div class="modal fade show d-block" style="background: rgba(0,0,0,0.5);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-light">
                        <h5 class="modal-title">Collect Balance — {{ $collectingOrderNo }}</h5>
                        <button type="button" class="btn-close" wire:click="$set('isPaymentModalOpen', false)"></button>
                    </div>
                    <div class="modal-body p-3">
                        <div class="mb-2">
                            <label class="form-label fs-11 mb-1">Amount (Due: Rs. {{ number_format($collectingBalanceDue, 2) }})</label>
                            <input type="number" step="0.01" min="0.01" wire:model="collectAmount" class="form-control form-control-sm text-end font-monospace fw-bold">
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-11 mb-1">Payment Method</label>
                            <select wire:model.live="collectPaymentMethod" class="form-select form-select-sm">
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Card">Card</option>
                                <option value="Online">Online</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-11 mb-1">Deposit Account</label>
                            <select wire:model="collectCashBankAccountId" class="form-select form-select-sm">
                                @foreach($cashBankAccounts as $cb)
                                    <option value="{{ $cb->id }}">{{ $cb->display_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-11 mb-1">Payment Date</label>
                            <input type="date" wire:model="collectPaymentDate" class="form-control form-control-sm">
                        </div>
                        <div>
                            <label class="form-label fs-11 mb-1">Reference</label>
                            <input type="text" wire:model="collectReference" class="form-control form-control-sm" placeholder="Optional ref / cheque">
                        </div>
                    </div>
                    <div class="modal-footer bg-light p-2">
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="$set('isPaymentModalOpen', false)">Cancel</button>
                        <button type="button" wire:click="collectBalancePayment" class="btn btn-success btn-sm">Confirm Payment</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Cancel Order Modal -->
    @if($isCancelModalOpen)
        <div class="modal fade show d-block" style="background: rgba(0,0,0,0.5);">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header bg-light">
                        <h5 class="modal-title text-danger">Cancel Order {{ $cancellingOrderNo }}</h5>
                        <button type="button" class="btn-close" wire:click="$set('isCancelModalOpen', false)"></button>
                    </div>
                    <div class="modal-body p-3">
                        <p class="fs-11 text-muted mb-2">Cancelling this takeaway order will post a reversing Journal Voucher to keep Cash/Bank and Revenue balances accurate.</p>
                        <label class="form-label fs-11 mb-1">Cancellation Reason</label>
                        <input type="text" wire:model="cancelReason" class="form-control form-control-sm" placeholder="Reason for cancellation">
                    </div>
                    <div class="modal-footer bg-light p-2">
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="$set('isCancelModalOpen', false)">Keep Order</button>
                        <button type="button" wire:click="confirmCancel" class="btn btn-danger btn-sm">Cancel & Reverse</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
