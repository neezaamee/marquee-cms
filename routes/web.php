<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MarqueeController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\HallController;
use App\Http\Controllers\SlotController;
use App\Http\Controllers\HallSlotAssignmentController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\EventTypeController;
use App\Http\Controllers\MenuCategoryController;
use App\Http\Controllers\MenuItemController;
use App\Http\Controllers\PackageController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ExtraServiceController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\AccountingController;
use Illuminate\Support\Facades\Route;

// Redirect homepage to dashboard, which will prompt authentication check
Route::get('/', function () {
    return redirect()->route('dashboard');
});

// PWA Offline Fallback View (accessible without authentication for Service Worker)
Route::view('/offline', 'offline')->name('offline');

// Storage fallback route: serves public files/logos if the storage symlink is missing or unsupported on live hosting
Route::get('storage/{path}', function ($path) {
    $basePath = realpath(storage_path('app/public')) ?: storage_path('app/public');
    $filePath = storage_path('app/public/' . $path);
    $realPath = realpath($filePath);

    if (!$realPath || !str_starts_with(str_replace('\\', '/', $realPath), str_replace('\\', '/', $basePath)) || !file_exists($realPath)) {
        abort(404);
    }

    $mimeType = @mime_content_type($realPath) ?: 'application/octet-stream';

    return response()->file($realPath, [
        'Content-Type' => $mimeType,
        'Cache-Control' => 'public, max-age=86400',
    ]);
})->where('path', '.*');

Route::get('public/storage/{path}', function ($path) {
    return redirect('storage/' . $path, 301);
})->where('path', '.*');

// Public Temporary Signed PDF Download Routes (for WhatsApp sharing without requiring login)
Route::middleware('signed')->group(function () {
    Route::get('share/quotations/{quotation}/pdf', function (\App\Models\Quotation $quotation) {
        $quotation->load(['marquee', 'branch', 'eventType', 'hall', 'halls', 'slot', 'package', 'menuItems', 'extraServices', 'creator']);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('quotations.pdf', compact('quotation'))
            ->setPaper('a4', 'portrait');
        return $pdf->stream('Quotation_' . $quotation->quotation_number . '.pdf');
    })->name('quotations.signed-pdf');

    Route::get('share/bookings/{booking}/pdf', function (\App\Models\Booking $booking) {
        $booking->load(['customer', 'hall', 'halls', 'slot', 'package', 'eventType', 'extraServices', 'menuItems', 'branch', 'marquee', 'hall.branch', 'payments', 'finalBill.extraServices', 'vendorSales.service', 'vendorSales.vendor']);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('bookings.pdf', compact('booking'))
            ->setPaper('a4', 'portrait');
        return $pdf->stream('Booking_Invoice_' . $booking->booking_number . '.pdf');
    })->name('bookings.signed-pdf');

    Route::get('share/payments/{payment}/pdf', function (\App\Models\BookingPayment $payment) {
        $booking = $payment->booking;
        if ($booking) {
            $booking->load(['customer', 'hall', 'halls', 'slot', 'branch', 'marquee', 'finalBill']);
        }
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('bookings.receipt-pdf', compact('payment', 'booking'))
            ->setPaper('a4', 'portrait');
        $payNo = $payment->payment_number ?: ('PAY-' . $payment->id);
        return $pdf->stream('Payment_Receipt_' . $payNo . '.pdf');
    })->name('payments.signed-pdf');

    Route::get('share/vendors/{vendor}/ledger/pdf', function (\Illuminate\Http\Request $request, \App\Models\Vendor $vendor) {
        $payload = app(\App\Services\WhatsappService::class)->buildVendorLedgerPdfPayload(
            $vendor,
            $request->query('date_from'),
            $request->query('date_to')
        );
        return response($payload['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Vendor_Ledger_' . ($vendor->vendor_code ?: $vendor->id) . '.pdf"',
        ]);
    })->name('vendors.ledger.signed-pdf');

    Route::get('share/suppliers/{supplier}/ledger/pdf', function (\App\Models\Supplier $supplier) {
        $marquee = $supplier->marquee ?? \App\Models\Marquee::find($supplier->marquee_id);
        $ledgers = \App\Models\SupplierLedger::where('supplier_id', $supplier->id)
            ->with('purchaseInvoice')
            ->orderBy('transaction_date', 'asc')
            ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END ASC")
            ->orderBy('id', 'asc')
            ->get();
        $isPdf = true;
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.supplier-ledger-pdf', compact('supplier', 'ledgers', 'marquee', 'isPdf'))
            ->setPaper('a4', 'portrait');
        return $pdf->stream('Supplier_Ledger_' . ($supplier->supplier_code ?: $supplier->id) . '.pdf');
    })->name('suppliers.ledger.signed-pdf');
});

// Authentication Guest Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');

    //Route::get('/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    //Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:10,1');

    // Password Reset Routes
    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->name('password.email')->middleware('throttle:5,1');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('password.update')->middleware('throttle:5,1');
});

// Authenticated Routes
Route::middleware(['auth', 'user.active'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    Route::post('/switch-marquee', [\App\Http\Controllers\MarqueeSwitchController::class, 'switch'])->name('marquee.switch');

    // Onboarding Setup Wizard Route
    Route::get('/setup', \App\Livewire\SetupWizard::class)->name('setup.wizard');

    // User Profile Routes
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // Operational Routes (Blocked unless initial setup is completed)
    Route::middleware('setup.completed')->group(function () {
        // Client-facing SaaS Billing & Online Stripe Payments (Exempt from subscription active check so they can renew)
        Route::get('billing', [\App\Http\Controllers\TenantBillingController::class, 'index'])->name('billing.index');
        Route::get('billing/success', [\App\Http\Controllers\TenantBillingController::class, 'success'])->name('billing.success');
        Route::get('billing/cancel', [\App\Http\Controllers\TenantBillingController::class, 'cancel'])->name('billing.cancel');

        Route::middleware('subscription.active')->group(function () {
            Route::resource('marquees', MarqueeController::class);
            Route::resource('branches', BranchController::class);
            Route::resource('users', UserController::class);
            Route::get('staff/{staff}/logins', [StaffController::class, 'logins'])->name('staff.logins');
            Route::resource('staff', StaffController::class);
            
            // Roles & Permissions administration routes
            Route::get('admin/roles', \App\Livewire\Administration\RolesManager::class)->name('admin.roles');
            Route::get('admin/permissions', \App\Livewire\Administration\PermissionsManager::class)->name('admin.permissions');
            Route::get('admin/access-control', \App\Livewire\Administration\AccessControl::class)->name('admin.access-control');
            Route::get('customers/referral-analytics', [CustomerController::class, 'referralAnalytics'])->name('customers.referral-analytics');
            Route::resource('customers', CustomerController::class);
            Route::resource('event-types', EventTypeController::class);
            Route::resource('extra-services', ExtraServiceController::class);
            
            // Leads & Inquiries CRM
            Route::get('leads', \App\Livewire\LeadManager::class)->name('leads.index');

            // Booking Quotations Module
            Route::get('quotations', \App\Livewire\QuotationList::class)->name('quotations.index');
            Route::get('quotations/create', \App\Livewire\QuotationForm::class)->name('quotations.create');
            Route::get('quotations/{quotation}', \App\Livewire\QuotationDetail::class)->name('quotations.show');
            Route::get('quotations/{quotation}/edit', \App\Livewire\QuotationForm::class)->name('quotations.edit');
            Route::get('quotations/{quotation}/print', function (\App\Models\Quotation $quotation) {
                $user = auth()->user();
                abort_unless(
                    $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('view_bookings')),
                    403
                );
                if (! $user->isSuperAdmin()) {
                    abort_unless(
                        $user->hasAccessToMarquee($quotation->marquee_id)
                        && $user->hasAccessToBranch($quotation->branch_id, $quotation->marquee_id),
                        403
                    );
                }
                $quotation->load(['marquee', 'branch', 'eventType', 'hall', 'halls', 'slot', 'package', 'menuItems', 'extraServices', 'creator']);
                return view('quotations.print', compact('quotation'));
            })->name('quotations.print');

            // Booking Management
            Route::get('bookings/report', [BookingController::class, 'report'])->name('bookings.report');
            Route::get('bookings/calendar', [BookingController::class, 'calendar'])->name('bookings.calendar');
            Route::get('bookings/{booking}/slip', [BookingController::class, 'slip'])->name('bookings.slip')->withTrashed();
            Route::get('bookings/{booking}/slip-v2', [BookingController::class, 'slipV2'])->name('bookings.slip-v2')->withTrashed();
            Route::get('bookings/{booking}/slip-v3', [BookingController::class, 'slipV3'])->name('bookings.slip-v3')->withTrashed();
            Route::get('bookings/{booking}/final-bill-v2', [BookingController::class, 'finalBillV2'])->name('bookings.final-bill-v2')->withTrashed();
            Route::get('bookings/{booking}/final-bill', [BookingController::class, 'finalBillV2'])->name('bookings.final-bill')->withTrashed();
            Route::get('bookings/{booking}/kitchen-slip', [BookingController::class, 'kitchenSlip'])->name('bookings.kitchen-slip')->withTrashed();
            Route::get('bookings/{booking}/kitchen-slip-v2', [BookingController::class, 'kitchenSlipV2'])->name('bookings.kitchen-slip-v2')->withTrashed();
            Route::get('bookings/{booking}/pdf', [BookingController::class, 'downloadPdf'])->name('bookings.pdf')->withTrashed();
            Route::get('bookings/payments/{payment}/receipt', [BookingController::class, 'paymentReceipt'])->name('bookings.payment-receipt');
            Route::resource('bookings', BookingController::class)->withTrashed();

            // Takeaway & Counter Food Sales Module
            Route::get('takeaway', \App\Livewire\TakeawayOrderManager::class)->name('takeaway.index');
            Route::get('takeaway/{order}/receipt', function (\App\Models\TakeawayOrder $order) {
                $user = auth()->user();
                abort_unless(
                    $user && (
                        $user->isSuperAdmin()
                        || ($user->hasAccessToMarquee($order->marquee_id) && $user->hasAccessToBranch($order->branch_id, $order->marquee_id))
                    ),
                    403
                );
                $order->load(['items', 'marquee', 'branch', 'customer', 'journalVoucher']);
                return view('takeaway.receipt', compact('order'));
            })->name('takeaway.receipt');
            
            // Menu Management
            Route::resource('menu-categories', MenuCategoryController::class);
            Route::resource('menu-items', MenuItemController::class);
            
            Route::get('packages/{package}/builder', [PackageController::class, 'builder'])->name('packages.builder');
            Route::get('packages/{package}/preview', [PackageController::class, 'preview'])->name('packages.preview');
            Route::resource('packages', PackageController::class);
            
            // Availability Engine
            Route::get('availability', [AvailabilityController::class, 'index'])->name('availability.index');
            
            // Halls, Slots, and Assignments
            Route::resource('halls', HallController::class);
            Route::resource('slots', SlotController::class);
            Route::get('hall-slots', [HallSlotAssignmentController::class, 'index'])->name('hall-slots.index');

            // Central Finance & Billing Module
            Route::get('finance/revenue', [FinanceController::class, 'revenue'])->name('finance.revenue');
            Route::get('finance/payments', [FinanceController::class, 'payments'])->name('finance.payments');
            Route::get('finance/security-deposits', [FinanceController::class, 'securityDeposits'])->name('finance.security-deposits');
            Route::get('finance/advance-liabilities', [FinanceController::class, 'advanceLiabilities'])->name('finance.advance-liabilities');
            Route::get('finance/daily-cash-bank-report', [FinanceController::class, 'dailyCashBankReport'])->name('finance.daily-cash-bank-report');

            // Accounting Foundation Module
            Route::get('finance/financial-years', [AccountingController::class, 'financialYears'])->name('finance.financial-years');
            Route::get('finance/chart-of-accounts', [AccountingController::class, 'chartOfAccounts'])->name('finance.chart-of-accounts');
            Route::get('finance/opening-balances', [AccountingController::class, 'openingBalances'])->name('finance.opening-balances');
            Route::get('finance/journal-vouchers', [AccountingController::class, 'journalVouchers'])->name('finance.journal-vouchers.index');
            Route::get('finance/journal-vouchers/create', [AccountingController::class, 'createJournalVoucher'])->name('finance.journal-vouchers.create');
            Route::get('finance/journal-vouchers/{id}/edit', [AccountingController::class, 'editJournalVoucher'])->name('finance.journal-vouchers.edit');

            // Payment Vouchers (CPV / BPV) Module
            Route::get('finance/payment-vouchers', [AccountingController::class, 'paymentVouchers'])->name('finance.payment-vouchers.index');
            Route::get('finance/payment-vouchers/create', [AccountingController::class, 'createPaymentVoucher'])->name('finance.payment-vouchers.create');
            Route::get('finance/payment-vouchers/{id}/edit', [AccountingController::class, 'editPaymentVoucher'])->name('finance.payment-vouchers.edit');
            Route::get('finance/payment-vouchers/{id}', [AccountingController::class, 'showPaymentVoucher'])->name('finance.payment-vouchers.show');
            Route::get('finance/payment-vouchers/{id}/print', [AccountingController::class, 'printPaymentVoucher'])->name('finance.payment-vouchers.print');

            // Receipt Vouchers (CRV / BRV) Module
            Route::get('finance/receipt-vouchers', [AccountingController::class, 'receiptVouchers'])->name('finance.receipt-vouchers.index');
            Route::get('finance/receipt-vouchers/create', [AccountingController::class, 'createReceiptVoucher'])->name('finance.receipt-vouchers.create');
            Route::get('finance/receipt-vouchers/{id}/edit', [AccountingController::class, 'editReceiptVoucher'])->name('finance.receipt-vouchers.edit');
            Route::get('finance/receipt-vouchers/{id}', [AccountingController::class, 'showReceiptVoucher'])->name('finance.receipt-vouchers.show');
            Route::get('finance/receipt-vouchers/{id}/print', [AccountingController::class, 'printReceiptVoucher'])->name('finance.receipt-vouchers.print');

            Route::get('finance/general-ledger', [AccountingController::class, 'generalLedger'])->name('finance.general-ledger');
            Route::get('finance/general-ledger/pdf', [AccountingController::class, 'generalLedgerPdf'])->name('finance.general-ledger.pdf');
            Route::get('finance/trial-balance', [AccountingController::class, 'trialBalance'])->name('finance.trial-balance');
            Route::get('finance/profit-loss', [AccountingController::class, 'profitLoss'])->name('finance.profit-loss');
            Route::get('finance/balance-sheet', [AccountingController::class, 'balanceSheet'])->name('finance.balance-sheet');
            Route::get('finance/cash-bank', [AccountingController::class, 'cashBank'])->name('finance.cash-bank');

            // Configuration: Global / System Masters
            Route::view('finance/coa-categories', 'finance.coa-categories')->name('finance.coa-categories');
            Route::view('finance/tax-configuration', 'finance.tax-configuration')->name('finance.tax-configuration');
            Route::view('finance/expense-categories', 'finance.expense-categories')->name('finance.expense-categories');


            // Inventory Foundation Module
            Route::view('inventory/categories', 'inventory.categories')->name('inventory.categories');
            Route::view('inventory/units', 'inventory.units')->name('inventory.units');
            Route::view('inventory/brands', 'inventory.brands')->name('inventory.brands');
            Route::view('inventory/items', 'inventory.items')->name('inventory.items');
            Route::view('inventory/stock', 'inventory.stock')->name('inventory.stock');

            // Stock View PDF and Print Routes
            Route::get('inventory/stock/pdf', function () {
                $user = auth()->user();
                $marquee = $user->marquee;
                $marqueeId = $user->getActiveMarqueeId() ?: $user->marquee_id;
                $branchId = request('filterBranch') ?: ($user->branch_id && !$user->isSuperAdmin() ? $user->branch_id : null);
                $search = request('search');
                $filterCategory = request('filterCategory');
                $filterStatus = request('filterStatus');
                $filterDateFrom = request('filterDateFrom');
                $filterDateTo = request('filterDateTo');

                $data = app(\App\Livewire\Inventory\StockView::class)->getStockReportData($marqueeId, $branchId, $search, $filterCategory, $filterStatus, $filterDateFrom, $filterDateTo);
                $items = $data['items'];
                $stats = $data['stats'];
                $branchName = $branchId ? \App\Models\Branch::find($branchId)?->name : 'All Branches';
                $categoryName = $filterCategory ? \App\Models\InventoryCategory::find($filterCategory)?->name : 'All Categories';
                $isPdf = true;

                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.stock-pdf', compact('items', 'stats', 'marquee', 'branchName', 'categoryName', 'search', 'filterStatus', 'filterDateFrom', 'filterDateTo', 'isPdf'))
                    ->setPaper('a4', 'landscape');
                return $pdf->stream('Stock_Valuation_Report_' . date('Ymd_His') . '.pdf');
            })->name('inventory.stock.pdf');

            Route::get('inventory/stock/print', function () {
                $user = auth()->user();
                $marquee = $user->marquee;
                $marqueeId = $user->getActiveMarqueeId() ?: $user->marquee_id;
                $branchId = request('filterBranch') ?: ($user->branch_id && !$user->isSuperAdmin() ? $user->branch_id : null);
                $search = request('search');
                $filterCategory = request('filterCategory');
                $filterStatus = request('filterStatus');
                $filterDateFrom = request('filterDateFrom');
                $filterDateTo = request('filterDateTo');

                $data = app(\App\Livewire\Inventory\StockView::class)->getStockReportData($marqueeId, $branchId, $search, $filterCategory, $filterStatus, $filterDateFrom, $filterDateTo);
                $items = $data['items'];
                $stats = $data['stats'];
                $branchName = $branchId ? \App\Models\Branch::find($branchId)?->name : 'All Branches';
                $categoryName = $filterCategory ? \App\Models\InventoryCategory::find($filterCategory)?->name : 'All Categories';
                $isPdf = false;

                return view('inventory.stock-pdf', compact('items', 'stats', 'marquee', 'branchName', 'categoryName', 'search', 'filterStatus', 'filterDateFrom', 'filterDateTo', 'isPdf'));
            })->name('inventory.stock.print');

            Route::view('inventory/stock-takes', 'inventory.stock-takes')->name('inventory.stock-takes.index');

            // Stock Take PDF & Print Routes
            Route::get('inventory/stock-takes/count-sheet/print', function () {
                $user = auth()->user();
                $marquee = $user->marquee;
                $marqueeId = $user->getActiveMarqueeId() ?: $user->marquee_id;
                $branchId = request('branch_id') ?: ($user->branch_id && !$user->isSuperAdmin() ? $user->branch_id : null);
                $categoryId = request('category_id');

                $branch = $branchId ? \App\Models\Branch::find($branchId) : $user->getAccessibleBranches($marqueeId)->first();
                $categoryName = $categoryId ? \App\Models\InventoryCategory::find($categoryId)?->name : 'All Categories';
                $items = app(\App\Livewire\Inventory\StockTakeManager::class)->getCountSheetItems($marqueeId, $branch ? $branch->id : null, $categoryId);
                $isPdf = false;

                return view('inventory.stock-take-count-sheet-pdf', compact('marquee', 'branch', 'categoryName', 'items', 'isPdf'));
            })->name('inventory.stock-takes.count-sheet.print');

            Route::get('inventory/stock-takes/count-sheet/pdf', function () {
                $user = auth()->user();
                $marquee = $user->marquee;
                $marqueeId = $user->getActiveMarqueeId() ?: $user->marquee_id;
                $branchId = request('branch_id') ?: ($user->branch_id && !$user->isSuperAdmin() ? $user->branch_id : null);
                $categoryId = request('category_id');

                $branch = $branchId ? \App\Models\Branch::find($branchId) : $user->getAccessibleBranches($marqueeId)->first();
                $categoryName = $categoryId ? \App\Models\InventoryCategory::find($categoryId)?->name : 'All Categories';
                $items = app(\App\Livewire\Inventory\StockTakeManager::class)->getCountSheetItems($marqueeId, $branch ? $branch->id : null, $categoryId);
                $isPdf = true;

                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.stock-take-count-sheet-pdf', compact('marquee', 'branch', 'categoryName', 'items', 'isPdf'))
                    ->setPaper('a4', 'portrait');
                return $pdf->stream('Stock_Count_Sheet_' . date('Ymd_His') . '.pdf');
            })->name('inventory.stock-takes.count-sheet.pdf');

            Route::get('inventory/stock-takes/{id}/pdf', function ($id) {
                $stockTake = \App\Models\InventoryStockTake::with(['items.item.unit', 'items.item.category', 'branch', 'marquee', 'creator', 'approver'])->findOrFail($id);
                $isPdf = true;
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.stock-take-pdf', compact('stockTake', 'isPdf'))
                    ->setPaper('a4', 'portrait');
                return $pdf->stream('Stock_Take_' . $stockTake->stock_take_number . '.pdf');
            })->name('inventory.stock-takes.pdf');

            Route::get('inventory/stock-takes/{id}/print', function ($id) {
                $stockTake = \App\Models\InventoryStockTake::with(['items.item.unit', 'items.item.category', 'branch', 'marquee', 'creator', 'approver'])->findOrFail($id);
                $isPdf = false;
                return view('inventory.stock-take-pdf', compact('stockTake', 'isPdf'));
            })->name('inventory.stock-takes.print');

            Route::get('inventory/stock-ledger', \App\Livewire\Inventory\StockLedgerView::class)->name('inventory.stock-ledger');

            // Stock Ledger PDF and Print Routes
            Route::get('inventory/stock-ledger/pdf', function () {
                $user = auth()->user();
                $marquee = $user->marquee;
                $marqueeId = $user->getActiveMarqueeId() ?: $user->marquee_id;
                $branchId = request('branch_id') ?: ($user->branch_id && !$user->isSuperAdmin() ? $user->branch_id : null);
                $itemId = request('item_id');
                $filterType = request('type');
                $dateFrom = request('date_from');
                $dateTo = request('date_to');
                $search = request('search');

                $reportData = app(\App\Livewire\Inventory\StockLedgerView::class)->getLedgerReportData($marqueeId, $branchId, $itemId, $filterType, $dateFrom, $dateTo, $search);
                $ledgers = $reportData['ledgers'];
                $totalIn = $reportData['totalIn'];
                $totalOut = $reportData['totalOut'];
                $totalCost = $reportData['totalCost'];
                $branchName = $branchId ? \App\Models\Branch::find($branchId)?->name : 'All Branches';
                $itemName = $itemId ? \App\Models\InventoryItem::find($itemId)?->name : 'All Items';
                $isPdf = true;

                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.stock-ledger-pdf', compact('ledgers', 'totalIn', 'totalOut', 'totalCost', 'marquee', 'branchName', 'itemName', 'filterType', 'dateFrom', 'dateTo', 'search', 'isPdf'))
                    ->setPaper('a4', 'portrait');
                return $pdf->stream('Stock_Ledger_' . date('Ymd_His') . '.pdf');
            })->name('inventory.stock-ledger.pdf');

            Route::get('inventory/stock-ledger/print', function () {
                $user = auth()->user();
                $marquee = $user->marquee;
                $marqueeId = $user->getActiveMarqueeId() ?: $user->marquee_id;
                $branchId = request('branch_id') ?: ($user->branch_id && !$user->isSuperAdmin() ? $user->branch_id : null);
                $itemId = request('item_id');
                $filterType = request('type');
                $dateFrom = request('date_from');
                $dateTo = request('date_to');
                $search = request('search');

                $reportData = app(\App\Livewire\Inventory\StockLedgerView::class)->getLedgerReportData($marqueeId, $branchId, $itemId, $filterType, $dateFrom, $dateTo, $search);
                $ledgers = $reportData['ledgers'];
                $totalIn = $reportData['totalIn'];
                $totalOut = $reportData['totalOut'];
                $totalCost = $reportData['totalCost'];
                $branchName = $branchId ? \App\Models\Branch::find($branchId)?->name : 'All Branches';
                $itemName = $itemId ? \App\Models\InventoryItem::find($itemId)?->name : 'All Items';
                $isPdf = false;

                return view('inventory.stock-ledger-pdf', compact('ledgers', 'totalIn', 'totalOut', 'totalCost', 'marquee', 'branchName', 'itemName', 'filterType', 'dateFrom', 'dateTo', 'search', 'isPdf'));
            })->name('inventory.stock-ledger.print');

            Route::view('inventory/settings', 'inventory.settings')->name('inventory.settings');

            // Supplier Directory & Categories Module
            Route::view('inventory/suppliers', 'inventory.suppliers')->name('suppliers.index');
            Route::get('inventory/suppliers-directory/pdf', function (\Illuminate\Http\Request $request) {
                $marqueeId = auth()->user()->getActiveMarqueeId();
                $marquee = auth()->user()->marquee;
                $query = \App\Models\Supplier::where('marquee_id', $marqueeId)->with(['categories']);

                $search = $request->query('search');
                if (!empty($search)) {
                    $cleanDigits = preg_replace('/[^0-9]/', '', $search);
                    $query->where(function ($q) use ($search, $cleanDigits) {
                        $q->where('name', 'like', '%' . $search . '%')
                          ->orWhere('supplier_code', 'like', '%' . $search . '%')
                          ->orWhere('contact_person', 'like', '%' . $search . '%');
                        if (!empty($cleanDigits)) {
                            $q->orWhere('mobile_number', 'like', '%' . $cleanDigits . '%');
                        }
                    });
                }

                $categoryFilter = $request->query('categoryFilter', 'all');
                if ($categoryFilter !== 'all' && !empty($categoryFilter)) {
                    $query->whereHas('categories', function ($q) use ($categoryFilter) {
                        $q->where('supplier_categories.id', $categoryFilter);
                    });
                }

                $dateRange = $request->query('dateRange', 'all_time');
                $dateFrom = $request->query('dateFrom');
                $dateTo = $request->query('dateTo');
                $stockFilter = $request->query('stockFilter', 'all');

                $isPastCutoff = !empty($dateTo) && \Carbon\Carbon::parse($dateTo)->startOfDay()->lt(\Carbon\Carbon::today());

                $balanceFilter = $request->query('balanceFilter', 'all');
                if ($balanceFilter === 'outstanding') {
                    if ($isPastCutoff) {
                        $query->where(function ($q) use ($dateTo) {
                            $q->whereExists(function ($sub) use ($dateTo) {
                                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('supplier_ledgers as sl1')
                                    ->whereColumn('sl1.supplier_id', 'suppliers.id')
                                    ->whereNull('sl1.deleted_at')
                                    ->whereDate('sl1.transaction_date', '<=', $dateTo)
                                    ->whereRaw('sl1.id = (SELECT sl2.id FROM supplier_ledgers sl2 WHERE sl2.supplier_id = suppliers.id AND sl2.deleted_at IS NULL AND date(sl2.transaction_date) <= ? ORDER BY sl2.transaction_date DESC, (CASE WHEN sl2.reference_type = "OpeningBalance" THEN 0 ELSE 1 END) DESC, sl2.id DESC LIMIT 1)', [$dateTo])
                                    ->where('sl1.running_balance', '>', 0.01);
                            })->orWhere(function ($sub) use ($dateTo) {
                                $sub->whereDoesntHave('ledgers', function ($lq) use ($dateTo) {
                                    $lq->whereDate('transaction_date', '<=', $dateTo);
                                })->where('opening_balance', '>', 0.01);
                            });
                        });
                    } else {
                        $query->where(function ($q) {
                            $q->whereExists(function ($sub) {
                                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('supplier_ledgers as sl1')
                                    ->whereColumn('sl1.supplier_id', 'suppliers.id')
                                    ->whereNull('sl1.deleted_at')
                                    ->whereRaw('sl1.id = (SELECT MAX(sl2.id) FROM supplier_ledgers sl2 WHERE sl2.supplier_id = suppliers.id AND sl2.deleted_at IS NULL)')
                                    ->where('sl1.running_balance', '>', 0.01);
                            })->orWhere(function ($sub) {
                                $sub->whereDoesntHave('ledgers')->where('opening_balance', '>', 0.01);
                            });
                        });
                    }
                }

                if ($stockFilter === 'supplied_only') {
                    $query->whereExists(function ($sub) use ($marqueeId, $dateFrom, $dateTo) {
                        $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('purchase_invoices')
                            ->whereColumn('purchase_invoices.supplier_id', 'suppliers.id')
                            ->where('purchase_invoices.marquee_id', $marqueeId)
                            ->where('purchase_invoices.status', '!=', 'Cancelled');
                        if (!empty($dateFrom)) {
                            $sub->whereDate('purchase_invoices.purchase_date', '>=', $dateFrom);
                        }
                        if (!empty($dateTo)) {
                            $sub->whereDate('purchase_invoices.purchase_date', '<=', $dateTo);
                        }
                    });
                }

                $suppliers = $query->orderBy('name', 'asc')->get();
                $supplierIds = $suppliers->pluck('id')->toArray();

                $purchasesBySupplier = \Illuminate\Support\Facades\DB::table('purchase_invoices')
                    ->where('marquee_id', $marqueeId)
                    ->where('status', '!=', 'Cancelled')
                    ->whereIn('supplier_id', $supplierIds)
                    ->when($dateFrom, fn($q) => $q->whereDate('purchase_date', '>=', $dateFrom))
                    ->when($dateTo, fn($q) => $q->whereDate('purchase_date', '<=', $dateTo))
                    ->select(
                        'supplier_id',
                        \Illuminate\Support\Facades\DB::raw('COUNT(id) as invoice_count'),
                        \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(net_amount), 0) as total_purchases')
                    )
                    ->groupBy('supplier_id')
                    ->get()
                    ->keyBy('supplier_id');

                $returnsBySupplier = \Illuminate\Support\Facades\DB::table('purchase_returns')
                    ->where('marquee_id', $marqueeId)
                    ->where('status', '!=', 'Cancelled')
                    ->whereIn('supplier_id', $supplierIds)
                    ->when($dateFrom, fn($q) => $q->whereDate('return_date', '>=', $dateFrom))
                    ->when($dateTo, fn($q) => $q->whereDate('return_date', '<=', $dateTo))
                    ->select(
                        'supplier_id',
                        \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(net_amount), 0) as total_returns')
                    )
                    ->groupBy('supplier_id')
                    ->get()
                    ->keyBy('supplier_id');

                foreach ($suppliers as $s) {
                    $inv = $purchasesBySupplier->get($s->id);
                    $ret = $returnsBySupplier->get($s->id);
                    $gross = $inv ? (float) $inv->total_purchases : 0.0;
                    $retAmt = $ret ? (float) $ret->total_returns : 0.0;
                    $s->period_stock_received = max(0.0, $gross - $retAmt);
                    $s->period_invoice_count = $inv ? (int) $inv->invoice_count : 0;
                }

                if ($isPastCutoff) {
                    $lastLedgers = \App\Models\SupplierLedger::whereIn('supplier_id', $supplierIds)
                        ->whereDate('transaction_date', '<=', $dateTo)
                        ->orderBy('transaction_date', 'desc')
                        ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END DESC")
                        ->orderBy('id', 'desc')
                        ->get()
                        ->unique('supplier_id')
                        ->keyBy('supplier_id');

                    foreach ($suppliers as $s) {
                        $lastL = $lastLedgers->get($s->id);
                        $s->closing_balance = $lastL ? (float) $lastL->running_balance : (float) $s->opening_balance;
                    }
                } else {
                    foreach ($suppliers as $s) {
                        $s->closing_balance = (float) $s->current_balance;
                    }
                }

                $isPdf = true;
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.supplier-directory-pdf', compact(
                    'suppliers', 'marquee', 'isPdf', 'search', 'categoryFilter', 'balanceFilter',
                    'dateRange', 'dateFrom', 'dateTo', 'stockFilter', 'isPastCutoff'
                ))->setPaper('a4', 'landscape');
                return $pdf->stream('Supplier_Stock_Report_' . date('Ymd_His') . '.pdf');
            })->name('suppliers.pdf');

            Route::get('inventory/suppliers-directory/print', function (\Illuminate\Http\Request $request) {
                $marqueeId = auth()->user()->getActiveMarqueeId();
                $marquee = auth()->user()->marquee;
                $query = \App\Models\Supplier::where('marquee_id', $marqueeId)->with(['categories']);

                $search = $request->query('search');
                if (!empty($search)) {
                    $cleanDigits = preg_replace('/[^0-9]/', '', $search);
                    $query->where(function ($q) use ($search, $cleanDigits) {
                        $q->where('name', 'like', '%' . $search . '%')
                          ->orWhere('supplier_code', 'like', '%' . $search . '%')
                          ->orWhere('contact_person', 'like', '%' . $search . '%');
                        if (!empty($cleanDigits)) {
                            $q->orWhere('mobile_number', 'like', '%' . $cleanDigits . '%');
                        }
                    });
                }

                $categoryFilter = $request->query('categoryFilter', 'all');
                if ($categoryFilter !== 'all' && !empty($categoryFilter)) {
                    $query->whereHas('categories', function ($q) use ($categoryFilter) {
                        $q->where('supplier_categories.id', $categoryFilter);
                    });
                }

                $dateRange = $request->query('dateRange', 'all_time');
                $dateFrom = $request->query('dateFrom');
                $dateTo = $request->query('dateTo');
                $stockFilter = $request->query('stockFilter', 'all');

                $isPastCutoff = !empty($dateTo) && \Carbon\Carbon::parse($dateTo)->startOfDay()->lt(\Carbon\Carbon::today());

                $balanceFilter = $request->query('balanceFilter', 'all');
                if ($balanceFilter === 'outstanding') {
                    if ($isPastCutoff) {
                        $query->where(function ($q) use ($dateTo) {
                            $q->whereExists(function ($sub) use ($dateTo) {
                                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('supplier_ledgers as sl1')
                                    ->whereColumn('sl1.supplier_id', 'suppliers.id')
                                    ->whereNull('sl1.deleted_at')
                                    ->whereDate('sl1.transaction_date', '<=', $dateTo)
                                    ->whereRaw('sl1.id = (SELECT sl2.id FROM supplier_ledgers sl2 WHERE sl2.supplier_id = suppliers.id AND sl2.deleted_at IS NULL AND date(sl2.transaction_date) <= ? ORDER BY sl2.transaction_date DESC, (CASE WHEN sl2.reference_type = "OpeningBalance" THEN 0 ELSE 1 END) DESC, sl2.id DESC LIMIT 1)', [$dateTo])
                                    ->where('sl1.running_balance', '>', 0.01);
                            })->orWhere(function ($sub) use ($dateTo) {
                                $sub->whereDoesntHave('ledgers', function ($lq) use ($dateTo) {
                                    $lq->whereDate('transaction_date', '<=', $dateTo);
                                })->where('opening_balance', '>', 0.01);
                            });
                        });
                    } else {
                        $query->where(function ($q) {
                            $q->whereExists(function ($sub) {
                                $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                                    ->from('supplier_ledgers as sl1')
                                    ->whereColumn('sl1.supplier_id', 'suppliers.id')
                                    ->whereNull('sl1.deleted_at')
                                    ->whereRaw('sl1.id = (SELECT MAX(sl2.id) FROM supplier_ledgers sl2 WHERE sl2.supplier_id = suppliers.id AND sl2.deleted_at IS NULL)')
                                    ->where('sl1.running_balance', '>', 0.01);
                            })->orWhere(function ($sub) {
                                $sub->whereDoesntHave('ledgers')->where('opening_balance', '>', 0.01);
                            });
                        });
                    }
                }

                if ($stockFilter === 'supplied_only') {
                    $query->whereExists(function ($sub) use ($marqueeId, $dateFrom, $dateTo) {
                        $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                            ->from('purchase_invoices')
                            ->whereColumn('purchase_invoices.supplier_id', 'suppliers.id')
                            ->where('purchase_invoices.marquee_id', $marqueeId)
                            ->where('purchase_invoices.status', '!=', 'Cancelled');
                        if (!empty($dateFrom)) {
                            $sub->whereDate('purchase_invoices.purchase_date', '>=', $dateFrom);
                        }
                        if (!empty($dateTo)) {
                            $sub->whereDate('purchase_invoices.purchase_date', '<=', $dateTo);
                        }
                    });
                }

                $suppliers = $query->orderBy('name', 'asc')->get();
                $supplierIds = $suppliers->pluck('id')->toArray();

                $purchasesBySupplier = \Illuminate\Support\Facades\DB::table('purchase_invoices')
                    ->where('marquee_id', $marqueeId)
                    ->where('status', '!=', 'Cancelled')
                    ->whereIn('supplier_id', $supplierIds)
                    ->when($dateFrom, fn($q) => $q->whereDate('purchase_date', '>=', $dateFrom))
                    ->when($dateTo, fn($q) => $q->whereDate('purchase_date', '<=', $dateTo))
                    ->select(
                        'supplier_id',
                        \Illuminate\Support\Facades\DB::raw('COUNT(id) as invoice_count'),
                        \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(net_amount), 0) as total_purchases')
                    )
                    ->groupBy('supplier_id')
                    ->get()
                    ->keyBy('supplier_id');

                $returnsBySupplier = \Illuminate\Support\Facades\DB::table('purchase_returns')
                    ->where('marquee_id', $marqueeId)
                    ->where('status', '!=', 'Cancelled')
                    ->whereIn('supplier_id', $supplierIds)
                    ->when($dateFrom, fn($q) => $q->whereDate('return_date', '>=', $dateFrom))
                    ->when($dateTo, fn($q) => $q->whereDate('return_date', '<=', $dateTo))
                    ->select(
                        'supplier_id',
                        \Illuminate\Support\Facades\DB::raw('COALESCE(SUM(net_amount), 0) as total_returns')
                    )
                    ->groupBy('supplier_id')
                    ->get()
                    ->keyBy('supplier_id');

                foreach ($suppliers as $s) {
                    $inv = $purchasesBySupplier->get($s->id);
                    $ret = $returnsBySupplier->get($s->id);
                    $gross = $inv ? (float) $inv->total_purchases : 0.0;
                    $retAmt = $ret ? (float) $ret->total_returns : 0.0;
                    $s->period_stock_received = max(0.0, $gross - $retAmt);
                    $s->period_invoice_count = $inv ? (int) $inv->invoice_count : 0;
                }

                if ($isPastCutoff) {
                    $lastLedgers = \App\Models\SupplierLedger::whereIn('supplier_id', $supplierIds)
                        ->whereDate('transaction_date', '<=', $dateTo)
                        ->orderBy('transaction_date', 'desc')
                        ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END DESC")
                        ->orderBy('id', 'desc')
                        ->get()
                        ->unique('supplier_id')
                        ->keyBy('supplier_id');

                    foreach ($suppliers as $s) {
                        $lastL = $lastLedgers->get($s->id);
                        $s->closing_balance = $lastL ? (float) $lastL->running_balance : (float) $s->opening_balance;
                    }
                } else {
                    foreach ($suppliers as $s) {
                        $s->closing_balance = (float) $s->current_balance;
                    }
                }

                $isPdf = false;
                return view('inventory.supplier-directory-pdf', compact(
                    'suppliers', 'marquee', 'isPdf', 'search', 'categoryFilter', 'balanceFilter',
                    'dateRange', 'dateFrom', 'dateTo', 'stockFilter', 'isPastCutoff'
                ));
            })->name('suppliers.print');
            Route::view('inventory/supplier-categories', 'inventory.supplier-categories')->name('supplier-categories.index');
            Route::get('inventory/suppliers/{supplier}/ledger', function (\App\Models\Supplier $supplier) {
                return view('inventory.supplier-ledger', compact('supplier'));
            })->name('suppliers.ledger');
            Route::get('inventory/suppliers/{supplier}/ledger/pdf', function (\App\Models\Supplier $supplier) {
                $marquee = auth()->user()->marquee;
                $ledgers = \App\Models\SupplierLedger::where('supplier_id', $supplier->id)
                    ->with('purchaseInvoice')
                    ->orderBy('transaction_date', 'asc')
                    ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END ASC")
                    ->orderBy('id', 'asc')
                    ->get();
                $isPdf = true;
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inventory.supplier-ledger-pdf', compact('supplier', 'ledgers', 'marquee', 'isPdf'))
                    ->setPaper('a4', 'portrait');
                return $pdf->stream('Supplier_Ledger_' . $supplier->supplier_code . '.pdf');
            })->name('suppliers.ledger.pdf');
            Route::get('inventory/suppliers/{supplier}/ledger/print', function (\App\Models\Supplier $supplier) {
                $marquee = auth()->user()->marquee;
                $ledgers = \App\Models\SupplierLedger::where('supplier_id', $supplier->id)
                    ->with('purchaseInvoice')
                    ->orderBy('transaction_date', 'asc')
                    ->orderByRaw("CASE WHEN reference_type = 'OpeningBalance' THEN 0 ELSE 1 END ASC")
                    ->orderBy('id', 'asc')
                    ->get();
                $isPdf = false;
                return view('inventory.supplier-ledger-pdf', compact('supplier', 'ledgers', 'marquee', 'isPdf'));
            })->name('suppliers.ledger.print');

            // Purchase Management Module
            Route::get('purchases/dashboard', \App\Livewire\Purchases\PurchaseDashboard::class)->name('purchases.dashboard');
            Route::view('purchases/orders', 'purchases.orders')->name('purchase-orders.index');
            Route::get('purchases/orders/create', function () {
                return view('purchases.order-form', ['id' => null]);
            })->name('purchase-orders.create');
            Route::get('purchases/orders/{id}/edit', function ($id) {
                return view('purchases.order-form', compact('id'));
            })->name('purchase-orders.edit');

            Route::view('purchases/receipts', 'purchases.receipts')->name('goods-receipts.index');
            Route::get('purchases/receipts/create', function () {
                return view('purchases.receipt-form', ['id' => null]);
            })->name('goods-receipts.create');
            Route::get('purchases/receipts/{id}', function ($id) {
                return view('purchases.receipt-form', compact('id'));
            })->name('goods-receipts.show');

            Route::view('purchases/invoices', 'purchases.invoices')->name('purchase-invoices.index');
            Route::get('purchases/invoices/create', function () {
                return view('purchases.invoice-form', ['id' => null]);
            })->name('purchase-invoices.create');
            Route::get('purchases/invoices/{id}/edit', function ($id) {
                return view('purchases.invoice-form', compact('id'));
            })->name('purchase-invoices.edit');
            Route::get('purchases/invoices/{id}/pdf', function ($id) {
                $invoice = \App\Models\PurchaseInvoice::with(['details.item.unit', 'supplier', 'branch', 'marquee', 'journalVoucher', 'purchaseOrder', 'goodsReceivingNote', 'returns'])->findOrFail($id);
                $isPdf = true;
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('purchases.invoice-pdf', compact('invoice', 'isPdf'))
                    ->setPaper('a4', 'portrait');
                return $pdf->stream('Purchase_Invoice_' . $invoice->invoice_number . '.pdf');
            })->name('purchase-invoices.pdf');
            Route::get('purchases/invoices/{id}/print', function ($id) {
                $invoice = \App\Models\PurchaseInvoice::with(['details.item.unit', 'supplier', 'branch', 'marquee', 'journalVoucher', 'purchaseOrder', 'goodsReceivingNote', 'returns'])->findOrFail($id);
                $isPdf = false;
                return view('purchases.invoice-pdf', compact('invoice', 'isPdf'));
            })->name('purchase-invoices.print');

            Route::view('purchases/returns', 'purchases.returns')->name('purchase-returns.index');
            Route::get('purchases/returns/create', function () {
                return view('purchases.return-form', ['id' => null]);
            })->name('purchase-returns.create');
            Route::get('purchases/returns/{id}/edit', function ($id) {
                return view('purchases.return-form', compact('id'));
            })->name('purchase-returns.edit');
            Route::get('purchases/returns/{id}/pdf', function ($id) {
                $return = \App\Models\PurchaseReturn::with(['details.item.unit', 'supplier', 'branch', 'marquee', 'journalVoucher', 'purchaseInvoice'])->findOrFail($id);
                $isPdf = true;
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('purchases.return-pdf', compact('return', 'isPdf'))
                    ->setPaper('a4', 'portrait');
                return $pdf->stream('Purchase_Return_' . $return->return_number . '.pdf');
            })->name('purchase-returns.pdf');
            Route::get('purchases/returns/{id}/print', function ($id) {
                $return = \App\Models\PurchaseReturn::with(['details.item.unit', 'supplier', 'branch', 'marquee', 'journalVoucher', 'purchaseInvoice'])->findOrFail($id);
                $isPdf = false;
                return view('purchases.return-pdf', compact('return', 'isPdf'));
            })->name('purchase-returns.print');

            // Expense Management Module
            Route::get('expenses/dashboard', [\App\Http\Controllers\ExpenseController::class, 'dashboard'])->name('expenses.dashboard');
            Route::get('expenses/categories', [\App\Http\Controllers\ExpenseController::class, 'categories'])->name('expenses.categories');
            Route::get('expenses/petty-cash', [\App\Http\Controllers\ExpenseController::class, 'pettyCash'])->name('expenses.petty-cash');
            Route::get('expenses/budgets', [\App\Http\Controllers\ExpenseController::class, 'budgets'])->name('expenses.budgets');
            Route::get('expenses/recurring', [\App\Http\Controllers\ExpenseController::class, 'recurring'])->name('expenses.recurring');
            Route::get('expenses/reports', [\App\Http\Controllers\ExpenseController::class, 'reports'])->name('expenses.reports');
            Route::get('expenses/export/print', [\App\Http\Controllers\ExpenseController::class, 'printRegister'])->name('expenses.print');
            Route::get('expenses/export/pdf', [\App\Http\Controllers\ExpenseController::class, 'pdfRegister'])->name('expenses.pdf');
            Route::resource('expenses', \App\Http\Controllers\ExpenseController::class);

            // HR, Attendance & Payroll Management Module
            Route::get('staff-attendance', \App\Livewire\StaffAttendance::class)->name('staff.attendance');
            Route::get('attendance/monthly', \App\Livewire\MonthlyAttendanceSheet::class)->name('attendance.monthly');
            Route::get('payroll/advances', \App\Livewire\Payroll\SalaryAdvanceManager::class)->name('payroll.advances');
            Route::get('payroll', \App\Livewire\Payroll\PayrollBatchManager::class)->name('payroll.index');
            Route::get('payroll/{id}', \App\Livewire\Payroll\PayrollBatchDetail::class)->name('payroll.show');
            Route::get('payroll/slips/{id}', [\App\Http\Controllers\StaffController::class, 'payslip'])->name('payroll.slip');

            // Kitchen & Event Operations Sprint Routes
            Route::get('recipes', \App\Livewire\RecipeList::class)->name('recipes.index');
            Route::get('operations/checklists', \App\Livewire\EventChecklistManager::class)->name('operations.checklists');

            // Vendor & Partnership Management Module
            Route::get('service-providers/dashboard', \App\Livewire\VendorDashboard::class)->name('vendors.dashboard');
            Route::get('service-providers', \App\Livewire\VendorManager::class)->name('vendors.index');
            Route::get('service-providers/services', \App\Livewire\VendorServiceManager::class)->name('vendor-services.index');
            Route::get('service-providers/agreements', \App\Livewire\VendorAgreementManager::class)->name('vendor-agreements.index');
            Route::get('service-providers/sales', \App\Livewire\VendorSaleManager::class)->name('vendor-sales.index');
            Route::get('service-providers/ledger', \App\Livewire\VendorLedgerView::class)->name('vendor-ledger.index');
            Route::get('service-providers/{vendor}/ledger/pdf', function (\Illuminate\Http\Request $request, \App\Models\Vendor $vendor) {
                $user = auth()->user();
                abort_unless(
                    $user && ($user->isSuperAdmin() || ($user->hasAccessToMarquee($vendor->marquee_id))),
                    403
                );
                $payload = app(\App\Services\WhatsappService::class)->buildVendorLedgerPdfPayload(
                    $vendor,
                    $request->query('date_from'),
                    $request->query('date_to')
                );
                return response($payload['binary'], 200, [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="Vendor_Ledger_' . ($vendor->vendor_code ?: $vendor->id) . '.pdf"',
                ]);
            })->name('vendors.ledger.pdf');
            Route::get('service-providers/settlements', \App\Livewire\VendorSettlementManager::class)->name('vendor-settlements.index');
            Route::get('service-providers/reports', \App\Livewire\VendorReports::class)->name('vendor-reports.index');
            Route::get('service-providers/{vendor}', \App\Livewire\VendorDetail::class)->name('vendors.show');

            // Department Management Module
            Route::get('departments/dashboard', \App\Livewire\DepartmentDashboard::class)->name('departments.dashboard');
            Route::get('departments', \App\Livewire\DepartmentManager::class)->name('departments.index');
            Route::get('departments/employees', \App\Livewire\DepartmentEmployeeManager::class)->name('departments.employees');
            Route::get('departments/attendance', \App\Livewire\DepartmentAttendanceManager::class)->name('departments.attendance');
            Route::get('departments/requests', \App\Livewire\DepartmentRequestManager::class)->name('departments.requests');
            Route::get('departments/issue', \App\Livewire\DepartmentIssueManager::class)->name('departments.issue');
            Route::get('departments/returns', \App\Livewire\DepartmentReturnManager::class)->name('departments.returns');
            Route::get('departments/ledger', \App\Livewire\DepartmentLedgerView::class)->name('departments.ledger');
            Route::get('departments/production', \App\Livewire\DepartmentProductionManager::class)->name('departments.production');
            Route::get('departments/reports', \App\Livewire\DepartmentReports::class)->name('departments.reports');
        });
    });

    // System & Staff Activity Logs (Accessible to Super Admin & Business Owners)
    Route::get('activity-logs', \App\Livewire\ActivityLogManager::class)->name('activity-logs.index');

    // SaaS Subscription Management, Backup Management & Global Defaults (Super Admin only)
    Route::resource('subscription-plans', \App\Http\Controllers\SubscriptionPlanController::class);
    Route::resource('plan-features', \App\Http\Controllers\PlanFeatureController::class);
    Route::resource('billing-cycles', \App\Http\Controllers\BillingCycleController::class);
    Route::resource('saas-invoices', \App\Http\Controllers\SaasInvoiceController::class);
    Route::resource('saas-payments', \App\Http\Controllers\SaasPaymentController::class);
    Route::get('admin/saas-coa', function () {
        abort_unless(auth()->user()->isSuperAdmin(), 403);
        return view('super-admin.saas-coa');
    })->name('super-admin.saas-coa');
    Route::get('admin/saas-ledger', function () {
        abort_unless(auth()->user()->isSuperAdmin(), 403);
        return view('super-admin.saas-ledger');
    })->name('super-admin.saas-ledger');
    Route::get('admin/global-defaults', \App\Livewire\SuperAdmin\GlobalDefaultManager::class)->name('super-admin.global-defaults');
    Route::get('admin/backups', \App\Livewire\SuperAdmin\BackupManager::class)->name('super-admin.backups');
    Route::get('admin/backups/{backup}/download', [\App\Http\Controllers\SuperAdmin\BackupDownloadController::class, 'download'])->name('super-admin.backups.download');
    Route::get('admin/business-owners', \App\Livewire\SuperAdmin\BusinessOwnerList::class)->name('super-admin.business-owners');
    Route::get('admin/business-owners/create', \App\Livewire\SuperAdmin\BusinessOwnerForm::class)->name('super-admin.business-owners.create');
    Route::get('admin/business-owners/{id}', \App\Livewire\SuperAdmin\BusinessOwnerDetail::class)->name('super-admin.business-owners.show');
    Route::get('admin/business-owners/{id}/edit', \App\Livewire\SuperAdmin\BusinessOwnerForm::class)->name('super-admin.business-owners.edit');
    Route::get('admin/trials/accounts', \App\Livewire\SuperAdmin\Trials\TrialAccounts::class)->name('super-admin.trials.accounts');
    Route::get('admin/trials/expiring', \App\Livewire\SuperAdmin\Trials\ExpiringTrials::class)->name('super-admin.trials.expiring');
    Route::get('admin/trials/conversions', \App\Livewire\SuperAdmin\Trials\TrialConversions::class)->name('super-admin.trials.conversions');
    Route::get('admin/synthetic-data', \App\Livewire\SuperAdmin\DemoDataGenerator::class)->name('super-admin.synthetic-data');
    Route::get('admin/migrations', \App\Livewire\SuperAdmin\MigrationManager::class)->name('super-admin.migrations');
    Route::get('settings/default-data', \App\Livewire\Owner\TenantDefaultManager::class)->name('owner.default-data');
    Route::get('settings/whatsapp', \App\Livewire\Settings\WhatsappSettings::class)->name('settings.whatsapp');

    // =========================================================================
    // SUPPORT & HELP CENTER MODULE
    // =========================================================================
    Route::get('support', \App\Livewire\Support\HelpCenterDashboard::class)->name('support.index');
    Route::get('support/articles/{slug}', \App\Livewire\Support\ArticleView::class)->name('support.article.show');
    Route::get('support/tickets', \App\Livewire\Support\TicketList::class)->name('support.tickets.index');
    Route::get('support/tickets/create', \App\Livewire\Support\TicketCreate::class)->name('support.tickets.create');
    Route::get('support/tickets/{ticketNumber}', \App\Livewire\Support\TicketDetail::class)->name('support.tickets.show');
    Route::get('support/tickets/attachments/{id}/download', [\App\Http\Controllers\Support\TicketAttachmentController::class, 'download'])->name('support.tickets.attachments.download');
    Route::get('support/chat', \App\Livewire\Support\LiveChat::class)->name('support.chat');
    Route::get('support/feedback', \App\Livewire\Support\FeedbackForm::class)->name('support.feedback');
    Route::get('support/feature-requests', \App\Livewire\Support\FeatureRequestPortal::class)->name('support.feature-requests.index');
    Route::get('support/changelog', \App\Livewire\Support\ChangelogViewer::class)->name('support.changelog.index');
    Route::get('support/contact', \App\Livewire\Support\ContactSupport::class)->name('support.contact');

    // Super Admin / Support Team Operations
    Route::get('admin/support/dashboard', \App\Livewire\SuperAdmin\Support\SupportDashboard::class)->name('admin.support.dashboard');
    Route::get('admin/support/tickets', \App\Livewire\SuperAdmin\Support\AdminTicketQueue::class)->name('admin.support.tickets');
    Route::get('admin/support/tickets/{ticketNumber}', \App\Livewire\SuperAdmin\Support\AdminTicketDetail::class)->name('admin.support.tickets.show');
    Route::get('admin/support/chat', \App\Livewire\SuperAdmin\Support\ChatInbox::class)->name('admin.support.chat');
    Route::get('admin/support/feedback', \App\Livewire\SuperAdmin\Support\FeedbackManager::class)->name('admin.support.feedback');
    Route::get('admin/support/changelog', \App\Livewire\SuperAdmin\Support\ChangelogManager::class)->name('admin.support.changelog');
    Route::get('admin/support/announcements', \App\Livewire\SuperAdmin\Support\AnnouncementManager::class)->name('admin.support.announcements');
    Route::get('admin/support/contacts', \App\Livewire\SuperAdmin\Support\ContactRequestManager::class)->name('admin.support.contacts');
    Route::get('admin/support/faqs', \App\Livewire\SuperAdmin\Support\FaqManager::class)->name('admin.support.faqs');
    Route::get('admin/support/kb', \App\Livewire\SuperAdmin\Support\KbArticleManager::class)->name('admin.support.kb');
    Route::get('admin/support/settings', \App\Livewire\SuperAdmin\Support\SupportSettingsManager::class)->name('admin.support.settings');
    Route::get('admin/support/export/tickets', [\App\Http\Controllers\Support\SupportExportController::class, 'exportTickets'])->name('admin.support.export.tickets');
});
