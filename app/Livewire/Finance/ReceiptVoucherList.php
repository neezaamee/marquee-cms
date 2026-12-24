<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\ReceiptVoucher;
use App\Services\ReceiptVoucherService;
use Livewire\Component;
use Livewire\WithPagination;

class ReceiptVoucherList extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $search = '';
    public $filterType = ''; // CRV, BRV
    public $filterStatus = ''; // draft, approved, posted, cancelled
    public $filterBranch = '';
    public $startDate = '';
    public $endDate = '';

    // Receive & Post Modal State
    public $showReceiveModal = false;
    public $receivingVoucherId = null;
    public $receivingVoucherNo = '';
    public $receivingAmount = 0;
    public $receivedDate = '';
    public $receiptNotes = '';

    // Cancel Modal State
    public $showCancelModal = false;
    public $cancellingVoucherId = null;
    public $cancelReason = '';

    public function updatingSearch() { $this->resetPage(); }
    public function updatingFilterType() { $this->resetPage(); }
    public function updatingFilterStatus() { $this->resetPage(); }
    public function updatingFilterBranch() { $this->resetPage(); }
    public function updatingStartDate() { $this->resetPage(); }
    public function updatingEndDate() { $this->resetPage(); }

    public function getMarqueeId(): ?int
    {
        $user = auth()->user();
        return $user ? ($user->getActiveMarqueeId() ?: $user->marquee_id) : null;
    }

    public function mount()
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('manage_accounting')), 403, 'Unauthorized access to receipt vouchers.');

        if ($user->branch_id && !$user->isSuperAdmin() && !$user->isBusinessOwner()) {
            $this->filterBranch = $user->branch_id;
        }
        $this->receivedDate = date('Y-m-d');
    }

    protected function findScopedVoucher(int $id): ReceiptVoucher
    {
        $marqueeId = $this->getMarqueeId();
        return ReceiptVoucher::where('marquee_id', $marqueeId)->findOrFail($id);
    }

    public function openReceiveModal($id)
    {
        $voucher = $this->findScopedVoucher((int) $id);
        if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
            session()->flash('error', 'This voucher has already been received and posted.');
            return;
        }
        if ($voucher->status === ReceiptVoucher::STATUS_CANCELLED) {
            session()->flash('error', 'Cancelled vouchers cannot be posted.');
            return;
        }

        $this->receivingVoucherId = $voucher->id;
        $this->receivingVoucherNo = $voucher->voucher_no;
        $this->receivingAmount = $voucher->amount;
        $this->receivedDate = date('Y-m-d');
        $this->receiptNotes = '';
        $this->showReceiveModal = true;
    }

    public function confirmReceive()
    {
        if (!$this->receivingVoucherId) {
            return;
        }

        $service = app(ReceiptVoucherService::class);
        $voucher = $this->findScopedVoucher((int) $this->receivingVoucherId);

        try {
            $service->receiveAndPost($voucher, auth()->id(), [
                'received_date' => $this->receivedDate ?: date('Y-m-d'),
                'notes' => $this->receiptNotes,
            ]);

            $this->showReceiveModal = false;
            $this->receivingVoucherId = null;
            session()->flash('success', "Receipt Voucher {$voucher->voucher_no} has been received and posted to General Ledger!");
        } catch (\Throwable $e) {
            session()->flash('error', 'Posting failed: ' . $e->getMessage());
        }
    }

    public function approveVoucher($id)
    {
        $service = app(ReceiptVoucherService::class);
        $voucher = $this->findScopedVoucher((int) $id);
        try {
            $service->approveReceiptVoucher($voucher, auth()->id());
            session()->flash('success', "Voucher {$voucher->voucher_no} is now approved and ready to print.");
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function openCancelModal($id)
    {
        $this->findScopedVoucher((int) $id);
        $this->cancellingVoucherId = $id;
        $this->cancelReason = '';
        $this->showCancelModal = true;
    }

    public function confirmCancel()
    {
        if (!$this->cancellingVoucherId) {
            return;
        }

        $service = app(ReceiptVoucherService::class);
        $voucher = $this->findScopedVoucher((int) $this->cancellingVoucherId);
        try {
            $service->cancelReceiptVoucher($voucher, auth()->id(), $this->cancelReason);
            $this->showCancelModal = false;
            $this->cancellingVoucherId = null;
            session()->flash('success', "Receipt Voucher {$voucher->voucher_no} has been cancelled.");
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $marqueeId = $this->getMarqueeId();

        if ($this->filterBranch && !Branch::where('marquee_id', $marqueeId)->where('id', $this->filterBranch)->exists()) {
            $this->filterBranch = '';
        }

        $query = ReceiptVoucher::with(['branch', 'cashBankAccount.account', 'creditAccount', 'preparedBy', 'journalVoucher'])
            ->where('marquee_id', $marqueeId);

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('voucher_no', 'like', "%{$this->search}%")
                  ->orWhere('payer_name', 'like', "%{$this->search}%")
                  ->orWhere('reference_no', 'like', "%{$this->search}%")
                  ->orWhere('cheque_no', 'like', "%{$this->search}%")
                  ->orWhere('description', 'like', "%{$this->search}%");
            });
        }

        if ($this->filterType) {
            $query->where('voucher_type', $this->filterType);
        }

        if ($this->filterStatus) {
            $query->where('status', $this->filterStatus);
        }

        if ($this->filterBranch) {
            $query->where('branch_id', $this->filterBranch);
        }

        if ($this->startDate) {
            $query->where('voucher_date', '>=', $this->startDate);
        }

        if ($this->endDate) {
            $query->where('voucher_date', '<=', $this->endDate);
        }

        $baseStatQuery = ReceiptVoucher::where('marquee_id', $marqueeId);
        if ($this->filterBranch) {
            $baseStatQuery->where('branch_id', $this->filterBranch);
        }

        $totalPostedAmount = (clone $baseStatQuery)->where('status', ReceiptVoucher::STATUS_POSTED)->sum('amount');
        $totalPendingAmount = (clone $baseStatQuery)->whereIn('status', [ReceiptVoucher::STATUS_APPROVED, ReceiptVoucher::STATUS_DRAFT])->sum('amount');
        $totalPendingCount = (clone $baseStatQuery)->whereIn('status', [ReceiptVoucher::STATUS_APPROVED, ReceiptVoucher::STATUS_DRAFT])->count();
        $totalPostedCount = (clone $baseStatQuery)->where('status', ReceiptVoucher::STATUS_POSTED)->count();

        $vouchers = $query->orderBy('voucher_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15);

        $branches = Branch::where('marquee_id', $marqueeId)->where('status', 'active')->get();

        return view('livewire.finance.receipt-voucher-list', [
            'vouchers' => $vouchers,
            'branches' => $branches,
            'totalPostedAmount' => $totalPostedAmount,
            'totalPendingAmount' => $totalPendingAmount,
            'totalPendingCount' => $totalPendingCount,
            'totalPostedCount' => $totalPostedCount,
        ]);
    }
}
