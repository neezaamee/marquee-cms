<?php

namespace App\Livewire;

use App\Models\Quotation;
use App\Services\QuotationService;
use App\Services\WhatsappService;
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

    public function sendWhatsapp()
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('view_bookings')),
            403
        );

        /** @var WhatsappService $waService */
        $waService = app(WhatsappService::class);
        $result = $waService->sendQuotation($this->quotation, $user->id);

        if ($result['mode'] === 'cloud_api') {
            if ($result['success']) {
                if ($this->quotation->status === Quotation::STATUS_DRAFT) {
                    $this->quotation = app(QuotationService::class)->updateStatus($this->quotation, Quotation::STATUS_SENT, $user->id);
                }
                session()->flash('success', "Quotation #{$this->quotation->quotation_number} PDF sent directly via WhatsApp Cloud API.");
            } else {
                $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
                session()->flash('error', 'WhatsApp Cloud API failed (' . ($result['error'] ?? 'Unknown error') . '); opened WhatsApp fallback link instead.');
            }
            return;
        }

        $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
        session()->flash('success', "WhatsApp quotation message prepared with PDF link for {$this->quotation->client_name}.");
    }

    public function render()
    {
        return view('livewire.quotation-detail')->layout('layouts.admin');
    }
}
