<?php

namespace App\Livewire\Finance;

use App\Models\ReceiptVoucher;
use App\Services\ReceiptVoucherService;
use Livewire\Component;

class ReceiptVoucherDetail extends Component
{
    public $voucherId;
    public $showReceiveModal = false;
    public $receivedDate = '';
    public $receiptNotes = '';

    public function mount($id)
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('manage_accounting')), 403, 'Unauthorized access to receipt voucher details.');

        $voucher = ReceiptVoucher::withoutGlobalScopes()->findOrFail($id);
        if (!$user->isSuperAdmin() && !$user->hasAccessToMarquee($voucher->marquee_id)) {
            abort(403, 'Unauthorized access to this receipt voucher.');
        }

        $this->voucherId = $voucher->id;
        $this->receivedDate = date('Y-m-d');
    }

    protected function getVoucher(): ReceiptVoucher
    {
        $user = auth()->user();
        abort_unless($user && ($user->isSuperAdmin() || $user->hasPermission('manage_accounting')), 403, 'Unauthorized.');

        $voucher = ReceiptVoucher::withoutGlobalScopes()->findOrFail($this->voucherId);
        if (!$user->isSuperAdmin() && !$user->hasAccessToMarquee($voucher->marquee_id)) {
            abort(403, 'Unauthorized access to this receipt voucher.');
        }

        return $voucher;
    }

    public function openReceiveModal()
    {
        $voucher = $this->getVoucher();
        if ($voucher->status === ReceiptVoucher::STATUS_POSTED) {
            session()->flash('error', 'This voucher has already been received and posted.');
            return;
        }
        $this->showReceiveModal = true;
    }

    public function receiveAndPost()
    {
        $service = app(ReceiptVoucherService::class);
        $voucher = $this->getVoucher();

        try {
            $service->receiveAndPost($voucher, auth()->id(), [
                'received_date' => $this->receivedDate ?: date('Y-m-d'),
                'notes' => $this->receiptNotes,
            ]);

            \App\Models\ActivityLog::create([
                'user_id' => auth()->id(),
                'marquee_id' => $voucher->marquee_id,
                'action' => 'receipt_voucher_received',
                'description' => "Received and posted Receipt Voucher #{$voucher->voucher_no} to General Ledger",
                'model_type' => ReceiptVoucher::class,
                'model_id' => $voucher->id,
            ]);

            $this->showReceiveModal = false;
            session()->flash('success', "Receipt Voucher {$voucher->voucher_no} received and posted to General Ledger!");
        } catch (\Throwable $e) {
            session()->flash('error', 'Posting failed: ' . $e->getMessage());
        }
    }

    public function approveVoucher()
    {
        $service = app(ReceiptVoucherService::class);
        $voucher = $this->getVoucher();
        try {
            $service->approveReceiptVoucher($voucher, auth()->id());

            \App\Models\ActivityLog::create([
                'user_id' => auth()->id(),
                'marquee_id' => $voucher->marquee_id,
                'action' => 'receipt_voucher_approved',
                'description' => "Approved Receipt Voucher #{$voucher->voucher_no}",
                'model_type' => ReceiptVoucher::class,
                'model_id' => $voucher->id,
            ]);

            session()->flash('success', 'Receipt voucher approved successfully.');
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $voucher = ReceiptVoucher::withoutGlobalScopes()->with([
            'branch',
            'marquee',
            'financialYear',
            'cashBankAccount.account',
            'creditAccount',
            'journalVoucher.items.account',
            'customer',
            'vendor',
            'supplier',
            'preparedBy',
            'approvedBy',
            'receivedBy',
        ])->findOrFail($this->voucherId);

        return view('livewire.finance.receipt-voucher-detail', [
            'voucher' => $voucher,
        ]);
    }
}
