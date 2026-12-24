<?php

namespace App\Livewire;

use App\Models\Quotation;
use App\Services\QuotationService;
use Livewire\Component;

class QuotationDetail extends Component
{
    public Quotation $quotation;

    public function mount(Quotation $quotation)
    {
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

        $this->quotation = $quotation->load([
            'marquee',
            'branch',
            'lead',
            'customer',
            'eventType',
            'hall',
            'halls',
            'slot',
            'package',
            'menuItems.category',
            'extraServices',
            'convertedBooking',
            'creator',
        ]);
    }

    public function updateStatus(string $status)
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('edit_bookings') || $user->hasPermission('create_bookings')),
            403
        );

        try {
            $this->quotation = app(QuotationService::class)->updateStatus($this->quotation, $status, $user->id);
            $this->quotation->refresh()->load([
                'marquee', 'branch', 'lead', 'customer', 'eventType', 'hall', 'halls',
                'slot', 'package', 'menuItems.category', 'extraServices', 'convertedBooking', 'creator',
            ]);
            session()->flash('success', "Quotation #{$this->quotation->quotation_number} marked as {$this->quotation->status_label}.");
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function convertToBooking()
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('create_bookings')),
            403
        );

        try {
            $booking = app(QuotationService::class)->convertToBooking($this->quotation, $user->id);
            session()->flash('success', "Quotation #{$this->quotation->quotation_number} converted to Booking #{$booking->booking_number}.");

            return redirect()->route('bookings.show', $booking->id);
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.quotation-detail')->layout('layouts.admin');
    }
}
