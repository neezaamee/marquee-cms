<?php

namespace App\Livewire;

use App\Models\Branch;
use App\Models\Quotation;
use App\Services\QuotationService;
use App\Services\WhatsappService;
use Livewire\Component;
use Livewire\WithPagination;

class QuotationList extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $search = '';
    public $filterStatus = '';
    public $filterBranch = '';
    public $dateFrom = '';
    public $dateTo = '';

    public function updatingSearch() { $this->resetPage(); }
    public function updatingFilterStatus() { $this->resetPage(); }
    public function updatingFilterBranch() { $this->resetPage(); }
    public function updatingDateFrom() { $this->resetPage(); }
    public function updatingDateTo() { $this->resetPage(); }

    public function mount()
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('view_bookings')),
            403,
            'Unauthorized access to booking quotations.'
        );
    }

    public function markStatus(int $id, string $status)
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('edit_bookings') || $user->hasPermission('create_bookings')),
            403
        );

        try {
            $quotation = $this->findScopedQuotation($id);
            app(QuotationService::class)->updateStatus($quotation, $status, $user->id);
            session()->flash('success', "Quotation #{$quotation->quotation_number} updated.");
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function convertToBooking(int $id)
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('create_bookings')),
            403
        );

        try {
            $quotation = $this->findScopedQuotation($id);
            $booking = app(QuotationService::class)->convertToBooking($quotation, $user->id);
            session()->flash('success', "Quotation #{$quotation->quotation_number} converted to Booking #{$booking->booking_number}.");

            return redirect()->route('bookings.show', $booking->id);
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function deleteQuotation(int $id)
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('delete_bookings')),
            403
        );

        $quotation = $this->findScopedQuotation($id);
        if ($quotation->status === Quotation::STATUS_CONVERTED) {
            session()->flash('error', 'Converted quotations cannot be deleted.');
            return;
        }

        $number = $quotation->quotation_number;
        $quotation->delete();
        session()->flash('success', "Quotation #{$number} moved to trash.");
    }

    public function sendWhatsapp(int $id)
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->isBusinessOwner() || $user->hasPermission('view_bookings')),
            403
        );

        $quotation = $this->findScopedQuotation($id);
        $result = app(WhatsappService::class)->sendQuotation($quotation, $user->id);

        if ($result['mode'] === 'cloud_api') {
            if ($result['success']) {
                if ($quotation->status === Quotation::STATUS_DRAFT) {
                    app(QuotationService::class)->updateStatus($quotation, Quotation::STATUS_SENT, $user->id);
                }
                session()->flash('success', "Quotation #{$quotation->quotation_number} PDF sent via WhatsApp Cloud API.");
            } else {
                $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
                session()->flash('error', 'Cloud API failed (' . ($result['error'] ?? 'Error') . '); opened WhatsApp link instead.');
            }
            return;
        }

        $this->dispatch('open-whatsapp-window', url: $result['wa_url']);
        session()->flash('success', "WhatsApp message opened for Quotation #{$quotation->quotation_number}.");
    }

    public function resetFilters()
    {
        $this->search = '';
        $this->filterStatus = '';
        $this->filterBranch = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->resetPage();
    }

    private function findScopedQuotation(int $id): Quotation
    {
        $user = auth()->user();
        $marqueeId = $user->getActiveMarqueeId();

        return Quotation::withoutGlobalScope('tenant')
            ->when(! $user->isSuperAdmin() && $marqueeId, fn ($q) => $q->where('marquee_id', $marqueeId))
            ->findOrFail($id);
    }

    public function render()
    {
        $user = auth()->user();
        $marqueeId = $user->getActiveMarqueeId();
        $accessibleBranchIds = $user->isSuperAdmin() ? [] : $user->getAccessibleBranches($marqueeId)->pluck('id')->all();

        $baseQuery = Quotation::withoutGlobalScope('tenant')
            ->when(! $user->isSuperAdmin() && $marqueeId, fn ($q) => $q->where('marquee_id', $marqueeId))
            ->when(! $user->isSuperAdmin() && ! empty($accessibleBranchIds), fn ($q) => $q->whereIn('branch_id', $accessibleBranchIds));

        $totalCount = (clone $baseQuery)->count();
        $sentCount = (clone $baseQuery)->where('status', Quotation::STATUS_SENT)->count();
        $acceptedCount = (clone $baseQuery)->where('status', Quotation::STATUS_ACCEPTED)->count();
        $convertedCount = (clone $baseQuery)->where('status', Quotation::STATUS_CONVERTED)->count();
        $pipelineValue = (clone $baseQuery)
            ->whereIn('status', [Quotation::STATUS_DRAFT, Quotation::STATUS_SENT, Quotation::STATUS_ACCEPTED])
            ->sum('grand_total');

        $query = (clone $baseQuery)
            ->with(['branch', 'eventType', 'hall', 'halls', 'slot', 'convertedBooking', 'lead']);

        if (! empty($this->search)) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('quotation_number', 'like', $term)
                    ->orWhere('client_name', 'like', $term)
                    ->orWhere('client_phone', 'like', $term);
            });
        }

        if (! empty($this->filterStatus)) {
            $query->where('status', $this->filterStatus);
        }

        if (! empty($this->filterBranch)) {
            $query->where('branch_id', $this->filterBranch);
        }

        if (! empty($this->dateFrom)) {
            $query->whereDate('event_date', '>=', $this->dateFrom);
        }

        if (! empty($this->dateTo)) {
            $query->whereDate('event_date', '<=', $this->dateTo);
        }

        $quotations = $query->orderByDesc('id')->paginate(15);

        $branches = $user->isSuperAdmin()
            ? Branch::withoutGlobalScope('tenant')->whereIn('status', ['active', 'Active'])->orderBy('name')->get()
            : $user->getAccessibleBranches($marqueeId);

        return view('livewire.quotation-list', [
            'quotations' => $quotations,
            'branches' => $branches,
            'totalCount' => $totalCount,
            'sentCount' => $sentCount,
            'acceptedCount' => $acceptedCount,
            'convertedCount' => $convertedCount,
            'pipelineValue' => $pipelineValue,
        ])->layout('layouts.admin');
    }
}
