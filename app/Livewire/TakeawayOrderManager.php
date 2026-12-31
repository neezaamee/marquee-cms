<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\Department;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\TakeawayOrder;
use App\Services\TakeawayOrderService;
use Livewire\Component;
use Livewire\WithPagination;

class TakeawayOrderManager extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    // List Filters
    public $search = '';
    public $filterBranch = '';
    public $filterStatus = '';
    public $filterPaymentStatus = '';
    public $filterDateFrom = '';
    public $filterDateTo = '';

    // Form / POS State
    public $isFormOpen = false;
    public ?int $editingOrderId = null;
    public ?string $editingOrderNumber = null;
    public $menuSearch = '';
    public $menuCategoryFilter = '';
    public $branch_id = '';
    public $order_date = '';
    public $order_type = 'Takeaway';
    public $customer_id = '';
    public $customer_name = 'Walk-In Customer';
    public $customer_phone = '';
    public $notes = '';

    // Line Items: [['menu_item_id' => ?int, 'item_name' => string, 'unit' => string, 'quantity' => float, 'unit_price' => float, 'notes' => string]]
    public $formItems = [];

    // Custom quick-add inputs
    public $custom_item_name = '';
    public $custom_unit = 'Kg';
    public $custom_qty = 1;
    public $custom_price = '';

    // Financials & Payment
    public $subtotal = 0.00;
    public $packaging_charges = 0.00;
    public $tax_rate = 0.00;
    public $tax_amount = 0.00;
    public $discount_amount = 0.00;
    public $grand_total = 0.00;
    public $payment_method = 'Cash';
    public $cash_bank_account_id = '';
    public $paid_amount = 0.00;
    public $payment_reference = '';
    public $autoFullPayment = true;

    // Optional Kitchen Recipe Stock Deduction
    public $deduct_kitchen_stock = false;
    public $department_id = '';

    // View Modal
    public $isViewModalOpen = false;
    public $viewOrder = null;

    // Balance Collection Modal
    public $isPaymentModalOpen = false;
    public $collectingOrderId = null;
    public $collectingOrderNo = '';
    public $collectingBalanceDue = 0.00;
    public $collectAmount = 0.00;
    public $collectPaymentMethod = 'Cash';
    public $collectCashBankAccountId = '';
    public $collectPaymentDate = '';
    public $collectReference = '';

    // Cancel Modal
    public $isCancelModalOpen = false;
    public $cancellingOrderId = null;
    public $cancellingOrderNo = '';
    public $cancelReason = '';

    public $lastCreatedOrderId = null;
    public $lastCreatedOrderNo = null;

    protected function authorizeAccess(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && (
                $user->isSuperAdmin()
                || $user->isBusinessOwner()
                || $user->hasPermission('view_bookings')
                || $user->hasPermission('create_bookings')
                || $user->hasPermission('view_menus')
                || $user->hasPermission('manage_accounting')
            ),
            403,
            'Unauthorized access to takeaway sales.'
        );
    }

    public function getMarqueeId(): ?int
    {
        $user = auth()->user();
        return $user ? ($user->getActiveMarqueeId() ?: $user->marquee_id) : null;
    }

    public function mount(): void
    {
        $this->authorizeAccess();

        $marqueeId = $this->getMarqueeId();
        if ($marqueeId) {
            CashBankAccount::ensureDefaultAccountsForMarquee($marqueeId);
        }

        $this->order_date = date('Y-m-d');
        $this->collectPaymentDate = date('Y-m-d');
        $this->filterDateFrom = date('Y-m-d');
        $this->filterDateTo = date('Y-m-d');

        $user = auth()->user();
        $branches = $user ? $user->getAccessibleBranches($marqueeId) : collect();
        if ($user && $user->branch_id && !$user->isSuperAdmin() && !$user->isBusinessOwner()) {
            $this->branch_id = (string) $user->branch_id;
            $this->filterBranch = (string) $user->branch_id;
        } elseif ($branches->isNotEmpty()) {
            $this->branch_id = (string) $branches->first()->id;
        }

        $this->syncDefaultCashBankAccount();
        $this->syncDefaultKitchenDepartment();
    }

    public function updatingSearch(): void { $this->resetPage(); }
    public function updatingFilterBranch(): void { $this->resetPage(); }
    public function updatingFilterStatus(): void { $this->resetPage(); }
    public function updatingFilterPaymentStatus(): void { $this->resetPage(); }
    public function updatingFilterDateFrom(): void { $this->resetPage(); }
    public function updatingFilterDateTo(): void { $this->resetPage(); }

    public function openCreateForm(): void
    {
        $this->resetOrderForm();
        $this->isFormOpen = true;
    }

    public function openEditForm(int $id): void
    {
        $this->authorizeAccess();

        $marqueeId = $this->getMarqueeId();
        $user = auth()->user();
        $order = TakeawayOrder::where('marquee_id', $marqueeId)
            ->with('items')
            ->findOrFail($id);

        if (!$user->hasAccessToBranch((int) $order->branch_id, $marqueeId)) {
            abort(403, 'You do not have access to this branch order.');
        }

        if (!$order->isEditable()) {
            session()->flash('error', "Takeaway Order #{$order->order_number} has already been posted/cancelled and can no longer be edited.");
            return;
        }

        $this->resetOrderForm();

        $this->editingOrderId = $order->id;
        $this->editingOrderNumber = $order->order_number;
        $this->branch_id = (string) $order->branch_id;
        $this->order_date = $order->order_date->format('Y-m-d');
        $this->order_type = $order->order_type ?: 'Takeaway';
        $this->customer_id = $order->customer_id ? (string) $order->customer_id : '';
        $this->customer_name = $order->customer_name ?: 'Walk-In Customer';
        $this->customer_phone = (string) ($order->customer_phone ?? '');
        $this->packaging_charges = (float) $order->packaging_charges;
        $this->tax_rate = (float) $order->tax_rate;
        $this->discount_amount = (float) $order->discount_amount;
        $this->payment_method = $order->payment_method ?: 'Cash';
        $this->payment_reference = (string) ($order->payment_reference ?? '');
        $this->deduct_kitchen_stock = (bool) $order->deduct_kitchen_stock;
        $this->department_id = $order->department_id ? (string) $order->department_id : '';
        $this->notes = (string) ($order->notes ?? '');

        if ($order->cash_bank_account_id) {
            $this->cash_bank_account_id = (string) $order->cash_bank_account_id;
        } elseif (strtolower(trim((string) $this->payment_method)) !== 'credit') {
            $this->syncDefaultCashBankAccount();
        } else {
            $this->cash_bank_account_id = '';
        }

        $this->autoFullPayment = strtolower(trim((string) $this->payment_method)) !== 'credit';

        $this->formItems = $order->items->map(function ($item) {
            return [
                'menu_item_id' => $item->menu_item_id,
                'item_name' => $item->item_name,
                'unit' => $item->unit ?: 'Kg',
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'notes' => (string) ($item->notes ?? ''),
            ];
        })->values()->toArray();

        $this->recalculateTotals();
        $this->resetErrorBag();
        $this->isFormOpen = true;
    }

    public function closeCreateForm(): void
    {
        $this->isFormOpen = false;
        $this->resetOrderForm();
    }

    protected function resetOrderForm(): void
    {
        $this->editingOrderId = null;
        $this->editingOrderNumber = null;
        $this->order_date = date('Y-m-d');
        $this->order_type = 'Takeaway';
        $this->customer_id = '';
        $this->customer_name = 'Walk-In Customer';
        $this->customer_phone = '';
        $this->notes = '';
        $this->formItems = [];
        $this->custom_item_name = '';
        $this->custom_unit = 'Kg';
        $this->custom_qty = 1;
        $this->custom_price = '';
        $this->packaging_charges = 0.00;
        $this->tax_rate = 0.00;
        $this->discount_amount = 0.00;
        $this->payment_method = 'Cash';
        $this->payment_reference = '';
        $this->autoFullPayment = true;
        $this->deduct_kitchen_stock = false;
        $this->menuSearch = '';
        $this->menuCategoryFilter = '';
        $this->syncDefaultCashBankAccount();
        $this->syncDefaultKitchenDepartment();
        $this->recalculateTotals();
        $this->resetErrorBag();
    }

    public function updatedCustomerId($val): void
    {
        if (!$val) {
            $this->customer_name = 'Walk-In Customer';
            $this->customer_phone = '';
            return;
        }

        $marqueeId = $this->getMarqueeId();
        $customer = Customer::where('marquee_id', $marqueeId)->find($val);
        if ($customer) {
            $this->customer_name = $customer->full_name ?: $customer->name;
            $this->customer_phone = (string) ($customer->phone_number ?? '');
        }
    }

    public function updatedBranchId(): void
    {
        $this->syncDefaultKitchenDepartment();
    }

    public function updatedPaymentMethod($val): void
    {
        if (strtolower(trim((string) $val)) === 'credit') {
            $this->autoFullPayment = false;
            $this->paid_amount = 0.00;
            $this->cash_bank_account_id = '';
        } else {
            $this->autoFullPayment = true;
            $this->syncDefaultCashBankAccount();
            $this->recalculateTotals();
        }
    }

    public function updatedPaidAmount(): void
    {
        $this->autoFullPayment = false;
    }

    public function updatedPackagingCharges(): void { $this->recalculateTotals(); }
    public function updatedTaxRate(): void { $this->recalculateTotals(); }
    public function updatedDiscountAmount(): void { $this->recalculateTotals(); }

    public function updatedFormItems(): void
    {
        $this->recalculateTotals();
    }

    protected function syncDefaultCashBankAccount(): void
    {
        $marqueeId = $this->getMarqueeId();
        if (!$marqueeId) {
            return;
        }

        $targetType = strtolower(trim((string) $this->payment_method)) === 'cash' ? 'cash' : 'bank';
        $account = CashBankAccount::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where('status', 'active')
            ->where('type', $targetType)
            ->first();

        if (!$account) {
            $account = CashBankAccount::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->where('status', 'active')
                ->first();
        }

        $this->cash_bank_account_id = $account ? (string) $account->id : '';
        if ($this->collectCashBankAccountId === '' && $account) {
            $this->collectCashBankAccountId = (string) $account->id;
        }
    }

    protected function syncDefaultKitchenDepartment(): void
    {
        $marqueeId = $this->getMarqueeId();
        if (!$marqueeId) {
            return;
        }

        $query = Department::withoutGlobalScopes()
            ->where('marquee_id', $marqueeId)
            ->where('status', 'Active');

        if ($this->branch_id) {
            $query->where('branch_id', $this->branch_id);
        }

        $kitchen = (clone $query)->where('department_type', 'Kitchen Production')->first()
            ?? $query->first();

        $this->department_id = $kitchen ? (string) $kitchen->id : '';
    }

    public function addMenuItem(int $menuItemId): void
    {
        $marqueeId = $this->getMarqueeId();
        $menuItem = MenuItem::where('marquee_id', $marqueeId)->find($menuItemId);
        if (!$menuItem) {
            return;
        }

        foreach ($this->formItems as $idx => $line) {
            if ((int) ($line['menu_item_id'] ?? 0) === $menuItem->id) {
                $this->formItems[$idx]['quantity'] = round((float) $line['quantity'] + 1, 2);
                $this->recalculateTotals();
                return;
            }
        }

        $this->formItems[] = [
            'menu_item_id' => $menuItem->id,
            'item_name' => $menuItem->item_name,
            'unit' => $menuItem->unit ?: 'Plate',
            'quantity' => 1,
            'unit_price' => (float) $menuItem->selling_price,
            'notes' => '',
        ];

        $this->recalculateTotals();
    }

    public function addCustomItem(): void
    {
        $this->validate([
            'custom_item_name' => 'required|string|max:150',
            'custom_unit' => 'required|string|max:40',
            'custom_qty' => 'required|numeric|min:0.01',
            'custom_price' => 'required|numeric|min:0',
        ], [
            'custom_item_name.required' => 'Enter item name (e.g. Chicken Qorma, Naan).',
            'custom_qty.min' => 'Quantity must be at least 0.01.',
            'custom_price.required' => 'Enter unit price.',
        ]);

        $this->formItems[] = [
            'menu_item_id' => null,
            'item_name' => trim($this->custom_item_name),
            'unit' => trim($this->custom_unit) ?: 'Kg',
            'quantity' => round((float) $this->custom_qty, 2),
            'unit_price' => round((float) $this->custom_price, 2),
            'notes' => '',
        ];

        $this->custom_item_name = '';
        $this->custom_qty = 1;
        $this->custom_price = '';

        $this->recalculateTotals();
    }

    public function removeItemRow(int $index): void
    {
        unset($this->formItems[$index]);
        $this->formItems = array_values($this->formItems);
        $this->recalculateTotals();
    }

    public function recalculateTotals(): void
    {
        $service = app(TakeawayOrderService::class);
        $totals = $service->calculateTotals(
            $this->formItems,
            (float) ($this->packaging_charges ?: 0),
            (float) ($this->tax_rate ?: 0),
            (float) ($this->discount_amount ?: 0)
        );

        $this->subtotal = $totals['subtotal'];
        $this->tax_amount = $totals['tax_amount'];
        $this->grand_total = $totals['grand_total'];

        if (strtolower(trim((string) $this->payment_method)) === 'credit') {
            $this->paid_amount = 0.00;
        } elseif ($this->autoFullPayment) {
            $this->paid_amount = $this->grand_total;
        }
    }

    protected function validateAndBuildOrderPayload(): ?array
    {
        $this->authorizeAccess();

        $rules = [
            'branch_id' => 'required|exists:branches,id',
            'order_date' => 'required|date',
            'order_type' => 'required|in:Takeaway,Carryout,Counter,Delivery',
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:40',
            'packaging_charges' => 'required|numeric|min:0',
            'tax_rate' => 'required|numeric|min:0|max:100',
            'discount_amount' => 'required|numeric|min:0',
            'payment_method' => 'required|in:Cash,Bank Transfer,Card,Online,Credit',
            'paid_amount' => 'required|numeric|min:0',
            'formItems' => 'required|array|min:1',
            'formItems.*.item_name' => 'required|string|max:150',
            'formItems.*.unit' => 'required|string|max:40',
            'formItems.*.quantity' => 'required|numeric|min:0.01',
            'formItems.*.unit_price' => 'required|numeric|min:0',
        ];

        if ($this->deduct_kitchen_stock) {
            $rules['department_id'] = 'required|exists:departments,id';
        }

        $this->validate($rules, [
            'branch_id.required' => 'Please select a branch.',
            'formItems.required' => 'Add at least one cooked food item before saving.',
            'formItems.min' => 'Add at least one cooked food item before saving.',
            'department_id.required' => 'Select a Kitchen department to deduct recipe stock.',
        ]);

        $marqueeId = $this->getMarqueeId();
        $user = auth()->user();

        if (!$user->hasAccessToBranch((int) $this->branch_id, $marqueeId)) {
            $this->addError('branch_id', 'You do not have access to the selected branch.');
            return null;
        }

        $existing = null;
        if ($this->editingOrderId) {
            $existing = TakeawayOrder::where('marquee_id', $marqueeId)->findOrFail($this->editingOrderId);
            if (!$existing->isEditable()) {
                session()->flash('error', "Takeaway Order #{$existing->order_number} has already been posted and can no longer be edited.");
                $this->isFormOpen = false;
                $this->resetOrderForm();
                return null;
            }
        }

        return [
            'user' => $user,
            'existing' => $existing,
            'payload' => [
                'marquee_id' => $marqueeId,
                'branch_id' => (int) $this->branch_id,
                'order_date' => $this->order_date,
                'order_type' => $this->order_type,
                'customer_id' => $this->customer_id ?: null,
                'customer_name' => $this->customer_name,
                'customer_phone' => $this->customer_phone,
                'packaging_charges' => (float) $this->packaging_charges,
                'tax_rate' => (float) $this->tax_rate,
                'discount_amount' => (float) $this->discount_amount,
                'payment_method' => $this->payment_method,
                'cash_bank_account_id' => $this->cash_bank_account_id ?: null,
                'paid_amount' => (float) $this->paid_amount,
                'payment_reference' => $this->payment_reference ?: null,
                'deduct_kitchen_stock' => (bool) $this->deduct_kitchen_stock,
                'department_id' => $this->department_id ?: null,
                'notes' => $this->notes,
                'status' => 'Completed',
            ],
        ];
    }

    /**
     * Standalone Save: stores an editable Pending/unposted takeaway bill without posting GL payment.
     */
    public function saveDraftOrder(): void
    {
        $prepared = $this->validateAndBuildOrderPayload();
        if (!$prepared) {
            return;
        }

        try {
            $service = app(TakeawayOrderService::class);
            $order = $service->saveDraftOrder(
                $prepared['payload'],
                $this->formItems,
                $prepared['user']->id,
                $prepared['existing']
            );

            $this->lastCreatedOrderId = $order->id;
            $this->lastCreatedOrderNo = $order->order_number;

            session()->flash('success', "Takeaway Order #{$order->order_number} saved (open bill). Use Edit/Tap Bill to update or post it.");
            $this->isFormOpen = false;
            $this->resetOrderForm();
        } catch (\Throwable $e) {
            session()->flash('error', 'Error saving takeaway bill: ' . $e->getMessage());
        }
    }

    public function saveOrder(): void
    {
        $prepared = $this->validateAndBuildOrderPayload();
        if (!$prepared) {
            return;
        }

        try {
            $service = app(TakeawayOrderService::class);
            if ($prepared['existing']) {
                $order = $service->postExistingOrder(
                    $prepared['existing'],
                    $prepared['payload'],
                    $this->formItems,
                    $prepared['user']->id
                );
            } else {
                $order = $service->createAndPostOrder(
                    $prepared['payload'],
                    $this->formItems,
                    $prepared['user']->id
                );
            }

            $this->lastCreatedOrderId = $order->id;
            $this->lastCreatedOrderNo = $order->order_number;

            session()->flash('success', "Takeaway Order #{$order->order_number} saved and posted to ledger!");
            $this->isFormOpen = false;
            $this->resetOrderForm();
        } catch (\Throwable $e) {
            session()->flash('error', 'Error saving takeaway order: ' . $e->getMessage());
        }
    }

    public function viewOrderDetails(int $id): void
    {
        $marqueeId = $this->getMarqueeId();
        $this->viewOrder = TakeawayOrder::where('marquee_id', $marqueeId)
            ->with(['items.menuItem', 'branch', 'customer', 'cashBankAccount.account', 'journalVoucher', 'department', 'creator'])
            ->findOrFail($id);
        $this->isViewModalOpen = true;
    }

    public function openPaymentModal(int $id): void
    {
        $marqueeId = $this->getMarqueeId();
        $order = TakeawayOrder::where('marquee_id', $marqueeId)->findOrFail($id);
        if ($order->status === 'Pending' && !$order->journal_voucher_id) {
            session()->flash('error', 'Please use Edit/Tap Bill to post this saved bill before collecting balance payment.');
            return;
        }
        if ($order->status === 'Cancelled' || $order->balance_due <= 0) {
            session()->flash('error', 'This order has no pending balance.');
            return;
        }

        $this->collectingOrderId = $order->id;
        $this->collectingOrderNo = $order->order_number;
        $this->collectingBalanceDue = $order->balance_due;
        $this->collectAmount = $order->balance_due;
        $this->collectPaymentMethod = 'Cash';
        $this->collectPaymentDate = date('Y-m-d');
        $this->collectReference = '';
        $this->syncCollectCashBankAccount();
        $this->isPaymentModalOpen = true;
    }

    public function updatedCollectPaymentMethod(): void
    {
        $this->syncCollectCashBankAccount();
    }

    protected function syncCollectCashBankAccount(): void
    {
        $marqueeId = $this->getMarqueeId();
        $targetType = strtolower(trim((string) $this->collectPaymentMethod)) === 'cash' ? 'cash' : 'bank';
        $acc = CashBankAccount::withoutGlobalScope('tenant')
            ->where('marquee_id', $marqueeId)
            ->where('status', 'active')
            ->where('type', $targetType)
            ->first();

        $this->collectCashBankAccountId = $acc ? (string) $acc->id : '';
    }

    public function collectBalancePayment(): void
    {
        $this->validate([
            'collectAmount' => 'required|numeric|min:0.01',
            'collectPaymentMethod' => 'required|in:Cash,Bank Transfer,Card,Online',
            'collectPaymentDate' => 'required|date',
        ]);

        try {
            $marqueeId = $this->getMarqueeId();
            $order = TakeawayOrder::where('marquee_id', $marqueeId)->findOrFail($this->collectingOrderId);

            app(TakeawayOrderService::class)->recordBalancePayment($order, [
                'amount' => (float) $this->collectAmount,
                'payment_method' => $this->collectPaymentMethod,
                'cash_bank_account_id' => $this->collectCashBankAccountId ?: null,
                'payment_date' => $this->collectPaymentDate,
                'payment_reference' => $this->collectReference ?: null,
            ], auth()->id());

            $this->isPaymentModalOpen = false;
            session()->flash('success', "Balance payment recorded for Takeaway Order #{$this->collectingOrderNo}.");
        } catch (\Throwable $e) {
            session()->flash('error', 'Failed to record payment: ' . $e->getMessage());
        }
    }

    public function openCancelModal(int $id): void
    {
        $marqueeId = $this->getMarqueeId();
        $order = TakeawayOrder::where('marquee_id', $marqueeId)->findOrFail($id);
        $this->cancellingOrderId = $order->id;
        $this->cancellingOrderNo = $order->order_number;
        $this->cancelReason = '';
        $this->isCancelModalOpen = true;
    }

    public function confirmCancel(): void
    {
        try {
            $marqueeId = $this->getMarqueeId();
            $order = TakeawayOrder::where('marquee_id', $marqueeId)->findOrFail($this->cancellingOrderId);

            app(TakeawayOrderService::class)->cancelOrder($order, auth()->id(), $this->cancelReason);

            $this->isCancelModalOpen = false;
            session()->flash('success', "Takeaway Order #{$this->cancellingOrderNo} cancelled and accounting reversed.");
        } catch (\Throwable $e) {
            session()->flash('error', 'Failed to cancel order: ' . $e->getMessage());
        }
    }

    public function clearDateFilters(): void
    {
        $this->filterDateFrom = '';
        $this->filterDateTo = '';
        $this->resetPage();
    }

    public function render()
    {
        $user = auth()->user();
        $marqueeId = $this->getMarqueeId();
        $accessibleBranches = $user ? $user->getAccessibleBranches($marqueeId) : collect();
        $accessibleBranchIds = $accessibleBranches->pluck('id')->toArray();

        $query = TakeawayOrder::where('marquee_id', $marqueeId)
            ->with(['branch', 'customer', 'items', 'cashBankAccount.account', 'journalVoucher']);

        if (!empty($accessibleBranchIds)) {
            $query->whereIn('branch_id', $accessibleBranchIds);
        }
        if ($this->filterBranch) {
            $query->where('branch_id', $this->filterBranch);
        }
        if ($this->filterStatus) {
            $query->where('status', $this->filterStatus);
        }
        if ($this->filterPaymentStatus) {
            $query->where('payment_status', $this->filterPaymentStatus);
        }
        if ($this->filterDateFrom) {
            $query->whereDate('order_date', '>=', $this->filterDateFrom);
        }
        if ($this->filterDateTo) {
            $query->whereDate('order_date', '<=', $this->filterDateTo);
        }
        if ($this->search) {
            $term = trim($this->search);
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                  ->orWhere('customer_name', 'like', "%{$term}%")
                  ->orWhere('customer_phone', 'like', "%{$term}%")
                  ->orWhereHas('items', fn($iq) => $iq->where('item_name', 'like', "%{$term}%"));
            });
        }

        // Today KPI summary
        $todayStatsQuery = TakeawayOrder::where('marquee_id', $marqueeId)
            ->whereDate('order_date', date('Y-m-d'))
            ->where('status', '!=', 'Cancelled');
        if (!empty($accessibleBranchIds)) {
            $todayStatsQuery->whereIn('branch_id', $accessibleBranchIds);
        }
        if ($this->filterBranch) {
            $todayStatsQuery->where('branch_id', $this->filterBranch);
        }

        $todayOrdersCount = (clone $todayStatsQuery)->count();
        $todaySalesTotal = (float) (clone $todayStatsQuery)->sum('grand_total');
        $todayCollectedTotal = (float) (clone $todayStatsQuery)->sum('paid_amount');
        $todayPendingTotal = max(0.00, $todaySalesTotal - $todayCollectedTotal);

        $orders = $query->orderBy('order_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15);

        // Menu items & categories for POS form
        $menuCategories = MenuCategory::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->orderBy('sort_order')
            ->orderBy('category_name')
            ->get();

        $menuQuery = MenuItem::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->with(['category', 'recipe']);
        if ($this->menuCategoryFilter) {
            $menuQuery->where('category_id', $this->menuCategoryFilter);
        }
        if ($this->menuSearch) {
            $mTerm = trim($this->menuSearch);
            $menuQuery->where(function ($q) use ($mTerm) {
                $q->where('item_name', 'like', "%{$mTerm}%")
                  ->orWhere('item_code', 'like', "%{$mTerm}%")
                  ->orWhere('urdu_name', 'like', "%{$mTerm}%");
            });
        }
        $menuItems = $menuQuery->orderBy('item_name')->limit(60)->get();

        $customers = Customer::where('marquee_id', $marqueeId)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(200)
            ->get();

        $cashBankAccounts = CashBankAccount::withoutGlobalScope('tenant')
            ->with('account')
            ->where('marquee_id', $marqueeId)
            ->where('status', 'active')
            ->orderBy('type')
            ->get();

        $kitchenDepartments = Department::withoutGlobalScopes()
            ->where('marquee_id', $marqueeId)
            ->when($this->branch_id, fn($q) => $q->where('branch_id', $this->branch_id))
            ->where('status', 'Active')
            ->orderBy('display_order')
            ->get();

        return view('livewire.takeaway-order-manager', [
            'orders' => $orders,
            'branches' => $accessibleBranches,
            'menuCategories' => $menuCategories,
            'menuItems' => $menuItems,
            'customers' => $customers,
            'cashBankAccounts' => $cashBankAccounts,
            'kitchenDepartments' => $kitchenDepartments,
            'todayOrdersCount' => $todayOrdersCount,
            'todaySalesTotal' => $todaySalesTotal,
            'todayCollectedTotal' => $todayCollectedTotal,
            'todayPendingTotal' => $todayPendingTotal,
        ])->layout('layouts.admin');
    }
}
