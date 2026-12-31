<?php

namespace App\Livewire\Owner;

use App\Models\Account;
use App\Models\AccountOpeningBalance;
use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Branch;
use App\Models\CashBankAccount;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Hall;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Marquee;
use App\Models\PaymentVoucher;
use App\Models\PettyCashAccount;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierLedger;
use App\Models\Vendor;
use App\Models\VendorLedger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class BusinessOwnerDashboard extends Component
{
    public ?int $selectedMarqueeId = null; // null = Default/Active Marquee
    public ?int $selectedBranchId = null; // null = All Branches
    public string $timeframe = 'this_month'; // 'today', 'this_week', 'this_month', 'this_quarter', 'this_year', 'last_30_days', 'custom'
    public string $filterRange = 'this_month'; // Synchronized alias matching Purchase Dashboard
    public string $customDateFrom = '';
    public string $customDateTo = '';
    public ?string $viewMode = null; // 'executive', 'operations' (for owners to toggle preview)

    protected $queryString = [
        'selectedMarqueeId' => ['except' => null],
        'selectedBranchId' => ['except' => null],
        'timeframe' => ['except' => 'this_month'],
        'filterRange' => ['except' => 'this_month'],
        'customDateFrom' => ['except' => ''],
        'customDateTo' => ['except' => ''],
    ];

    public function mount()
    {
        $user = auth()->user();
        if ($user) {
            $activeId = session('active_marquee_id') ?: $user->getActiveMarqueeId();
            if ($user->isSuperAdmin() && !session('active_marquee_id')) {
                $marqueeWithData = Marquee::whereHas('bookings')->first();
                $activeId = $marqueeWithData ? $marqueeWithData->id : ($activeId ?: Marquee::first()?->id);
            }
            $this->selectedMarqueeId = $activeId ? (int) $activeId : null;
        }

        $this->filterRange = $this->timeframe;
        $this->customDateFrom = now()->startOfMonth()->format('Y-m-d');
        $this->customDateTo = now()->endOfMonth()->format('Y-m-d');
    }

    public function updatedSelectedMarqueeId()
    {
        if ($this->selectedMarqueeId) {
            session(['active_marquee_id' => (int) $this->selectedMarqueeId]);
            $user = auth()->user();
            if ($user && $user->isBusinessOwner()) {
                $user->update([
                    'marquee_id' => (int) $this->selectedMarqueeId,
                    'branch_id' => null,
                ]);
            }
        }
        $this->selectedBranchId = null;
    }

    public function updatedSelectedBranchId()
    {
        // Reactive refresh
    }

    public function updatedFilterRange()
    {
        $this->timeframe = $this->filterRange;
    }

    public function updatedTimeframe()
    {
        $this->filterRange = $this->timeframe;
    }

    public function updatedCustomDateFrom()
    {
        // Reactive refresh
    }

    public function updatedCustomDateTo()
    {
        // Reactive refresh
    }

    public function setFilterRange(string $range)
    {
        $this->timeframe = $range;
        $this->filterRange = $range;
    }

    public function setViewMode(?string $mode)
    {
        $this->viewMode = $mode;
    }

    protected function getDateRange(): array
    {
        $now = Carbon::now();
        switch ($this->timeframe) {
            case 'today':
                return [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'Today'];
            case 'this_week':
            case 'week':
                return [$now->copy()->startOfWeek(), $now->copy()->endOfWeek(), 'This Week'];
            case 'this_month':
            case 'month':
                return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), 'This Month'];
            case 'this_quarter':
            case 'quarter':
                return [$now->copy()->startOfQuarter(), $now->copy()->endOfQuarter(), 'This Quarter'];
            case 'this_year':
            case 'year':
                return [$now->copy()->startOfYear(), $now->copy()->endOfYear(), 'This Year'];
            case 'last_30_days':
                return [$now->copy()->subDays(30)->startOfDay(), $now->copy()->endOfDay(), 'Last 30 Days'];
            case 'custom':
                $from = $this->customDateFrom ? Carbon::parse($this->customDateFrom)->startOfDay() : $now->copy()->startOfMonth();
                $to = $this->customDateTo ? Carbon::parse($this->customDateTo)->endOfDay() : $now->copy()->endOfMonth();
                return [$from, $to, 'Custom Range'];
            default:
                return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth(), 'This Month'];
        }
    }

    public function render()
    {
        $user = auth()->user();
        $accessibleMarquees = $user ? ($user->isSuperAdmin() ? Marquee::where('status', 'active')->orderBy('name')->get() : $user->getAccessibleMarquees()->where('status', 'active')) : collect();

        if (!$this->selectedMarqueeId) {
            $this->selectedMarqueeId = session('active_marquee_id') ?: ($user ? $user->getActiveMarqueeId() : null);
            if (!$this->selectedMarqueeId && $accessibleMarquees->isNotEmpty()) {
                $this->selectedMarqueeId = (int) $accessibleMarquees->first()->id;
            }
        }

        $marqueeId = $this->selectedMarqueeId ?: ($user ? ($user->getActiveMarqueeId() ?: Marquee::first()?->id) : null);

        $marquee = $marqueeId ? Marquee::with('branches')->find($marqueeId) : null;
        $branches = $marquee ? $marquee->branches : collect();

        // Check if user is a booking officer / staff
        $isBookingOfficerRole = $user->isBookingOfficer() || (!$user->isBusinessOwner() && !$user->isSuperAdmin() && !$user->hasRole(['accountant', 'branch_manager']));
        
        // Determine effective view mode (owners can toggle, booking officers are locked to operations)
        $isBookingOfficer = $isBookingOfficerRole || ($this->viewMode === 'operations');
        $canViewFinancials = !$isBookingOfficer && ($user->isBusinessOwner() || $user->isSuperAdmin() || $user->hasRole(['accountant', 'branch_manager']));

        // 1. Date filter range
        [$startDate, $endDate, $periodLabel] = $this->getDateRange();
        $startDateStr = $startDate->format('Y-m-d');
        $endDateStr = $endDate->format('Y-m-d');

        // 2. Booking Base Query
        $bookingQuery = Booking::where('marquee_id', $marqueeId);
        if ($this->selectedBranchId) {
            $bookingQuery->where('branch_id', $this->selectedBranchId);
        }

        // =========================================================================
        // GUEST & OPERATIONAL METRICS (BOTH ROLES)
        // =========================================================================
        $totalGuests = (int) (clone $bookingQuery)
            ->whereBetween('booking_date', [$startDateStr, $endDateStr])
            ->whereNotIn('booking_status', ['Cancelled', 'Rejected'])
            ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
            ->selectRaw('COALESCE(SUM(COALESCE(booking_final_bills.guest_count, bookings.guest_count)), 0) as total_guests')
            ->value('total_guests');

        $totalBookingsPeriod = (clone $bookingQuery)
            ->whereBetween('booking_date', [$startDateStr, $endDateStr])
            ->whereNotIn('booking_status', ['Cancelled', 'Rejected'])
            ->count();

        $confirmedBookingsPeriod = (clone $bookingQuery)
            ->whereBetween('booking_date', [$startDateStr, $endDateStr])
            ->where('booking_status', 'Confirmed')
            ->count();

        $tentativeBookingsPeriod = (clone $bookingQuery)
            ->whereBetween('booking_date', [$startDateStr, $endDateStr])
            ->whereIn('booking_status', ['Draft', 'Tentative', 'Reserved'])
            ->count();

        $averageGuestsPerEvent = $confirmedBookingsPeriod > 0
            ? (int) round($totalGuests / $confirmedBookingsPeriod)
            : ($totalBookingsPeriod > 0 ? (int) round($totalGuests / $totalBookingsPeriod) : 0);

        // All-time operational counts
        $totalBookings = (clone $bookingQuery)->whereNotIn('booking_status', ['Cancelled', 'Rejected'])->count();
        $confirmedBookings = (clone $bookingQuery)->where('booking_status', 'Confirmed')->count();
        $completedBookings = (clone $bookingQuery)->where('booking_status', 'Completed')->count();
        $draftBookings = (clone $bookingQuery)->where('booking_status', 'Draft')->count();

        $activeHallsCount = Hall::where('marquee_id', $marqueeId)
            ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
            ->where('status', 'active')
            ->count();

        $staffCount = Employee::where('marquee_id', $marqueeId)
            ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
            ->where('status', 'Active')
            ->count();

        // =========================================================================
        // FINANCIAL & LIQUIDITY METRICS (OWNER / EXECUTIVE ONLY)
        // =========================================================================
        $totalSales = 0.0;
        $totalPurchases = 0.0;
        $totalPurchasesGross = 0.0;
        $totalPurchasesReturns = 0.0;
        $realizedRevenue = 0.0;
        $customerAdvanceHeld = 0.0;
        $pendingReceivables = 0.0;
        $totalPayablesAndLiabilities = 0.0;
        $operatingExpenses = 0.0;
        $netOperatingCashflow = 0.0;
        $bankBalance = 0.0;
        $cashInHand = 0.0;
        $supplierPayables = 0.0;
        $vendorPayables = 0.0;
        $payableSuppliers = collect();
        $payableVendors = collect();
        $bankAccountsBreakdown = collect();
        $cashAccountsBreakdown = collect();
        $todayDateStr = Carbon::today()->format('Y-m-d');

        if ($canViewFinancials) {
            // Total Booked Sales in Period (prioritizing finalized actual billing if final bill is prepared)
            $totalSales = (float) (clone $bookingQuery)
                ->whereBetween('booking_date', [$startDateStr, $endDateStr])
                ->whereNotIn('booking_status', ['Cancelled', 'Rejected'])
                ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
                ->selectRaw('COALESCE(SUM(COALESCE(booking_final_bills.grand_total, bookings.grand_total)), 0) as total_sales')
                ->value('total_sales');

            // Total Purchases in Period (Net of Purchase Returns to align with Procurement Dashboard)
            $purchaseQuery = PurchaseInvoice::where('marquee_id', $marqueeId)
                ->whereBetween('purchase_date', [$startDateStr, $endDateStr])
                ->where('status', '!=', 'Cancelled');
            if ($this->selectedBranchId) {
                $purchaseQuery->where('branch_id', $this->selectedBranchId);
            }
            $totalPurchasesGross = (float) $purchaseQuery->sum('net_amount');

            $returnQuery = PurchaseReturn::where('marquee_id', $marqueeId)
                ->whereBetween('return_date', [$startDateStr, $endDateStr])
                ->where('status', '!=', 'Cancelled');
            if ($this->selectedBranchId) {
                $returnQuery->where('branch_id', $this->selectedBranchId);
            }
            $totalPurchasesReturns = (float) $returnQuery->sum('net_amount');
            $totalPurchases = max(0.0, $totalPurchasesGross - $totalPurchasesReturns);

            // Realized Revenue (from recognized completed events)
            $realizedRevenue = (float) (clone $bookingQuery)
                ->where('is_revenue_recognized', true)
                ->whereBetween('booking_date', [$startDateStr, $endDateStr])
                ->sum('revenue_recognized');

            // Customer Advances Held (Liability - not yet recognized)
            $customerAdvanceHeld = (float) (clone $bookingQuery)
                ->where('is_revenue_recognized', false)
                ->sum('advance_received');

            // Pending Receivables / Closing Receivables due
            $todayDateStr = Carbon::today()->format('Y-m-d');
            $isPastReceivableCutoff = Carbon::parse($endDateStr)->startOfDay()->lt(Carbon::today());

            if ($isPastReceivableCutoff) {
                // When viewing a past timeframe or past "To date", calculate Closing Receivables due as of that cutoff date:
                // Include functions held on or before $endDateStr, deducting only collections received on or before $endDateStr.
                $historicalReceivableBookings = (clone $bookingQuery)
                    ->whereNotIn('bookings.booking_status', ['Cancelled', 'Rejected'])
                    ->whereDate('bookings.booking_date', '<=', $endDateStr)
                    ->with([
                        'finalBill',
                        'payments' => function ($pq) use ($endDateStr) {
                            $pq->where('status', 'posted')
                               ->where(function ($dateQ) use ($endDateStr) {
                                   $dateQ->whereDate('payment_date', '<=', $endDateStr)
                                         ->orWhere(function ($fbQ) use ($endDateStr) {
                                             $fbQ->whereNull('payment_date')
                                                 ->whereDate('created_at', '<=', $endDateStr . ' 23:59:59');
                                         });
                               });
                        }
                    ])
                    ->get();

                $pendingReceivables = (float) $historicalReceivableBookings->sum(function ($b) {
                    $billed = $b->finalBill ? (float) $b->finalBill->grand_total : (float) $b->grand_total;
                    $received = (float) $b->payments->whereIn('payment_type', ['advance', 'receivable_payment', 'security_deposit'])->sum('amount');
                    $refunded = (float) $b->payments->where('payment_type', 'refund')->sum('amount');
                    $netReceived = max(0.00, $received - $refunded);
                    return max(0.00, $billed - $netReceived);
                });
            } else {
                $pendingReceivables = (float) (clone $bookingQuery)
                    ->whereNotIn('bookings.booking_status', ['Cancelled', 'Rejected'])
                    ->where(function ($q) use ($todayDateStr) {
                        $q->where('bookings.booking_status', 'Completed')
                          ->orWhere('bookings.is_revenue_recognized', true)
                          ->orWhereDate('bookings.booking_date', '<', $todayDateStr);
                    })
                    ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
                    ->selectRaw('COALESCE(SUM(CASE 
                        WHEN bookings.is_revenue_recognized = 1 THEN bookings.receivable_amount 
                        WHEN bookings.receivable_amount > 0 THEN bookings.receivable_amount 
                        WHEN (COALESCE(booking_final_bills.grand_total, bookings.grand_total) - bookings.advance_received) > 0 
                            THEN (COALESCE(booking_final_bills.grand_total, bookings.grand_total) - bookings.advance_received) 
                        ELSE 0 
                    END), 0) as total_receivables')
                    ->value('total_receivables');
            }

            // Total Payables & Liabilities / Closing Payables due
            $suppliers = Supplier::withoutGlobalScope('tenant')
                ->where('marquee_id', $marqueeId)
                ->whereIn('status', ['active', 'Active'])
                ->with(['categories'])
                ->get();

            if ($isPastReceivableCutoff) {
                $supplierIds = $suppliers->pluck('id')->toArray();
                $allLastLedgers = SupplierLedger::whereIn('supplier_id', $supplierIds)
                    ->whereDate('transaction_date', '<=', $endDateStr)
                    ->orderBy('transaction_date', 'desc')
                    ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END DESC")
                    ->orderBy('id', 'desc')
                    ->get()
                    ->unique('supplier_id')
                    ->keyBy('supplier_id');

                $payableSuppliers = $suppliers->filter(function ($supp) use ($allLastLedgers) {
                    $lastLedger = $allLastLedgers->get($supp->id);
                    $balance = $lastLedger ? (float) $lastLedger->running_balance : (float) $supp->opening_balance;
                    $supp->closing_balance = $balance;
                    return $balance > 0.01;
                })->sortByDesc('closing_balance')->values();

                $supplierPayables = (float) $payableSuppliers->sum('closing_balance');

                $vendors = Vendor::withoutGlobalScope('tenant')
                    ->where('marquee_id', $marqueeId)
                    ->whereIn('status', ['active', 'Active'])
                    ->get();

                $vendorIds = $vendors->pluck('id')->toArray();
                $vendorLastLedgers = VendorLedger::whereIn('vendor_id', $vendorIds)
                    ->whereDate('transaction_date', '<=', $endDateStr)
                    ->orderBy('transaction_date', 'desc')
                    ->orderBy('id', 'desc')
                    ->get()
                    ->unique('vendor_id')
                    ->keyBy('vendor_id');

                $payableVendors = $vendors->filter(function ($v) use ($vendorLastLedgers) {
                    $lastLedger = $vendorLastLedgers->get($v->id);
                    $balance = $lastLedger ? (float) $lastLedger->running_balance : (float) $v->opening_balance;
                    $v->closing_balance = $balance;
                    return $balance > 0.01;
                })->sortByDesc('closing_balance')->values();

                $vendorPayables = (float) $payableVendors->sum('closing_balance');

                $creditExpensePayables = (float) Expense::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)
                    ->where('payment_method', Expense::METHOD_CREDIT)
                    ->where('payment_status', 'Unpaid')
                    ->whereDate('expense_date', '<=', $endDateStr)
                    ->sum('total_amount');

                $subledgerPayables = $supplierPayables + $vendorPayables + $creditExpensePayables;

                $apAccountIds = Account::where('marquee_id', $marqueeId)
                    ->where(function ($q) {
                        $q->where('account_code', '2001')
                          ->orWhere('name', 'like', '%Accounts Payable%');
                    })
                    ->pluck('id');

                $glApOpening = (float) AccountOpeningBalance::whereIn('account_id', $apAccountIds)
                    ->selectRaw('COALESCE(SUM(credit - debit), 0) as balance')
                    ->value('balance');

                $glApJv = (float) DB::table('journal_voucher_items')
                    ->join('journal_vouchers', 'journal_voucher_items.journal_voucher_id', '=', 'journal_vouchers.id')
                    ->whereNull('journal_vouchers.deleted_at')
                    ->where('journal_vouchers.status', 'posted')
                    ->where('journal_vouchers.marquee_id', $marqueeId)
                    ->whereDate('journal_vouchers.voucher_date', '<=', $endDateStr)
                    ->whereIn('journal_voucher_items.account_id', $apAccountIds)
                    ->selectRaw('COALESCE(SUM(credit - debit), 0) as balance')
                    ->value('balance');

                $glApBalance = max(0, $glApOpening + $glApJv);

                $totalPayablesAndLiabilities = max($subledgerPayables, $glApBalance);
            } else {
                $payableSuppliers = $suppliers->filter(function ($supp) {
                    return (float) $supp->current_balance > 0.01;
                })->sortByDesc('current_balance')->values();

                $supplierPayables = (float) $payableSuppliers->sum('current_balance');

                $vendors = Vendor::withoutGlobalScope('tenant')
                    ->where('marquee_id', $marqueeId)
                    ->whereIn('status', ['active', 'Active'])
                    ->get();

                $payableVendors = $vendors->filter(function ($v) {
                    return (float) $v->current_balance > 0.01;
                })->sortByDesc('current_balance')->values();

                $vendorPayables = (float) $payableVendors->sum('current_balance');

                $creditExpensePayables = (float) Expense::withoutGlobalScope('tenant')->where('marquee_id', $marqueeId)
                    ->where('payment_method', Expense::METHOD_CREDIT)
                    ->where('payment_status', 'Unpaid')
                    ->sum('total_amount');

                $subledgerPayables = $supplierPayables + $vendorPayables + $creditExpensePayables;

                $apAccountIds = Account::where('marquee_id', $marqueeId)
                    ->where(function ($q) {
                        $q->where('account_code', '2001')
                          ->orWhere('name', 'like', '%Accounts Payable%');
                    })
                    ->pluck('id');

                $glApOpening = (float) AccountOpeningBalance::whereIn('account_id', $apAccountIds)
                    ->selectRaw('COALESCE(SUM(credit - debit), 0) as balance')
                    ->value('balance');

                $glApJv = (float) DB::table('journal_voucher_items')
                    ->join('journal_vouchers', 'journal_voucher_items.journal_voucher_id', '=', 'journal_vouchers.id')
                    ->whereNull('journal_vouchers.deleted_at')
                    ->where('journal_vouchers.status', 'posted')
                    ->where('journal_vouchers.marquee_id', $marqueeId)
                    ->whereIn('journal_voucher_items.account_id', $apAccountIds)
                    ->selectRaw('COALESCE(SUM(credit - debit), 0) as balance')
                    ->value('balance');

                $glApBalance = max(0, $glApOpening + $glApJv);

                $totalPayablesAndLiabilities = max($subledgerPayables, $glApBalance);
            }

            // Operating Expenses (Recognized / Posted / Approved operational expenses)
            $expenseQuery = Expense::where('marquee_id', $marqueeId)
                ->whereNotIn('status', [Expense::STATUS_DRAFT, Expense::STATUS_REJECTED, Expense::STATUS_CANCELLED]);
            if ($this->selectedBranchId) {
                $expenseQuery->where('branch_id', $this->selectedBranchId);
            }
            $operatingExpenses = (float) $expenseQuery
                ->whereBetween('expense_date', [$startDateStr, $endDateStr])
                ->sum('total_amount');

            // Include Operating Expenses from Payment Vouchers (payee_type = 'expense' or debit account is Expense)
            $pvExpenseQuery = PaymentVoucher::where('marquee_id', $marqueeId)
                ->whereNull('expense_id')
                ->whereNotIn('status', [PaymentVoucher::STATUS_DRAFT, PaymentVoucher::STATUS_CANCELLED])
                ->where(function ($q) {
                    $q->where('payee_type', PaymentVoucher::PAYEE_EXPENSE)
                      ->orWhereHas('debitAccount', function ($aq) {
                          $aq->where('nature', 'Expense')->orWhere('account_code', 'like', '5%');
                      });
                });
            if ($this->selectedBranchId) {
                $pvExpenseQuery->where('branch_id', $this->selectedBranchId);
            }
            $pvOperatingExpenses = (float) $pvExpenseQuery
                ->whereBetween('voucher_date', [$startDateStr, $endDateStr])
                ->sum('amount');

            $operatingExpenses += $pvOperatingExpenses;

            // Net Operating Cashflow / Margin
            $netOperatingCashflow = $realizedRevenue - $operatingExpenses;

            // Bank Balance from Chart of Accounts & CashBankAccount
            $bankAccountIds = CashBankAccount::where('marquee_id', $marqueeId)
                ->where('type', 'bank')
                ->pluck('account_id')
                ->filter()
                ->unique();

            if ($bankAccountIds->isEmpty()) {
                $bankAccountIds = Account::where('marquee_id', $marqueeId)
                    ->where(function ($q) {
                        $q->where('account_code', '1002')->orWhere('name', 'like', '%Bank%');
                    })
                    ->pluck('id');
            }

            $bankAccounts = Account::whereIn('id', $bankAccountIds)->get()->keyBy('id');
            $bankCashBankMap = CashBankAccount::where('marquee_id', $marqueeId)
                ->whereIn('account_id', $bankAccountIds)
                ->get()
                ->keyBy('account_id');

            $bankOpeningBalances = AccountOpeningBalance::whereIn('account_id', $bankAccountIds)
                ->groupBy('account_id')
                ->selectRaw('account_id, COALESCE(SUM(debit - credit), 0) as balance')
                ->pluck('balance', 'account_id');

            $bankJvSummaries = DB::table('journal_voucher_items')
                ->join('journal_vouchers', 'journal_voucher_items.journal_voucher_id', '=', 'journal_vouchers.id')
                ->whereNull('journal_vouchers.deleted_at')
                ->where('journal_vouchers.status', 'posted')
                ->where('journal_vouchers.marquee_id', $marqueeId)
                ->whereIn('journal_voucher_items.account_id', $bankAccountIds)
                ->groupBy('journal_voucher_items.account_id')
                ->selectRaw('journal_voucher_items.account_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(credit), 0) as total_credit, COALESCE(SUM(debit - credit), 0) as balance')
                ->get()
                ->keyBy('account_id');

            foreach ($bankAccountIds as $accId) {
                $acc = $bankAccounts->get($accId);
                if (!$acc) continue;
                $cb = $bankCashBankMap->get($accId);
                $opening = (float) ($bankOpeningBalances->get($accId, 0));
                $debit = (float) ($bankJvSummaries->get($accId)->total_debit ?? 0);
                $credit = (float) ($bankJvSummaries->get($accId)->total_credit ?? 0);
                $balance = $opening + (float) ($bankJvSummaries->get($accId)->balance ?? 0);

                $bankAccountsBreakdown->push([
                    'id' => $acc->id,
                    'account_code' => $acc->account_code,
                    'account_name' => $acc->name,
                    'bank_name' => $cb?->bank_name ?: $acc->name,
                    'account_number' => $cb?->account_number ?: '—',
                    'iban' => $cb?->iban,
                    'branch_name' => $cb?->branch_name,
                    'status' => $cb?->status ?? 'active',
                    'opening' => $opening,
                    'debit' => $debit,
                    'credit' => $credit,
                    'balance' => $balance,
                ]);
            }

            $bankBalance = (float) $bankAccountsBreakdown->sum('balance');

            // Cash in Hand from Chart of Accounts, CashBankAccount & PettyCashAccount
            $cashAccountIds = CashBankAccount::where('marquee_id', $marqueeId)
                ->where('type', 'cash')
                ->pluck('account_id')
                ->merge(
                    PettyCashAccount::where('marquee_id', $marqueeId)
                        ->pluck('gl_account_id')
                )
                ->filter()
                ->unique();

            if ($cashAccountIds->isEmpty()) {
                $cashAccountIds = Account::where('marquee_id', $marqueeId)
                    ->where(function ($q) {
                        $q->where('account_code', '1001')->orWhere('name', 'like', '%Cash%');
                    })
                    ->pluck('id');
            }

            $cashAccounts = Account::whereIn('id', $cashAccountIds)->get()->keyBy('id');
            $cashCashBankMap = CashBankAccount::where('marquee_id', $marqueeId)
                ->whereIn('account_id', $cashAccountIds)
                ->get()
                ->keyBy('account_id');

            $cashOpeningBalances = AccountOpeningBalance::whereIn('account_id', $cashAccountIds)
                ->groupBy('account_id')
                ->selectRaw('account_id, COALESCE(SUM(debit - credit), 0) as balance')
                ->pluck('balance', 'account_id');

            $cashJvSummaries = DB::table('journal_voucher_items')
                ->join('journal_vouchers', 'journal_voucher_items.journal_voucher_id', '=', 'journal_vouchers.id')
                ->whereNull('journal_vouchers.deleted_at')
                ->where('journal_vouchers.status', 'posted')
                ->where('journal_vouchers.marquee_id', $marqueeId)
                ->whereIn('journal_voucher_items.account_id', $cashAccountIds)
                ->groupBy('journal_voucher_items.account_id')
                ->selectRaw('journal_voucher_items.account_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(credit), 0) as total_credit, COALESCE(SUM(debit - credit), 0) as balance')
                ->get()
                ->keyBy('account_id');

            foreach ($cashAccountIds as $accId) {
                $acc = $cashAccounts->get($accId);
                if (!$acc) continue;
                $cb = $cashCashBankMap->get($accId);
                $opening = (float) ($cashOpeningBalances->get($accId, 0));
                $debit = (float) ($cashJvSummaries->get($accId)->total_debit ?? 0);
                $credit = (float) ($cashJvSummaries->get($accId)->total_credit ?? 0);
                $balance = $opening + (float) ($cashJvSummaries->get($accId)->balance ?? 0);

                $cashAccountsBreakdown->push([
                    'id' => $acc->id,
                    'account_code' => $acc->account_code,
                    'account_name' => $acc->name,
                    'title' => $cb?->bank_name ?: $acc->name,
                    'status' => $cb?->status ?? 'active',
                    'opening' => $opening,
                    'debit' => $debit,
                    'credit' => $credit,
                    'balance' => $balance,
                ]);
            }

            $cashInHand = (float) $cashAccountsBreakdown->sum('balance');
        }

        // =========================================================================
        // TODAY'S FUNCTIONS & UPCOMING PIPELINE
        // =========================================================================
        $todayEvents = (clone $bookingQuery)
            ->with(['customer', 'hall', 'eventType', 'slot', 'branch', 'package', 'finalBill', 'vendorSales'])
            ->whereDate('booking_date', Carbon::today()->format('Y-m-d'))
            ->whereIn('booking_status', ['Confirmed', 'Reserved', 'Completed'])
            ->orderBy('start_time', 'asc')
            ->get();

        $upcomingEvents = (clone $bookingQuery)
            ->with(['customer', 'hall', 'eventType', 'slot', 'branch', 'package'])
            ->whereBetween('booking_date', [
                Carbon::tomorrow()->format('Y-m-d'),
                Carbon::today()->addDays(7)->format('Y-m-d')
            ])
            ->whereIn('booking_status', ['Confirmed', 'Reserved'])
            ->orderBy('booking_date', 'asc')
            ->take(8)
            ->get();

        // Operational Safeguards & Alerts
        $stockBalances = DB::table('inventory_stock_ledgers')
            ->where('marquee_id', $marqueeId)
            ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
            ->groupBy('item_id')
            ->select('item_id', DB::raw('COALESCE(SUM(qty_in - qty_out), 0) as balance'))
            ->pluck('balance', 'item_id');

        $lowStockItems = InventoryItem::where('marquee_id', $marqueeId)
            ->where('status', 'Active')
            ->with('unit')
            ->get()
            ->map(function ($item) use ($stockBalances) {
                $item->current_stock = (float) ($stockBalances[$item->id] ?? 0.0);
                return $item;
            })
            ->filter(function ($item) {
                return $item->current_stock <= $item->minimum_stock_level || $item->current_stock <= 5;
            })
            ->sortBy('current_stock')
            ->take(5)
            ->values();

        if (isset($isPastReceivableCutoff) && $isPastReceivableCutoff && isset($historicalReceivableBookings)) {
            $overdueReceivablesCount = $historicalReceivableBookings->filter(function ($b) {
                $billed = $b->finalBill ? (float) $b->finalBill->grand_total : (float) $b->grand_total;
                $received = (float) $b->payments->whereIn('payment_type', ['advance', 'receivable_payment', 'security_deposit'])->sum('amount');
                $refunded = (float) $b->payments->where('payment_type', 'refund')->sum('amount');
                $netReceived = max(0.00, $received - $refunded);
                return ($billed - $netReceived) > 0.01;
            })->count();
        } else {
            $overdueReceivablesCount = (clone $bookingQuery)
                ->whereNotIn('bookings.booking_status', ['Cancelled', 'Rejected'])
                ->where(function ($q) use ($todayDateStr) {
                    $q->where('bookings.booking_status', 'Completed')
                      ->orWhere('bookings.is_revenue_recognized', true)
                      ->orWhereDate('bookings.booking_date', '<', $todayDateStr);
                })
                ->where(function ($q) {
                    $q->where('bookings.receivable_amount', '>', 0)
                      ->orWhere(function ($balQ) {
                          $balQ->where('bookings.is_revenue_recognized', false)
                               ->whereRaw('(bookings.grand_total - bookings.advance_received) > 0');
                      });
                })
                ->count();
        }

        $unprintedKitchenSlipsCount = (clone $bookingQuery)
            ->whereDate('booking_date', Carbon::today()->format('Y-m-d'))
            ->whereNull('kitchen_printed_at')
            ->count();

        // =========================================================================
        // ANALYTICS & QUICK STATS
        // =========================================================================
        // Financial & commercial quick ratios
        $avgBookingValue = $totalBookingsPeriod > 0 ? (float) ($totalSales / $totalBookingsPeriod) : 0.0;
        $avgSpendPerGuest = $totalGuests > 0 ? (float) ($totalSales / $totalGuests) : 0.0;
        $collectionRate = $totalSales > 0 ? (float) round((max(0, $totalSales - $pendingReceivables) / $totalSales) * 100, 1) : 0.0;
        $advanceCoverageRatio = $totalSales > 0 ? (float) round(($customerAdvanceHeld / $totalSales) * 100, 1) : 0.0;
        $profitMarginPct = $realizedRevenue > 0 ? (float) round(($netOperatingCashflow / $realizedRevenue) * 100, 1) : 0.0;
        $expenseToRevenueRatio = $realizedRevenue > 0 ? (float) round(($operatingExpenses / $realizedRevenue) * 100, 1) : 0.0;

        // CRM & Customer Analytics
        $totalCustomersCount = Customer::where('marquee_id', $marqueeId)->count();
        $leadsInPeriodCount = Lead::where('marquee_id', $marqueeId)
            ->whereBetween('created_at', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
            ->count();
        $convertedLeadsCount = Lead::where('marquee_id', $marqueeId)
            ->whereBetween('created_at', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->where('status', 'converted')
            ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
            ->count();
        $leadConversionRate = $leadsInPeriodCount > 0 ? (float) round(($convertedLeadsCount / $leadsInPeriodCount) * 100, 1) : 0.0;

        // Event Type Analytics Breakdown
        $eventTypeBreakdown = DB::table('bookings')
            ->join('event_types', 'event_types.id', '=', 'bookings.event_type_id')
            ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
            ->where('bookings.marquee_id', $marqueeId)
            ->whereBetween('bookings.booking_date', [$startDateStr, $endDateStr])
            ->whereNotIn('bookings.booking_status', ['Cancelled', 'Rejected'])
            ->when($this->selectedBranchId, fn($q) => $q->where('bookings.branch_id', $this->selectedBranchId))
            ->select(
                'event_types.id',
                'event_types.event_type_name',
                DB::raw('COUNT(bookings.id) as booking_count'),
                DB::raw('SUM(COALESCE(booking_final_bills.guest_count, bookings.guest_count)) as total_guests'),
                DB::raw('SUM(COALESCE(booking_final_bills.grand_total, bookings.grand_total)) as total_revenue')
            )
            ->groupBy('event_types.id', 'event_types.event_type_name')
            ->orderByDesc('total_revenue')
            ->take(6)
            ->get();

        // Hall Venue Distribution
        $hallBreakdown = DB::table('bookings')
            ->leftJoin('halls', 'halls.id', '=', 'bookings.hall_id')
            ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
            ->where('bookings.marquee_id', $marqueeId)
            ->whereBetween('bookings.booking_date', [$startDateStr, $endDateStr])
            ->whereNotIn('bookings.booking_status', ['Cancelled', 'Rejected'])
            ->when($this->selectedBranchId, fn($q) => $q->where('bookings.branch_id', $this->selectedBranchId))
            ->select(
                DB::raw("COALESCE(halls.hall_name, 'Main Hall') as hall_name"),
                DB::raw('COUNT(bookings.id) as booking_count'),
                DB::raw('SUM(COALESCE(booking_final_bills.guest_count, bookings.guest_count)) as total_guests'),
                DB::raw('SUM(COALESCE(booking_final_bills.grand_total, bookings.grand_total)) as total_revenue')
            )
            ->groupBy(DB::raw("COALESCE(halls.hall_name, 'Main Hall')"))
            ->orderByDesc('total_revenue')
            ->take(5)
            ->get();

        // Shift Slot Utilization
        $slotBreakdown = DB::table('bookings')
            ->leftJoin('slots', 'slots.id', '=', 'bookings.slot_id')
            ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
            ->where('bookings.marquee_id', $marqueeId)
            ->whereBetween('bookings.booking_date', [$startDateStr, $endDateStr])
            ->whereNotIn('bookings.booking_status', ['Cancelled', 'Rejected'])
            ->when($this->selectedBranchId, fn($q) => $q->where('bookings.branch_id', $this->selectedBranchId))
            ->select(
                DB::raw("COALESCE(slots.slot_name, 'Standard Shift') as slot_name"),
                DB::raw('COUNT(bookings.id) as booking_count'),
                DB::raw('SUM(COALESCE(booking_final_bills.guest_count, bookings.guest_count)) as total_guests'),
                DB::raw('SUM(COALESCE(booking_final_bills.grand_total, bookings.grand_total)) as total_revenue')
            )
            ->groupBy(DB::raw("COALESCE(slots.slot_name, 'Standard Shift')"))
            ->orderByDesc('booking_count')
            ->get();

        // 6-Month Rolling Commercial & P&L Trend
        $monthlyPerformanceTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthAnchor = now()->startOfMonth()->subMonths($i);
            $mStart = $monthAnchor->copy()->startOfMonth()->format('Y-m-d');
            $mEnd = $monthAnchor->copy()->endOfMonth()->format('Y-m-d');
            $mLabel = $monthAnchor->format('M Y');

            $mSales = (float) Booking::where('marquee_id', $marqueeId)
                ->whereBetween('booking_date', [$mStart, $mEnd])
                ->whereNotIn('booking_status', ['Cancelled', 'Rejected'])
                ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
                ->leftJoin('booking_final_bills', 'bookings.id', '=', 'booking_final_bills.booking_id')
                ->selectRaw('COALESCE(SUM(COALESCE(booking_final_bills.grand_total, bookings.grand_total)), 0) as total')
                ->value('total');

            $mRealized = (float) Booking::where('marquee_id', $marqueeId)
                ->where('is_revenue_recognized', true)
                ->whereBetween('booking_date', [$mStart, $mEnd])
                ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
                ->sum('revenue_recognized');

            $mExpenses = (float) Expense::where('marquee_id', $marqueeId)
                ->whereNotIn('status', [Expense::STATUS_DRAFT, Expense::STATUS_REJECTED, Expense::STATUS_CANCELLED])
                ->whereBetween('expense_date', [$mStart, $mEnd])
                ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
                ->sum('total_amount');

            $mPvExpenses = (float) PaymentVoucher::where('marquee_id', $marqueeId)
                ->whereNull('expense_id')
                ->whereNotIn('status', [PaymentVoucher::STATUS_DRAFT, PaymentVoucher::STATUS_CANCELLED])
                ->where(function ($q) {
                    $q->where('payee_type', PaymentVoucher::PAYEE_EXPENSE)
                      ->orWhereHas('debitAccount', function ($aq) {
                          $aq->where('nature', 'Expense')->orWhere('account_code', 'like', '5%');
                      });
                })
                ->whereBetween('voucher_date', [$mStart, $mEnd])
                ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
                ->sum('amount');

            $mExpenses += $mPvExpenses;

            $mBookingsCount = Booking::where('marquee_id', $marqueeId)
                ->whereBetween('booking_date', [$mStart, $mEnd])
                ->whereNotIn('booking_status', ['Cancelled', 'Rejected'])
                ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
                ->count();

            $mNet = $mRealized - $mExpenses;

            $monthlyPerformanceTrend[] = [
                'month' => $mLabel,
                'sales' => $mSales,
                'realized' => $mRealized,
                'expenses' => $mExpenses,
                'net' => $mNet,
                'bookings_count' => $mBookingsCount,
            ];
        }

        // Top 5 Expense Categories Breakdown (Combining Expenses + Operating Payment Vouchers)
        $expCatRows = DB::table('expenses')
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->where('expenses.marquee_id', $marqueeId)
            ->whereNotIn('expenses.status', [Expense::STATUS_DRAFT, Expense::STATUS_REJECTED, Expense::STATUS_CANCELLED])
            ->whereBetween('expenses.expense_date', [$startDateStr, $endDateStr])
            ->when($this->selectedBranchId, fn($q) => $q->where('expenses.branch_id', $this->selectedBranchId))
            ->select(
                'expense_categories.name as category_name',
                DB::raw('COUNT(expenses.id) as expense_count'),
                DB::raw('SUM(expenses.total_amount) as total_amount')
            )
            ->groupBy('expense_categories.id', 'expense_categories.name')
            ->get();

        $allCategories = DB::table('expense_categories')->where('marquee_id', $marqueeId)->whereNull('deleted_at')->get();
        $categoriesById = $allCategories->keyBy('id');
        $categoriesByAccountId = $allCategories->whereNotNull('default_account_id')->keyBy('default_account_id');

        $pvRows = PaymentVoucher::where('marquee_id', $marqueeId)
            ->whereNull('expense_id')
            ->whereNotIn('status', [PaymentVoucher::STATUS_DRAFT, PaymentVoucher::STATUS_CANCELLED])
            ->where(function ($q) {
                $q->where('payee_type', PaymentVoucher::PAYEE_EXPENSE)
                  ->orWhereHas('debitAccount', function ($aq) {
                      $aq->where('nature', 'Expense')->orWhere('account_code', 'like', '5%');
                  });
            })
            ->whereBetween('voucher_date', [$startDateStr, $endDateStr])
            ->when($this->selectedBranchId, fn($q) => $q->where('branch_id', $this->selectedBranchId))
            ->with(['debitAccount'])
            ->get();

        $combinedCategories = [];

        foreach ($expCatRows as $row) {
            $combinedCategories[$row->category_name] = [
                'category_name' => $row->category_name,
                'expense_count' => (int)$row->expense_count,
                'total_amount' => (float)$row->total_amount,
            ];
        }

        foreach ($pvRows as $pv) {
            $catName = 'Operating Expenses (PV)';
            if ($pv->payee_id && isset($categoriesById[$pv->payee_id])) {
                $catName = $categoriesById[$pv->payee_id]->name;
            } elseif ($pv->debit_account_id && isset($categoriesByAccountId[$pv->debit_account_id])) {
                $catName = $categoriesByAccountId[$pv->debit_account_id]->name;
            } elseif ($pv->debitAccount) {
                $catName = $pv->debitAccount->name;
            } elseif (!empty($pv->payee_name)) {
                $catName = $pv->payee_name;
            }

            if (!isset($combinedCategories[$catName])) {
                $combinedCategories[$catName] = [
                    'category_name' => $catName,
                    'expense_count' => 0,
                    'total_amount' => 0.0,
                ];
            }
            $combinedCategories[$catName]['expense_count'] += 1;
            $combinedCategories[$catName]['total_amount'] += (float)$pv->amount;
        }

        usort($combinedCategories, fn($a, $b) => $b['total_amount'] <=> $a['total_amount']);
        $topExpenseCategories = collect(array_slice($combinedCategories, 0, 5))->map(fn($item) => (object)$item);

        return view('livewire.owner.business-owner-dashboard', [
            'marquee' => $marquee,
            'branches' => $branches,
            'isBookingOfficer' => $isBookingOfficer,
            'canViewFinancials' => $canViewFinancials,
            'isOwnerUser' => $user->isBusinessOwner() || $user->isSuperAdmin(),
            // Financial cards (Owner)
            'totalSales' => $totalSales,
            'totalPurchases' => $totalPurchases,
            'totalPurchasesGross' => $totalPurchasesGross,
            'totalPurchasesReturns' => $totalPurchasesReturns,
            'bankBalance' => $bankBalance,
            'cashInHand' => $cashInHand,
            'bankAccountsBreakdown' => $bankAccountsBreakdown,
            'cashAccountsBreakdown' => $cashAccountsBreakdown,
            'realizedRevenue' => $realizedRevenue,
            'customerAdvanceHeld' => $customerAdvanceHeld,
            'pendingReceivables' => $pendingReceivables,
            'totalPayablesAndLiabilities' => $totalPayablesAndLiabilities,
            'operatingExpenses' => $operatingExpenses,
            'netOperatingCashflow' => $netOperatingCashflow,
            // Quick stats & Ratios
            'avgBookingValue' => $avgBookingValue,
            'avgSpendPerGuest' => $avgSpendPerGuest,
            'collectionRate' => $collectionRate,
            'advanceCoverageRatio' => $advanceCoverageRatio,
            'profitMarginPct' => $profitMarginPct,
            'expenseToRevenueRatio' => $expenseToRevenueRatio,
            'totalCustomersCount' => $totalCustomersCount,
            'leadsInPeriodCount' => $leadsInPeriodCount,
            'convertedLeadsCount' => $convertedLeadsCount,
            'leadConversionRate' => $leadConversionRate,
            // Visual Analytics Breakdowns
            'eventTypeBreakdown' => $eventTypeBreakdown,
            'hallBreakdown' => $hallBreakdown,
            'slotBreakdown' => $slotBreakdown,
            'monthlyPerformanceTrend' => $monthlyPerformanceTrend,
            'topExpenseCategories' => $topExpenseCategories,
            // Booking & Guest cards
            'totalGuests' => $totalGuests,
            'totalBookingsPeriod' => $totalBookingsPeriod,
            'confirmedBookingsPeriod' => $confirmedBookingsPeriod,
            'tentativeBookingsPeriod' => $tentativeBookingsPeriod,
            'averageGuestsPerEvent' => $averageGuestsPerEvent,
            'totalBookings' => $totalBookings,
            'confirmedBookings' => $confirmedBookings,
            'completedBookings' => $completedBookings,
            'draftBookings' => $draftBookings,
            'activeHallsCount' => $activeHallsCount,
            'staffCount' => $staffCount,
            'todayEvents' => $todayEvents,
            'upcomingEvents' => $upcomingEvents,
            'lowStockItems' => $lowStockItems,
            'overdueReceivablesCount' => $overdueReceivablesCount,
            'isPastReceivableCutoff' => $isPastReceivableCutoff ?? false,
            'unprintedKitchenSlipsCount' => $unprintedKitchenSlipsCount,
            'periodLabel' => $periodLabel,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'customDateFrom' => $this->customDateFrom,
            'customDateTo' => $this->customDateTo,
            'timeframe' => $this->timeframe,
            'filterRange' => $this->timeframe,
            'accessibleMarquees' => $accessibleMarquees,
            'selectedMarqueeId' => $this->selectedMarqueeId,
        ]);
    }
}
